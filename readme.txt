=== Advanced Form Blocker ===
Contributors: adonnan
Donate link: https://advancedformblocker.com
Tags: form spam, email blocker, domain blocker, gravity forms, contact form 7
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Block unwanted form submissions by email, domain, subdomain, or wildcard across popular WordPress form plugins, with a REST API for CRM syncing.

== Description ==

**Advanced Form Blocker** stops unwanted, spam, competitor, and disposable-email submissions before they ever reach your inbox or CRM.

Manage a single centralized blocklist right inside WordPress — with JSON import/export and an optional, authenticated REST API so your external marketing tools and CRMs stay automatically in sync.

### Supported Form Plugins & WordPress Core

Advanced Form Blocker automatically detects installed form plugins and lets you toggle each integration on or off:

* **Gravity Forms** (including email confirmation fields)
* **Contact Form 7**
* **WPForms** (Lite & Pro)
* **Ninja Forms**
* **Fluent Forms**
* **Formidable Forms**
* **WordPress User Registration** (optional, off by default)
* **WordPress Comments** (optional, off by default)

### Key Features

* **Block Exact Emails, Domains, Subdomains, and Wildcards:** Block individual addresses (`spammer@example.com`), entire domains (`spamdomain.com`), subdomains (`mail.spamdomain.com`), or wildcard patterns (`*.xyz`).
* **In-Admin Blocklist Editor:** Add, edit, bulk-paste, and deduplicate entries directly under **Settings > Form Blocker** without editing files manually.
* **Quick Email Tester:** Test any email address from the settings screen to see immediately whether it is allowed or blocked and which rule matched.
* **JSON Import & Export:** Upload `blocklist.json` files in **Merge** or **Replace** mode, or export your active list in one click for backups and multi-site sharing.
* **Customizable Validation Messages:** Set separate user-facing error messages for blocked email addresses and blocked domains.
* **Secure, Read-Only REST API (Optional):** Disabled by default. When enabled, authenticate with `Authorization: Bearer` or `X-AFB-API-Key` HTTP headers to fetch the blocklist (`GET /wp-json/advfb/v1/list`) or validate a single address server-side (`POST /wp-json/advfb/v1/check`) for CRMs like HubSpot or Salesforce Account Engagement (Pardot).
* **Privacy-First Design:** Makes zero outbound requests to third-party services, stores all data locally in your WordPress database, and masks email addresses in the optional activity log.
* **Developer Friendly:** Clean hooks (`advfb_check_email_result`, `advfb_blocked_message`, `advfb_email_blocked`, `advfb_integrations`, `advfb_rest_list_response`) and public helper `advfb_plugin()->check_email( $email )`.

For full documentation and CRM integration examples, visit [advancedformblocker.com](https://advancedformblocker.com).

== Installation ==

1. Upload the `advanced-form-blocker` folder to `/wp-content/plugins/`, or install the plugin directly through the **Plugins > Add New** screen in WordPress.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **Settings > Form Blocker**.
4. Add domains or email addresses in the **Blocklist** tab (or import a `blocklist.json` file in **Import / Export**).
5. Review your detected form plugins and custom error messages under **Integrations & Rules**.

== Frequently Asked Questions ==

= Does this plugin send any data to external servers? =

No. Advanced Form Blocker runs 100% locally on your WordPress site and never phones home or sends form submissions to any external API. The built-in REST API is opt-in (disabled by default) and only serves read-only data when your own server authenticates with your API key.

= What happens if I have multiple form plugins installed? =

Advanced Form Blocker automatically detects all supported form plugins installed on your site. You can enable or disable each integration individually under **Settings > Form Blocker > Integrations & Rules**.

= How do subdomain and wildcard matching work? =

When **Subdomain Matching** is enabled (default), adding `spamdomain.com` also blocks `mail.spamdomain.com` and `a.b.spamdomain.com`. You can also add wildcard rules such as `*.xyz` to block an entire TLD or `*.mailer.example.com` to block subdomains without blocking the root domain.

= How should I authenticate requests to the REST API? =

Send your API key in an HTTP header using either `Authorization: Bearer YOUR_API_KEY` or `X-AFB-API-Key: YOUR_API_KEY`. Always call the API from a server-side script, cron job, or serverless function — never embed your API key in public browser JavaScript.

= I am upgrading from v1.0.0. Will my existing blocklist and API key be preserved? =

Yes. On upgrade, version 2.0.0 automatically migrates your v1.0.0 `uploads/advanced-form-blocker/blocklist.json`, custom messages, and API key into the database, preserves the legacy `/wp-json/afb/v1/list` endpoint alias, and keeps `?key=` query authentication enabled if your v1 API was already active.

= How can I integrate a custom form? =

Call `advfb_plugin()->check_email( $email, 'my_custom_form' )` inside your form's server-side validation hook. It returns `['blocked' => bool, 'reason' => 'email'|'domain'|null, 'matched_rule' => string|null]`.

== Screenshots ==

1. Blocklist editor with live summary counters and the built-in Quick Email Tester.
2. Integrations & Rules tab showing auto-detected form plugins, subdomain matching, custom validation messages, and privacy-safe activity logging.
3. REST API tab with masked API key controls, Bearer header authentication, and ready-to-copy cURL examples.
4. Import / Export tab supporting Merge or Replace JSON uploads and one-click blocklist.json downloads.

== Changelog ==

= 2.0.0 =
* Added native integrations for Contact Form 7, WPForms, Ninja Forms, Fluent Forms, Formidable Forms, WordPress User Registration, and WordPress Comments.
* Upgraded Gravity Forms integration to use `gform_field_validation` with full support for email confirmation fields.
* Added in-admin Blocklist Editor and Quick Email Tester under Settings > Form Blocker.
* Migrated blocklist storage from `wp-content/uploads` to the WordPress database for compatibility with Nginx, managed hosts, and offloaded media, with automatic one-time migration from v1.0.0.
* Added Merge and Replace JSON Import plus one-click `blocklist.json` Export.
* Added subdomain matching and wildcard pattern rules (e.g., `*.xyz`).
* Hardened REST API with `Authorization: Bearer` and `X-AFB-API-Key` header authentication, strict `Cache-Control: no-store` headers, and a new `POST /wp-json/advfb/v1/check` single-email endpoint (while preserving `/wp-json/afb/v1/list` compatibility).
* Added optional privacy-safe blocked activity log (masks email rules) and lightweight aggregate stats.
* Added full WordPress Multisite uninstall cleanup, strict output escaping, WordPress Coding Standards compliance, and Plugin Check (PCP) compliance.

= 1.0.0 =
* Initial release with Gravity Forms integration, JSON blocklist upload, custom error messages, and REST API endpoint.

== Upgrade Notice ==

= 2.0.0 =
Major release prepared for the WordPress.org Plugin Directory! Adds support for 8 form integrations, an in-admin blocklist editor, subdomain/wildcard blocking, database storage, and hardened REST API header authentication. Existing v1.0.0 GitHub users: note that the main plugin file was renamed to `advanced-form-blocker.php` — please reactivate the plugin after updating; your existing blocklist, messages, and API key migrate automatically.
