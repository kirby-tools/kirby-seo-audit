<?php

declare(strict_types = 1);

use JohannSchopplich\SeoAudit\Rating;
use JohannSchopplich\SeoAudit\RatingStore;
use Kirby\Cms\Page;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RatingModelTest extends ApiRouteTestCase
{
    private const RECORD = [
        'seo' => 'good',
        'readability' => 'good',
        'counts' => ['good' => 1, 'ok' => 1, 'bad' => 1],
        'version' => 'latest'
    ];
    private const APP_PROPS = [
        'site' => [
            'children' => [
                ['slug' => 'a', 'num' => 1, 'content' => ['title' => 'A']],
                ['slug' => 'b', 'num' => 2, 'content' => ['title' => 'B']],
                ['slug' => 'c', 'num' => 3, 'content' => ['title' => 'C']]
            ]
        ]
    ];

    #[Test]
    public function page_seoAuditRating_returns_the_stored_rating(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        (new RatingStore($app))->write($app->page('a'), [...self::RECORD, 'seo' => 'ok']);

        $rating = $app->page('a')->seoAuditRating();

        $this->assertInstanceOf(Rating::class, $rating);
        $this->assertSame('ok', (string)$rating);
        $this->assertSame('ok', $rating->seo());
        $this->assertSame('', (string)$app->page('b')->seoAuditRating());
    }

    #[Test]
    public function site_seoAuditRating_returns_the_stored_rating(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        (new RatingStore($app))->write($app->site(), self::RECORD);

        $this->assertSame('good', (string)$app->site()->seoAuditRating());
    }

    #[Test]
    public function sortBy_seoAuditScore_puts_unrated_and_bad_pages_first(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $store->write($app->page('a'), self::RECORD);
        $store->write($app->page('b'), [...self::RECORD, 'seo' => 'bad', 'readability' => 'ok']);

        $sortedPages = $app->site()->children()->sortBy('seoAuditScore', 'asc');

        $this->assertSame(['c', 'b', 'a'], $sortedPages->keys());
        $this->assertSame(0, $app->page('c')->seoauditscore());
    }

    #[Test]
    public function the_rating_reads_as_a_field_in_queries(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        (new RatingStore($app))->write($app->page('a'), [...self::RECORD, 'readability' => 'bad']);

        $this->assertSame('bad', $app->page('a')->toString('{{ page.seoAuditRating }}'));
        $this->assertSame('', $app->page('b')->toString('{{ page.seoAuditRating }}'));
    }

    #[Test]
    public function deleting_a_page_removes_its_rating(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);

        $store->write($page, self::RECORD);
        $this->assertTrue($store->read($page)->isRated());

        $page->delete();

        $this->assertFalse($store->read($page)->isRated());
    }
}
