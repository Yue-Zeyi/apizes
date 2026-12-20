#!/usr/bin/env bash
set -Eeuo pipefail

# One command for a repeatable release. It builds the frontend once, creates a
# versioned full installer and update archive, and verifies both. It never
# touches a live site or database. Release artifacts are deliberately kept in
# one immutable version directory; no root-level "latest" aliases are made.
ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
VERSION="${APIZES_VERSION:-$(date -u '+%Y%m%d-%H%M%S')}"
DRY_RUN="false"
RELEASE_DIR=""
SKIP_FRONTEND_BUILD="false"

usage() {
  cat <<'USAGE'
用法：bash scripts/build-release.sh [选项]

  --version VERSION       发行版本（默认 UTC 时间）
  --output-dir PATH       发行目录（默认 version/VERSION）
  --skip-frontend-build   复用现有 frontend/dist（确认已完成生产构建）
  --dry-run               只检查环境，不生成文件
  -h, --help              显示帮助

输出：
  apizes-bt-installer-VERSION.tar.gz  完整安装包
  apizes-update-VERSION.tar.gz        现有站点更新包
  SHA256SUMS、RELEASE_NOTES.md         校验和发布说明
USAGE
}

log() { printf '[Apizes 发行] %s\n' "$*"; }
die() { printf '[Apizes 发行][错误] %s\n' "$*" >&2; exit 1; }

while [[ $# -gt 0 ]]; do
  case "$1" in
    --version)
      [[ $# -ge 2 && -n "$2" ]] || die '--version 缺少参数'
      VERSION="$2"
      shift 2
      ;;
    --output-dir)
      [[ $# -ge 2 && -n "$2" ]] || die '--output-dir 缺少参数'
      RELEASE_DIR="$2"
      shift 2
      ;;
    --skip-frontend-build) SKIP_FRONTEND_BUILD='true'; shift ;;
    --dry-run) DRY_RUN='true'; shift ;;
    -h|--help) usage; exit 0 ;;
    *) die "未知选项：$1" ;;
  esac
done

