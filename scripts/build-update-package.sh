#!/usr/bin/env bash
set -Eeuo pipefail

# Build a versioned, safe-to-apply update archive. The archive contains code,
# migrations and the built frontend only; it never contains credentials,
# runtime data, dependencies or the SQL baseline.
ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
VERSION="${APIZES_VERSION:-$(date -u '+%Y%m%d-%H%M%S')}"
OUTPUT_PATH=""
SKIP_FRONTEND_BUILD="false"
DRY_RUN="false"
PACKAGE_NAME="apizes-update"

usage() {
  cat <<'USAGE'
用法：bash scripts/build-update-package.sh [选项]

  --version VERSION       版本号（默认 UTC 时间，例如 20260906-160000）
  --output PATH           输出路径（默认 version/VERSION/apizes-update-VERSION.tar.gz）
  --skip-frontend-build   复用现有 frontend/dist
  --dry-run               只检查输入和输出路径，不写入压缩包
  -h, --help              显示帮助
USAGE
}

log() { printf '[Apizes 更新包] %s\n' "$*"; }
die() { printf '[Apizes 更新包][错误] %s\n' "$*" >&2; exit 1; }

while [[ $# -gt 0 ]]; do
  case "$1" in
    --version)
      [[ $# -ge 2 && -n "$2" ]] || die '--version 缺少参数'
      VERSION="$2"
      shift 2
      ;;
    --output)
      [[ $# -ge 2 && -n "$2" ]] || die '--output 缺少参数'
      OUTPUT_PATH="$2"
      shift 2
      ;;
    --skip-frontend-build) SKIP_FRONTEND_BUILD="true"; shift ;;
    --dry-run) DRY_RUN="true"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) die "未知选项：$1" ;;
  esac
done

[[ "$VERSION" =~ ^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$ ]] || die "版本号格式不安全：$VERSION"
OUTPUT_PATH="${OUTPUT_PATH:-$ROOT_DIR/version/$VERSION/apizes-update-$VERSION.tar.gz}"
case "$OUTPUT_PATH" in
  /*) : ;;
  *) OUTPUT_PATH="$ROOT_DIR/$OUTPUT_PATH" ;;
esac

command -v tar >/dev/null 2>&1 || die '系统缺少 tar。'
command -v rsync >/dev/null 2>&1 || die '系统缺少 rsync，请先安装。'
[[ -f "$ROOT_DIR/backend/composer.json" ]] || die '缺少 backend/composer.json。'
[[ -d "$ROOT_DIR/backend/database/migrations" ]] || die '缺少 backend/database/migrations。'
[[ -f "$ROOT_DIR/frontend/dist/index.html" ]] || die '缺少 frontend/dist/index.html，请先执行前端生产构建。'

if [[ "$DRY_RUN" == true ]]; then
  log 'dry-run：输入检查通过。'
  log "版本：$VERSION"
  log "输出：$OUTPUT_PATH"
  exit 0
fi

if [[ "$SKIP_FRONTEND_BUILD" != true ]]; then
  PACKAGE_MANAGER=''
  if [[ -f "$ROOT_DIR/frontend/pnpm-lock.yaml" ]] && command -v pnpm >/dev/null 2>&1; then
    PACKAGE_MANAGER='pnpm'
  elif command -v npm >/dev/null 2>&1; then
    PACKAGE_MANAGER='npm'
  else
    die '未找到 pnpm 或 npm，无法构建前端。'
  fi
  log '构建前端生产包'
  (cd "$ROOT_DIR/frontend" && "$PACKAGE_MANAGER" run build)
fi
[[ -f "$ROOT_DIR/frontend/dist/index.html" ]] || die '前端构建未生成 frontend/dist/index.html。'

TEMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/apizes-update.XXXXXX")"
STAGE_DIR="$TEMP_DIR/$PACKAGE_NAME"
cleanup() { rm -rf "$TEMP_DIR"; }
trap cleanup EXIT
mkdir -p "$STAGE_DIR/backend" "$STAGE_DIR/frontend/dist"

# Explicit allowlist-by-exclusion: never copy a developer machine's secrets
# or live data into an update archive.
RSYNC_EXCLUDES=(
  --exclude='.env'
  --exclude='.env.*'
  --exclude='vendor/'
  --exclude='node_modules/'
  --exclude='tests/'
  --exclude='.phpunit.result.cache'
  --exclude='storage/logs/'
  --exclude='storage/framework/cache/data/'
  --exclude='storage/framework/sessions/'
  --exclude='storage/framework/testing/'
  --exclude='storage/framework/views/'
  --exclude='storage/app/'
  --exclude='bootstrap/cache/*.php'
)
rsync -a "${RSYNC_EXCLUDES[@]}" "$ROOT_DIR/backend/" "$STAGE_DIR/backend/"
rsync -a "$ROOT_DIR/frontend/dist/" "$STAGE_DIR/frontend/dist/"

# An update must never include database.sql (the full-install baseline).
rm -f "$STAGE_DIR/database.sql"

# The archive redistributes the application, so it carries the license texts.
# The installer does not copy them into the site root.
cp -f "$ROOT_DIR/LICENSE" "$STAGE_DIR/LICENSE"
cp -f "$ROOT_DIR/THIRD_PARTY_NOTICES.md" "$STAGE_DIR/THIRD_PARTY_NOTICES.md"

MANIFEST="$STAGE_DIR/UPDATE_MANIFEST"
cat > "$MANIFEST" <<MANIFEST
APIZES_UPDATE_FORMAT=1
APIZES_VERSION=$VERSION
APIZES_BUILT_AT=$(date -u '+%Y-%m-%dT%H:%M:%SZ')
APIZES_PACKAGE_PURPOSE=existing-install-upgrade
APIZES_REQUIRES_PHP=8.2
APIZES_REQUIRES_MIGRATION=true
APIZES_FRONTEND_ATOMIC_SWITCH=true
APIZES_ENV_POLICY=preserve-existing-env
APIZES_DATA_POLICY=never-overwrite-database-or-storage
MANIFEST

CHECKSUMS="$STAGE_DIR/SHA256SUMS"
: > "$CHECKSUMS"
hash_file() {
  if command -v shasum >/dev/null 2>&1; then
    shasum -a 256 "$1" | awk '{print $1}'
  else
    sha256sum "$1" | awk '{print $1}'
  fi
}
while IFS= read -r -d '' file; do
  relative="${file#"$STAGE_DIR/"}"
  [[ "$relative" == 'SHA256SUMS' || "$relative" == 'UPDATE_MANIFEST' ]] && continue
  printf '%s  %s\n' "$(hash_file "$file")" "$relative" >> "$CHECKSUMS"
# Do not rely on GNU `sort -z`: the installer is also built on macOS, whose
# BSD sort has no NUL-delimited mode.  Manifest order is not significant.
done < <(find "$STAGE_DIR" -type f -print0)

mkdir -p "$(dirname -- "$OUTPUT_PATH")"
if [[ -e "$OUTPUT_PATH" && "${APIZES_ALLOW_OVERWRITE:-false}" != true ]]; then
  die "输出包已存在，为保护不可变发行物而停止：$OUTPUT_PATH（如确认要重建，请设置 APIZES_ALLOW_OVERWRITE=true）"
fi
rm -f "$OUTPUT_PATH"
log "生成：$OUTPUT_PATH"
tar -czf "$OUTPUT_PATH" -C "$TEMP_DIR" "$PACKAGE_NAME"
printf '\n更新包完成：%s\n' "$OUTPUT_PATH"
printf '包大小：%s\n' "$(du -h "$OUTPUT_PATH" | awk '{print $1}')"
printf 'SHA-256：%s\n' "$(hash_file "$OUTPUT_PATH")"
