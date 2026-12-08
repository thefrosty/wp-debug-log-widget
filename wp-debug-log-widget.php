<?php

declare(strict_types=1);

/**
 * Plugin Name: Debug Log Widget
 * Description: Adds an admin dashboard widget to parse the WordPress error log file.
 * Author: Austin Passy
 * Author URI: https://github.com/thefrosty
 * Version: 2.0.0
 * Requires at least: 6.7
 * Tested up to: 7.2.0
 * Requires PHP: 8.4
 * Plugin URI: https://github.com/thefrosty/wp-debug-log-widget
 * GitHub Plugin URI: https://github.com/thefrosty/wp-debug-log-widget
 * Update URI: https://github.com/thefrosty/wp-debug-log-widget
 * Primary Branch: develop
 * Release Asset: true
 */

namespace TheFrosty\WpDebugLogWidget;

defined('ABSPATH') || exit;

use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\Utils\Composer;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use TheFrosty\WpUtilities\WpAdmin\GitHubUpdateChecker;
use function add_action;
use function defined;
use function is_readable;

if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    include __DIR__ . '/vendor/autoload.php';
}

$plugin = PluginFactory::create('debug-log-widget', __FILE__);
$plugin
    ->addIfCondition(DisablePluginUpdateCheck::class, Composer::isComposerInstall($plugin))
    ->addIfCondition(DisablePluginAutoUpdates::class, Composer::isComposerInstall($plugin))
    ->addOnHook(GitHubUpdateChecker::class, 'plugins_loaded', admin_only: true, args: ['thefrosty/wp-debug-log-widget'])
    ->addOnHook(ErrorLog::class, 'admin_init', 10, true);

add_action('init', $plugin->initialize(...));
