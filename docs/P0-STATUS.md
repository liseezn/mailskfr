# MailSkin P0 status

This repository starts with a deliberately conservative rendering baseline.

## Implemented in this baseline
- WordPress plugin bootstrap and namespaced loader.
- Settings page for enable/disable, fallback, logo, brand color, footer and initial type toggles.
- wp_mail filter integration; no SMTP transport replacement.
- Heuristic detection for core password reset, new-user and WooCommerce-like messages.
- HTML wrapper with table layout and inline styles.
- Plain-text escaping and newline preservation.
- Test email routed through wp_mail().
- Uninstall cleanup.
- GitHub Actions PHP syntax lint.

## Not yet complete; do not describe as production-ready
- Reliable explicit Core/WooCommerce adapter hooks and exhaustive type coverage.
- True HTML + text/plain multipart/alternative.
- CSS inlining of arbitrary source templates.
- Visual block editor and safe HTML source editor.
- Template inheritance, per-type body templates and JSON import/export.
- Capture rules and privacy controls.
- Automated integration tests against supported WordPress/WooCommerce versions.
- Real Gmail/Outlook rendering tests.

## Safety invariants
- Rendering exceptions return the original mail arguments.
- MailSkin never configures SMTP or claims delivery based on wp_mail()'s boolean result.
- Fallback is opt-in.
