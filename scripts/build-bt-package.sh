#!/usr/bin/env bash
set -Eeuo pipefail

# 构建可上传宝塔服务器的一键安装包。
# 用法：bash scripts/build-bt-package.sh [输出压缩包路径]

ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
BUILD_VERSION="${APIZES_VERSION:-$(date -u '+%Y%m%d-%H%M%S')}"
ARCHIVE_PATH=""
PACKAGE_NAME='apizes-bt'
TEMP_DIR="$(mktemp -d -t apizes-bt-package.XXXXXX)"
STAGE_DIR="$TEMP_DIR/$PACKAGE_NAME"
KEEP_NODE_MODULES="${APIZES_KEEP_NODE_MODULES:-false}"
FORCE_NPM_INSTALL="${APIZES_FORCE_NPM_INSTALL:-false}"
INCLUDE_VENDOR="${APIZES_INCLUDE_VENDOR:-true}"

cleanup() { rm -rf "$TEMP_DIR"; }
trap cleanup EXIT

die() { printf '[Apizes 打包][错误] %s\n' "$*" >&2; exit 1; }
log() { printf '[Apizes 打包] %s\n' "$*"; }

usage() {
  cat <<'USAGE'
用法：bash scripts/build-bt-package.sh [输出压缩包路径]

默认输出：version/<版本>/apizes-bt-installer-<版本>.tar.gz
环境变量：
  APIZES_VERSION             版本号（默认 UTC 时间）
  APIZES_SKIP_FRONTEND_BUILD=true  复用现有 frontend/dist
  APIZES_INCLUDE_VENDOR=false      不把 backend/vendor 放入完整包
  APIZES_ALLOW_OVERWRITE=true      明确允许覆盖同名输出包
  -h, --help                显示帮助
USAGE
}

case "${1:-}" in
  '') ARCHIVE_PATH="$ROOT_DIR/version/$BUILD_VERSION/apizes-bt-installer-$BUILD_VERSION.tar.gz" ;;
  -h|--help) usage; exit 0 ;;
  --*) die "未知选项：$1（使用 --help 查看帮助）" ;;
  *) ARCHIVE_PATH="$1" ;;
esac

command -v tar >/dev/null 2>&1 || die '系统缺少 tar。'
command -v rsync >/dev/null 2>&1 || die '系统缺少 rsync，请安装后重试。'
[[ -f "$ROOT_DIR/frontend/package.json" ]] || die '缺少 frontend/package.json。'
[[ -f "$ROOT_DIR/backend/composer.json" ]] || die '缺少 backend/composer.json。'
[[ -f "$ROOT_DIR/database.sql" ]] || die '缺少 database.sql。'

if [[ "${APIZES_SKIP_FRONTEND_BUILD:-false}" == true ]]; then
  log '已跳过前端构建（APIZES_SKIP_FRONTEND_BUILD=true），复用现有 dist'
else
  PACKAGE_MANAGER=''
  if [[ -f "$ROOT_DIR/frontend/pnpm-lock.yaml" ]] && command -v pnpm >/dev/null 2>&1; then
    PACKAGE_MANAGER='pnpm'
  elif command -v npm >/dev/null 2>&1; then
    PACKAGE_MANAGER='npm'
  else
    die '未找到 pnpm 或 npm，请安装 Node.js 14+。'
  fi

  log '构建前端生产包'
  if [[ "$KEEP_NODE_MODULES" != true ]]; then
    if [[ -d "$ROOT_DIR/frontend/node_modules" && "$FORCE_NPM_INSTALL" != true ]]; then
      log '检测到现有 node_modules，跳过依赖安装（如需强制安装请设置 APIZES_FORCE_NPM_INSTALL=true）'
    elif [[ "$PACKAGE_MANAGER" == pnpm ]]; then
      (cd "$ROOT_DIR/frontend" && pnpm install --frozen-lockfile)
    elif [[ -f "$ROOT_DIR/frontend/package-lock.json" || -f "$ROOT_DIR/frontend/npm-shrinkwrap.json" ]]; then
      (cd "$ROOT_DIR/frontend" && npm ci --no-audit --no-fund)
    else
      # 当前仓库没有锁文件时使用 npm install；后续若提交 package-lock，脚本会
      # 自动切换到可复现的 npm ci。
      (cd "$ROOT_DIR/frontend" && npm install --no-audit --no-fund)
    fi
  fi
  (cd "$ROOT_DIR/frontend" && "$PACKAGE_MANAGER" run build)
fi
[[ -f "$ROOT_DIR/frontend/dist/index.html" ]] || die '前端构建未生成 frontend/dist/index.html。'

