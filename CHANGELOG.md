# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2026-11-29

### Added
- Native integrations for **Contact Form 7**, **WPForms**, **Ninja Forms**, **Fluent Forms**, **Formidable Forms**, **WordPress User Registration**, and **WordPress Comments** with per-integration admin toggles.
- Tabbed WordPress admin interface (**Blocklist**, **Integrations & Rules**, **REST API**, **Import / Export**) with live summary stats.
- In-admin blocklist editor with automatic normalization, validation, deduplication, and sorting.
- Built-in **Quick Email Tester** (AJAX) to verify rules directly from the settings screen.
- Subdomain matching toggle and wildcard pattern support (`*.xyz`, `*.sub.example.com`).
- JSON Import modes (**Merge** vs. **Replace**) and one-click `blocklist.json` Export.
- Hardened REST API v1 (`advfb/v1/list` and `advfb/v1/check`) supporting `Authorization: Bearer` and `X-AFB-API-Key` HTTP headers plus `Cache-Control: no-store` headers.
- Automatic one-time migration from v1.0.0 (`afb_*` options and `uploads/advanced-form-blocker/blocklist.json`).
- Optional privacy-safe blocked activity log (masks exact email addresses) and aggregate counters.
- Developer hooks (`advfb_check_email_result`, `advfb_blocked_message`, `advfb_email_blocked`, `advfb_integrations`, `advfb_rest_list_response`, `advfb_blocklist_data`, `advfb_blocklist_updated`).
- WordPress.org `readme.txt`, Playground Blueprint, PHPUnit test suite, WPCS/PHPCompatibility ruleset, and GitHub Actions CI/CD workflows.

### Changed
- Renamed main plugin file from `advanced-form-email-blocker.php` to `advanced-form-blocker.php` to match the WordPress.org plugin slug.
- Migrated canonical blocklist storage from `wp-content/uploads` to the WordPress database (resolves Nginx/offloaded-media exposure and permission issues).
- Upgraded Gravity Forms integration to `gform_field_validation` for email confirmation field and multi-page form compatibility.
- Standardized namespace (`AdvancedFormBlocker`), 5-character prefix (`advfb_`), and `GPLv2 or later` licensing across all files.
- Updated `uninstall.php` to cleanly remove all v1/v2 options and transients across single-site and WordPress Multisite.

### Removed
- Removed unused legacy files (`includes/class-gf-domain-blocker.php` and `admin/class-gf-domain-blocker-admin.php`).
- Removed third-party GitHub updater headers and obsolete manual `load_plugin_textdomain()` call for WordPress.org Plugin Check compliance.

## [1.0.0] - 2025-05-14

### Added
- Initial release of Advanced Form Blocker.
- Block Gravity Forms submissions by specific email address or domain via uploaded `blocklist.json`.
- Read-only REST API endpoint with API key authentication and customizable error messages.
