#!/usr/bin/env bash
set -euo pipefail

# 便捷入口：安装包解压后可直接执行 bash install.sh。
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
exec bash "$SCRIPT_DIR/installer/install.sh" "$@"
