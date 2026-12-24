<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDebugLogWidget;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use DateTimeZone;
use ReflectionException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpDebugLogWidget\ErrorLog;
use TheFrosty\WpDebugLogWidget\LogEntry;
use TheFrosty\WpDebugLogWidget\LogParser;
use Throwable;
use function add_filter;
use function admin_url;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function method_exists;
use function network_home_url;
use function ob_get_clean;
use function ob_start;
use function parse_url;
use function remove_filter;
use function sanitize_key;
use function set_current_screen;
use function sprintf;
use function str_repeat;
use function strpos;
use function substr;
use function substr_count;
use function sys_get_temp_dir;
use function update_option;
use function tempnam;
use function unlink;
use function wp_create_nonce;
use function wp_delete_user;
use function wp_generate_password;
use function wp_insert_user;
use function wp_json_encode;
use function wp_set_current_user;
use const PHP_URL_HOST;

/**
 * Class ErrorLogTest
 * @package TheFrosty\Tests\WpDebugLogWidget
 */
#[CoversClass(ErrorLog::class)]
#[UsesClass(LogParser::class)]
#[UsesClass(LogEntry::class)]
class ErrorLogTest extends TestCase
{

    /**
     * @var ErrorLog $error_log
     */
    private ErrorLog $error_log;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->error_log = new ErrorLog();
        $this->error_log->setPlugin($this->plugin);
        $this->error_log->setRequest(Request::createFromGlobals());
        $this->reflection = $this->getReflection($this->error_log);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($this->error_log);
        parent::tearDown();
    }

    /**
     * Test class has constants.
     */
    public function testConstants(): void
    {
        $constants = $this->getClassConstants();
        $this->assertNotEmpty($constants);
        $this->assertCount(12, $constants);
    }

    /**
     * Test addHooks().
     */
    public function testAddHooks(): void
    {
        $provider = $this->getMockProvider(ErrorLog::class);
        $provider->expects($this->exactly(5))
            ->method(self::METHOD_ADD_FILTER)
            ->willReturn(true);
        /** @var ErrorLog $provider */
        $provider->addHooks();
    }

    /**
     * Test getDomain().
     */
    public function testGetDomain(): void
    {
        $this->assertTrue(method_exists($this->error_log, 'getDomain'));
        $actual = $this->error_log->getDomain();
        $this->assertIsString($actual);
        $this->assertStringContainsString(sanitize_key(parse_url(network_home_url(), PHP_URL_HOST)), $actual);
    }

    /**
     * Test getLogFileName().
     */
    public function testGetLogFileName(): void
    {
        $this->assertTrue(method_exists($this->error_log, 'getLogFileName'));
        $actual = $this->error_log->getLogFileName();
        $this->assertIsString($actual);
        $this->assertStringContainsString('debug.log', $actual);
    }

    /**
     * Test currentUserCan().
     */
    public function testCurrentUserCan(): void
    {
        $this->assertTrue(method_exists($this->error_log, 'currentUserCan'));
        $actual = $this->error_log->currentUserCan();
        $this->assertIsBool($actual);
    }

    /**
     * Test maybeRedirect().
     */
    public function testMaybeRedirect(): void
    {
        $this->assertTrue(method_exists($this->error_log, 'maybeRedirect'));

        try {
            $maybeRedirect = $this->reflection->getMethod('maybeRedirect');
            $this->assertNull($maybeRedirect->invoke($this->error_log));
        } catch (Throwable $throwable) {
            $this->assertInstanceOf(ReflectionException::class, $throwable);
        }
    }

    /**
     * A user without access can't clear the log file, even with a valid nonce.
     */
    public function testWpDebugLogClearRequiresPermission(): void
    {
        $filename = (string)tempnam(sys_get_temp_dir(), 'debug-log');
        file_put_contents($filename, 'PHP Warning: test');
        $user_id = wp_insert_user([
            'user_login' => 'log-subscriber',
            'user_pass' => wp_generate_password(),
            'user_email' => 'log-subscriber@example.org',
            'role' => 'subscriber',
        ]);
        $this->assertIsInt($user_id);
        wp_set_current_user($user_id);

        $log_file = static fn(): string => $filename;
        $die_handler = static fn(): callable => static function (): never {
            throw new RuntimeException('died');
        };
        add_filter(ErrorLog::TAG_LOG_FILE, $log_file);
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $die_handler);
        $_REQUEST['nonce'] = wp_create_nonce(ErrorLog::ACTION);

        ob_start();
        try {
            $this->reflection->getMethod('wpDebugLogClear')->invoke($this->error_log);
        } catch (RuntimeException) {
            // `wp_send_json_error()` ends the request.
        } finally {
            $output = (string)ob_get_clean();
            unset($_REQUEST['nonce']);
            remove_filter(ErrorLog::TAG_LOG_FILE, $log_file);
            remove_filter('wp_doing_ajax', '__return_true');
            remove_filter('wp_die_ajax_handler', $die_handler);
            wp_set_current_user(0);
            wp_delete_user($user_id);
        }

        $this->assertStringContainsString('"success":false', $output);
        $this->assertSame('PHP Warning: test', file_get_contents($filename));
        unlink($filename);
    }

    /**
     * Test addDashboardWidget().
     */
    public function testAddDashboardWidget(): void
    {
        $this->assertTrue(method_exists($this->error_log, 'addDashboardWidget'));

        try {
            wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
            set_current_screen('dashboard');
            $this->go_to(admin_url());
            /** Load WordPress dashboard API */
            if (!function_exists('\wp_add_dashboard_widget')) {
                require_once \ABSPATH . 'wp-admin/includes/dashboard.php';
            }
            global $wp_meta_boxes;
            $addDashboardWidget = $this->reflection->getMethod('addDashboardWidget');
            $this->assertNull($addDashboardWidget->invoke($this->error_log));
            $this->assertTrue(strpos(wp_json_encode($wp_meta_boxes), $this->error_log->getDomain()) > 0);
        } catch (Throwable) {
        }
    }

    /**
     * Test dashboardHandler().
     */
    public function testDashboardHandler(): void
    {
        $this->assertTrue(method_exists($this->error_log, 'dashboardHandler'));

        try {
            $dashboardHandler = $this->reflection->getMethod('dashboardHandler');
            ob_start();
            $dashboardHandler->invoke($this->error_log);
            $actual = ob_get_clean();
            $this->assertNotEmpty($actual);
        } catch (Throwable $throwable) {
            $this->assertInstanceOf(ReflectionException::class, $throwable);
        }
    }

    /**
     * Test formatErrors().
     */
    public function testFormatErrors(): void
    {
        $this->assertTrue(method_exists($this->error_log, 'formatErrors'));

        try {
            $formatErrors = $this->reflection->getMethod('formatErrors');
            ob_start();
            $formatErrors->invoke($this->error_log, [], 1, 1);
            $actual = ob_get_clean();
            $this->assertNotEmpty($actual);
        } catch (Throwable $throwable) {
            $this->assertInstanceOf(ReflectionException::class, $throwable);
        }
    }

    /**
     * Test formatErrors() renders multi-line entries in order, with their type, repeat count and stack trace.
     */
    public function testFormatErrorsMultiLineLog(): void
    {
        $parser = new LogParser();
        $entries = $parser->parse(LogParserTest::getLogLines(LogParserTest::LOG_MULTI_LINE));
        $actual = $this->getFormatErrorsOutput($entries, 300, 100);

        $this->assertSame(5, substr_count($actual, '<li '));
        $this->assertSame(4, substr_count($actual, 'Fatal error:</span>'));
        $this->assertSame(4, substr_count($actual, '(logged 2 times)'));
        $this->assertSame(5, substr_count($actual, '<pre '));
        // The newest entry comes first, with its detail lines kept in order below it.
        $this->assertStringStartsWith(
            '<strong>[08-Dec-2026 16:20:22 UTC]</strong></time> Email from',
            substr($actual, strpos($actual, '<strong>'))
        );
        $this->assertStringContainsString(
            "Stack trace:\n#0 {main}\n  thrown in /sites/frosty.golf/files/wp-settings.php on line 34</pre>",
            $actual
        );
        $this->assertStringNotContainsString('More than', $actual);
    }

    /**
     * Test formatErrors() collapses repeated entries, and limits the number of entries shown.
     */
    public function testFormatErrorsSingleLineLog(): void
    {
        $parser = new LogParser();
        $entries = $parser->parse(LogParserTest::getLogLines(LogParserTest::LOG_SINGLE_LINE));

        $actual = $this->getFormatErrorsOutput($entries, 300, 100);
        $this->assertSame(2, substr_count($actual, '<li '));
        $this->assertStringContainsString('Deprecated:</span>', $actual);
        $this->assertStringContainsString('(logged 159 times)', $actual);
        $this->assertStringContainsString('Warning:</span>', $actual);
        $this->assertStringContainsString('(logged 3 times)', $actual);
        $this->assertStringNotContainsString('<pre ', $actual);

        $actual = $this->getFormatErrorsOutput($entries, 20, 1);
        $this->assertStringContainsString('Using null as an arr [...]', $actual);
        $this->assertStringNotContainsString('Warning:</span>', $actual);
        $this->assertStringContainsString('More than 1 errors in log...', $actual);
    }

    /**
     * Test formatErrors() escapes the log contents.
     */
    public function testFormatErrorsEscapesHtml(): void
    {
        $parser = new LogParser();
        $entries = $parser->parse([
            "[08-Dec-2026 16:11:25 UTC] <script>alert('message')</script>\n",
            "<img src=x onerror=alert('detail')>\n",
        ]);
        $actual = $this->getFormatErrorsOutput($entries, 300, 100);

        $this->assertStringNotContainsString('<script>', $actual);
        $this->assertStringNotContainsString('<img', $actual);
        $this->assertStringContainsString('&lt;script&gt;', $actual);
        $this->assertStringContainsString('&lt;img src=x', $actual);
    }

    /**
     * Test formatErrors() doesn't truncate in the full view (a null length), so it has no "View full entry" links.
     */
    public function testFormatErrorsFullViewDoesNotTruncate(): void
    {
        $message = str_repeat('a', 2000);
        $detail = str_repeat('b', 2000);
        $parser = new LogParser();
        $entries = $parser->parse(["[08-Dec-2026 16:11:25 UTC] PHP Warning:  {$message}\n", "{$detail}\n"]);
        $actual = $this->getFormatErrorsOutput($entries, null, 10000);

        $this->assertStringContainsString($message, $actual);
        $this->assertStringContainsString($detail, $actual);
        $this->assertStringNotContainsString('[...]', $actual);
        $this->assertStringNotContainsString('View full entry', $actual);
        $this->assertStringContainsString(sprintf('id="%s-%s"', ErrorLog::KEY, $entries[0]->getKey()), $actual);
    }

    /**
     * Test formatErrors() links a truncated entry to the same entry in the full view.
     */
    public function testFormatErrorsLinksTruncatedEntries(): void
    {
        $parser = new LogParser();
        $entries = $parser->parse(LogParserTest::getLogLines(LogParserTest::LOG_MULTI_LINE));

        // Nothing is cut at 300 characters: no links.
        $actual = $this->getFormatErrorsOutput($entries, 300, 100);
        $this->assertStringNotContainsString('View full entry', $actual);

        // Every entry is cut at 20 characters: one link each, to its own ID in the full view.
        $actual = $this->getFormatErrorsOutput($entries, 20, 100);
        $this->assertSame(5, substr_count($actual, 'View full entry'));
        foreach ($entries as $entry) {
            $id = sprintf('%s-%s', ErrorLog::KEY, $entry->getKey());
            $this->assertStringContainsString(sprintf('<li id="%s"', $id), $actual);
            $this->assertStringContainsString('#' . $id . '"', $actual);
        }
        $this->assertSame(5, substr_count($actual, sprintf('%s=%s', ErrorLog::KEY, ErrorLog::ARG_VIEW)));
        $this->assertSame(5, substr_count($actual, ErrorLog::NONCE . '='));
    }

    /**
     * Test validateLogFile() accepts a readable log, and throws for a missing one.
     */
    public function testValidateLogFile(): void
    {
        $validateLogFile = $this->reflection->getMethod('validateLogFile');
        $this->assertNull(
            $validateLogFile->invoke($this->error_log, dirname(__DIR__) . '/assets/' . LogParserTest::LOG_MULTI_LINE)
        );

        $this->expectException(RuntimeException::class);
        $validateLogFile->invoke($this->error_log, dirname(__DIR__) . '/assets/does-not-exist.log');
    }

    /**
     * Test formatErrors() shows timestamps in the site's timezone, keeping the logged timestamp in the title.
     */
    public function testFormatErrorsConvertsToSiteTimezone(): void
    {
        update_option('timezone_string', 'America/Los_Angeles');
        $actual = $this->getFormatErrorsOutput($this->getTimezoneEntries(), 300, 100);

        $this->assertStringContainsString('<strong>[22-Dec-2026 18:59:36 PST]</strong>', $actual);
        $this->assertStringContainsString('datetime="2026-12-23T02:59:36+00:00"', $actual);
        $this->assertStringContainsString('title="Logged as 23-Dec-2026 02:59:36 UTC"', $actual);
        // A timestamp logged in another timezone is converted too.
        $this->assertStringContainsString('<strong>[08-Dec-2026 16:11:25 PST]</strong>', $actual);
        $this->assertStringContainsString('datetime="2026-12-09T03:11:25+03:00"', $actual);
    }

    /**
     * Test formatErrors() shows UTC (not "+00:00") for a site set to UTC+0, the WordPress default.
     */
    public function testFormatErrorsSiteTimezoneUtcOffset(): void
    {
        update_option('timezone_string', '');
        update_option('gmt_offset', 0);
        $actual = $this->getFormatErrorsOutput($this->getTimezoneEntries(), 300, 100);

        $this->assertStringContainsString('<strong>[23-Dec-2026 02:59:36 UTC]</strong>', $actual);
        $this->assertStringContainsString('<strong>[09-Dec-2026 00:11:25 UTC]</strong>', $actual);
        $this->assertStringNotContainsString('+00:00]', $actual);
    }

    /**
     * Test the timezone filter: another timezone, or null to show timestamps as logged.
     */
    public function testFormatErrorsTimezoneFilter(): void
    {
        $tokyo = static fn(): DateTimeZone => new DateTimeZone('Asia/Tokyo');
        add_filter(ErrorLog::TAG_TIMEZONE, $tokyo);
        $actual = $this->getFormatErrorsOutput($this->getTimezoneEntries(), 300, 100);
        remove_filter(ErrorLog::TAG_TIMEZONE, $tokyo);
        $this->assertStringContainsString('<strong>[23-Dec-2026 11:59:36 JST]</strong>', $actual);

        add_filter(ErrorLog::TAG_TIMEZONE, '__return_null');
        $actual = $this->getFormatErrorsOutput($this->getTimezoneEntries(), 300, 100);
        remove_filter(ErrorLog::TAG_TIMEZONE, '__return_null');
        $this->assertStringContainsString('<strong>[23-Dec-2026 02:59:36 UTC]</strong>', $actual);
        $this->assertStringContainsString('<strong>[09-Dec-2026 03:11:25 Europe/Moscow]</strong>', $actual);
        $this->assertStringNotContainsString('<time', $actual);
    }

    /**
     * Two entries for the timezone tests: one logged in UTC, one in Europe/Moscow (UTC+3).
     * @return LogEntry[]
     */
    private function getTimezoneEntries(): array
    {
        $parser = new LogParser();

        return $parser->parse([
            "[09-Dec-2026 03:11:25 Europe/Moscow] PHP Notice:  Logged in Moscow\n",
            "[23-Dec-2026 02:59:36 UTC] PHP Warning:  Logged in UTC\n",
        ]);
    }

    /**
     * Get the output of formatErrors().
     * @param LogEntry[] $entries
     * @param int|null $length
     * @param int $limit
     * @return string
     */
    private function getFormatErrorsOutput(array $entries, ?int $length, int $limit): string
    {
        $formatErrors = $this->reflection->getMethod('formatErrors');
        ob_start();
        $formatErrors->invoke($this->error_log, $entries, $length, $limit);

        return (string)ob_get_clean();
    }
}
