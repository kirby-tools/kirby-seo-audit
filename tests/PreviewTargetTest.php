<?php

declare(strict_types = 1);

use JohannSchopplich\SeoAudit\PreviewTarget;
use Kirby\Cms\Find;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PreviewTargetTest extends ApiRouteTestCase
{
    private const APP_PROPS = [
        'site' => [
            'children' => [
                ['slug' => 'home', 'num' => 1],
                ['slug' => 'test', 'num' => 1]
            ],
            'files' => [
                ['filename' => 'image.jpg']
            ]
        ],
        'users' => [
            ['id' => 'editor', 'email' => 'editor@example.com', 'role' => 'admin']
        ]
    ];

    #[Test]
    public function resolve_returns_a_token_url_for_the_changes_of_the_site(): void
    {
        self::bootApp(self::APP_PROPS);

        ['url' => $url, 'version' => $version] = PreviewTarget::resolve(Find::parent('site'), 'changes');

        $this->assertStringContainsString('_version=changes', $url);
        $this->assertSame('changes', $version);
    }

    #[Test]
    public function resolve_keeps_a_file_on_the_published_version(): void
    {
        self::bootApp(self::APP_PROPS);

        ['url' => $url, 'version' => $version] = PreviewTarget::resolve(Find::parent('site/files/image.jpg'), 'changes');

        $this->assertStringEndsWith('/image.jpg', $url);
        $this->assertSame('latest', $version);
    }

    #[Test]
    public function resolve_throws_for_an_unknown_version(): void
    {
        self::bootApp(self::APP_PROPS);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown content version: draft');

        PreviewTarget::resolve(Find::parent('pages/test'), 'draft');
    }

    #[Test]
    public function resolve_throws_for_a_model_type_that_cannot_be_previewed(): void
    {
        self::bootApp(self::APP_PROPS);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Model cannot be analyzed:');

        PreviewTarget::resolve(Find::parent('users/editor'));
    }
}
