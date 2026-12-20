# 第三方来源与许可

本项目包含源自以下开源项目的代码，在此声明来源并保留其许可。本项目自身代码采用 MIT 许可发布，许可证全文见根目录的 [LICENSE](LICENSE)；下列上游项目的版权与许可声明在其适用范围内继续有效。

## Arco Design Pro Vue

前端 `frontend/` 最初基于 [arco-design/arco-design-pro-vue](https://github.com/arco-design/arco-design-pro-vue)（Vite 版本）搭建。`frontend/src/platform/` 下的业务代码为本项目自行编写；以下文件源自该模板，并在其基础上修改：

- `frontend/config/`：`vite.config.base.ts`、`vite.config.dev.ts`、`vite.config.prod.ts`、`plugin/arcoResolver.ts`、`plugin/arcoStyleImport.ts`、`plugin/compress.ts`、`plugin/visualizer.ts`
- `frontend/src/components/chart/index.vue`、`frontend/src/env.d.ts`
- `frontend/.eslintrc.js`、`.stylelintrc.js`、`.prettierrc.js`、`.eslintignore`、`.prettierignore`、`commitlint.config.js`、`tsconfig.json`
- `frontend/.husky/` 钩子与 `frontend/package.json` 中的 `lint-staged` 配置

该模板以 MIT 许可发布，原始许可声明如下：

```
MIT License

Copyright (c) 2021 Bytedance, Inc. and its affiliates.

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

## Laravel

后端 `backend/` 由 Laravel 官方应用骨架 [laravel/laravel](https://github.com/laravel/laravel) 初始化，`public/index.php`、`config/`、`bootstrap/app.php`、`phpunit.xml` 等文件源自该骨架。骨架声明为 MIT 许可；框架与各个 Composer 依赖的许可见其包内的 `LICENSE` 文件。
