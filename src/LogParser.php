<?php

declare(strict_types=1);

namespace TheFrosty\WpDebugLogWidget;

use function array_map;
use function array_reverse;
use function array_sum;
use function array_values;
use function preg_match;
use function rtrim;
use function trim;

/**
 * Parses the lines of a debug log into entries.
 * A line starting with a `[dd-Mon-yyyy hh:mm:ss TZ]` timestamp starts a new entry; every line after it, up to the next
 * timestamp, belongs to that entry (stack traces, `thrown in`, multi-line custom messages).
 * @package TheFrosty\WpDebugLogWidget
 */
class LogParser
{

    /**
     * Matches `[08-Dec-2026 16:20:22 UTC] message`, capturing the timestamp and the message.
     * The timezone is optional, and can be an abbreviation (UTC), an identifier (America/Los_Angeles) or an offset.
     */
    public const string PATTERN_TIMESTAMP = '/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2}(?: [^\]]+)?)\]\s*(.*)$/';

    /**
     * Matches PHP's `PHP Fatal error:  message` prefix, capturing the error type and the message.
     */
    public const string PATTERN_PHP_ERROR = '/^PHP ([A-Za-z ]+?):\s+(.*)$/';

    /**
     * Parse log lines into entries, newest first, with identical entries collapsed into one.
     * A collapsed entry keeps the timestamp of its most recent occurrence and is ordered by it.
     * @param string[] $lines The log file lines (e.g. from `file()`), oldest first.
     * @return LogEntry[]
     */
    public function parse(array $lines): array
    {
        $entries = [];
        foreach ($this->group($lines) as $entry) {
            $key = $entry->getKey();
            if (isset($entries[$key])) {
                $entry = $this->merge($entries[$key], $entry);
                // Move it to the end, so its position reflects its most recent occurrence.
                unset($entries[$key]);
            }
            $entries[$key] = $entry;
        }

        return array_reverse(array_values($entries));
    }

    /**
     * Count how many times entries were logged in total (collapsed entries count each occurrence).
     * @param LogEntry[] $entries
     * @return int
     */
    public function countOccurrences(array $entries): int
    {
        return array_sum(array_map(static fn(LogEntry $entry): int => $entry->getCount(), $entries));
    }

    /**
     * Group log lines into entries, oldest first, without collapsing identical entries.
     * @param string[] $lines
     * @return LogEntry[]
     */
    public function group(array $lines): array
    {
        $entries = [];
        $current = null;
        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");
            if (trim($line) === '') {
                continue;
            }

            if (preg_match(self::PATTERN_TIMESTAMP, $line, $matches)) {
                if ($current !== null) {
                    $entries[] = $this->createEntry(...$current);
                }
                $current = [$matches[1], $matches[2], []];
                continue;
            }

            // A line before the first timestamp starts an entry with no timestamp.
            if ($current === null) {
                $current = [null, $line, []];
                continue;
            }

            $current[2][] = $line;
        }

        if ($current !== null) {
            $entries[] = $this->createEntry(...$current);
        }

        return $entries;
    }

    /**
     * Create an entry, splitting PHP's error type off the message.
     * @param string|null $timestamp
     * @param string $message
     * @param string[] $details
     * @return LogEntry
     */
    private function createEntry(?string $timestamp, string $message, array $details): LogEntry
    {
        $type = null;
        if (preg_match(self::PATTERN_PHP_ERROR, $message, $matches)) {
            [, $type, $message] = $matches;
        }

        return new LogEntry($timestamp, $type, $message, $details);
    }

    /**
     * Merge a newer occurrence into an existing entry.
     * @param LogEntry $existing
     * @param LogEntry $newer
     * @return LogEntry
     */
    private function merge(LogEntry $existing, LogEntry $newer): LogEntry
    {
        $existing->addOccurrence($newer->getTimestamp());

        return $existing;
    }
}
