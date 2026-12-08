<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDebugLogWidget;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionException;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpDebugLogWidget\ErrorLog;
use TheFrosty\WpDebugLogWidget\LogEntry;
use TheFrosty\WpDebugLogWidget\LogParser;
use Throwable;
use function admin_url;
use function function_exists;
use function method_exists;
use function network_home_url;
use function ob_get_clean;
use function ob_start;
use function parse_url;
use function sanitize_key;
use function set_current_screen;
use function strpos;
use function substr;
use function substr_count;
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
        $this->assertCount(11, $constants);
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
            '<strong>[08-Dec-2026 16:20:22 UTC]</strong> Email from',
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
     * Get the output of formatErrors().
     * @param LogEntry[] $entries
     * @param int $length
     * @param int $limit
     * @return string
     */
    private function getFormatErrorsOutput(array $entries, int $length, int $limit): string
    {
        $formatErrors = $this->reflection->getMethod('formatErrors');
        ob_start();
        $formatErrors->invoke($this->error_log, $entries, $length, $limit);

        return (string)ob_get_clean();
    }
}
