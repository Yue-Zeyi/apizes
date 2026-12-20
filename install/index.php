<?php
declare(strict_types=1);

/*
 * Apizes standalone web installer.
 *
 * It intentionally does not bootstrap Laravel before the first connection:
 * a fresh deployment has no .env or database yet. The complete release may
 * bundle vendor (allowing the PDO bootstrap path without CLI/Composer), while
 * a slim release uses the fixed Composer/Laravel commands below.
 */
session_name('apizes_installer');
session_start();
set_time_limit(900);
ini_set('display_errors', '0');

$root = dirname(__DIR__);
$backend = $root.'/backend';
$envFile = $backend.'/.env';
$markerFile = $root.'/installer/.installed';
$sqlFile = $root.'/database.sql';
$errors = [];
$messages = [];
$result = null;

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}
$csrf = (string) $_SESSION['csrf'];

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function envValue(string $value): string
{
    $value = str_replace(['\\', '"', '$', "\r", "\n"], ['\\\\', '\\"', '\\$', '', ''], $value);
    return '"'.$value.'"';
}

function commandPath(array $candidates): ?string
{
    foreach ($candidates as $candidate) {
        if ($candidate !== '' && is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
    }
    $path = getenv('PATH') ?: '';
    foreach (explode(PATH_SEPARATOR, $path) as $directory) {
        foreach ($candidates as $candidate) {
            $name = basename($candidate);
            $full = rtrim($directory, '/').'/'.$name;
            if (is_file($full) && is_executable($full)) {
                return $full;
            }
        }
    }
    return null;
}

/** Return common absolute paths plus PATH-resolved command names. */
function expandCandidates(array $fixed, array $patterns = []): array
{
    $candidates = $fixed;
    foreach ($patterns as $pattern) {
        foreach (glob($pattern) ?: [] as $path) {
            $candidates[] = $path;
        }
    }
    $path = getenv('PATH') ?: '';
    foreach (explode(PATH_SEPARATOR, $path) as $directory) {
        foreach ($fixed as $candidate) {
            if (!str_contains($candidate, '/')) {
                $candidates[] = rtrim($directory, '/').'/'.$candidate;
            }
        }
    }
    $unique = [];
    foreach ($candidates as $candidate) {
        if (is_string($candidate) && $candidate !== '' && !in_array($candidate, $unique, true)) {
            $unique[] = $candidate;
        }
    }
    return $unique;
}

function findPhpCli(string $root): ?string
{
    if (!function_exists('proc_open')) {
        return null;
    }
    $candidates = expandCandidates(
        [PHP_BINARY, PHP_BINDIR.'/php', '/usr/bin/php', '/usr/local/bin/php', 'php'],
        [
            '/www/server/php/*/bin/php',
            '/www/server/php/*/sbin/php',
            '/usr/local/php*/bin/php',
            '/opt/remi/php*/root/usr/bin/php',
        ]
    );
    foreach ($candidates as $candidate) {
        if (!is_file($candidate) || !is_executable($candidate) || str_contains(basename($candidate), 'fpm')) {
            continue;
        }
        [$ok] = runCommand([$candidate, '-r', 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);'], $root);
        if ($ok) {
            return $candidate;
        }
    }
    return null;
}

/** Return a command prefix, e.g. ['/usr/bin/composer'] or ['/php', '/composer.phar']. */
function findComposerCommand(?string $phpCli, string $root): ?array
{
    if (!function_exists('proc_open')) {
        return null;
    }
    $candidates = expandCandidates(
        ['/usr/local/bin/composer', '/usr/bin/composer', '/root/.local/bin/composer', '/www/server/php/composer/bin/composer', 'composer'],
        [
            '/www/server/php/*/bin/composer',
            '/www/server/php/*/bin/composer.phar',
            '/www/server/php/*/composer.phar',
            '/www/server/php/composer.phar',
        ]
    );
    foreach ($candidates as $candidate) {
        if (!is_file($candidate) || !is_readable($candidate)) {
            continue;
        }
        $isPhar = str_ends_with(strtolower($candidate), '.phar');
        if ($isPhar && $phpCli !== null) {
            return [$phpCli, $candidate];
        }
        $prefix = (string) @file_get_contents($candidate, false, null, 0, 256);
        if ($phpCli !== null && str_contains($prefix, '<?php')) {
            [$ok] = runCommand([$phpCli, $candidate, '--version'], $root);
            if ($ok) {
                return [$phpCli, $candidate];
            }
        }
        if (is_executable($candidate) && function_exists('proc_open')) {
            [$ok] = runCommand([$candidate, '--version'], $root);
            if ($ok) {
                return [$candidate];
            }
        }
    }
    return null;
}

function runCommand(array $parts, string $cwd, array $env = [], string $stdin = ''): array
{
    $command = implode(' ', array_map(static fn (string $part): string => escapeshellarg($part), $parts));
    $descriptor = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $processEnv = $env === [] ? null : array_merge((array) getenv(), $env);
    $process = proc_open($command, $descriptor, $pipes, $cwd, $processEnv);
    if (!is_resource($process)) {
        return [false, '', '无法启动系统命令'];
    }
    if ($stdin !== '') {
        $offset = 0;
        $length = strlen($stdin);
        while ($offset < $length) {
            $written = fwrite($pipes[0], substr($stdin, $offset));
            if ($written === false || $written === 0) {
                break;
            }
            $offset += $written;
        }
    }
    fclose($pipes[0]);
    stream_set_timeout($pipes[1], 900);
    stream_set_timeout($pipes[2], 900);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    return [$exitCode === 0, (string) $stdout, (string) $stderr];
}

function stripDatabaseSelection(string $sql): string
{
    // The baseline uses a multiline CREATE DATABASE statement.  Dot does not
    // match newlines by default, so the old expression left that statement in
    // the stream and the application user could fail before the first table
    // was created.  Match the complete statement regardless of formatting.
    $sql = preg_replace(
        '/CREATE\s+DATABASE\s+IF\s+NOT\s+EXISTS\s+`apizes`\s+CHARACTER\s+SET\s+utf8mb4\s+COLLATE\s+utf8mb4_unicode_ci\s*;\s*/i',
        '',
        $sql
    ) ?? $sql;
    return preg_replace('/USE\s+`apizes`\s*;\s*/i', '', $sql) ?? $sql;
}

function importSqlWithPdo(PDO $pdo, string $path): void
{
    $contents = stripDatabaseSelection((string) file_get_contents($path));
    $delimiter = ';';
    $statement = '';
    // Use UTF-8 mode here.  Without the `u` modifier PCRE treats byte 0x85
    // (which occurs inside common Chinese characters such as “包”) as a NEL
    // line break and splits comments in the middle of a multibyte sequence.
    foreach (preg_split('/\R/u', $contents) ?: [] as $line) {
        if (preg_match('/^\s*DELIMITER\s+(.+)\s*$/i', $line, $matches) === 1) {
            $delimiter = trim($matches[1]);
            continue;
        }
        $trimmed = trim($line);
        if ($statement === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
            continue;
        }
        $statement .= $line."\n";
        if (str_ends_with(rtrim($line), $delimiter)) {
            $sql = trim(substr($statement, 0, -strlen($delimiter)));
            $statement = '';
            // CREATE DATABASE and USE are intentionally omitted from the
            // baseline import: the installer already connected to the
            // database selected by the operator.  Keep this guard as a
            // second line of defence for alternate SQL formatting.
            if ($sql !== ''
                && !preg_match('/^CREATE\s+DATABASE\b/i', $sql)
                && !preg_match('/^USE\s+/i', $sql)
                && !str_starts_with($sql, '--')) {
                $pdo->exec($sql);
            }
        }
    }
    $sql = trim($statement);
    if ($sql !== '') {
        $pdo->exec($sql);
    }
}

function importSql(PDO $pdo, string $path, ?string $mysql, string $host, string $port, string $user, string $password, string $database): void
{
    if ($mysql !== null && function_exists('proc_open')) {
        $parts = [$mysql, '--default-character-set=utf8mb4', '--protocol=tcp', '-h', $host, '-P', $port, '-u', $user, $database];
        $contents = stripDatabaseSelection((string) file_get_contents($path));
        [$ok, , $stderr] = runCommand($parts, dirname($path), ['MYSQL_PWD' => $password], $contents);
        if ($ok) {
            return;
        }
        throw new RuntimeException('数据库导入失败：'.trim(substr($stderr, -1200)));
    }
    importSqlWithPdo($pdo, $path);
}

function validatePassword(string $password): bool
{
    return strlen($password) >= 14
        && preg_match('/[a-z]/', $password) === 1
        && preg_match('/[A-Z]/', $password) === 1
        && preg_match('/\d/', $password) === 1
        && preg_match('/[^A-Za-z0-9]/', $password) === 1;
}

/**
 * Finish a fresh install without Artisan when the distribution already ships
 * with backend/vendor. The SQL baseline contains the current schema and RBAC
 * records, so the only runtime write that cannot be expressed by the SQL
 * import is the administrator password (and its wallet/role relations).
 */
function createSuperAdminWithPdo(PDO $pdo, string $username, string $email, string $password): void
{
    $pdo->beginTransaction();
    try {
        $exists = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1');
        $exists->execute(['username' => $username, 'email' => $email]);
        $existingUserId = $exists->fetchColumn();
        $exists->closeCursor();
        if ($existingUserId !== false) {
            throw new RuntimeException('超级管理员用户名或邮箱已存在，请更换后重试。');
        }

        $roleStatement = $pdo->query("SELECT id FROM roles WHERE code = 'super_admin' LIMIT 1");
        $role = $roleStatement->fetchColumn();
        $roleStatement->closeCursor();
        if ($role === false) {
            throw new RuntimeException('数据库缺少 super_admin 角色，请重新导入完整 database.sql。');
        }

        $referralCode = '';
        $referralCheck = $pdo->prepare('SELECT 1 FROM users WHERE referral_code = :code LIMIT 1');
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $candidate = 'SA'.strtoupper(bin2hex(random_bytes(7)));
            $referralCheck->execute(['code' => $candidate]);
            if ($referralCheck->fetchColumn() === false) {
                $referralCode = $candidate;
                break;
            }
        }
        if ($referralCode === '') {
            throw new RuntimeException('无法生成唯一推广码，请稍后重试。');
        }

        $now = date('Y-m-d H:i:s');
        $insertUser = $pdo->prepare(
            'INSERT INTO users (username, email, password, status, referral_code, created_at, updated_at) '
            .'VALUES (:username, :email, :password, \'active\', :referral_code, :created_at, :updated_at)'
        );
        $insertUser->execute([
            'username' => $username,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
            'referral_code' => $referralCode,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $userId = (int) $pdo->lastInsertId();

        $insertRole = $pdo->prepare('INSERT INTO user_roles (user_id, role_id, created_at) VALUES (:user_id, :role_id, :created_at)');
        $insertRole->execute(['user_id' => $userId, 'role_id' => (int) $role, 'created_at' => $now]);

        $insertWallet = $pdo->prepare(
            'INSERT INTO wallets (user_id, balance, frozen_balance, currency, status, created_at, updated_at) '
            .'VALUES (:user_id, 0.000000, 0.000000, \'CNY\', \'active\', :created_at, :updated_at)'
        );
        $insertWallet->execute(['user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]);

        $insertAudit = $pdo->prepare(
            'INSERT INTO audit_logs (operator_user_id, action, target_type, target_id, request_id, ip_address, '
            .'before_snapshot, after_snapshot, remark, created_at) VALUES '
            .'(NULL, \'security.super_admin.bootstrap\', \'user\', :target_id, NULL, NULL, NULL, :after_snapshot, :remark, :created_at)'
        );
        $insertAudit->execute([
            'target_id' => $userId,
            'after_snapshot' => json_encode(['username' => $username, 'email' => $email, 'role' => 'super_admin'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'remark' => '网页安装器创建初始超级管理员',
            'created_at' => $now,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function prepareRuntimeDirectories(string $backend): void
{
    foreach ([
        $backend.'/storage/framework/cache/data',
        $backend.'/storage/framework/sessions',
        $backend.'/storage/framework/views',
        $backend.'/storage/logs',
        $backend.'/bootstrap/cache',
    ] as $directory) {
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('无法创建运行目录：'.$directory.'，请检查站点目录权限。');
        }
    }
    $publicStorage = $backend.'/public/storage';
    $storageTarget = $backend.'/storage/app/public';
    if (!is_dir($storageTarget)) {
        @mkdir($storageTarget, 0770, true);
    }
    if (!file_exists($publicStorage) && is_dir($storageTarget)) {
        @symlink($storageTarget, $publicStorage);
    }
}

/**
 * A bundled-vendor web install can intentionally run without PHP CLI or
 * Composer.  Laravel normally creates these queue tables through Artisan's
 * generated migrations, so create the same schema directly for that mode.
 * The statements are idempotent and are never used to overwrite existing
 * queue data.
 */
function ensureQueueTablesWithPdo(PDO $pdo): void
{
    $statements = [
        <<<'SQL'
CREATE TABLE IF NOT EXISTS `jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `queue` VARCHAR(255) NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL,
  `reserved_at` INT UNSIGNED NULL,
  `available_at` INT UNSIGNED NOT NULL,
  `created_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS `failed_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` VARCHAR(255) NOT NULL,
  `connection` TEXT NOT NULL,
  `queue` TEXT NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `exception` LONGTEXT NOT NULL,
  `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS `job_batches` (
  `id` VARCHAR(255) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `total_jobs` INT NOT NULL,
  `pending_jobs` INT NOT NULL,
  `failed_jobs` INT NOT NULL,
  `failed_job_ids` LONGTEXT NOT NULL,
  `options` MEDIUMTEXT NULL,
  `cancelled_at` INT NULL,
  `created_at` INT NOT NULL,
  `finished_at` INT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    ];

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
}

function checkRows(PDO $pdo): int
{
    $statement = $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
    $count = (int) $statement->fetchColumn();
    $statement->closeCursor();
    return $count;
}

function readPost(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

$hostFromRequest = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$hostFromRequest = preg_replace('/:\d+$/', '', $hostFromRequest) ?: 'localhost';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$defaults = [
    'app_url' => $scheme.'://'.$hostFromRequest,
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'apizes',
    'db_user' => 'apizes',
    'redis_host' => '127.0.0.1',
    'redis_port' => '6379',
    'admin_username' => 'superadmin',
    'admin_email' => '',
];

$installed = is_file($markerFile);
$existingEnv = is_file($envFile);
$webEnv = $existingEnv && str_contains((string) @file_get_contents($envFile), '# APIZES_WEB_INSTALLER');
$bundledVendor = is_file($backend.'/vendor/autoload.php');

$phpVersion = PHP_VERSION;
$checks = [
    ['name' => 'PHP 版本 ≥ 8.2', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>='), 'detail' => PHP_VERSION],
    ['name' => 'PDO MySQL 扩展', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? '已安装' : '未安装'],
    ['name' => 'OpenSSL 扩展', 'ok' => extension_loaded('openssl'), 'detail' => extension_loaded('openssl') ? '已安装' : '未安装'],
    ['name' => 'Mbstring 扩展', 'ok' => extension_loaded('mbstring'), 'detail' => extension_loaded('mbstring') ? '已安装' : '未安装'],
    ['name' => 'BCMath 扩展', 'ok' => extension_loaded('bcmath'), 'detail' => extension_loaded('bcmath') ? '已安装' : '未安装'],
    ['name' => 'cURL 扩展', 'ok' => extension_loaded('curl'), 'detail' => extension_loaded('curl') ? '已安装' : '未安装'],
    ['name' => 'Redis 扩展', 'ok' => extension_loaded('redis'), 'detail' => extension_loaded('redis') ? '已安装' : '未安装'],
    ['name' => 'PHP 进程执行能力（CLI 模式）', 'ok' => function_exists('proc_open') || $bundledVendor, 'detail' => function_exists('proc_open') ? '可用' : ($bundledVendor ? '未启用，使用内置依赖网页安装' : 'proc_open 被禁用')],
    ['name' => 'backend 可写', 'ok' => is_dir($backend) && is_writable($backend), 'detail' => is_writable($backend) ? '可写' : '请给站点运行用户写权限'],
    ['name' => 'database.sql', 'ok' => is_file($sqlFile), 'detail' => is_file($sqlFile) ? number_format((int) filesize($sqlFile)).' 字节' : '文件缺失'],
];
$requirementsOk = !in_array(false, array_column($checks, 'ok'), true)
    && function_exists('random_bytes');
$phpCli = findPhpCli($root);
$composerCommand = findComposerCommand($phpCli, $root);
$mysql = commandPath(['/www/server/mysql/bin/mysql', '/www/server/mysql-8.0/bin/mysql', '/usr/bin/mysql', '/usr/local/bin/mysql', 'mysql']);
// A package with bundled vendor can be installed entirely by the web SAPI.
// Composer and PHP CLI remain recommended for upgrades, but are not a hard
// blocker for a first install in that mode. Without vendor, keep the strict
// requirement because Laravel cannot boot or run migrations otherwise.
$webNativeInstall = $bundledVendor && ($composerCommand === null || $phpCli === null || !function_exists('proc_open'));
$requirementsOk = $requirementsOk && ($bundledVendor || ($composerCommand !== null && $phpCli !== null));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$installed) {
    $lockAcquired = false;
    $installLock = @fopen($root.'/installer/.install.lock', 'c');
    if (!is_resource($installLock)) {
        $errors[] = '无法创建安装锁文件，请检查 installer 目录权限。';
    } elseif (!flock($installLock, LOCK_EX | LOCK_NB)) {
        $errors[] = '已有安装任务正在执行，请等待当前任务完成。';
    } else {
        $lockAcquired = true;
    }
    if (!$lockAcquired) {
        $result = 'failed';
    } elseif (!hash_equals($csrf, readPost('_token'))) {
        $errors[] = '页面已过期，请刷新后重试。';
    } elseif ($existingEnv && !$webEnv) {
        $errors[] = '检测到已有 backend/.env。为避免覆盖现有站点，网页安装已锁定；请使用版本化更新包和 scripts/apply-update-package.sh 升级。';
    } elseif (!$requirementsOk) {
        $errors[] = '服务器环境未满足安装要求，请先修复上方红色项目。';
    } else {
        $appUrl = readPost('app_url', $defaults['app_url']);
        $dbHost = readPost('db_host', $defaults['db_host']);
        $dbPort = readPost('db_port', $defaults['db_port']);
        $dbName = readPost('db_name', $defaults['db_name']);
        $dbUser = readPost('db_user', $defaults['db_user']);
        $dbPassword = (string) ($_POST['db_password'] ?? '');
        $redisHost = readPost('redis_host', $defaults['redis_host']);
        $redisPort = readPost('redis_port', $defaults['redis_port']);
        $redisPassword = (string) ($_POST['redis_password'] ?? '');
        $adminUsername = readPost('admin_username', $defaults['admin_username']);
        $adminEmail = strtolower(readPost('admin_email'));
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        $adminPasswordConfirm = (string) ($_POST['admin_password_confirm'] ?? '');

        if (!filter_var($appUrl, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $appUrl)) {
            $errors[] = '站点地址必须是 http:// 或 https:// 开头的完整地址。';
        }
        if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $dbName) || !preg_match('/^[A-Za-z0-9_]{1,32}$/', $dbUser)) {
            $errors[] = '数据库名只能包含字母、数字、下划线；用户名不能包含特殊字符。';
        }
        if (!ctype_digit($dbPort) || !ctype_digit($redisPort)) {
            $errors[] = '数据库和 Redis 端口必须是数字。';
        }
        if ($dbHost === '' || $redisHost === '' || preg_match('/[\x00-\x1F;#]/', $dbHost.$redisHost) === 1) {
            $errors[] = '数据库和 Redis 地址不能为空，也不能包含控制字符、分号或 #。';
        }
        if (preg_match('/[\x00\r\n]/', $dbPassword.$redisPassword) === 1) {
            $errors[] = '数据库和 Redis 密码不能包含换行或空字符。';
        }
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_.-]{2,63}$/', $adminUsername)) {
            $errors[] = '超级管理员用户名格式不正确。';
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = '管理员邮箱格式不正确。';
        }
        if (!validatePassword($adminPassword) || $adminPassword !== $adminPasswordConfirm) {
            $errors[] = '管理员密码至少 14 位，必须包含大小写字母、数字和特殊字符，且两次输入一致。';
        }
        if ($dbPassword === '' && !$webEnv) {
            $errors[] = '请输入数据库密码。';
        }
        if ($errors === []) {
            try {
                $dsn = 'mysql:host='.$dbHost.';port='.$dbPort.';dbname='.$dbName.';charset=utf8mb4';
                $pdo = new PDO($dsn, $dbUser, $dbPassword, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    // Keep result sets buffered while the installer executes
                    // a long sequence of idempotent DDL/prepared statements.
                    // Some 宝塔 PHP builds default to unbuffered MySQL
                    // queries, which otherwise raises error 2014 between
                    // consecutive statements.
                    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
                ]);
                $redis = new Redis();
                if (!$redis->connect($redisHost, (int) $redisPort, 3.0)) {
                    throw new RuntimeException('Redis 连接失败，请检查地址、端口和服务状态。');
                }
                if ($redisPassword !== '' && !$redis->auth($redisPassword)) {
                    throw new RuntimeException('Redis 密码验证失败。');
                }
                $redisPing = $redis->ping();
                if ($redisPing !== true && !in_array(strtoupper((string) $redisPing), ['+PONG', 'PONG'], true)) {
                    throw new RuntimeException('Redis 健康检查失败。');
                }
                $redis->close();
                $tableCount = checkRows($pdo);
                if ($tableCount > 0 && !$webEnv) {
                    // A previous interrupted install may have created the
                    // baseline tables before failing during seed import. It
                    // is safe to resume only when no application data or
                    // migrations exist; any populated database remains
                    // protected from accidental overwrite.
                    $userRowsStatement = $pdo->query('SELECT COUNT(*) FROM `users`');
                    $userRows = (int) $userRowsStatement->fetchColumn();
                    $userRowsStatement->closeCursor();
                    $migrationRowsStatement = $pdo->query('SELECT COUNT(*) FROM `migrations`');
                    $migrationRows = (int) $migrationRowsStatement->fetchColumn();
                    $migrationRowsStatement->closeCursor();
                    if ($userRows > 0 || $migrationRows > 0) {
                        throw new RuntimeException('数据库已有 '.$tableCount.' 张表且包含业务数据。为避免覆盖数据，请使用版本化更新包和 scripts/apply-update-package.sh 升级。');
                    }
                }
                if (!$webEnv) {
                    importSql($pdo, $sqlFile, $mysql, $dbHost, $dbPort, $dbUser, $dbPassword, $dbName);
                }

                $appKey = 'base64:'.base64_encode(random_bytes(32));
                $callbackSecret = bin2hex(random_bytes(32));
                $appUrlScheme = strtolower((string) parse_url($appUrl, PHP_URL_SCHEME));
                // Secure cookies cannot be sent over a temporary HTTP install
                // URL.  Keep the wizard usable over HTTP only as a bootstrap
                // convenience; production must switch to HTTPS immediately
                // and set SESSION_SECURE_COOKIE=true before real users log in.
                $secureCookie = $appUrlScheme === 'https' ? 'true' : 'false';
                $env = "# APIZES_WEB_INSTALLER\n"
                    .'APP_NAME='.envValue('Apizes')."\n"
                    .'APP_ENV=production' . "\n"
                    .'APP_KEY='.envValue($appKey)."\n"
                    .'APP_DEBUG=false' . "\n"
                    .'APP_URL='.envValue(rtrim($appUrl, '/'))."\n"
                    .'APP_TIMEZONE=Asia/Shanghai' . "\n"
                    .'APP_LOCALE=zh_CN' . "\n"
                    .'APP_FALLBACK_LOCALE=zh_CN' . "\n"
                    .'BCRYPT_ROUNDS=12' . "\n"
                    .'LOG_CHANNEL=stack' . "\n"
                    .'LOG_STACK=single' . "\n"
                    .'LOG_LEVEL=info' . "\n"
                    .'DB_CONNECTION=mysql' . "\n"
                    .'DB_HOST='.envValue($dbHost)."\n"
                    .'DB_PORT='.envValue($dbPort)."\n"
                    .'DB_DATABASE='.envValue($dbName)."\n"
                    .'DB_USERNAME='.envValue($dbUser)."\n"
                    .'DB_PASSWORD='.envValue($dbPassword)."\n"
                    .'SESSION_DRIVER=database' . "\n"
                    .'SESSION_LIFETIME=120' . "\n"
                    .'SESSION_ENCRYPT=true' . "\n"
                    .'SESSION_COOKIE=apizes-session' . "\n"
                    .'SESSION_HTTP_ONLY=true' . "\n"
                    .'SESSION_SECURE_COOKIE='.$secureCookie . "\n"
                    .'CACHE_STORE=redis' . "\n"
                    .'QUEUE_CONNECTION=redis' . "\n"
                    .'REDIS_CLIENT=phpredis' . "\n"
                    .'REDIS_HOST='.envValue($redisHost)."\n"
                    .'REDIS_PASSWORD='.envValue($redisPassword)."\n"
                    .'REDIS_PORT='.envValue($redisPort)."\n"
                    .'FILESYSTEM_DISK=local' . "\n"
                    .'FRONTEND_URL='.envValue(rtrim($appUrl, '/'))."\n"
                    .'APIZES_CORS_ALLOWED_ORIGINS='.envValue(rtrim($appUrl, '/'))."\n"
                    .'SANCTUM_STATEFUL_DOMAINS='.envValue((string) parse_url($appUrl, PHP_URL_HOST))."\n"
                    .'APIZES_DEMO_SEED_ENABLED=false' . "\n"
                    .'APIZES_DEMO_PAYMENTS_ENABLED=false' . "\n"
                    .'APIZES_MOCK_PROVIDERS_ENABLED=false' . "\n"
                    .'APIZES_RUNTIME_HEARTBEAT_ENABLED=true' . "\n"
                    .'APIZES_RUNTIME_HEARTBEAT_FRESH_SECONDS=180' . "\n"
                    .'APIZES_RUNTIME_HEARTBEAT_TTL_SECONDS=900' . "\n"
                    .'APIZES_PASSWORD_MIN_LENGTH=12' . "\n"
                    .'APIZES_PASSWORD_MAX_LENGTH=128' . "\n"
                    .'APIZES_PAYMENTS_ENABLED=false' . "\n"
                    .'APIZES_PAYMENT_BRIDGE_ENABLED=false' . "\n"
                    .'APIZES_PAYMENT_CALLBACK_SECRET='.envValue($callbackSecret)."\n"
                    .'APIZES_PAYMENT_CALLBACK_TOLERANCE=300' . "\n"
                    .'APIZES_ALIPAY_ENABLED=false' . "\n"
                    .'APIZES_ALIPAY_NATIVE_ENABLED=true' . "\n"
                    .'APIZES_ALIPAY_PAGE_ENABLED=true' . "\n"
                    .'APIZES_ALIPAY_WAP_ENABLED=false' . "\n"
                    .'APIZES_WECHAT_ENABLED=false' . "\n"
                    .'APIZES_WECHAT_NATIVE_ENABLED=true' . "\n"
                    .'APIZES_WECHAT_H5_ENABLED=false' . "\n"
                    .'APIZES_WECHAT_JSAPI_ENABLED=false' . "\n"
                    .'APIZES_WECHAT_APP_ENABLED=false' . "\n"
                    .'APIZES_STORAGE_OBJECT_PROVIDER=aws_s3' . "\n"
                    .'APIZES_UPSTREAM_RESPONSE_MAX_BYTES=0' . "\n";
                $tmpEnv = $envFile.'.tmp.'.bin2hex(random_bytes(6));
                if (file_put_contents($tmpEnv, $env, LOCK_EX) === false || !rename($tmpEnv, $envFile)) {
                    throw new RuntimeException('无法写入 backend/.env，请检查目录权限。');
                }
                @chmod($envFile, 0600);

                if ($webNativeInstall) {
                    // database.sql is the release baseline; create the one
                    // account whose password must come from the installer.
                    ensureQueueTablesWithPdo($pdo);
                    createSuperAdminWithPdo($pdo, $adminUsername, $adminEmail, $adminPassword);
                    prepareRuntimeDirectories($backend);
                } else {
                    if ($composerCommand === null || $phpCli === null) {
                        throw new RuntimeException('未找到 Composer 或 PHP CLI。请在宝塔安装 Composer，并确认 PHP 8.2 CLI 可用；或使用包含 backend/vendor 的安装包。');
                    }
                    $runtimeEnv = ['APP_ENV' => 'production'];
                    $commands = [
                        array_merge($composerCommand, ['install', '--no-dev', '--no-interaction', '--prefer-dist', '--optimize-autoloader']),
                        [$phpCli, 'artisan', 'queue:table', '--quiet'],
                        [$phpCli, 'artisan', 'queue:failed-table', '--quiet'],
                        [$phpCli, 'artisan', 'queue:batches-table', '--quiet'],
                        [$phpCli, 'artisan', 'migrate', '--force', '--no-interaction'],
                        [$phpCli, 'artisan', 'db:seed', '--force', '--no-interaction'],
                        [$phpCli, 'artisan', 'storage:link'],
                        [$phpCli, 'artisan', 'optimize:clear'],
                        [$phpCli, 'artisan', 'config:cache'],
                        [$phpCli, 'artisan', 'view:cache'],
                        [$phpCli, 'artisan', 'apizes:create-super-admin', $adminUsername, $adminEmail, '--password='.$adminPassword],
                    ];
                    foreach ($commands as $command) {
                        [$ok, , $stderr] = runCommand($command, $backend, $runtimeEnv);
                        if (!$ok && ($command[1] ?? '') === 'storage:link') {
                            // A retry may already have a public/storage symlink;
                            // this command is safe to ignore in that case.
                            continue;
                        }
                        if (!$ok) {
                            throw new RuntimeException('命令执行失败：'.basename($command[0]).' '.($command[1] ?? '').'。'.trim(substr($stderr, -1000)));
                        }
                    }
                }
                if (!is_dir(dirname($markerFile))) {
                    mkdir(dirname($markerFile), 0750, true);
                }
                file_put_contents($markerFile, "installed_at=".date(DATE_ATOM)."\n", LOCK_EX);
                @chmod($markerFile, 0600);
                $installed = true;
                $result = 'success';
            } catch (Throwable $exception) {
                error_log('[Apizes web installer] '.$exception->getMessage());
                $errors[] = $exception->getMessage();
                $result = 'failed';
            }
        }
    }
}

if (($lockAcquired ?? false) && isset($installLock) && is_resource($installLock)) {
    flock($installLock, LOCK_UN);
    fclose($installLock);
} elseif (isset($installLock) && is_resource($installLock)) {
    fclose($installLock);
}

if ($installed) {
    $result = 'locked';
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Apizes 安装向导</title>
  <style>
    :root{color-scheme:light;--blue:#0f62fe;--blue-dark:#0043ce;--ink:#161616;--muted:#525252;--line:#d8d8d8;--bg:#f4f4f4;--card:#fff;--ok:#198038;--bad:#da1e28;}
    *{box-sizing:border-box}body{margin:0;background:linear-gradient(135deg,#eef5ff 0,#f4f4f4 52%,#e8f0ff 100%);color:var(--ink);font:14px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif;min-height:100vh}
    .wrap{max-width:1080px;margin:0 auto;padding:42px 22px 64px}.brand{display:flex;align-items:center;gap:14px;margin-bottom:28px}.brand-mark{width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,var(--blue),var(--blue-dark));display:grid;place-items:center;color:#fff;font-size:26px;font-weight:800;box-shadow:0 8px 24px #0f62fe33}.brand h1{font-size:25px;margin:0;letter-spacing:.02em}.brand p{margin:2px 0 0;color:var(--muted)}
    .grid{display:grid;grid-template-columns:1.05fr 1.45fr;gap:22px;align-items:start}.card{background:var(--card);border:1px solid #ffffffaa;border-radius:18px;box-shadow:0 12px 35px #16161612;padding:24px}.card h2{font-size:17px;margin:0 0 16px}.intro{background:#e8f1ff;border:1px solid #b7d0ff;color:#173b7a;border-radius:12px;padding:13px 15px;margin-bottom:18px}.checks{display:grid;gap:10px}.check{display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #eee;padding:9px 0}.check:last-child{border-bottom:0}.status{font-size:12px;border-radius:999px;padding:2px 9px;font-weight:600}.status.ok{color:var(--ok);background:#defbe6}.status.bad{color:var(--bad);background:#fff1f1}.detail{color:var(--muted);font-size:12px;margin-left:10px}.alert{border-radius:10px;padding:12px 14px;margin:0 0 15px}.alert.error{background:#fff1f1;border:1px solid #ffb3b8;color:#750b12}.alert.success{background:#defbe6;border:1px solid #a7e3b5;color:#0e6028}.alert.warn{background:#fff8e1;border:1px solid #f1d58b;color:#634b00}.alert ul{margin:6px 0 0;padding-left:20px}.section{margin-top:22px}.section h3{font-size:14px;margin:0 0 12px;padding-bottom:8px;border-bottom:1px solid #eee;color:#262626}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px 16px}.field{display:flex;flex-direction:column;gap:5px}.field.full{grid-column:1/-1}.field label{font-weight:600;font-size:13px}.field small{color:var(--muted);font-size:11px}.field input{border:1px solid var(--line);border-radius:8px;padding:10px 11px;font:inherit;outline:0;transition:.15s}.field input:focus{border-color:var(--blue);box-shadow:0 0 0 3px #0f62fe1f}.submit{width:100%;border:0;border-radius:9px;padding:12px;background:var(--blue);color:#fff;font-weight:700;font-size:15px;cursor:pointer;margin-top:22px}.submit:hover{background:var(--blue-dark)}.submit[disabled]{opacity:.55;cursor:not-allowed}.foot{margin-top:17px;color:var(--muted);font-size:12px}.foot code{background:#eee;padding:2px 5px;border-radius:4px}.success-box{border:1px solid #a7e3b5;background:#f4fff6;border-radius:12px;padding:16px}.success-box strong{color:var(--ok)}.success-box ol{margin:10px 0 0;padding-left:20px}@media(max-width:820px){.grid{grid-template-columns:1fr}.wrap{padding-top:25px}.form-grid{grid-template-columns:1fr}.field.full{grid-column:auto}}
  </style>
</head>
<body>
<main class="wrap">
  <div class="brand"><div class="brand-mark">A</div><div><h1>Apizes 安装向导</h1><p>API 聚合交易平台 · 宝塔网页安装</p></div></div>
  <?php if ($result === 'success'): ?>
    <div class="card success-box"><strong>安装完成</strong><p>Apizes 已完成数据库初始化、依赖安装、生产配置和超级管理员创建。</p><ol><li>在宝塔把网站运行目录切换到 <code>frontend/dist</code>。</li><li>将 <code>/api</code>、<code>/sanctum/csrf-cookie</code>、<code>/docs</code> 转发到 <code>backend/public/index.php</code>。</li><li>申请 HTTPS 后访问站点登录页，并立即修改管理员密码。</li><li>在后台「系统配置」填写支付、对象存储和供应商凭证。</li></ol><p class="foot">安装入口已锁定。若要升级已有站点，请使用版本化更新包和 <code>scripts/apply-update-package.sh</code>，不要重复运行完整安装器。</p></div>
  <?php elseif ($result === 'locked'): ?>
    <div class="card"><div class="alert warn">该站点已经完成安装，网页安装入口已锁定。请直接访问登录页；升级请使用版本化更新包和 <code>scripts/apply-update-package.sh</code>，修复前先阅读 <code>docs/UPDATE.md</code>并备份现有数据。</div></div>
  <?php else: ?>
    <?php if ($scheme !== 'https'): ?><div class="alert warn">当前安装页通过 HTTP 打开，仅适合临时初始化。安装完成后必须立即申请并强制 HTTPS，再把 <code>SESSION_SECURE_COOKIE</code> 改为 <code>true</code> 并清理配置缓存。</div><?php endif; ?>
    <div class="grid">
      <section class="card"><h2>安装前检查</h2><div class="intro">请先将安装包解压到宝塔网站根目录，再访问 <strong>/install</strong>。数据库需要提前在宝塔创建，安装过程不会删除已有数据。</div><div class="checks">
        <?php foreach ($checks as $check): ?><div class="check"><span><?=h($check['name'])?><span class="detail"><?=h((string)$check['detail'])?></span></span><span class="status <?=$check['ok']?'ok':'bad'?>"><?=$check['ok']?'通过':'不通过'?></span></div><?php endforeach; ?>
      </div><?php if ($webNativeInstall): ?><div class="alert warn" style="margin-top:14px">当前完整包已内置后端依赖，将使用无需 Composer/PHP CLI 的首次网页安装路径。安装完成后的增量更新、队列维护和故障排查仍需要在宝塔准备 PHP 8.2 CLI 与 Composer。</div><?php elseif (!function_exists('proc_open')): ?><div class="alert warn" style="margin-top:14px">PHP 的 <code>proc_open</code> 被禁用，无法执行 Composer 和 Laravel 命令。请在宝塔 PHP 8.2 设置 → 禁用函数中移除 <code>proc_open</code>、<code>proc_close</code>、<code>proc_get_status</code>。</div><?php elseif ($composerCommand === null || $phpCli === null): ?><div class="alert warn" style="margin-top:14px">未找到 Composer 或 PHP CLI。请在宝塔安装 Composer，并确认 PHP 8.2 CLI 可执行；或者改用内置 vendor 的完整安装包。</div><?php endif; ?><p class="foot">当前 PHP：<?=h($phpVersion)?>　·　网页安装不启用演示数据、模拟支付或 Mock 供应商。</p></section>
      <section class="card"><h2>配置站点</h2><?php if ($errors !== []): ?><div class="alert error"><strong>安装未完成</strong><ul><?php foreach ($errors as $error): ?><li><?=h((string)$error)?></li><?php endforeach; ?></ul></div><?php endif; ?><form method="post" autocomplete="off"><input type="hidden" name="_token" value="<?=h($csrf)?>"><div class="section"><h3>站点信息</h3><div class="form-grid"><div class="field full"><label for="app_url">站点地址</label><input id="app_url" name="app_url" type="url" value="<?=h(readPost('app_url',$defaults['app_url']))?>" required><small>生产环境建议填写最终 HTTPS 地址，例如 https://api.example.com</small></div></div></div><div class="section"><h3>数据库连接</h3><div class="form-grid"><div class="field"><label for="db_host">数据库地址</label><input id="db_host" name="db_host" value="<?=h(readPost('db_host',$defaults['db_host']))?>" required></div><div class="field"><label for="db_port">端口</label><input id="db_port" name="db_port" value="<?=h(readPost('db_port',$defaults['db_port']))?>" required></div><div class="field"><label for="db_name">数据库名</label><input id="db_name" name="db_name" value="<?=h(readPost('db_name',$defaults['db_name']))?>" required></div><div class="field"><label for="db_user">数据库用户</label><input id="db_user" name="db_user" value="<?=h(readPost('db_user',$defaults['db_user']))?>" required></div><div class="field full"><label for="db_password">数据库密码</label><input id="db_password" name="db_password" type="password" autocomplete="new-password" value="" required><small>请先在宝塔「数据库」中创建空数据库和应用用户。</small></div></div></div><div class="section"><h3>Redis 连接</h3><div class="form-grid"><div class="field"><label for="redis_host">Redis 地址</label><input id="redis_host" name="redis_host" value="<?=h(readPost('redis_host',$defaults['redis_host']))?>" required></div><div class="field"><label for="redis_port">端口</label><input id="redis_port" name="redis_port" value="<?=h(readPost('redis_port',$defaults['redis_port']))?>" required></div><div class="field full"><label for="redis_password">Redis 密码（可选）</label><input id="redis_password" name="redis_password" type="password" autocomplete="new-password"><small>安装器会检查 PHP Redis 扩展；如果 Redis 未设置密码可留空。</small></div></div></div><div class="section"><h3>超级管理员</h3><div class="form-grid"><div class="field"><label for="admin_username">用户名</label><input id="admin_username" name="admin_username" value="<?=h(readPost('admin_username',$defaults['admin_username']))?>" required></div><div class="field"><label for="admin_email">邮箱</label><input id="admin_email" name="admin_email" type="email" value="<?=h(readPost('admin_email',$defaults['admin_email']))?>" required></div><div class="field"><label for="admin_password">初始密码</label><input id="admin_password" name="admin_password" type="password" autocomplete="new-password" required><small>至少 14 位，含大小写、数字和特殊字符。</small></div><div class="field"><label for="admin_password_confirm">确认密码</label><input id="admin_password_confirm" name="admin_password_confirm" type="password" autocomplete="new-password" required></div></div></div><button class="submit" type="submit" <?=$requirementsOk?'':'disabled'?>>开始安装</button></form><p class="foot">安装过程可能需要几分钟，请不要重复提交。敏感配置只写入服务器的 <code>backend/.env</code>，不会显示在页面上。</p></section>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
