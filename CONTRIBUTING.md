# Contributing to Advanced Form Blocker

Thank you for considering contributing to **Advanced Form Blocker**!

## Local Setup

Requirements: PHP 7.4+ and [Composer](https://getcomposer.org/).

```bash
git clone https://github.com/adonnan/advanced-form-blocker.git
cd advanced-form-blocker
composer install
```

## Running Quality Checks

Before opening a pull request, please ensure all checks pass locally:

```bash
composer run lint   # PHP syntax validation
composer run phpcs  # WordPress Coding Standards & PHPCompatibilityWP
composer run test   # PHPUnit tests
```

## Coding Standards

- Follow [WordPress PHP Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/).
- Prefix all global symbols, hooks, options, and transients with `advfb_` and place classes under the `AdvancedFormBlocker` namespace.
- Escape all output late (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`) and sanitize all input early.
- Verify nonces and `manage_options` capability on all admin actions.
- Keep zero external runtime dependencies or outbound network requests.

## Adding a New Form Plugin Integration

1. Create a new class under `includes/integrations/` implementing `AdvancedFormBlocker\Integrations\Integration_Interface`.
2. Register the integration in `includes/class-plugin.php` and add its default toggle in `Blocklist_Manager::get_default_settings()`.
3. Add unit tests in `tests/IntegrationsTest.php` covering allowed, blocked-email, and blocked-domain cases.
4. Update `readme.txt` and `README.md`.
