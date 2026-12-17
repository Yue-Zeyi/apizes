#!/usr/bin/env bash
set -Eeuo pipefail

# 清理本地开发工作区中可以确定为临时/垃圾的文件。
# 默认只预览，不会修改任何文件；只有显式传入 --apply 才会删除。
#
# 设计原则：此脚本不碰生产数据或运行中的服务。runtime、backend/.env、
# backend/storage/logs、backend/vendor、frontend/node_modules、frontend/dist
# 和 version（以及迁移期间的 releases）永远不会进入清理目标。

ROOT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
APPLY="false"

usage() {
  cat <<'USAGE'
用法：bash scripts/cleanup-workspace.sh [--apply]

默认只列出可以安全清理的目标，不修改文件。
  --apply   删除明确的临时文件/缓存（不可恢复，请先确认预览）
  -h, --help

本脚本明确不会删除：runtime、backend/.env、任何日志、backend/vendor、
frontend/node_modules（只清理其中的缓存目录）、frontend/dist、version/ 以及历史 releases/
以及数据库/用户上传数据。
USAGE
}

log() { printf '[Apizes 清理] %s\n' "$*"; }
die() { printf '[Apizes 清理][错误] %s\n' "$*" >&2; exit 1; }

while [[ $# -gt 0 ]]; do
  case "$1" in
    --apply) APPLY='true'; shift ;;
    -h|--help) usage; exit 0 ;;
    *) die "未知选项：$1（使用 --help 查看帮助）" ;;
  esac
done