[[ "$VERSION" =~ ^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$ ]] || die "版本号格式不安全：$VERSION"
RELEASE_DIR="${RELEASE_DIR:-$ROOT_DIR/version/$VERSION}"
case "$RELEASE_DIR" in
  /*) : ;;
  *) RELEASE_DIR="$ROOT_DIR/$RELEASE_DIR" ;;
esac

for required in tar rsync awk sed; do
  command -v "$required" >/dev/null 2>&1 || die "缺少命令：$required"
done
[[ -f "$ROOT_DIR/scripts/build-bt-package.sh" ]] || die '缺少完整包脚本。'
[[ -f "$ROOT_DIR/scripts/build-update-package.sh" ]] || die '缺少更新包脚本。'
[[ -f "$ROOT_DIR/frontend/package.json" ]] || die '缺少前端 package.json。'
[[ -f "$ROOT_DIR/backend/composer.json" ]] || die '缺少后端 composer.json。'

if [[ "$DRY_RUN" == true ]]; then
  log 'dry-run：环境和发行路径检查通过。'
  log "版本：$VERSION"
  log "目录：$RELEASE_DIR"
  exit 0
fi

mkdir -p "$RELEASE_DIR"
FULL_PACKAGE="$RELEASE_DIR/apizes-bt-installer-$VERSION.tar.gz"
UPDATE_PACKAGE="$RELEASE_DIR/apizes-update-$VERSION.tar.gz"

log '构建版本化完整安装包（同时生成前端生产构建）'
if [[ "$SKIP_FRONTEND_BUILD" == true ]]; then
  APIZES_VERSION="$VERSION" APIZES_SKIP_FRONTEND_BUILD=true bash "$ROOT_DIR/scripts/build-bt-package.sh" "$FULL_PACKAGE"
else
  APIZES_VERSION="$VERSION" bash "$ROOT_DIR/scripts/build-bt-package.sh" "$FULL_PACKAGE"
fi

log '构建版本化更新包（复用同一前端构建）'
APIZES_VERSION="$VERSION" bash "$ROOT_DIR/scripts/build-update-package.sh" \
  --version "$VERSION" --output "$UPDATE_PACKAGE" --skip-frontend-build

[[ -s "$FULL_PACKAGE" && -s "$UPDATE_PACKAGE" ]] || die '发行包未生成或为空。'

log '校验更新包清单与敏感内容'
bash "$ROOT_DIR/scripts/verify-update-package.sh" "$UPDATE_PACKAGE"

# Full installer smoke checks. Do not extract it into the project tree.
FULL_CHECK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/apizes-full-check.XXXXXX")"
cleanup_full() { rm -rf "$FULL_CHECK_DIR"; }
trap cleanup_full EXIT
tar -xzf "$FULL_PACKAGE" -C "$FULL_CHECK_DIR"
FULL_ROOT="$FULL_CHECK_DIR/apizes-bt"
required_files=(
  "$FULL_ROOT/backend/artisan"
  "$FULL_ROOT/frontend/dist/index.html"
  "$FULL_ROOT/database.sql"
  "$FULL_ROOT/install/index.php"
  "$FULL_ROOT/LICENSE"
  "$FULL_ROOT/THIRD_PARTY_NOTICES.md"
  "$FULL_ROOT/docs/DEPLOYMENT.md"
  "$FULL_ROOT/docs/UPDATE.md"
)
# A slim package intentionally omits vendor and expects Composer on the
# target server.  Keep the smoke check aligned with build-bt-package.sh so
# APIZES_INCLUDE_VENDOR=false is a supported release mode.
if [[ "${APIZES_INCLUDE_VENDOR:-true}" == true ]]; then
  required_files+=("$FULL_ROOT/backend/vendor/autoload.php")
fi
for required_file in "${required_files[@]}"; do
  [[ -f "$required_file" ]] || die "完整包缺少：${required_file#"$FULL_ROOT/"}"
done
for forbidden_path in \
  "$FULL_ROOT/backend/.env" \
  "$FULL_ROOT/runtime" \
  "$FULL_ROOT/frontend/node_modules" \
  "$FULL_ROOT/backend/storage/app"; do
  [[ ! -e "$forbidden_path" ]] || die "完整包包含禁止内容：${forbidden_path#"$FULL_ROOT/"}"
done

# A release must not accidentally carry a sibling environment file, compiled
# secrets, logs, Finder metadata or uploaded payloads.  Check the extracted
# tree rather than relying only on rsync excludes so future changes to the
# packaging script fail closed.
if find "$FULL_ROOT" \
  \( -name '.env' -o \( -name '.env.*' ! -name '.env.example' \) -o -name '*.log' -o -name '.DS_Store' \) \
  -print -quit | grep -q .; then
  die '完整包包含环境文件、日志或 Finder 垃圾文件。'
fi
if find "$FULL_ROOT/backend/bootstrap/cache" -type f -name '*.php' -print -quit 2>/dev/null | grep -q .; then
  die '完整包包含已编译的 Laravel 缓存文件。'
fi
if find "$FULL_ROOT/backend/vendor/composer" -maxdepth 1 -type f -name 'tmp-*.zip~' -print -quit 2>/dev/null | grep -q .; then
  die '完整包包含 Composer 临时归档。'
fi

hash_file() {
  if command -v shasum >/dev/null 2>&1; then shasum -a 256 "$1" | awk '{print $1}'; else sha256sum "$1" | awk '{print $1}'; fi
}
CHECKSUMS="$RELEASE_DIR/SHA256SUMS"
: > "$CHECKSUMS"
for package in "$FULL_PACKAGE" "$UPDATE_PACKAGE"; do
  printf '%s  %s\n' "$(hash_file "$package")" "$(basename "$package")" >> "$CHECKSUMS"
done
cat > "$RELEASE_DIR/RELEASE_NOTES.md" <<NOTES
# Apizes $VERSION

构建时间：$(date -u '+%Y-%m-%dT%H:%M:%SZ')

## 发行物

- $(basename "$FULL_PACKAGE")：新站点/灾备使用的完整安装包。
- $(basename "$UPDATE_PACKAGE")：现有站点使用的增量更新包。
- SHA256SUMS：发行包 SHA-256 校验值。

## 部署约束

- 更新前备份数据库、.env、storage 和当前 release。
- 更新包不会覆盖 .env、数据库、用户上传文件或运行时目录。
- 更新后按 docs/UPDATE.md 执行迁移、缓存重建、队列重启和健康检查。
- database.sql 只用于全新空库安装，不能作为升级脚本。
NOTES

log '发行完成'
printf '发行目录：%s\n' "$RELEASE_DIR"
printf '完整安装包：%s\n' "$FULL_PACKAGE"
printf '更新包：%s\n' "$UPDATE_PACKAGE"
printf '校验文件：%s\n' "$CHECKSUMS"
cat "$CHECKSUMS"
