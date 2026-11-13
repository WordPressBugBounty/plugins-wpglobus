# TIVWP Updater - Changelog #

## 2026-11-08 - version 1.1.0

* Fix: The license form stays visible when an update is offered without a download package (license inactive or expired), so the license can be re-activated after renewing. It is hidden only when WP offers a one-click update.
* Fix: "Check Status" always shows a result, also with WooCommerce API Manager 3.x responses (counts in `data`).
* Fix: When the license expired on the server, the form no longer says "Active" next to "Automatic update is unavailable": the status is re-checked once, automatically.
* Fix: Cleared messages are saved, so an old error no longer comes back on every page.
* Added: Renewal text and the server's upgrade notice in the "update available" row.
* Added: The update check runs without a license key (no email or key is sent); requires a numeric product ID.
* Added: Auto-updates are always off for licensed plugins; the "Enable auto-updates" link is hidden.
* Added: Refuse to install over a version-controlled working copy (`.git`) or a junction / symlinked folder.
* Tweak: Pressing a form button with an empty key or email shows a message.
* Tweak: Connection errors name the licensing server ("Could not connect to the licensing server https://wpglobus.com."), so a network admin knows which connection to check.
* Tweak: The loader also runs in WP cron, so the auto-update guard and the update offer are there when cron runs.

## 2020-12-25 - version 1.0.10

* Fix: removed outdated migration code.
* Fix: Update status after (de)activation.
* Tweak: general code cleanup.

## 2018-03-23 - version 1.0.9

* Fix: Invalid requests when `php.ini` or `.htaccess` has the `arg_separator.output=&amp;` setting.

## 2017-12-06 - version 1.0.8

* Fix: The `JSON_OBJECT_AS_ARRAY` constant is replaced with `true` to be compatible with the `PHP 5.3`.

## 2017-01-21 - version 1.0.7

* Fix: If a deactivation request returns status `"inactive"`, reset the local status and allow keys editing.

## 2017-01-17 - version 1.0.6
* Added: `tivwp-updater-ok-to-run` filter to continue running even if there is a `.git` folder.

> **Warning:** do not run the actual update or it will destroy the Git! Use it for activation tests only!

## 2016-09-28 - version 1.0.5
* Added: Translations for the active/inactive status texts.
* Fix: Fixed a license activation bug that occurred when plugin "slug" did not match the plugin folder.
* Fix: Do not compact JS and CSS in `SCRIPT_DEBUG` mode.
* Fix: Simplified CSS rules.
* Fix: Print the library version in CSS and JS.
