<?php

declare(strict_types=1);

namespace TheFrosty\WpDebugLogWidget;

use RuntimeException;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\WpAdmin\Capabilities;
use function _n;
use function add_query_arg;
use function admin_url;
use function apply_filters;
use function array_map;
use function array_slice;
use function check_ajax_referer;
use function count;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_url;
use function fclose;
use function file;
use function file_exists;
use function filesize;
use function fopen;
use function get_current_user_id;
use function getenv;
use function implode;
use function is_file;
use function is_readable;
use function is_resource;
use function is_super_admin;
use function mb_strlen;
use function mb_substr;
use function network_home_url;
use function number_format_i18n;
use function parse_url;
use function preg_match;
use function printf;
use function remove_query_arg;
use function round;
use function sanitize_key;
use function sprintf;
use function strip_tags;
use function strtolower;
use function wp_add_dashboard_widget;
use function wp_add_inline_script;
use function wp_create_nonce;
use function wp_die;
use function wp_enqueue_script;
use function wp_nonce_url;
use function wp_register_script;
use function wp_safe_redirect;
use function wp_send_json_error;
use function wp_send_json_success;
use function wp_verify_nonce;
use const PHP_EOL;
use const PHP_URL_HOST;
use const WP_CONTENT_DIR;
use const WP_MEMORY_LIMIT;

/**
 * Class ErrorLog
 * @package TheFrosty\WpDebugLogWidget
 *
 * phpcs:disable SlevomatCodingStandard.Files.TypeNameMatchesFileName.NoMatchBetweenTypeNameAndFileName
 * phpcs:disable SlevomatCodingStandard.TypeHints.PropertyTypeHint.MissingNativeTypeHint
 */