# 目标全部由固定相对路径或受限的 find 产生。任何意外的绝对路径、
# runtime/storage/vendor/node_modules/dist/version/releases 路径都会被拒绝。
ROOT_PREFIX="$ROOT_DIR/"
is_safe_target() {
  local target
  target="$1"
  [[ "$target" == "$ROOT_PREFIX"* ]] || return 1
  # npm/yarn occasionally leave debug logs inside a dependency tree. These
  # files are not runtime dependencies; allow only the well-known basenames.
  case "$target" in
    "$ROOT_DIR/frontend/node_modules"/*)
      case "$(basename "$target")" in
        npm-debug.log*|yarn-debug.log*|yarn-error.log*) return 0 ;;
      esac
      ;;
  esac
  # Composer may leave interrupted download archives in vendor/composer. Only
  # this exact temporary filename pattern is eligible; all other vendor files
  # remain protected because they are required by the application.
  case "$target" in
    "$ROOT_DIR/backend/vendor/composer"/tmp-*.zip~) return 0 ;;
  esac
  case "$target" in
    "$ROOT_DIR/runtime"|"$ROOT_DIR/runtime"/*|\
    "$ROOT_DIR/backend/.env"|"$ROOT_DIR/backend/.env".*|\
    "$ROOT_DIR/backend/storage/logs"|"$ROOT_DIR/backend/storage/logs"/*|\
    "$ROOT_DIR/backend/vendor"|"$ROOT_DIR/backend/vendor"/*|\
    "$ROOT_DIR/frontend/node_modules"|"$ROOT_DIR/frontend/node_modules"/*|\
    "$ROOT_DIR/frontend/dist"|"$ROOT_DIR/frontend/dist"/*|\
    "$ROOT_DIR/version"|"$ROOT_DIR/version"/*|\
    "$ROOT_DIR/releases"|"$ROOT_DIR/releases"/*)
      # node_modules itself is protected; the three explicitly handled cache
      # directories below are the only allowed exceptions.
      case "$target" in
        "$ROOT_DIR/frontend/node_modules/.cache"|\
        "$ROOT_DIR/frontend/node_modules/.vite"|\
        "$ROOT_DIR/frontend/node_modules/.vitest") : ;;
        "$ROOT_DIR/frontend/node_modules"/*)
          [[ "$(basename "$target")" == '.DS_Store' ]] || return 1
          ;;
        *) return 1 ;;
      esac
      ;;
  esac
  return 0
}

TARGETS=()
add_file_if_present() {
  local target
  target="$1"
  [[ -e "$target" || -L "$target" ]] || return 0
  is_safe_target "$target" || die "拒绝不安全清理路径：$target"
  TARGETS+=("$target")
}

add_dir_if_present() {
  local target
  target="$1"
  [[ -d "$target" && ! -L "$target" ]] || return 0
  is_safe_target "$target" || die "拒绝不安全清理路径：$target"
  TARGETS+=("$target")
}

# 根目录与文档目录中的 Finder 垃圾；跳过运行数据、依赖和构建产物，
# 避免在清理时遍历数十万条 node_modules 文件。
while IFS= read -r -d '' target; do
  add_file_if_present "$target"
done < <(
  find "$ROOT_DIR" \
    -path "$ROOT_DIR/runtime" -prune -o \
    -path "$ROOT_DIR/backend/storage" -prune -o \
    -path "$ROOT_DIR/backend/vendor" -prune -o \
    -path "$ROOT_DIR/frontend/node_modules" -prune -o \
    -path "$ROOT_DIR/frontend/dist" -prune -o \
    -path "$ROOT_DIR/version" -prune -o \
    -path "$ROOT_DIR/releases" -prune -o \
    -type f -name '.DS_Store' -print0
)

# Finder occasionally leaves .DS_Store files inside dependency trees. Only
# those exact filenames are eligible; no other node_modules content is ever
# traversed into a deletion target.
while IFS= read -r -d '' target; do
  add_file_if_present "$target"
done < <(find "$ROOT_DIR/frontend/node_modules" -type f -name '.DS_Store' -print0 2>/dev/null)

# Package managers may leave debug logs in nested package directories. Only
# these exact names are eligible; dependency source and build assets remain.
while IFS= read -r -d '' target; do
  add_file_if_present "$target"
done < <(
  find "$ROOT_DIR/frontend/node_modules" -type f \
    \( -name 'npm-debug.log*' -o -name 'yarn-debug.log*' -o -name 'yarn-error.log*' \) \
    -print0 2>/dev/null
)

add_file_if_present "$ROOT_DIR/backend/.phpunit.result.cache"

# Root-level package aliases from older releases are disposable once the
# immutable copies have been moved into version/<version>/. New releases no
# longer create these aliases.
for archive in \
  "$ROOT_DIR/apizes-bt-installer.tar.gz" \
  "$ROOT_DIR/apizes-bt-installer-latest.tar.gz" \
  "$ROOT_DIR/apizes-update-latest.tar.gz"; do
  add_file_if_present "$archive"
done

# Interrupted Composer downloads older than one day are unambiguously
# disposable. Keep the age gate so an active install cannot be disturbed.
while IFS= read -r -d '' target; do
  add_file_if_present "$target"
done < <(
  find "$ROOT_DIR/backend/vendor/composer" -maxdepth 1 -type f \
    -name 'tmp-*.zip~' -mmin +1440 -print0 2>/dev/null
)

# 前端工具缓存（只删缓存目录，不删 node_modules 本身）。
for cache_dir in \
  "$ROOT_DIR/frontend/.cache" \
  "$ROOT_DIR/frontend/.vite" \
  "$ROOT_DIR/frontend/.vitest" \
  "$ROOT_DIR/frontend/node_modules/.cache" \
  "$ROOT_DIR/frontend/node_modules/.vite" \
  "$ROOT_DIR/frontend/node_modules/.vitest"; do
  add_dir_if_present "$cache_dir"
done

# PHPUnit/功能测试在 storage/framework/testing 下生成的磁盘和探针文件。
# 保留目录本身及 .gitignore，只清理其余条目，保证 Laravel 仍可写入。
TESTING_DIR="$ROOT_DIR/backend/storage/framework/testing"
if [[ -d "$TESTING_DIR" && ! -L "$TESTING_DIR" ]]; then
  while IFS= read -r -d '' target; do
    [[ "$(basename "$target")" == '.gitignore' ]] && continue
    add_file_if_present "$target"
  done < <(
    # 只收集生成的文件/符号链接，不把父目录加入目标列表；否则按
    # rm -rf 顺序删除父目录后，后续子目录会在 set -e 下造成误报。
    find "$TESTING_DIR" -mindepth 1 \( -type f -o -type l \) -print0
  )
fi

# 根目录的旧接口说明热修复包已被版本化发行流程替代。
for archive in "$ROOT_DIR"/integration-guide-release*.tar.gz; do
  [[ -e "$archive" ]] || continue
  add_file_if_present "$archive"
done

if [[ "${#TARGETS[@]}" -eq 0 ]]; then
  log '未发现可清理目标，工作区已经干净。'
  exit 0
fi

log "发现 ${#TARGETS[@]} 个明确的临时/垃圾目标："
for target in "${TARGETS[@]}"; do
  printf '  - %s\n' "${target#"$ROOT_DIR/"}"
done

if [[ "$APPLY" != true ]]; then
  log '当前为 dry-run，未修改任何文件。确认上方列表后再执行 --apply。'
  exit 0
fi

for target in "${TARGETS[@]}"; do
  is_safe_target "$target" || die "执行前安全检查失败：$target"
  if [[ -d "$target" && ! -L "$target" ]]; then
    # 只针对上面固定列出的缓存/测试目录执行；不会匹配到受保护目录。
    rm -rf "$target"
  else
    rm -f "$target"
  fi
done

# 重新创建 Laravel 测试目录及其忽略文件，避免权限/目录缺失影响后续测试。
if [[ -d "$ROOT_DIR/backend/storage/framework" ]]; then
  mkdir -p "$TESTING_DIR"
  if [[ ! -e "$TESTING_DIR/.gitignore" ]]; then
    printf '%s\n' '*' '!.gitignore' > "$TESTING_DIR/.gitignore"
  fi
fi

log '清理完成。runtime、配置、日志、依赖、dist、version 和 releases 未被修改。'
