<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Apizes API 聚合平台可视化接口规范">
    <title>Apizes API 可视化接口规范</title>
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.11.10/swagger-ui.css">
    <style>
        :root { color-scheme: light; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif; background: #f2f3f5; color: #1d2129; }
        * { box-sizing: border-box; }
        body { margin: 0; background: linear-gradient(180deg, #eef4ff 0, #f7f8fa 320px, #f2f3f5 100%); }
        .docs-shell { width: min(1440px, calc(100% - 40px)); margin: 0 auto; padding: 28px 0 56px; }
        .docs-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; padding: 28px 32px; margin-bottom: 20px; border: 1px solid #d9e5ff; border-radius: 14px; background: rgba(255,255,255,.92); box-shadow: 0 10px 30px rgba(15,98,254,.08); }
        .docs-eyebrow { margin: 0 0 8px; color: #0f62fe; font-size: 12px; font-weight: 700; letter-spacing: .12em; }
        h1 { margin: 0; color: #161616; font-size: clamp(24px, 3vw, 36px); line-height: 1.2; }
        .docs-description { max-width: 760px; margin: 12px 0 0; color: #4e5969; font-size: 14px; line-height: 1.7; }
        .docs-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; }
        .docs-actions a { display: inline-flex; align-items: center; min-height: 36px; padding: 0 16px; border-radius: 6px; color: #0f62fe; background: #e8f3ff; font-size: 13px; font-weight: 600; text-decoration: none; }
        .docs-actions a.primary { color: #fff; background: #0f62fe; }
        .docs-notice { display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; margin: 0 0 20px; border: 1px solid #c6e0ff; border-radius: 8px; color: #1d4f91; background: #f0f7ff; font-size: 13px; line-height: 1.6; }
        .docs-notice strong { color: #0f62fe; white-space: nowrap; }
        .swagger-card { overflow: hidden; border: 1px solid #e5e6eb; border-radius: 14px; background: #fff; box-shadow: 0 8px 24px rgba(22,22,22,.05); }
        #swagger-ui { padding: 8px 18px 24px; }
        .swagger-ui .topbar { display: none; }
        .swagger-ui .info { margin: 18px 0 22px; }
        .swagger-ui .info .title { color: #161616; font-size: 24px; }
        .swagger-ui .opblock-tag { border-color: #e5e6eb; }
        @media (max-width: 720px) { .docs-shell { width: min(100% - 24px, 1440px); padding-top: 12px; } .docs-header { flex-direction: column; padding: 22px 20px; } .docs-actions { justify-content: flex-start; } #swagger-ui { padding: 4px 8px 16px; } }
    </style>
</head>
<body>
<main class="docs-shell">
    <header class="docs-header">
        <div>
            <p class="docs-eyebrow">APIZES DEVELOPER PLATFORM</p>
            <h1>可视化接口规范</h1>
            <p class="docs-description">这里展示统一网关的请求路径、鉴权方式、参数结构和响应模型。第一次使用请先阅读控制台里的“对接说明”，本页适合查阅完整技术接口。</p>
        </div>
        <nav class="docs-actions" aria-label="文档导航">
            <a class="primary" href="/developer-docs">对接说明</a>
            <a href="/login">进入控制台</a>
        </nav>
    </header>
    <div class="docs-notice" role="note">
        <strong>阅读提示</strong>
        <span>下方是可视化文档，不需要直接打开原始 YAML。原始 YAML 仅作为 Swagger 和代码生成工具的机器读取源。</span>
    </div>
    <section class="swagger-card" aria-label="OpenAPI 接口规范">
        <div id="swagger-ui"></div>
    </section>
</main>
<script src="https://unpkg.com/swagger-ui-dist@5.11.10/swagger-ui-bundle.js"></script>
<script>
window.ui = SwaggerUIBundle({
    url: '/docs/openapi.yaml?v=5',
    dom_id: '#swagger-ui',
    deepLinking: true,
    displayRequestDuration: true,
    tryItOutEnabled: false,
    persistAuthorization: false,
    filter: true,
    docExpansion: 'list',
    defaultModelsExpandDepth: -1,
    presets: [SwaggerUIBundle.presets.apis],
    layout: 'BaseLayout'
});
</script>
</body>
</html>
