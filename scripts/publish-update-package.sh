#!/usr/bin/env bash
set -Eeuo pipefail

ARCHIVE="${1:-}"
DEST_DIR=""
EXECUTE="false"
usage() {
  cat <<'USAGE'
用法：bash scripts/publish-update-package.sh ARCHIVE --destination PATH [--execute]
默认只校验并显示计划；只有带 --execute 才会复制文件，且不会覆盖同名版本。
USAGE
}
die() { printf '[Apizes 发布][错误] %s\n' "$*" >&2; exit 1; }
log() { printf '[Apizes 发布] %s\n' "$*"; }
if [[ "${1:-}" == '-h' || "${1:-}" == '--help' ]]; then usage; exit 0; fi
[[ -n "$ARCHIVE" ]] || { usage >&2; exit 2; }
shift
while [[ $# -gt 0 ]]; do
  case "$1" in
    --destination)
      [[ $# -ge 2 && -n "$2" ]] || die '--destination 缺少参数'
      DEST_DIR="$2"
      shift 2
      ;;
    --execute) EXECUTE='true'; shift ;;
    *) die "未知选项：$1" ;;
  esac
done
[[ -f "$ARCHIVE" ]] || die "更新包不存在：$ARCHIVE"
[[ -n "$DEST_DIR" ]] || die '必须指定 --destination。'
case "$DEST_DIR" in
  /*) : ;;
  *) die '--destination 必须是绝对路径。' ;;
esac
ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
bash "$ROOT_DIR/scripts/verify-update-package.sh" "$ARCHIVE"
BASE_NAME="$(basename "$ARCHIVE")"
TARGET="$DEST_DIR/$BASE_NAME"
if [[ "$EXECUTE" != true ]]; then
  log 'dry-run：校验通过，未写入任何文件。'
  log "源文件：$ARCHIVE"
  log "目标文件：$TARGET"
  log '执行时请追加 --execute；同名文件会被拒绝。'
  exit 0
fi
mkdir -p "$DEST_DIR"
[[ ! -e "$TARGET" ]] || die "目标文件已存在，为避免覆盖旧版本而停止：$TARGET"
TEMP_TARGET="$TARGET.tmp.$$"
cp -p "$ARCHIVE" "$TEMP_TARGET"
mv -f "$TEMP_TARGET" "$TARGET"
if command -v shasum >/dev/null 2>&1; then
  shasum -a 256 "$TARGET" > "$TARGET.sha256"
else
  sha256sum "$TARGET" > "$TARGET.sha256"
fi
log "已发布到：$TARGET"
log "校验文件：$TARGET.sha256"