class ErrorLog extends AbstractHookProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait;

    public const string ACTION_LOG_CLEARED = 'log_cleared';
    public const string ARG_ACTION = 'wpdebugaction';
    public const string ARG_CLEAR = 'clear';
    public const string ARG_VIEW = 'view';
    public const string TAG_CURRENT_USER_CAN = 'thefrosty/wp_debug_log_widget/current_user_can';
    public const string TAG_LOG_FILE = 'thefrosty/wp_debug_log_widget/filename';
    public const string TAG_LOG_FILE_LIMIT = 'thefrosty/wp_debug_log_widget/file_limit';
    public const string TAG_LOG_FILE_LENGTH = 'thefrosty/wp_debug_log_widget/file_length';
    public const ACTION = self::class;
    public const string KEY = 'wpdebuglog';
    public const string NONCE = '_wpdebuglog_nonce';

    /**
     * Domain (host).
     * @var string $domain
     */
    private string $domain;

    /**
     * ErrorLog constructor.
     */
    public function __construct()
    {
        $this->domain = network_home_url();
    }

    public function addHooks(): void
    {
        $this->addAction('load-index.php', [$this, 'maybeRedirect'], 0);
        $this->addAction('wp_dashboard_setup', [$this, 'dashboardSetup'], 99);
        $this->addAction('wp_network_dashboard_setup', [$this, 'networkDashboardSetup'], 99);
        $this->addAction('admin_enqueue_scripts', [$this, 'enqueueScript']);
        $this->addAction('wp_ajax_wp_debug_log_clear', [$this, 'wpDebugLogClear']);
    }

    /**
     * Return the sanitized domain host.
     * @return string
     */
    public function getDomain(): string
    {
        return sanitize_key(parse_url($this->domain, PHP_URL_HOST));
    }

    /**
     * Return the log filename.
     * Defaults to `wp-content/debug.log`.
     * @return string
     */
    public function getLogFileName(): string
    {
        $logfile = getenv('SPINUPWP_LOG_PATH') ?: WP_CONTENT_DIR . '/debug.log';
        return apply_filters(self::TAG_LOG_FILE, $logfile);
    }

    /**
     * Return whether the current user can.
     * Defaults to a super admin.
     * @return bool
     */
    public function currentUserCan(): bool
    {
        return apply_filters(self::TAG_CURRENT_USER_CAN, is_super_admin(get_current_user_id()));
    }

    /**
     * Maybe redirect on `init`.
     */
    protected function maybeRedirect(): void
    {
        $query = $this->getRequest()->query;
        if (!$this->currentUserCan() || !$query->has(self::KEY)) {
            return;
        }

        $filename = $this->getLogFileName();
        switch ($query->get(self::KEY)) {
            case self::ARG_CLEAR:
                if (!$query->get(self::NONCE) || !wp_verify_nonce($query->get(self::NONCE), self::ACTION)) {
                    wp_safe_redirect(admin_url());
                    exit;
                }
                $stream = fopen($filename, 'wb');
                fclose($stream);
                wp_safe_redirect(
                    add_query_arg(
                        self::ARG_ACTION,
                        self::ACTION_LOG_CLEARED,
                        remove_query_arg([self::KEY, self::NONCE])
                    )
                );
                exit;
            case self::ARG_VIEW:
                if (!$query->get(self::NONCE) || !wp_verify_nonce($query->get(self::NONCE), self::ACTION)) {
                    wp_safe_redirect(admin_url());
                    exit;
                }
                try {
                    $this->validateLogFile($filename);
                } catch (RuntimeException $e) {
                    wp_die(esc_html($e->getMessage()));
                }
                $parser = new LogParser();
                // The full view isn't truncated.
                $this->formatErrors($parser->parse(file($filename) ?: []), null, 10000);
                exit;
        }
    }

    /**
     * Register the dashboard widget for the admin page.
     */
    protected function dashboardSetup(): void
    {
        if (!Capabilities::userHasRole(get_current_user_id(), 'administrator')) {
            return;
        }

        $this->addDashboardWidget();
    }

    /**
     * Register the dashboard widget for the network admin page.
     */
    protected function networkDashboardSetup(): void
    {
        if (!is_super_admin(get_current_user_id())) {
            return;
        }

        $this->addDashboardWidget();
    }

    /**
     * Register our inline script.
     * @param string $hook
     */
    protected function enqueueScript(string $hook): void
    {
        if ($hook !== 'index.php') {
            return;
        }

        $admin_url = admin_url('admin-ajax.php');
        $nonce = wp_create_nonce(self::ACTION);
        $data = <<< SCRIPT
            <script>
            (function($) {
              $(document).ready(function() {
                  $('a#wp-debug-log-widget__clear').on('click', (e) => {
                    e.preventDefault()
                    if (!confirm('Clear the debug log?')) {
                        return;
                    }
            
                    const success = (response) => {
                      if (response.success) {
                        const errors = $('div[id$="-php-errors"]')
                        errors.fadeOut('slow')
                        setTimeout(() => {
                          $('span#wp-debug-errors-count').text('0 errors')
                          errors.remove()
                        }, 250)
                      }
                    }
                    $.post('$admin_url', { 'action': 'wp_debug_log_clear', 'nonce': '$nonce' }, success)
                  })
              })
            })(jQuery)
            </script>
            SCRIPT;
        wp_register_script('wp-debug-log-widget', '', ['jquery']);
        wp_enqueue_script('wp-debug-log-widget');
        wp_add_inline_script('wp-debug-log-widget', strip_tags($data));
    }

    /**
     * Clear the debug.log.
     */
    protected function wpDebugLogClear(): void
    {
        check_ajax_referer(self::ACTION, 'nonce');

        $filename = $this->getLogFileName();
        $stream = fopen($filename, 'wb');
        if (is_resource($stream)) {
            fclose($stream);
            wp_send_json_success();
        }
        wp_send_json_error();
    }

    /**
     * Register the dashboard widget.
     */
    private function addDashboardWidget(): void
    {
        wp_add_dashboard_widget(
            sprintf('thefrosty-debug-log-%s', $this->getDomain()),
            esc_html__('Debug Log', 'wp-debug-log-widget'),
            function (): void {
                $this->dashboardHandler();
            }
        );
    }

    /**
     * Dashboard widget view handler callback.
     * phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.Missing
     */
    private function dashboardHandler(): void
    {
        $filename = $this->getLogFileName();
        if (!file_exists($filename) || !is_file($filename)) {
            printf(
                '<p><em>%s <code>%s</code></em></p>',
                esc_html__('There was a problem reading the debug log file.', 'wp-debug-log-widget'),
                $filename
            );

            return;
        }

        try {
            $this->validateLogFile($filename);
        } catch (RuntimeException $e) {
            printf('<p><em>%s <br><code>%s</code></em></p>', esc_html($e->getMessage()), $filename);

            return;
        }

        include $this->getPlugin()->getPath('src/views/dashboard-widget.php');
    }

    /**
     * Make sure the log file can be read into memory: it must exist, and be smaller than WP_MEMORY_LIMIT (minus 5KB).
     * @param string $filename
     * @throws RuntimeException When the file can't be read, or is too big to parse.
     */
    private function validateLogFile(string $filename): void
    {
        if (!is_file($filename) || !is_readable($filename)) {
            throw new RuntimeException(
                esc_html__('There was a problem reading the debug log file.', 'wp-debug-log-widget')
            );
        }

        $file_size = filesize($filename);
        $memory_limit_bytes = $this->byteConvert(WP_MEMORY_LIMIT);
        // If there is an error.
        if ($file_size === false || !$memory_limit_bytes) {
            throw new RuntimeException('Error reading filesize or getting WP_MEMORY_LIMIT');
        }
        // If the file size is greater than our allowed server memory (minus 5KB).
        if ($file_size >= ($memory_limit_bytes - (5 * 1024))) {
            throw new RuntimeException(
                sprintf(
                    'File size (%s MB) exceeds the memory limit defined by WP_MEMORY_LIMIT of %s. 
                    Not parsing to avoid possible exhaustion errors.',
                    round($file_size / 1024 / 1024, 2),
                    WP_MEMORY_LIMIT
                )
            );
        }
    }

    /**
     * Output the log entries, newest first.
     * @param LogEntry[] $entries The parsed log entries (see LogParser::parse()).
     * @param int|null $length Maximum length of each line before it's truncated, null for no truncation (full view).
     * @param int $limit Maximum number of entries to show.
     */
    private function formatErrors(array $entries, ?int $length, int $limit): void
    {
        $full_view = $length === null;
        printf(
            '<div id="%s-php-errors" style="max-height:%s;overflow:auto;padding:0;border:1px solid #ccc;">',
            esc_attr($this->getDomain()),
            $full_view ? 'none' : '350px'
        );
        echo '<ol style="padding:0;margin:0;list-style:none;">';

        foreach (array_slice($entries, 0, $limit) as $i => $entry) {
            printf(
                '<li id="%s" style="padding:%s;background-color:%s;border-bottom:1px solid #ececec;margin:0;' .
                'overflow-wrap:anywhere;">',
                esc_attr($this->getEntryId($entry)),
                $full_view ? '15px 5px' : '8px 5px 10px',
                $i % 2 === 0 ? '#fdfdfd' : '#faf9f7'
            );
            $this->formatEntry($entry, $length);
            echo '</li>';
        }

        if (count($entries) > $limit) {
            printf(
                '<li style="padding:2px;border-bottom:2px solid #ccc;"><em>%s</em></li>',
                sprintf(esc_html__('More than %d errors in log...', 'wp-debug-log-widget'), $limit)
            );
        }
        echo '</ol></div>';
    }

    /**
     * Output a single log entry: timestamp, error type, message, repeat count and any detail lines (stack trace).
     * When anything was truncated, link to the entry in the (untruncated) full view.
     * @param LogEntry $entry
     * @param int|null $length Maximum length of each line before it's truncated, null for no truncation.
     */
    private function formatEntry(LogEntry $entry, ?int $length): void
    {
        $message = $this->truncate($entry->getMessage(), $length);
        $details = array_map(fn(string $line): string => $this->truncate($line, $length), $entry->getDetails());
        $truncated = $message !== $entry->getMessage() || $details !== $entry->getDetails();

        if ($entry->getTimestamp() !== null) {
            printf('<strong>[%s]</strong> ', esc_html($entry->getTimestamp()));
        }

        if ($entry->getType() !== null) {
            printf(
                '<span style="color:%s;font-weight:600;">%s:</span> ',
                esc_attr($this->getTypeColor($entry->getType())),
                esc_html($entry->getType())
            );
        }

        echo esc_html($message);

        if ($entry->getCount() > 1) {
            printf(
                ' <em style="color:#646970;white-space:nowrap;">(%s)</em>',
                esc_html(
                    sprintf(
                        _n('logged %s time', 'logged %s times', $entry->getCount(), 'wp-debug-log-widget'),
                        number_format_i18n($entry->getCount())
                    )
                )
            );
        }

        if ($details !== []) {
            printf(
                '<pre style="margin:6px 0 0;padding:6px;background-color:#f6f7f7;font-size:11px;' .
                'white-space:pre-wrap;overflow-wrap:anywhere;">%s</pre>',
                esc_html(implode(PHP_EOL, $details))
            );
        }

        if ($truncated) {
            printf(
                '<p style="margin:6px 0 0;"><a href="%s" target="_blank">%s</a></p>',
                esc_url($this->getViewUrl() . '#' . $this->getEntryId($entry)),
                esc_html__('View full entry', 'wp-debug-log-widget')
            );
        }
    }

    /**
     * The HTML ID of an entry, used to link to it in the full view.
     * @param LogEntry $entry
     * @return string
     */
    private function getEntryId(LogEntry $entry): string
    {
        return sprintf('%s-%s', self::KEY, $entry->getKey());
    }

    /**
     * The (nonced) URL of the full view.
     * @return string
     */
    private function getViewUrl(): string
    {
        return wp_nonce_url(add_query_arg(self::KEY, self::ARG_VIEW, ''), self::ACTION, self::NONCE);
    }

    /**
     * The label color for a PHP error type (WordPress admin palette).
     * @param string $type
     * @return string
     */
    private function getTypeColor(string $type): string
    {
        return match ($type) {
            LogEntry::TYPE_FATAL_ERROR, LogEntry::TYPE_PARSE_ERROR => '#d63638',
            LogEntry::TYPE_WARNING => '#996800',
            LogEntry::TYPE_NOTICE => '#2271b1',
            default => '#646970',
        };
    }

    /**
     * Truncate a string to a maximum length (multibyte safe), appending ` [...]` when it's cut.
     * @param string $value
     * @param int|null $length Null for no truncation.
     * @return string
     */
    private function truncate(string $value, ?int $length): string
    {
        if ($length === null || mb_strlen($value) <= $length) {
            return $value;
        }

        return mb_substr($value, 0, $length) . ' [...]';
    }

    /**
     * Convert an input value to Bytes.
     * @link https://stackoverflow.com/a/11813414/558561
     * @param mixed $input
     * @return int|null
     */
    private function byteConvert(mixed $input): ?int
    {
        preg_match('/(\d+)(\w+)/', $input, $matches);
        $type = !isset($matches[2]) ? '' : strtolower($matches[2]);
        $output = match ($type) {
            'b' => $matches[1],
            'kb' => $matches[1] * 1024,
            'm', 'mb' => $matches[1] * 1024 * 1024,
            'g', 'gb', 't', 'tb' => $matches[1] * 1024 * 1024 * 1024,
            default => null,  // or handle the default case.
        };

        return !isset($output) ? null : (int)$output;
    }
}
