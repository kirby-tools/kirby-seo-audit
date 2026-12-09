<?php

declare(strict_types = 1);

use JohannSchopplich\SeoAudit\RatingStore;
use Kirby\Cms\Page;
use Kirby\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RatingStoreTest extends ApiRouteTestCase
{
    private const COUNTS = ['good' => 5, 'ok' => 1, 'bad' => 2];
    private const RECORD = [
        'seo' => 'good',
        'readability' => 'good',
        'counts' => self::COUNTS,
        'version' => 'latest'
    ];
    private const APP_PROPS = [
        'site' => [
            'content' => ['title' => 'Site'],
            'children' => [
                ['slug' => 'home', 'num' => 1],
                [
                    'slug' => 'test',
                    'num' => 1,
                    'content' => ['title' => 'Test', 'uuid' => 'test-uuid']
                ]
            ]
        ]
    ];

    #[Test]
    public function read_returns_unrated_for_an_unanalyzed_page(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $rating = (new RatingStore($app))->read($app->page('test'));

        $this->assertFalse($rating->isRated());
        $this->assertSame('', (string)$rating);
        $this->assertSame('', $rating->seo());
        $this->assertFalse($rating->isStale());
        $this->assertNull($rating->timestamp());
    }

    #[Test]
    public function write_then_read_returns_the_stored_rating(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = $app->page('test');
        $page->version('changes')->save(['title' => 'Changed']);

        $writtenRating = $store->write($page, [...self::RECORD, 'readability' => 'ok', 'version' => 'changes']);
        $readRating = $store->read($page);

        $this->assertSame($writtenRating->toArray(), $readRating->toArray());
        $this->assertSame('ok', $readRating->rating());
        $this->assertSame('good', $readRating->seo());
        $this->assertSame('ok', $readRating->readability());
        $this->assertSame(self::COUNTS, $readRating->counts());
        $this->assertSame('changes', $readRating->version());
        $this->assertEqualsWithDelta(time(), $readRating->timestamp(), 2);
        $this->assertFalse($readRating->isStale());
    }

    #[Test]
    public function rating_returns_the_worse_of_the_two_lights(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = $app->page('test');

        $this->assertSame('bad', (string)$store->write($page, [...self::RECORD, 'readability' => 'bad']));
        $this->assertSame('good', (string)$store->write($page, self::RECORD));
    }

    #[Test]
    public function score_ranks_unrated_0_then_bad_ok_good(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = $app->page('test');

        $this->assertSame(0, $store->read($page)->score());
        $this->assertSame(1, $store->write($page, [...self::RECORD, 'seo' => 'bad'])->score());
        $this->assertSame(2, $store->write($page, [...self::RECORD, 'seo' => 'ok'])->score());
        $this->assertSame(3, $store->write($page, self::RECORD)->score());
    }

    #[Test]
    public function rating_returns_the_other_light_for_a_none_category(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = $app->page('test');

        // A page without a keyphrase has no SEO light, only readability.
        $rating = $store->write($page, [...self::RECORD, 'seo' => 'none']);

        $this->assertSame('good', (string)$rating);
        $this->assertSame('none', $rating->seo());
    }

    #[Test]
    public function write_keeps_the_site_rating_apart_from_the_pages(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);

        $store->write($app->site(), [...self::RECORD, 'seo' => 'bad', 'readability' => 'bad']);

        $this->assertSame('bad', (string)$store->read($app->site()));
        $this->assertSame('', (string)$store->read($app->page('test')));
    }

    #[Test]
    public function write_keeps_a_rating_per_language(): void
    {
        $app = self::bootApp([
            ...self::APP_PROPS,
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true],
                ['code' => 'de', 'name' => 'Deutsch']
            ]
        ]);
        $store = new RatingStore($app);
        $page = $app->page('test');

        $store->write($page, self::RECORD, 'de');

        $this->assertSame('good', (string)$store->read($page, 'de'));
        $this->assertSame('', (string)$store->read($page, 'en'));
        $this->assertSame('', (string)$store->read($page));
    }

    #[Test]
    public function a_rating_goes_stale_when_the_content_changes_afterwards(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);

        $this->assertFalse($store->write($page, self::RECORD)->isStale());

        // A rating carries the second it was written, so within this test a
        // newer change to the content lies in the future.
        touch($page->version('latest')->contentFile(), time() + 60);

        $this->assertTrue($store->read($page)->isStale());
    }

    #[Test]
    public function read_returns_a_fresh_rating_when_the_content_changed_in_the_same_second(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);

        $rating = $store->write($page, self::RECORD);
        touch($page->version('latest')->contentFile(), $rating->timestamp());

        $this->assertFalse($store->read($page)->isStale());
    }

    #[Test]
    public function a_rating_of_unsaved_changes_stays_fresh_when_their_lock_is_released(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);
        $changes = $page->version('changes');
        $changes->save(['title' => 'Changed']);
        $store->write($page, [...self::RECORD, 'version' => 'changes']);

        $changes->unlock();

        $this->assertFalse($store->read($page)->isStale());
    }

    #[Test]
    public function a_rating_of_unsaved_changes_goes_stale_when_they_are_edited_afterwards(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);
        $changes = $page->version('changes');
        $changes->save(['title' => 'Changed']);
        $store->write($page, [...self::RECORD, 'version' => 'changes']);

        $changes->save(['title' => 'Changed again']);

        $this->assertTrue($store->read($page)->isStale());
    }

    #[Test]
    public function a_rating_of_unsaved_changes_goes_stale_when_the_published_content_changes_afterwards(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);
        $page->version('changes')->save(['title' => 'Changed']);
        $store->write($page, [...self::RECORD, 'version' => 'changes']);

        touch($page->version('latest')->contentFile(), time() + 60);

        $this->assertTrue($store->read($page)->isStale());
    }

    #[Test]
    public function a_rating_of_unsaved_changes_goes_stale_when_they_are_discarded(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);
        $changes = $page->version('changes');
        $changes->save(['title' => 'Changed']);
        $store->write($page, [...self::RECORD, 'version' => 'changes']);

        $changes->delete();

        $this->assertTrue($store->read($page)->isStale());
    }

    #[Test]
    public function a_rating_of_unsaved_changes_is_stale_when_none_exist(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);

        $rating = $store->write($app->page('test'), [...self::RECORD, 'version' => 'changes']);

        $this->assertTrue($rating->isStale());
    }

    #[Test]
    public function a_rating_of_unsaved_changes_stays_fresh_when_the_default_language_is_edited(): void
    {
        $app = self::bootApp([
            ...self::APP_PROPS,
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true],
                ['code' => 'de', 'name' => 'Deutsch']
            ]
        ]);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);
        $changes = $page->version('changes');
        $changes->save(['title' => 'Geändert'], 'de');
        $store->write($page, [...self::RECORD, 'version' => 'changes'], 'de');

        $changes->save(['title' => 'Changed'], 'en');

        $this->assertFalse($store->read($page, 'de')->isStale());
    }

    #[Test]
    public function read_finds_the_rating_after_a_slug_change(): void
    {
        $app = self::bootApp(self::APP_PROPS);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);

        $store->write($page, self::RECORD);

        $this->assertSame('good', (string)$store->read($page->changeSlug('renamed')));
    }

    #[Test]
    public function read_returns_unrated_after_a_slug_change_without_uuid(): void
    {
        $app = self::bootApp([
            ...self::APP_PROPS,
            'options' => ['content' => ['uuid' => false]]
        ]);
        $store = new RatingStore($app);
        $page = Page::create(['slug' => 'temp', 'template' => 'default']);

        $store->write($page, self::RECORD);

        $this->assertTrue($store->read($page)->isRated());
        $this->assertFalse($store->read($page->changeSlug('renamed'))->isRated());
    }

    #[Test]
    public function remove_drops_the_ratings_of_every_language(): void
    {
        $app = self::bootApp([
            ...self::APP_PROPS,
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true],
                ['code' => 'de', 'name' => 'Deutsch']
            ]
        ]);
        $store = new RatingStore($app);
        $page = $app->page('test');

        $store->write($page, self::RECORD, 'en');
        $store->write($page, [...self::RECORD, 'seo' => 'bad', 'readability' => 'bad'], 'de');
        $store->remove($page);

        $this->assertFalse($store->read($page, 'en')->isRated());
        $this->assertFalse($store->read($page, 'de')->isRated());
    }

    #[Test]
    public function write_rejects_an_unknown_seo_light(): void
    {
        $app = self::bootApp(self::APP_PROPS);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid seo rating');

        (new RatingStore($app))->write($app->page('test'), [...self::RECORD, 'seo' => 'great']);
    }

    #[Test]
    public function write_rejects_a_non_integer_count(): void
    {
        $app = self::bootApp(self::APP_PROPS);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid rating count for bad');

        (new RatingStore($app))->write($app->page('test'), [...self::RECORD, 'counts' => ['good' => 1, 'ok' => 0, 'bad' => '2']]);
    }

    #[Test]
    public function write_rejects_an_unknown_version(): void
    {
        $app = self::bootApp(self::APP_PROPS);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown content version');

        (new RatingStore($app))->write($app->page('test'), [...self::RECORD, 'version' => 'draft']);
    }
}
