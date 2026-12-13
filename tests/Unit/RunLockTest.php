<?php

declare(strict_types=1);

namespace IndianOpinion\FeedRules\Tests\Unit;

use IndianOpinion\FeedRules\Adapter\CoreFeedAdapter;
use IndianOpinion\FeedRules\Adapter\RunLock;
use IndianOpinion\FeedRules\Clock;
use IndianOpinion\FeedRules\Tests\TestCase;

/**
 * The core-feed run lock (issue 15): one holder at a time, takeover of an
 * expired lock, and a release that only removes the holder's own row.
 */
final class RunLockTest extends TestCase
{
    private \wpdb $db;

    protected function setUp(): void
    {
        parent::setUp();
        global $wpdb;
        $wpdb = new \wpdb();
        $this->db = $wpdb;
    }

    protected function tearDown(): void
    {
        global $wpdb;
        $wpdb = null;
        Clock::set(null);
        parent::tearDown();
    }

    public function testASecondTakerIsRefusedWhileTheLockIsLive(): void
    {
        $a = new RunLock(CoreFeedAdapter::LOCK, $this->db);
        $b = new RunLock(CoreFeedAdapter::LOCK, $this->db);
        self::assertTrue($a->acquire(1000, 600));
        self::assertFalse($b->acquire(1001, 600));
        $a->release();
        self::assertTrue($b->acquire(1002, 600));
    }

    /** The race in the issue: A overruns, B takes over, A finishes, C arrives. */
    public function testAnOverrunHolderDoesNotReleaseTheTakeoverLock(): void
    {
        $a = new RunLock(CoreFeedAdapter::LOCK, $this->db);
        $b = new RunLock(CoreFeedAdapter::LOCK, $this->db);
        $c = new RunLock(CoreFeedAdapter::LOCK, $this->db);
        self::assertTrue($a->acquire(1000, 600));
        self::assertTrue($b->acquire(1601, 600), 'B takes over the expired lock');
        $bRow = get_option(CoreFeedAdapter::LOCK);
        $a->release();
        self::assertSame($bRow, get_option(CoreFeedAdapter::LOCK), "A's release leaves B's row");
        self::assertFalse($c->acquire(1700, 600), 'C is refused while B runs');
        $b->release();
        self::assertFalse(get_option(CoreFeedAdapter::LOCK));
    }

    public function testOnlyOneOfTwoTakersWinsAnExpiredLock(): void
    {
        add_option(CoreFeedAdapter::LOCK, '900:stale');
        $b = new RunLock(CoreFeedAdapter::LOCK, $this->db);
        $c = new RunLock(CoreFeedAdapter::LOCK, $this->db);
        self::assertTrue($b->acquire(1000, 600));
        self::assertFalse($c->acquire(1000, 600));
    }

    public function testTheTakeIsOneInsertIfAbsent(): void
    {
        (new RunLock(CoreFeedAdapter::LOCK, $this->db))->acquire(1000, 600);
        self::assertStringStartsWith("INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES ('feed_rules_core_feed_lock', '1600:", $this->db->queries[0]);
    }

    public function testAdapterRunHoldsAndReleasesTheLock(): void
    {
        Clock::set(5000);
        $this->settings->update(['feeds' => [['url' => 'https://feeds.example.com/a.xml', 'label' => 'A']]]);
        $seen = null;
        $adapter = new CoreFeedAdapter($this->settings, static function () use (&$seen) {
            $seen = get_option(CoreFeedAdapter::LOCK);
            return new \SimplePie([]);
        });
        self::assertFalse($adapter->run()['locked']);
        self::assertIsString($seen);
        self::assertStringStartsWith('5600:', $seen);
        self::assertFalse(get_option(CoreFeedAdapter::LOCK), 'released after the run');
    }

    public function testAdapterRunIsRefusedWhileAnotherRunHoldsTheLock(): void
    {
        Clock::set(5000);
        add_option(CoreFeedAdapter::LOCK, '5300:other');
        $adapter = new CoreFeedAdapter($this->settings, static fn () => new \SimplePie([]));
        self::assertTrue($adapter->run()['locked']);
        self::assertSame('5300:other', get_option(CoreFeedAdapter::LOCK), "the other run's lock stays");
    }
}