mkdir -p "$STAGE_DIR/backend" "$STAGE_DIR/frontend/dist" "$STAGE_DIR/installer" "$STAGE_DIR/install" "$STAGE_DIR/scripts"
if [[ "$INCLUDE_VENDOR" == true ]]; then
  [[ -f "$ROOT_DIR/backend/vendor/autoload.php" ]] || die '未找到 backend/vendor/autoload.php。请先执行 composer install，或设置 APIZES_INCLUDE_VENDOR=false 使用服务器 Composer。'
  log '整理 PHP 后端和静态资源（内置 vendor，排除 .env、日志）'
else
  log '整理 PHP 后端和静态资源（排除 vendor、.env、日志）'
fi
RSYNC_EXCLUDES=(
  # Never carry any environment variant or a previously compiled Laravel
  # cache into a release.  The installer writes a fresh production .env.
  --exclude='.env'
  --include='.env.example'
  --exclude='.env.*'
  --exclude='.env.backup*'
  --exclude='tests/'
  --exclude='.phpunit.result.cache'
  --exclude='vendor/composer/tmp-*.zip~'
  --exclude='.DS_Store'
  --exclude='*.log'
  --exclude='storage/logs/'
  --exclude='storage/app/'
  --exclude='storage/framework/testing/'
  --exclude='storage/framework/cache/data/*'
  --exclude='storage/framework/sessions/*'
  --exclude='storage/framework/views/*'
  --exclude='bootstrap/cache/*.php'
)
if [[ "$INCLUDE_VENDOR" != true ]]; then
  RSYNC_EXCLUDES+=(--exclude='vendor/')
fi
rsync -a "${RSYNC_EXCLUDES[@]}" "$ROOT_DIR/backend/" "$STAGE_DIR/backend/"
rsync -a "$ROOT_DIR/frontend/dist/" "$STAGE_DIR/frontend/dist/"
cp -f "$ROOT_DIR/database.sql" "$STAGE_DIR/database.sql"
cp -f "$ROOT_DIR/openapi.yaml" "$STAGE_DIR/openapi.yaml"
cp -f "$ROOT_DIR/installer/install.sh" "$STAGE_DIR/installer/install.sh"
cp -f "$ROOT_DIR/installer/README.md" "$STAGE_DIR/installer/README.md"
cp -f "$ROOT_DIR/install.sh" "$STAGE_DIR/install.sh"
cp -f "$ROOT_DIR/install/index.php" "$STAGE_DIR/install/index.php"
rsync -a --exclude='*.log' --exclude='runtime/' "$ROOT_DIR/scripts/" "$STAGE_DIR/scripts/"
cp -f "$ROOT_DIR/README.md" "$STAGE_DIR/README.md"
# The license texts must travel with every distribution of the derived files.
cp -f "$ROOT_DIR/LICENSE" "$STAGE_DIR/LICENSE"
cp -f "$ROOT_DIR/THIRD_PARTY_NOTICES.md" "$STAGE_DIR/THIRD_PARTY_NOTICES.md"
rsync -a --exclude='.DS_Store' "$ROOT_DIR/docs/" "$STAGE_DIR/docs/"
chmod 755 "$STAGE_DIR/installer/install.sh"
chmod 755 "$STAGE_DIR/install.sh"

printf 'Apizes\n版本：%s\n构建时间：%s\n' "$BUILD_VERSION" "$(date '+%Y-%m-%d %H:%M:%S %z')" > "$STAGE_DIR/BUILD_INFO"
mkdir -p "$(dirname -- "$ARCHIVE_PATH")"
if [[ -e "$ARCHIVE_PATH" && "${APIZES_ALLOW_OVERWRITE:-false}" != true ]]; then
  die "输出包已存在，为保护不可变发行物而停止：$ARCHIVE_PATH（如确认要重建，请设置 APIZES_ALLOW_OVERWRITE=true）"
fi
rm -f "$ARCHIVE_PATH"
log "生成压缩包：$ARCHIVE_PATH"
tar -czf "$ARCHIVE_PATH" -C "$TEMP_DIR" "$PACKAGE_NAME"

printf '\n打包完成：%s\n' "$ARCHIVE_PATH"
printf '包大小：%s\n' "$(du -h "$ARCHIVE_PATH" | awk '{print $1}')"
printf '内容校验：%s\n' "$(shasum -a 256 "$ARCHIVE_PATH" 2>/dev/null | awk '{print $1}' || sha256sum "$ARCHIVE_PATH" | awk '{print $1}')"
