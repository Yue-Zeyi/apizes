#!/usr/bin/env bash
set -Eeuo pipefail

ARCHIVE="${1:-}"
KEEP_TEMP="false"
usage() {
  cat <<'USAGE'
用法：bash scripts/verify-update-package.sh PATH [--keep-temp]
校验更新包的路径安全性、清单、SHA-256，并确认不含凭据、运行数据、数据库基线或依赖目录。
USAGE
}
die() { printf '[Apizes 更新包校验][错误] %s\n' "$*" >&2; exit 1; }
log() { printf '[Apizes 更新包校验] %s\n' "$*"; }
if [[ "${1:-}" == '-h' || "${1:-}" == '--help' ]]; then usage; exit 0; fi
[[ -n "$ARCHIVE" ]] || { usage >&2; exit 2; }
[[ -f "$ARCHIVE" ]] || die "文件不存在：$ARCHIVE"
command -v tar >/dev/null 2>&1 || die '系统缺少 tar。'
TEMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/apizes-verify.XXXXXX")"
cleanup() { [[ "$KEEP_TEMP" == true ]] || rm -rf "$TEMP_DIR"; }
trap cleanup EXIT
[[ "${2:-}" == '--keep-temp' ]] && KEEP_TEMP='true'

# Inspect member names before extraction.  Tar implementations differ in how
# they sanitize `../` and absolute paths; fail closed here so a crafted update
# archive cannot write outside the temporary staging directory.
ARCHIVE_LIST="$TEMP_DIR/archive-members.txt"
tar -tzf "$ARCHIVE" > "$ARCHIVE_LIST" || die '无法读取 tar.gz。'
[[ -s "$ARCHIVE_LIST" ]] || die '压缩包为空。'
while IFS= read -r member || [[ -n "$member" ]]; do
  [[ -n "$member" ]] || die '压缩包包含空路径成员。'
  case "$member" in
    /*|*\\*|../*|*/../*|*/..|..) die "压缩包包含不安全路径：$member" ;;
  esac
  trimmed="${member%/}"
  # Tar emits the top-level directory itself as `name/`; that one entry is
  # valid without a slash in the trimmed form.  A top-level regular file is
  # not valid and will be rejected here.
  if [[ "$trimmed" != */* && "$member" != "$trimmed/" ]]; then
    die "压缩包缺少顶层目录：$member"
  fi
  top="${trimmed%%/*}"
  [[ -n "$top" && "$top" != '.' && "$top" != '..' ]] || die "压缩包顶层目录不安全：$member"
done < "$ARCHIVE_LIST"

# Reject all non-regular entries before extraction.  Update packages are
# generated from regular source files and directories only; symlinks,
# hardlinks, devices and FIFOs are not a supported release format.
ARCHIVE_VERBOSE="$TEMP_DIR/archive-verbose.txt"
tar -tvzf "$ARCHIVE" > "$ARCHIVE_VERBOSE" || die '无法读取 tar.gz 成员类型。'
while IFS= read -r line || [[ -n "$line" ]]; do
  [[ -n "$line" ]] || continue
  type="${line:0:1}"
  case "$type" in
    -|d) ;;
    *) die "更新包包含不允许的特殊文件类型（${type}）：$line" ;;
  esac
done < "$ARCHIVE_VERBOSE"
tar -xzf "$ARCHIVE" -C "$TEMP_DIR" || die '无法读取 tar.gz。'
# Reject links before following any extracted path.  An update archive is
# supplied by a release process, but refusing symlinks/hardlinks here prevents
# path traversal or accidental writes outside the staged package during later
# rsync/apply steps.
if tar -tvzf "$ARCHIVE" | awk '$1 ~ /^l/ || $1 ~ /^h/ {print; found=1} END {exit found ? 0 : 1}' >/dev/null; then
  die '更新包不得包含符号链接或硬链接。'
fi
TOP_COUNT="$(find "$TEMP_DIR" -mindepth 1 -maxdepth 1 -type d | wc -l | tr -d ' ')"
[[ "$TOP_COUNT" == 1 ]] || die '压缩包必须只有一个顶层目录。'
PACKAGE_DIR="$(find "$TEMP_DIR" -mindepth 1 -maxdepth 1 -type d -print -quit)"
PACKAGE_NAME="$(basename "$PACKAGE_DIR")"
while IFS= read -r member || [[ -n "$member" ]]; do
  [[ "$member" == "$PACKAGE_NAME" || "$member" == "$PACKAGE_NAME"/* ]] \
    || die "压缩包包含多个顶层目录：$member"
done < "$ARCHIVE_LIST"
if find "$PACKAGE_DIR" \( -type l -o -type f -links +1 \) -print -quit 2>/dev/null | grep -q .; then
  die '更新包解压后包含链接文件，已停止。'
fi
[[ -f "$PACKAGE_DIR/UPDATE_MANIFEST" ]] || die '缺少 UPDATE_MANIFEST。'
[[ -f "$PACKAGE_DIR/SHA256SUMS" ]] || die '缺少 SHA256SUMS。'
grep -q '^APIZES_UPDATE_FORMAT=1$' "$PACKAGE_DIR/UPDATE_MANIFEST" || die '不支持的更新包格式。'
VERSION="$(sed -n 's/^APIZES_VERSION=//p' "$PACKAGE_DIR/UPDATE_MANIFEST" | head -1)"
[[ "$VERSION" =~ ^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$ ]] || die '清单中的版本号不安全。'
grep -q '^APIZES_ENV_POLICY=preserve-existing-env$' "$PACKAGE_DIR/UPDATE_MANIFEST" || die '更新包未声明保留现有 .env。'
grep -q '^APIZES_DATA_POLICY=never-overwrite-database-or-storage$' "$PACKAGE_DIR/UPDATE_MANIFEST" || die '更新包数据策略不安全。'
while IFS= read -r path; do
  [[ -n "$path" ]] || continue
  case "$path" in
    /*|../*|*/../*|..|*\\*) die "清单存在不安全路径：$path" ;;
  esac
done < <(awk '{print $2}' "$PACKAGE_DIR/SHA256SUMS")
for forbidden in '.env' '.env.example' 'database.sql' 'runtime/' 'node_modules/' 'vendor/' 'storage/logs/' 'storage/app/' 'backend/.env'; do
  if tar -tzf "$ARCHIVE" | grep -Eq "/${forbidden//\//\\/}($|/)"; then
    die "更新包包含禁止内容：$forbidden"
  fi
done
if command -v shasum >/dev/null 2>&1; then CHECKSUM_TOOL='shasum'; elif command -v sha256sum >/dev/null 2>&1; then CHECKSUM_TOOL='sha256sum'; else die '缺少 shasum/sha256sum。'; fi
while IFS='  ' read -r expected relative; do
  [[ -n "$expected" && -n "$relative" ]] || continue
  [[ "$expected" =~ ^[0-9a-fA-F]{64}$ ]] || die "非法 SHA-256：$relative"
  file="$PACKAGE_DIR/$relative"
  [[ -f "$file" ]] || die "清单文件不存在：$relative"
  if [[ "$CHECKSUM_TOOL" == shasum ]]; then actual="$(shasum -a 256 "$file" | awk '{print $1}')"; else actual="$(sha256sum "$file" | awk '{print $1}')"; fi
  [[ "$actual" == "$expected" ]] || die "校验失败：$relative"
done < "$PACKAGE_DIR/SHA256SUMS"

# The checksum file is an allow-list, not merely a set of spot checks.  Reject
# duplicate entries and any regular file that was added to the archive without
# being covered by SHA-256.  This keeps future packaging changes fail-closed.
MANIFEST_FILES="$TEMP_DIR/manifest-files.txt"
ARCHIVE_FILES="$TEMP_DIR/archive-files.txt"
awk 'NF { print $2 }' "$PACKAGE_DIR/SHA256SUMS" | LC_ALL=C sort > "$MANIFEST_FILES"
if [[ -s "$MANIFEST_FILES" ]] && [[ "$(uniq -d "$MANIFEST_FILES")" != '' ]]; then
  die 'SHA256SUMS 包含重复文件路径。'
fi
find "$PACKAGE_DIR" -type f \
  ! -name 'SHA256SUMS' ! -name 'UPDATE_MANIFEST' \
  -print | sed "s#^$PACKAGE_DIR/##" | LC_ALL=C sort > "$ARCHIVE_FILES"
if ! cmp -s "$MANIFEST_FILES" "$ARCHIVE_FILES"; then
  extra="$(comm -13 "$MANIFEST_FILES" "$ARCHIVE_FILES" | head -1)"
  missing="$(comm -23 "$MANIFEST_FILES" "$ARCHIVE_FILES" | head -1)"
  [[ -z "$extra" ]] || die "归档包含未列入 SHA256SUMS 的文件：$extra"
  [[ -z "$missing" ]] || die "SHA256SUMS 列出但归档缺少文件：$missing"
  die 'SHA256SUMS 与归档文件清单不一致。'
fi
log "校验通过：版本 $VERSION"
log "包：$ARCHIVE"
if [[ "$KEEP_TEMP" == true ]]; then
  log "临时解压目录：$PACKAGE_DIR"
fi
