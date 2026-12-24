<?php

declare(strict_types=1);

namespace TheFrosty\WpDebugLogWidget;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use function implode;
use function md5;

/**
 * One entry in the debug log: a timestamped line plus any lines that follow it (stack traces, mail bodies, etc.).
 * Identical entries are collapsed into one, with the count holding how many times it was logged.
 * @package TheFrosty\WpDebugLogWidget
 */
final class LogEntry
{

    /** The date format PHP writes log timestamps in (e.g. `23-Dec-2026 02:59:36 UTC`). */
    public const string TIMESTAMP_FORMAT = 'd-M-Y H:i:s T';

    /** The timezone of a logged timestamp that doesn't name one. */
    public const string TIMEZONE_DEFAULT = 'UTC';
    public const string TYPE_DEPRECATED = 'Deprecated';
    public const string TYPE_FATAL_ERROR = 'Fatal error';
    public const string TYPE_NOTICE = 'Notice';
    public const string TYPE_PARSE_ERROR = 'Parse error';
    public const string TYPE_WARNING = 'Warning';

    /**
     * LogEntry constructor.
     * @param string|null $timestamp The timestamp of the (most recent) occurrence, without brackets.
     * @param string|null $type The PHP error type (e.g. "Fatal error"), or null for a custom message.
     * @param string $message The first line, without the timestamp and PHP error type prefix.
     * @param string[] $details The lines logged after the first line.
     * @param int $count How many times this entry was logged.
     */
    public function __construct(
        private ?string $timestamp,
        private readonly ?string $type,
        private readonly string $message,
        private readonly array $details = [],
        private int $count = 1
    ) {
    }

    /**
     * The timestamp of the most recent occurrence.
     * @return string|null
     */
    public function getTimestamp(): ?string
    {
        return $this->timestamp;
    }

    /**
     * The timestamp of the most recent occurrence as a date, in the timezone it was logged in.
     * @return DateTimeImmutable|null Null when there's no timestamp, or it can't be parsed.
     */
    public function getDateTime(): ?DateTimeImmutable
    {
        if ($this->timestamp === null) {
            return null;
        }

        try {
            // A timezone in the timestamp (UTC, America/Los_Angeles, +02:00) takes precedence over the default.
            return new DateTimeImmutable($this->timestamp, new DateTimeZone(self::TIMEZONE_DEFAULT));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The PHP error type (e.g. "Fatal error"), or null for a custom message.
     * @return string|null
     */
    public function getType(): ?string
    {
        return $this->type;
    }

    /**
     * The first line, without the timestamp and PHP error type prefix.
     * @return string
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * The lines logged after the first line.
     * @return string[]
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * How many times this entry was logged.
     * @return int
     */
    public function getCount(): int
    {
        return $this->count;
    }

    /**
     * Key used to find identical entries (everything except the timestamp).
     * @return string
     */
    public function getKey(): string
    {
        return md5(implode("\n", [$this->type ?? '', $this->message, ...$this->details]));
    }

    /**
     * Record another occurrence of this entry.
     * @param string|null $timestamp The timestamp of the newer occurrence.
     */
    public function addOccurrence(?string $timestamp): void
    {
        $this->count++;
        $this->timestamp = $timestamp ?? $this->timestamp;
    }
}
