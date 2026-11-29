# Advanced Form Blocker for WordPress

[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0%2B-blue.svg?style=flat-square)](https://www.gnu.org/licenses/gpl-2.0.html)
[![PHP Version](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg?style=flat-square)](https://www.php.net/)
[![WordPress Version](https://img.shields.io/badge/WordPress-6.2%2B-21759b.svg?style=flat-square)](https://wordpress.org/)

**Stop unwanted, spam, and disposable-email submissions before they hit your inbox or CRM — across your WordPress forms and external marketing platforms.**

Website & Documentation: **[advancedformblocker.com](https://advancedformblocker.com)**

---

## Supported Integrations

Advanced Form Blocker automatically detects active form plugins and provides per-integration toggles under **Settings → Form Blocker → Integrations & Rules**:

- **Gravity Forms** (including email confirmation fields)
- **Contact Form 7**
- **WPForms** (Lite & Pro)
- **Ninja Forms**
- **Fluent Forms**
- **Formidable Forms**
- **WordPress User Registration** *(optional, off by default)*
- **WordPress Comments** *(optional, off by default)*

## Key Features

- **Exact Email, Domain, Subdomain & Wildcard Blocking:** Block individual addresses (`spammer@example.com`), entire domains (`spamdomain.com`), subdomains (`mail.spamdomain.com`), or wildcard patterns (`*.xyz`).
- **In-Admin Blocklist Editor & Quick Email Tester:** Manage entries directly in WordPress and test any email address against live rules with one click.
- **Database-First Storage + JSON Import/Export:** Works reliably on Apache, Nginx, managed hosts, and containerized/offloaded uploads — with Merge/Replace JSON upload and one-click `blocklist.json` export.
- **Hardened Read-Only REST API:** Disabled by default. Supports `Authorization: Bearer` and `X-AFB-API-Key` headers (with opt-in `?key=` legacy compatibility), strict `Cache-Control: no-store` headers, full-list sync (`GET /wp-json/advfb/v1/list`), and single-email validation (`POST /wp-json/advfb/v1/check`).
- **Privacy-First:** Zero outbound phone-home requests; optional recent activity log masks exact email rules.
- **Multisite-Ready & Clean Uninstall:** Removes all options and transients cleanly on plugin deletion.

---

## Installation

### From WordPress Admin (Recommended)
1. Download the latest release `.zip` from the [Releases page](https://github.com/adonnan/advanced-form-blocker/releases) (or search for **Advanced Form Blocker** in the WordPress Plugin Directory once live).
2. Go to **Plugins → Add New → Upload Plugin**, select the `.zip`, and click **Install Now**.
3. Activate the plugin and open **Settings → Form Blocker**.

### From Source (Development)
```bash
git clone https://github.com/adonnan/advanced-form-blocker.git
cd advanced-form-blocker
composer install
```

---

## REST API & CRM Syncing

Enable the REST API under **Settings → Form Blocker → REST API**.

### 1. Fetch the Full Blocklist
```bash
curl -H "Authorization: Bearer YOUR_API_KEY" \
  "https://yourdomain.com/wp-json/advfb/v1/list"
```

Response:
```json
{
  "domains": ["blockeddomain.com", "*.xyz"],
  "emails": ["spammer@example.com"],
  "match_subdomains": true,
  "messages": {
    "blocked_email": "This email address is not allowed for submission.",
    "blocked_domain": "Submissions from this email domain are not allowed."
  }
}
```

> **Legacy Compatibility:** `GET /wp-json/afb/v1/list` remains supported as an alias for v1.x integrations.

### 2. Validate a Single Email Address (Without Downloading the Full List)
```bash
curl -X POST \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"email":"user@blockeddomain.com"}' \
  "https://yourdomain.com/wp-json/advfb/v1/check"
```

Response:
```json
{
  "blocked": true,
  "reason": "domain",
  "message": "Submissions from this email domain are not allowed."
}
```

> **Security Note:** Always keep your API key on the server (e.g., a scheduled worker, Cloudflare Worker, or backend proxy for HubSpot / Salesforce Account Engagement). Never expose your API key in public client-side JavaScript.

---

## Developer API & Hooks

### Check an Email Programmatically
```php
$result = advfb_plugin()->check_email( 'user@example.com', 'my_custom_form' );

if ( $result['blocked'] ) {
    $message = advfb_plugin()->get_blocklist_manager()->get_blocked_message(
        $result['reason'],
        'user@example.com',
        'my_custom_form'
    );
}
```

### Available Hooks
- `advfb_check_email_result` *(filter)* — Customize or override email match results.
- `advfb_blocked_message` *(filter)* — Customize the validation error message per integration or reason.
- `advfb_blocklist_data` *(filter)* — Filter loaded blocklist arrays (e.g., inject dynamic entries).
- `advfb_integrations` *(filter)* — Register custom `Integration_Interface` implementations.
- `advfb_rest_list_response` *(filter)* — Customize the REST API `/list` payload.
- `advfb_email_blocked` *(action)* — Fires whenever a submission is blocked.
- `advfb_blocklist_updated` *(action)* — Fires after the blocklist is saved or imported.

---

## Development & Quality Checks

```bash
composer run lint   # PHP syntax check across all files
composer run phpcs  # WordPress Coding Standards + PHPCompatibilityWP
composer run test   # PHPUnit test suite
```

See [CONTRIBUTING.md](CONTRIBUTING.md) for guidelines and [SECURITY.md](SECURITY.md) for reporting security issues.
