<?php

declare(strict_types=1);

namespace IndianOpinion\FeedRules\Tests\Unit;

use IndianOpinion\FeedRules\Adapter\CoreFeedAdapter;
use IndianOpinion\FeedRules\Plugin;
use IndianOpinion\FeedRules\Tests\TestCase;

/**
 * The core-feed cron events carry the interval as an argument, so clearing
 * them must not depend on the arguments (issue 10).
 */
final class CronCleanupTest extends TestCase
{
    private function scheduleBoth(): void
    {
        wp_schedule_event(1000, 'hourly', CoreFeedAdapter::CRON_HOOK, ['hourly']);
        wp_schedule_event(1000, 'daily', CoreFeedAdapter::CRON_HOOK, ['daily']);
        self::assertNotFalse(wp_next_scheduled(CoreFeedAdapter::CRON_HOOK, ['hourly']));
    }

    public function testDeactivationRemovesEveryIntervalEvent(): void
    {
        $this->scheduleBoth();
        Plugin::deactivate();
        self::assertFalse(wp_next_scheduled(CoreFeedAdapter::CRON_HOOK, ['hourly']));
        self::assertFalse(wp_next_scheduled(CoreFeedAdapter::CRON_HOOK, ['daily']));
    }

    public function testUninstallRemovesEveryIntervalEvent(): void
    {
        $this->scheduleBoth();
        if (!defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', 'feed-rules/feed-rules.php');
        }
        require dirname(__DIR__, 2) . '/uninstall.php';
        self::assertFalse(wp_next_scheduled(CoreFeedAdapter::CRON_HOOK, ['hourly']));
        self::assertFalse(wp_next_scheduled(CoreFeedAdapter::CRON_HOOK, ['daily']));
    }
}
