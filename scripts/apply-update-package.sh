#!/usr/bin/env bash
set -Eeuo pipefail

ARCHIVE="${1:-}"
APP_DIR=""
PHP_BIN="${PHP_BIN:-php}"
APPLY=false

usage() {
  printf '%s\n' '用法：sudo bash scripts/apply-update-package.sh ARCHIVE --app-dir PATH [--php PATH] [--apply]'
  printf '%s\n' '默认 dry-run；只有带 --apply 才会修改站点。'
}
die() { printf '[Apizes 更新][错误] %s\n' "$*" >&2; exit 1; }

[[ "$ARCHIVE" != '-h' && "$ARCHIVE" != '--help' ]] || { usage; exit 0; }
[[ -n "$ARCHIVE" ]] || { usage >&2; exit 2; }
shift
while [[ $# -gt 0 ]]; do
  case "$1" in
    --app-dir)
      [[ $# -ge 2 ]] || die '--app-dir 缺少参数'
      APP_DIR="$2"
      shift 2
      ;;
    --php)
      [[ $# -ge 2 ]] || die '--php 缺少参数'
      PHP_BIN="$2"
      shift 2
      ;;
    --apply) APPLY=true; shift ;;
    *) die "未知选项：$1" ;;
  esac
done
[[ -f "$ARCHIVE" ]] || die "更新包不存在：$ARCHIVE"
[[ "$APP_DIR" = /* ]] || die '--app-dir 必须是绝对路径。'
[[ -d "$APP_DIR" ]] || die "应用目录不存在：$APP_DIR"
ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
bash "$ROOT_DIR/scripts/verify-update-package.sh" "$ARCHIVE"
command -v tar >/dev/null 2>&1 || die '系统缺少 tar。'
command -v rsync >/dev/null 2>&1 || die '系统缺少 rsync。'
command -v readlink >/dev/null 2>&1 || die '系统缺少 readlink。'
if ! command -v "$PHP_BIN" >/dev/null 2>&1 && [[ ! -x "$PHP_BIN" ]]; then
  die "找不到 PHP CLI：$PHP_BIN"
fi
PHP_BIN="$(command -v "$PHP_BIN" 2>/dev/null || printf '%s' "$PHP_BIN")"
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' \
  || die '更新要求 PHP 8.2 或更高版本，请通过 --php 指定宝塔 PHP 8.2 CLI。'
[[ -f "$APP_DIR/backend/artisan" ]] || die '应用目录缺少 backend/artisan。'
[[ -f "$APP_DIR/backend/.env" ]] || die '应用目录缺少 backend/.env，为安全起见停止。'
[[ -d "$APP_DIR/backend/storage" ]] || die '应用目录缺少 backend/storage，为避免丢失运行数据而停止。'

TEMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/apizes-apply.XXXXXX")"
MAINTENANCE_ENABLED=false
cleanup() {
  if [[ "$MAINTENANCE_ENABLED" == true && "$APPLY" == true && -f "$APP_DIR/backend/artisan" ]]; then
    (cd "$APP_DIR/backend" && "$PHP_BIN" artisan up >/dev/null 2>&1 || true)
  fi
  rm -rf "$TEMP_DIR"
}
trap cleanup EXIT
tar -xzf "$ARCHIVE" -C "$TEMP_DIR"
PACKAGE_DIR="$(find "$TEMP_DIR" -mindepth 1 -maxdepth 1 -type d -print -quit)"
VERSION="$(sed -n 's/^APIZES_VERSION=//p' "$PACKAGE_DIR/UPDATE_MANIFEST" | head -1)"
[[ "$VERSION" =~ ^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$ ]] || die '更新包版本号不安全。'
RELEASE_ROOT="$APP_DIR/releases"
TARGET_RELEASE="$RELEASE_ROOT/$VERSION"
printf '[Apizes 更新] 版本：%s\n' "$VERSION"
printf '[Apizes 更新] 应用：%s\n' "$APP_DIR"
if [[ "$APPLY" != true ]]; then
  printf '%s\n' '[Apizes 更新] dry-run：校验通过，未修改站点。追加 --apply 才会执行备份、迁移和原子切换。'
  exit 0
fi
[[ ! -e "$TARGET_RELEASE" ]] || die "目标版本已存在：$TARGET_RELEASE"
mkdir -p "$RELEASE_ROOT" "$APP_DIR/backups"
STAMP="$(date -u '+%Y%m%d%H%M%S')"
BACKUP_DIR="$APP_DIR/backups/pre-update-$VERSION-$STAMP"
mkdir -p "$BACKUP_DIR"
cp -p "$APP_DIR/backend/.env" "$BACKUP_DIR/.env"
[[ -e "$APP_DIR/frontend/dist" || -L "$APP_DIR/frontend/dist" ]] \
  || die '应用目录缺少 frontend/dist，无法创建可回滚备份。'
if [[ -L "$APP_DIR/frontend/dist" ]]; then
  OLD_FRONTEND_TARGET="$(readlink "$APP_DIR/frontend/dist")"
  [[ -n "$OLD_FRONTEND_TARGET" ]] || die '无法读取当前 frontend/dist 软链接。'
  if [[ "$OLD_FRONTEND_TARGET" = /* ]]; then
    OLD_FRONTEND_DIR="$OLD_FRONTEND_TARGET"
  else
    OLD_FRONTEND_DIR="$(cd -P "$(dirname -- "$APP_DIR/frontend/dist")" && cd -P "$OLD_FRONTEND_TARGET" && pwd -P)" \
      || die "当前 frontend/dist 软链接目标不存在：$OLD_FRONTEND_TARGET"
  fi
  [[ -d "$OLD_FRONTEND_DIR" ]] || die "当前 frontend/dist 软链接目标不是目录：$OLD_FRONTEND_DIR"
  cp -a "$OLD_FRONTEND_DIR" "$BACKUP_DIR/frontend-dist"
  printf '%s\n' "$OLD_FRONTEND_TARGET" > "$BACKUP_DIR/frontend-dist.link-target"
else
  cp -a "$APP_DIR/frontend/dist" "$BACKUP_DIR/frontend-dist"
fi
mkdir -p "$TARGET_RELEASE/backend" "$TARGET_RELEASE/frontend/dist"
rsync -a --exclude='.env' --exclude='storage/' --exclude='vendor/' --exclude='bootstrap/cache/*.php' "$PACKAGE_DIR/backend/" "$TARGET_RELEASE/backend/"
rsync -a "$PACKAGE_DIR/frontend/dist/" "$TARGET_RELEASE/frontend/dist/"
cp -p "$APP_DIR/backend/.env" "$TARGET_RELEASE/backend/.env"
# Use the live storage/vendor only through scoped symlinks while validating the
# staged code. They are never copied into or removed from the update archive.
ln -s "$APP_DIR/backend/storage" "$TARGET_RELEASE/backend/storage"
if [[ -d "$APP_DIR/backend/vendor" ]]; then
  ln -s "$APP_DIR/backend/vendor" "$TARGET_RELEASE/backend/vendor"
elif command -v composer >/dev/null 2>&1; then
  (cd "$TARGET_RELEASE/backend" && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader)
else
  die '当前站点没有 vendor，且未找到 Composer；无法安全执行迁移。'
fi
(cd "$APP_DIR/backend" && "$PHP_BIN" artisan down --render='errors::503' --retry=60 >/dev/null 2>&1) || die '无法进入维护模式，更新已停止。'
MAINTENANCE_ENABLED=true
(cd "$TARGET_RELEASE/backend" && "$PHP_BIN" artisan migrate --force --no-interaction)
(cd "$TARGET_RELEASE/backend" && "$PHP_BIN" artisan optimize:clear >/dev/null)
(cd "$TARGET_RELEASE/backend" && "$PHP_BIN" artisan config:cache >/dev/null)
(cd "$TARGET_RELEASE/backend" && "$PHP_BIN" artisan route:cache >/dev/null)
(cd "$TARGET_RELEASE/backend" && "$PHP_BIN" artisan view:cache >/dev/null)

# Migrations and cache generation succeeded. Replace only application code;
# the existing .env, storage and vendor are explicitly excluded and remain in
# place. The complete old code is copied to a backup before this point.
mkdir -p "$BACKUP_DIR/backend"
rsync -a --exclude='.env' --exclude='storage/' --exclude='vendor/' "$APP_DIR/backend/" "$BACKUP_DIR/backend/"
rsync -a --delete --exclude='.env' --exclude='storage/' --exclude='vendor/' \
  "$TARGET_RELEASE/backend/" "$APP_DIR/backend/"
cp -p "$BACKUP_DIR/.env" "$APP_DIR/backend/.env"
mkdir -p "$APP_DIR/frontend/releases"
FRONTEND_RELEASE="$APP_DIR/frontend/releases/$VERSION"
[[ ! -e "$FRONTEND_RELEASE" ]] || die "前端版本已存在：$FRONTEND_RELEASE"
mv "$TARGET_RELEASE/frontend/dist" "$FRONTEND_RELEASE"
CURRENT_BACKEND="$APP_DIR/backend"
NEW_FRONTEND_LINK="$APP_DIR/frontend/.dist-$VERSION.tmp"
rm -f "$NEW_FRONTEND_LINK"
ln -s "releases/$VERSION" "$NEW_FRONTEND_LINK"
if [[ -L "$APP_DIR/frontend/dist" ]]; then
  # GNU mv supports -T for an atomic replacement of a symlink. macOS/BSD mv
  # follows the existing link, so fall back to unlinking only this validated
  # pointer and immediately moving the new link into place.
  if mv -Tf "$NEW_FRONTEND_LINK" "$APP_DIR/frontend/dist" 2>/dev/null; then
    :
  else
    rm -f "$APP_DIR/frontend/dist"
    mv "$NEW_FRONTEND_LINK" "$APP_DIR/frontend/dist"
  fi
else
  mv "$APP_DIR/frontend/dist" "$BACKUP_DIR/frontend-dist-live"
  mv "$NEW_FRONTEND_LINK" "$APP_DIR/frontend/dist"
fi
(cd "$CURRENT_BACKEND" && "$PHP_BIN" artisan up >/dev/null 2>&1 || true)
MAINTENANCE_ENABLED=false
if command -v supervisorctl >/dev/null 2>&1; then supervisorctl restart apizes-queue >/dev/null 2>&1 || true; fi
printf '[Apizes 更新] 更新完成，备份目录：%s\n' "$BACKUP_DIR"
