<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ config('app.name', 'Apizes') }} API</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: linear-gradient(180deg, #eef4ff 0, #f7f8fa 320px, #f2f3f5 100%); color: #1d2129; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif; }
        main { width: min(560px, calc(100% - 40px)); padding: 32px; border: 1px solid #d9e5ff; border-radius: 14px; background: rgba(255,255,255,.92); box-shadow: 0 10px 30px rgba(15,98,254,.08); }
        h1 { margin: 0; color: #161616; font-size: 28px; line-height: 1.2; }
        p { margin: 12px 0 0; color: #4e5969; font-size: 14px; line-height: 1.7; }
        code { padding: 1px 6px; border-radius: 4px; background: #f2f3f5; font-family: "IBM Plex Mono", ui-monospace, Menlo, Consolas, monospace; font-size: 13px; }
        nav { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
        nav a { display: inline-flex; align-items: center; min-height: 36px; padding: 0 16px; border-radius: 6px; color: #0f62fe; background: #e8f3ff; font-size: 13px; font-weight: 600; text-decoration: none; }
        nav a.primary { color: #fff; background: #0f62fe; }
    </style>
</head>
<body>
    <main>
        <h1>{{ config('app.name', 'Apizes') }} API</h1>
        <p>这里是接口服务的根路径。业务请求统一发送到 <code>/api/v1/{接口路径}</code>，控制台请通过站点域名访问。</p>
        <nav>
            <a class="primary" href="/docs">接口文档</a>
            <a href="/api/health">健康检查</a>
        </nav>
    </main>
</body>
</html>
