<?php

declare(strict_types=1);

namespace IndianOpinion\FeedRules\Tests\Unit;

use IndianOpinion\FeedRules\Store\WpdbStorage;
use IndianOpinion\FeedRules\Tests\TestCase;

/**
 * Deleting a site of a network drops that site's recent-items table
 * (issue 14).
 */
final class SiteDeletionTest extends TestCase
{
    protected function tearDown(): void
    {
        global $wpdb;
        $wpdb = null;
        parent::tearDown();
    }

    public function testDeletedSitesTableIsAddedToCoresDropList(): void
    {
        global $wpdb;
        $wpdb = new \wpdb();
        // The main file runs once per process, and the hook table is reset between tests, so
        // check the registration in its source and then fire the filter as core does.
        $main = (string) file_get_contents(dirname(__DIR__, 2) . '/feed-rules.php');
        self::assertStringContainsString("add_filter('wpmu_drop_tables', [\\IndianOpinion\\FeedRules\\Store\\WpdbStorage::class, 'siteTables'], 10, 2);", $main);
        add_filter('wpmu_drop_tables', [WpdbStorage::class, 'siteTables'], 10, 2);
        $fired = apply_filters('wpmu_drop_tables', ['posts' => 'wp_4_posts'], 4);
        self::assertIsArray($fired);
        self::assertSame('wp_4_feed_rules_recent', $fired[WpdbStorage::TABLE]);

        $core = ['posts' => 'wp_4_posts', 'options' => 'wp_4_options'];
        $tables = WpdbStorage::siteTables($core, 4);
        self::assertSame('wp_4_feed_rules_recent', $tables[WpdbStorage::TABLE]);
        self::assertSame('wp_4_posts', $tables['posts']);
        self::assertNotContains('wp_feed_rules_recent', $tables, 'the main site table is never listed');
        self::assertNotContains('wp_2_feed_rules_recent', $tables, 'other sites are untouched');
    }

    public function testNothingIsAddedWithoutASite(): void
    {
        global $wpdb;
        $wpdb = new \wpdb();
        self::assertSame(['x'], WpdbStorage::siteTables(['x'], 0));
        self::assertSame('not an array', WpdbStorage::siteTables('not an array', 4));
    }
}
