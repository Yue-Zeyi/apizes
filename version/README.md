# Apizes 版本包目录

本目录只保存已经构建并校验过的发行物。每个版本使用一个不可变子目录，完整安装包和更新包放在同一目录，文件名带有相同的版本号：

```text
version/
├── README.md
└── 20260907-120000/
    ├── apizes-bt-installer-20260907-120000.tar.gz
    ├── apizes-update-20260907-120000.tar.gz
    ├── SHA256SUMS
    └── RELEASE_NOTES.md
```

## 两种包怎么用

| 文件 | 使用场景 | 注意事项 |
| --- | --- | --- |
| `apizes-bt-installer-<版本>.tar.gz` | 新站点、空库初始化、灾备重装 | 包含 `database.sql`；不能覆盖有业务数据的站点 |
| `apizes-update-<版本>.tar.gz` | 已上线站点升级 | 不含 `.env`、`database.sql`、`vendor`、日志和用户数据；按 `docs/UPDATE.md` 执行迁移 |

项目不生成根目录 `latest` 别名。部署、回滚和交付都必须引用带版本号的文件，避免误把未验收包用于生产。

## 发布命令

在项目根目录执行：

```bash
bash scripts/build-release.sh --version 20260907-120000
```

脚本会自动构建前端，生成两个包、`SHA256SUMS` 和 `RELEASE_NOTES.md`，输出到 `version/20260907-120000/`。版本号建议使用 UTC `YYYYMMDD-HHMMSS`，同一版本目录不可重复覆盖。

只检查环境、不生成文件：

```bash
bash scripts/build-release.sh --version 20260907-120000 --dry-run
```

如果已经完成并验收 `frontend/dist`，可以加 `--skip-frontend-build`。单独构建时两个脚本也默认写入 `version/<版本>/`：

```bash
bash scripts/build-bt-package.sh
bash scripts/build-update-package.sh --version 20260907-120000
```

## 发布验收

发布前必须校验：

```bash
cd version/20260907-120000
shasum -a 256 -c SHA256SUMS
cd ../..
bash scripts/verify-update-package.sh \
  version/20260907-120000/apizes-update-20260907-120000.tar.gz
```

完整包至少应包含 `backend/artisan`、`backend/vendor/autoload.php`（内置依赖模式）、`frontend/dist/index.html`、`database.sql` 和 `install/index.php`；两个包都不得包含 `.env`、支付/短信/供应商密钥、日志、运行时数据、上传文件、`node_modules` 或 `.DS_Store`。

## 保留与清理

- 至少保留最近 8 个已经验收的版本及其数据库、配置备份。
- 观察期结束后，旧包先移动到受控归档存储，再由运维人员删除；不要删除当前版本或唯一可回滚版本。
- 项目根目录的重复压缩包由 `scripts/cleanup-workspace.sh --apply` 清理；该脚本不会触碰 `version/`、`runtime/`、`.env`、日志、依赖、账务流水或用户上传文件。
- 发布包不要提交到公开对象存储；交付前先核对 SHA-256，服务器上再次校验；
- 发行压缩包不纳入 git（`version/**/*.tar.gz` 已在根目录 `.gitignore` 中忽略），历史包只保留在本地或归档存储，对外分发使用 GitHub Releases 或其他制品库。

完整首次安装请阅读 [docs/DEPLOYMENT.md](../docs/DEPLOYMENT.md)，发布、升级、回滚和工作区清理请阅读 [docs/UPDATE.md](../docs/UPDATE.md)。
