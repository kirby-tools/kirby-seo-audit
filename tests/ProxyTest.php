<?php

declare(strict_types = 1);

use JohannSchopplich\SeoAudit\Proxy;
use Kirby\Exception\InvalidArgumentException;
use Kirby\Exception\NotFoundException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProxyTest extends ApiRouteTestCase
{
    private const APP_PROPS = [
        'site' => [
            'children' => [
                ['slug' => 'test', 'num' => 1]
            ]
        ]
    ];

    #[Test]
    public function resolve_url_returns_the_preview_url_of_a_page_path(): void
    {
        $kirby = self::bootApp(self::APP_PROPS);

        $this->assertSame(
            'https://example.com/test',
            (new Proxy($kirby))->resolveUrl('pages/test')
        );
    }

    #[Test]
    public function resolve_url_applies_urlResolver(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'options' => [
                'johannschopplich.seo-audit' => [
                    'proxy' => [
                        'urlResolver' => fn (string $url) => str_replace(
                            'example.com',
                            'host.docker.internal:3000',
                            $url
                        )
                    ]
                ]
            ]
        ]);

        $this->assertSame(
            'https://host.docker.internal:3000/test',
            (new Proxy($kirby))->resolveUrl('pages/test')
        );
    }

    #[Test]
    public function resolve_url_keeps_the_changes_token_through_the_url_resolver(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'options' => [
                'johannschopplich.seo-audit' => [
                    'proxy' => [
                        'urlResolver' => fn (string $url) => str_replace(
                            'example.com',
                            'host.docker.internal:3000',
                            $url
                        )
                    ]
                ]
            ]
        ]);

        $url = (new Proxy($kirby))->resolveUrl('pages/test', 'changes');

        $this->assertStringStartsWith('https://host.docker.internal:3000/test?', $url);
        $this->assertStringContainsString('_token=', $url);
        $this->assertStringContainsString('_version=changes', $url);
    }

    #[Test]
    public function resolve_target_hides_a_page_the_user_cannot_access(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'users' => [
                ['id' => 'editor', 'email' => 'editor@example.com', 'role' => 'editor']
            ],
            'roles' => [
                [
                    'name' => 'editor',
                    'title' => 'Editor',
                    'permissions' => ['pages' => ['access' => false]]
                ]
            ],
            'request' => [
                'method' => 'POST',
                'body' => ['path' => 'pages/test']
            ]
        ]);
        $kirby->impersonate('editor@example.com');

        $this->expectException(NotFoundException::class);

        (new Proxy($kirby))->resolveTarget();
    }

    #[Test]
    public function resolve_target_throws_for_a_request_that_carries_a_url_but_no_model_path(): void
    {
        // Honoring a request-supplied `url` would turn any Panel account into
        // an open proxy onto the server's network.
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'request' => [
                'method' => 'POST',
                'body' => ['url' => 'http://169.254.169.254/latest/meta-data/']
            ]
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing model path');

        (new Proxy($kirby))->resolveTarget();
    }

    #[Test]
    public function resolve_target_returns_the_model_preview_url_when_the_request_also_carries_a_url(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'request' => [
                'method' => 'POST',
                'body' => [
                    'path' => 'pages/test',
                    'url' => 'http://169.254.169.254/latest/meta-data/'
                ]
            ]
        ]);

        $this->assertSame(
            'https://example.com/test',
            (new Proxy($kirby))->resolveTarget()
        );
    }

    #[Test]
    public function resolve_target_returns_the_changes_url_for_a_request_version_of_changes(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'request' => [
                'method' => 'POST',
                'body' => ['path' => 'pages/test', 'version' => 'changes']
            ]
        ]);

        $this->assertStringContainsString(
            '_version=changes',
            (new Proxy($kirby))->resolveTarget()
        );
    }

    #[Test]
    public function resolve_target_returns_the_request_url_with_allowArbitraryUrls(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'options' => [
                'johannschopplich.seo-audit' => [
                    'proxy' => ['allowArbitraryUrls' => true]
                ]
            ],
            'request' => [
                'method' => 'POST',
                'body' => ['url' => 'https://elsewhere.example/page']
            ]
        ]);

        $this->assertSame(
            'https://elsewhere.example/page',
            (new Proxy($kirby))->resolveTarget()
        );
    }

    #[Test]
    public function resolve_target_applies_urlResolver_to_a_request_url(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'options' => [
                'johannschopplich.seo-audit' => [
                    'proxy' => [
                        'allowArbitraryUrls' => true,
                        'urlResolver' => fn (string $url) => $url . '?resolved'
                    ]
                ]
            ],
            'request' => [
                'method' => 'POST',
                'body' => ['url' => 'https://elsewhere.example/page']
            ]
        ]);

        $this->assertSame(
            'https://elsewhere.example/page?resolved',
            (new Proxy($kirby))->resolveTarget()
        );
    }

    #[Test]
    public function resolve_target_falls_back_to_the_model_path_with_allowArbitraryUrls_but_no_request_url(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'options' => [
                'johannschopplich.seo-audit' => [
                    'proxy' => ['allowArbitraryUrls' => true]
                ]
            ],
            'request' => [
                'method' => 'POST',
                'body' => ['path' => 'pages/test']
            ]
        ]);

        $this->assertSame(
            'https://example.com/test',
            (new Proxy($kirby))->resolveTarget()
        );
    }

    #[Test]
    public function handle_returns_a_null_code_for_an_unreachable_host(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'options' => [
                'johannschopplich.seo-audit' => [
                    'proxy' => [
                        // Nothing listens on port 1, so the connection is refused at once.
                        'urlResolver' => fn () => 'http://127.0.0.1:1/test'
                    ]
                ]
            ],
            'request' => [
                'method' => 'POST',
                'body' => ['path' => 'pages/test']
            ]
        ]);

        $this->assertSame(
            ['code' => null, 'html' => null, 'url' => 'http://127.0.0.1:1/test'],
            (new Proxy($kirby))->handle()
        );
    }

    #[Test]
    public function handle_throws_InvalidArgumentException_for_a_ca_param_naming_a_missing_file(): void
    {
        $kirby = self::bootApp([
            ...self::APP_PROPS,
            'options' => [
                'johannschopplich.seo-audit' => [
                    'proxy' => [
                        'params' => ['test' => true, 'ca' => __DIR__ . '/missing-ca.pem']
                    ]
                ]
            ],
            'request' => [
                'method' => 'POST',
                'body' => ['path' => 'pages/test']
            ]
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid "ca" option');

        (new Proxy($kirby))->handle();
    }
}
