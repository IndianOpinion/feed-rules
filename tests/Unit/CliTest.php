<?php

declare(strict_types=1);

namespace IndianOpinion\FeedRules\Tests\Unit;

use IndianOpinion\FeedRules\Cli\Command;
use IndianOpinion\FeedRules\Plugin;
use IndianOpinion\FeedRules\RuleSet;
use IndianOpinion\FeedRules\Tests\TestCase;

final class CliTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        \WP_CLI::$lines = [];
        global $wpdb;
        $wpdb = new \wpdb();
        $this->dir = sys_get_temp_dir() . '/feed-rules-cli-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
        global $wpdb;
        $wpdb = null;
        parent::tearDown();
    }

    public function testExportImportDryRunAndListAndStatus(): void
    {
        $plugin = Plugin::instance();
        $cli = new Command($plugin);
        $file = $this->dir . '/rules.json';
        file_put_contents($file, (string) json_encode((new RuleSet([self::rule('exclude', [self::kw('x')], ['id' => 'rcli', 'name' => 'CLI rule'])]))->toArray()));

        $cli->import([$file], ['dry-run' => true]);
        self::assertSame('Success: Dry run: would import 1 rule(s).', end(\WP_CLI::$lines));
        self::assertSame([], $plugin->repository()->load()->rules);

        $cli->import([$file], []);
        $plugin->repository()->forget();
        self::assertNotNull($plugin->repository()->load()->find('rcli'));

        $cli->list_([], ['format' => 'json']);
        self::assertStringContainsString('"name": "CLI rule"', (string) end(\WP_CLI::$lines));

        $out = $this->dir . '/out.json';
        $cli->export([$out], []);
        self::assertStringContainsString('rcli', (string) file_get_contents($out));

        $cli->status([], []);
        self::assertContains('Global switch: on', \WP_CLI::$lines);
        self::assertContains('Rules: 1 live, 0 test, 0 off', \WP_CLI::$lines);

        $cli->test(['missing'], []);
        self::assertStringStartsWith('Error:', (string) end(\WP_CLI::$lines));
        $cli->test(['all'], ['format' => 'csv']);
        self::assertStringStartsWith('Title,Source', (string) end(\WP_CLI::$lines));

        $cli->reset_errors([], []);
        self::assertSame('Success: Error badges cleared.', end(\WP_CLI::$lines));

        $cli->run_feeds([], []);
        self::assertStringStartsWith('Success: Inserted 0', (string) end(\WP_CLI::$lines));
    }
    public function testResetErrorsRefusesAnUnknownRuleId(): void
    {
        $plugin = Plugin::instance();
        $cli = new Command($plugin);
        $file = $this->dir . '/rules.json';
        file_put_contents($file, (string) json_encode((new RuleSet([self::rule('exclude', [self::kw('x')], ['id' => 'rreal', 'name' => 'Real'])]))->toArray()));
        $cli->import([$file], []);
        $plugin->repository()->forget();

        \WP_CLI::$lines = [];
        $cli->reset_errors(['no-such'], []);
        self::assertSame(['Error: No rule with id "no-such".'], \WP_CLI::$lines, 'issue 9');

        $cli->reset_errors(['rreal'], []);
        self::assertSame('Success: Error badges cleared for rule "rreal".', end(\WP_CLI::$lines));

        $cli->reset_errors([], []);
        self::assertSame('Success: Error badges cleared.', end(\WP_CLI::$lines));
    }

    public function testResetErrorsClearsALeftoverBadgeOfADeletedRule(): void
    {
        $plugin = Plugin::instance();
        $plugin->counters()->error('gone', 'boom');
        $plugin->counters()->flush();
        self::assertNotSame([], $plugin->counters()->ruleInfo('gone'));

        \WP_CLI::$lines = [];
        (new Command($plugin))->reset_errors(['gone'], []);
        self::assertSame('Success: Error badges cleared for rule "gone".', end(\WP_CLI::$lines));
        self::assertNotContains('gone', $plugin->counters()->rulesWithErrors());
    }
}
