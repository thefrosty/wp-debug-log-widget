# Change Log
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## Unreleased

## 2.1.0 - 2026-12-29

* Show log timestamps in the site's timezone (Settings → General), with the logged timestamp in a tooltip. Filter `thefrosty/wp_debug_log_widget/timezone` to use another `DateTimeZone`, or return `null` to show timestamps as logged.
* Add plugin icons for the update screens.

## 2.0.1 - 2026-12-23

* Security: only users who can manage the debug log can clear it, and only they get the clear script and its nonce.
* Fix a fatal error when clearing a log file that isn't writable.
* Escape the log's file name and error messages.

## 2.0.0 - 2026-12-08

* Update `thefrosty/wp-utilities` to `^4.4`.
* Update from GitHub releases; WordPress.org updates are only disabled for Composer installs.
* Group multi-line log entries (stack traces, multi-line messages) instead of listing each line, newest first.
* Collapse repeated entries into one, with a "logged N times" count; the error count now counts entries, not lines.
* Label the PHP error type (Fatal error, Warning, Deprecated, ...) and escape the log contents.
* Don't truncate entries in the full log view; truncated widget entries link to the same entry in the full view.
* Check the log file size before parsing it in the full log view, as the widget already did.
* Use `wp_convert_hr_to_bytes()` to read `WP_MEMORY_LIMIT`, which can be an int (it threw a `TypeError`) or `-1` (no limit).

## 1.9.0 - 2026-12-06

* Update `thefrosty/wp-utilities` to `^4.3`.

## 1.8.0 - 2026-11-24

* Remove unused `pimple/pimple` dependency.
* Update `thefrosty/wp-utilities` to `^4.0`.

## 1.6.1 - 2026-11-12

* Fix global file path.

## 1.6.0 - 2026-11-12

* Add support for SpinupWP debug log path environment variable definition.

## 1.5.0.1 - 2025-07-13

* Update `wp-utilties`.
* Remove setAccessible, PHP RFC: Make reflection setAccessible() no-op

## 1.5.0 - 2025-04-15
* Make minimum PHP version >= 8.3
* Added Network Dashboard widget for multisite.

## 1.4.5 - 2024-12-08
* Fix Action release zip.

## 1.4.4 - 2024-12-08
* Move preventDefault before confirm.

## 1.4.3 - 2024-12-04
* Don't parse debug.log files that are larger than the servers allowed memory.

## 1.4.2 - 2024-11-25
* Tag version correctly.
* Update missed div ID wrapper.

## 1.4.1 - 2024-11-24
* Resolve/move event preventDefault().

## 1.4.0 - 2024-11-24
* Resolve GHSA-mrqx-rp3w-jpjp
* Add PHP 8.4 to CI 
* AJAX Clear debug.log 

## 1.3.0 - 2024-03-08
* Update PHP to 8.1.
* GH Actions updates.

## 1.2.0 - 2023-11-09
* Drop support for PHP < 8.0.
* Update WP Utilities to `^3.2`.
* DEV: GitHub workflows code cleanup and version updates.
* DEV: dev dependencies updates.

## 1.1.5 - 2022-08-10
* Update WP Utilities to `^2.8`.
* Add PHP 7.4 to platform, which loads php80 polyfills.

## 1.1.4 - 2022-03-02
* Add "Update URI" header and bump "Tested up to".
* Composer dependency updates.
* Update composer.json schema for Composer 2.2.

## 1.1.3 - 2022-01-15
- Fix GitHub workflow creating incorrect slugged zips.
- Set min PHP Version heading in plugin to ^7.4.

## 1.1.2 - 2021-11-20
- Update dependencies to resolve possible fatal error on legacy Container versions.
- Bump minimum required PHP version to 7.4.

## 1.1.1 - 2021-05-30
- Fixing GitHub Actions to build the release zip(s).

## 1.1.0 - 2021-05-20
- Change incorrect getPath chain without Plugin aware.

## 1.0.1 - 2020-10-16
- Update GitHub workflow.
- Remove sanitization on filename.
* Change CI from Travis to GitHub Actions.

## 1.0.0 - 2020-10-14
- Hello world.
