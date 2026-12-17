<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DocumentationTest extends TestCase
{
    public function test_openapi_describes_cookie_console_authentication_and_revocable_sessions(): void
    {
        $source = file_get_contents(base_path('../openapi.yaml'));

        $this->assertStringContainsString('/sanctum/csrf-cookie:', $source);
        $this->assertMatchesRegularExpression(
            '/consoleSession:\R\s+type: apiKey\R\s+in: cookie\R\s+name: apizes-session/',
            $source
        );
        $this->assertStringContainsString('consoleBearer:', $source);
        $this->assertStringNotContainsString('登录并获取 Sanctum Token', $source);
        $this->assertStringNotContainsString('注销当前 Token', $source);
        preg_match('/^    AccountSession:\R(.*?)(?=^    [A-Z][A-Za-z]+:\R)/ms', $source, $sessionSchema);
        $this->assertNotEmpty($sessionSchema[1] ?? null, 'OpenAPI 缺少 AccountSession schema');
        $this->assertMatchesRegularExpression(
            '/id:\R\s+type: string\R\s+pattern:.*session_.*token_/',
            $sessionSchema[1]
        );
        foreach (['type_name', 'device_name', 'ip_address', 'user_agent', 'last_activity_at'] as $property) {
            $this->assertStringContainsString($property.':', $source);
        }
    }

    public function test_operational_docs_cover_cookie_session_production_requirements(): void
    {
        $readme = file_get_contents(base_path('../README.md'));
        $deployment = file_get_contents(base_path('../docs/DEPLOYMENT.md'));
        $envExample = file_get_contents(base_path('.env.example'));

        foreach (['SESSION_DRIVER=database', 'SESSION_ENCRYPT=true', 'SESSION_HTTP_ONLY=true', 'SESSION_SECURE_COOKIE=true'] as $setting) {
            $this->assertStringContainsString($setting, $deployment);
        }
        $this->assertStringContainsString('SESSION_COOKIE=apizes-session', $deployment);
        $this->assertStringContainsString('SESSION_COOKIE=apizes-session', $envExample);
        foreach (['/api', '/sanctum', 'SANCTUM_STATEFUL_DOMAINS', 'APIZES_CORS_ALLOWED_ORIGINS'] as $requirement) {
            $this->assertStringContainsString($requirement, $deployment);
        }
        $this->assertStringContainsString('HttpOnly', $readme);
        $this->assertStringContainsString('数据库会话', $readme);
        $this->assertStringContainsString('Bearer', $readme);
    }

    public function test_security_docs_cover_password_policy_and_stay_free_of_removed_mfa_contracts(): void
    {
        $openapi = file_get_contents(base_path('../openapi.yaml'));
        $envExample = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('/auth/security-policy:', $openapi);

        foreach ([
            'APIZES_PASSWORD_MIN_LENGTH=12',
            'APIZES_AUTH_LOGIN_IP_MAX_ATTEMPTS=20',
        ] as $setting) {
            $this->assertStringContainsString($setting, $envExample);
        }

        // Two-factor authentication was removed from the platform. None of its
        // endpoints, schemas or settings may quietly come back.
        foreach (['/auth/mfa', '/account/mfa', 'MfaChallenge', 'AccountTwoFactor', 'two_factor'] as $removed) {
            $this->assertStringNotContainsString($removed, $openapi);
        }
        $this->assertStringNotContainsString('MFA', $envExample);
    }

    public function test_every_public_api_route_is_described_by_openapi(): void
    {
        $source = file_get_contents(base_path('../openapi.yaml'));
        preg_match_all('/^  (\/[^:\r\n]+):\R((?:    .+\R?)*)/m', $source, $pathBlocks, PREG_SET_ORDER);

        $documented = collect($pathBlocks)->flatMap(function (array $match): array {
            preg_match_all('/^    (get|post|put|patch|delete):/m', $match[2], $methods);
            return array_map(
                fn (string $method): string => strtoupper($method).' '.$match[1],
                $methods[1]
            );
        })->all();

        $missing = collect(Route::getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'api/'))
            ->flatMap(function ($route): array {
                $path = '/'.preg_replace('/^api\//', '', $route->uri());
                return collect($route->methods())
                    ->reject(fn (string $method): bool => in_array($method, ['HEAD', 'OPTIONS'], true))
                    ->map(fn (string $method): string => $method.' '.$path)
                    ->all();
            })
            ->diff($documented)
            ->sort()
            ->values();

        $this->assertSame([], $missing->all(), 'OpenAPI 缺少接口：'.implode(', ', $missing->all()));
    }

    public function test_openapi_yaml_and_swagger_ui_are_accessible(): void
    {
        $this->withHeaders(['Accept' => 'application/yaml'])
            ->get('/docs/openapi.yaml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/yaml; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="apizes-openapi.yaml"')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('openapi: 3.0.3', false)
            ->assertSee('/payment/callback/{channel}', false)
            ->assertSee('/account/sessions/{session}', false)
            ->assertSee('/console/v1/products/{product}/debug-history', false)
            ->assertSee('/admin/v1/access/permissions/{permission}', false);

        $this->get('/docs')
            ->assertOk()
            ->assertSee("url: '/docs/openapi.yaml?v=5'", false)
            ->assertSee('可视化接口规范', false)
            ->assertSee('原始 YAML 仅作为 Swagger 和代码生成工具的机器读取源', false)
            ->assertSee('swagger-ui', false);
    }

    public function test_direct_browser_visit_to_openapi_source_redirects_to_visual_docs(): void
    {
        $this->withHeaders([
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        ])->get('/docs/openapi.yaml?v=3')
            ->assertRedirect('/docs');
    }

    public function test_browser_can_explicitly_download_openapi_source(): void
    {
        $this->withHeaders([
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        ])->get('/docs/openapi.yaml?download=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="apizes-openapi.yaml"')
            ->assertSee('openapi: 3.0.3', false);
    }

    public function test_markdown_links_between_project_documents_resolve(): void
    {
        $root = realpath(base_path('..'));
        $documents = array_filter([
            $root.'/README.md',
            $root.'/installer/README.md',
            $root.'/version/README.md',
            ...glob($root.'/docs/*.md'),
        ], fn (string $document): bool => is_file($document));

        $broken = [];
        foreach ($documents as $document) {
            preg_match_all('/\[[^\]]*\]\(([^)\s]+)\)/', file_get_contents($document), $links);
            foreach ($links[1] ?? [] as $link) {
                if (preg_match('~^(https?:|mailto:|#)~', $link)) {
                    continue;
                }
                $target = realpath(dirname($document).'/'.preg_replace('/#.*$/', '', $link));
                if ($target === false) {
                    $broken[] = basename($document).' -> '.$link;
                }
            }
        }

        $this->assertSame([], $broken, '文档链接指向不存在的文件：'.implode(', ', $broken));
    }
}
