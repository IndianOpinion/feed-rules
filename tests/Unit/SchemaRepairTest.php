<?php

declare(strict_types=1);

namespace IndianOpinion\FeedRules\Tests\Unit;

use IndianOpinion\FeedRules\Exception\StoreUnavailableException;
use IndianOpinion\FeedRules\Store\WpdbStorage;
use IndianOpinion\FeedRules\Tests\TestCase;

/**
 * The recent-items table gets a schema version, and a missing column is
 * added back before the version is stamped (issue 17).
 */
final class SchemaRepairTest extends TestCase
{
    private function tableWithout(string $column): \wpdb
    {
        $db = new \wpdb();
        $db->tableExists = true;
        $db->columns = array_values(array_diff(array_keys(WpdbStorage::COLUMNS), [$column]));
        return $db;
    }

    public function testMissingColumnIsAddedBackAndVersionStamped(): void
    {
        $db = $this->tableWithout('source_key');
        (new WpdbStorage($db))->ensure();
        self::assertContains('source_key', (array) $db->columns);
        self::assertContains("ALTER TABLE wp_feed_rules_recent ADD COLUMN source_key varchar(191) NOT NULL DEFAULT ''", $db->queries);
        self::assertSame(WpdbStorage::SCHEMA_VERSION, get_option(WpdbStorage::SCHEMA_OPTION));
    }

    public function testFailedRepairIsNotStampedAndIsRetried(): void
    {
        $db = $this->tableWithout('source_key');
        $db->canAlter = false;
        try {
            (new WpdbStorage($db))->ensure();
            self::fail('a table missing a column is not available');
        } catch (StoreUnavailableException $e) {
            self::assertStringContainsString('source_key', $e->getMessage());
        }
        self::assertFalse(get_option(WpdbStorage::SCHEMA_OPTION), 'no version stamped');

        $db->canAlter = true;
        (new WpdbStorage($db))->ensure();
        self::assertContains('source_key', (array) $db->columns, 'the next healthy request repairs it');
        self::assertSame(WpdbStorage::SCHEMA_VERSION, get_option(WpdbStorage::SCHEMA_OPTION));
    }

    public function testCurrentVersionSkipsTheColumnCheck(): void
    {
        update_option(WpdbStorage::SCHEMA_OPTION, WpdbStorage::SCHEMA_VERSION);
        $db = new \wpdb();
        $db->tableExists = true;
        (new WpdbStorage($db))->ensure();
        self::assertSame([], array_filter($db->queries, static fn (string $q): bool => str_starts_with($q, 'SHOW COLUMNS')));
    }

    public function testNewTableIsVerifiedAndStamped(): void
    {
        $db = new \wpdb();
        (new WpdbStorage($db))->ensure();
        self::assertTrue($db->tableExists);
        self::assertSame(WpdbStorage::SCHEMA_VERSION, get_option(WpdbStorage::SCHEMA_OPTION));
    }

    public function testColumnListMatchesTheCreateStatement(): void
    {
        $sql = (new WpdbStorage(new \wpdb()))->createSql();
        foreach (WpdbStorage::COLUMNS as $name => $definition) {
            self::assertStringContainsString($name . ' ' . $definition . ',', $sql);
        }
        self::assertSame(count(WpdbStorage::COLUMNS), preg_match_all('/^\s+[a-z_]+ (?:bigint|varchar|char|text|tinyint|longtext)/m', $sql));
    }

    public function testDropRemovesTheVersion(): void
    {
        update_option(WpdbStorage::SCHEMA_OPTION, WpdbStorage::SCHEMA_VERSION);
        (new WpdbStorage(new \wpdb()))->drop();
        self::assertFalse(get_option(WpdbStorage::SCHEMA_OPTION));
    }
}
