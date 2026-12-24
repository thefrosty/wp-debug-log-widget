<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDebugLogWidget;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\WpDebugLogWidget\LogEntry;
use TheFrosty\WpDebugLogWidget\LogParser;
use function array_map;
use function dirname;
use function file;
use const DATE_ATOM;

/**
 * Class LogParserTest
 * @package TheFrosty\Tests\WpDebugLogWidget
 */
#[CoversClass(LogParser::class)]
#[CoversClass(LogEntry::class)]
class LogParserTest extends TestCase
{

    /** A log of single-line entries, most of them repeated. */
    public const string LOG_SINGLE_LINE = 'debug.log';

    /** A log of multi-line entries: fatal errors with stack traces, and a custom multi-line message. */
    public const string LOG_MULTI_LINE = 'debug-2.log';

    private LogParser $parser;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->parser = new LogParser();
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($this->parser);
        parent::tearDown();
    }

    /**
     * Get the lines of a test log in tests/assets.
     * @param string $filename
     * @return string[]
     */
    public static function getLogLines(string $filename): array
    {
        return file(dirname(__DIR__) . '/assets/' . $filename);
    }

    /**
     * Test group() keeps the lines after a timestamped line (stack traces) in the same entry.
     */
    public function testGroupMultiLineEntries(): void
    {
        $entries = $this->parser->group(self::getLogLines(self::LOG_MULTI_LINE));
        $this->assertCount(9, $entries);

        $first = $entries[0];
        $this->assertSame('03-Dec-2026 18:00:24 UTC', $first->getTimestamp());
        $this->assertSame(LogEntry::TYPE_FATAL_ERROR, $first->getType());
        $this->assertSame(
            'Uncaught Error: Undefined constant "ABSPATH" in /sites/frosty.golf/files/wp-settings.php:34',
            $first->getMessage()
        );
        $this->assertSame(
            [
                'Stack trace:',
                '#0 {main}',
                '  thrown in /sites/frosty.golf/files/wp-settings.php on line 34',
            ],
            $first->getDetails()
        );

        // A custom (non PHP error) message keeps all of its lines, and has no type.
        $last = $entries[8];
        $this->assertSame('08-Dec-2026 16:20:22 UTC', $last->getTimestamp());
        $this->assertNull($last->getType());
        $this->assertSame('Email from TheFrosty\WpLoginLocker\WpMail\WpMail failed to send.', $last->getMessage());
        $this->assertSame(
            [
                'Send time: December 8 2026 08:20:22',
                'To: austin@example.co',
                'Subject: Your login link for @FrostyGolfs',
            ],
            $last->getDetails()
        );
    }

    /**
     * Test parse() collapses identical multi-line entries and orders them newest first.
     */
    public function testParseMultiLineLog(): void
    {
        $entries = $this->parser->parse(self::getLogLines(self::LOG_MULTI_LINE));
        $this->assertCount(5, $entries);
        $this->assertSame(9, $this->parser->countOccurrences($entries));

        $this->assertSame(
            [
                ['08-Dec-2026 16:20:22 UTC', null, 1],
                ['05-Dec-2026 06:04:58 UTC', LogEntry::TYPE_FATAL_ERROR, 2],
                ['05-Dec-2026 06:04:58 UTC', LogEntry::TYPE_FATAL_ERROR, 2],
                ['05-Dec-2026 06:04:58 UTC', LogEntry::TYPE_FATAL_ERROR, 2],
                ['05-Dec-2026 06:04:57 UTC', LogEntry::TYPE_FATAL_ERROR, 2],
            ],
            array_map(
                static fn(LogEntry $entry): array => [$entry->getTimestamp(), $entry->getType(), $entry->getCount()],
                $entries
            )
        );
        $this->assertStringContainsString('blocks/search.php:240', $entries[1]->getMessage());
        $this->assertStringContainsString('blocks/rss.php:145', $entries[2]->getMessage());
        $this->assertStringContainsString('blocks/latest-posts.php:283', $entries[3]->getMessage());
        $this->assertStringContainsString('"ABSPATH"', $entries[4]->getMessage());
    }

    /**
     * Test parse() collapses repeated single-line entries, keeping the most recent timestamp.
     */
    public function testParseSingleLineLog(): void
    {
        $lines = self::getLogLines(self::LOG_SINGLE_LINE);
        $this->assertCount(162, $this->parser->group($lines));

        $entries = $this->parser->parse($lines);
        $this->assertCount(2, $entries);
        $this->assertSame(162, $this->parser->countOccurrences($entries));

        [$deprecated, $warning] = $entries;
        $this->assertSame(LogEntry::TYPE_DEPRECATED, $deprecated->getType());
        $this->assertSame(159, $deprecated->getCount());
        $this->assertSame('08-Dec-2026 16:11:25 UTC', $deprecated->getTimestamp());
        $this->assertStringStartsWith('Using null as an array offset is deprecated', $deprecated->getMessage());
        $this->assertSame([], $deprecated->getDetails());

        $this->assertSame(LogEntry::TYPE_WARNING, $warning->getType());
        $this->assertSame(3, $warning->getCount());
        $this->assertSame('08-Dec-2026 16:11:25 UTC', $warning->getTimestamp());
        $this->assertStringStartsWith('mysqli_real_connect(): (HY000/2002)', $warning->getMessage());
    }

    /**
     * Test parse() with lines before the first timestamp, blank lines and an empty log.
     */
    public function testParseEdgeCases(): void
    {
        $this->assertSame([], $this->parser->parse([]));
        $this->assertSame(0, $this->parser->countOccurrences([]));

        $entries = $this->parser->parse([
            "orphan line\n",
            "\n",
            "[08-Dec-2026 16:11:25 America/Los_Angeles] PHP Notice:  Undefined index: foo in /a.php on line 1\r\n",
        ]);
        $this->assertCount(2, $entries);

        $this->assertSame('08-Dec-2026 16:11:25 America/Los_Angeles', $entries[0]->getTimestamp());
        $this->assertSame(LogEntry::TYPE_NOTICE, $entries[0]->getType());
        $this->assertSame('Undefined index: foo in /a.php on line 1', $entries[0]->getMessage());

        $this->assertNull($entries[1]->getTimestamp());
        $this->assertNull($entries[1]->getType());
        $this->assertSame('orphan line', $entries[1]->getMessage());
    }

    /**
     * Test LogEntry::getDateTime() parses the logged timestamp in its own timezone.
     */
    public function testGetDateTime(): void
    {
        // A line before the first timestamp is its own entry, with no timestamp.
        $entries = $this->parser->parse([
            "orphan line without a timestamp\n",
            "[08-Dec-2026 16:11:25 America/Los_Angeles] PHP Notice:  Los Angeles\n",
            "[23-Dec-2026 02:59:36 UTC] PHP Notice:  UTC\n",
        ]);
        $this->assertCount(3, $entries);

        $this->assertSame('2026-12-23T02:59:36+00:00', $entries[0]->getDateTime()?->format(DATE_ATOM));
        $this->assertSame('2026-12-08T16:11:25-08:00', $entries[1]->getDateTime()?->format(DATE_ATOM));
        $this->assertNull($entries[2]->getDateTime());

        // A timestamp that can't be parsed.
        $entry = new LogEntry('not a date', null, 'message');
        $this->assertNull($entry->getDateTime());
    }
}
