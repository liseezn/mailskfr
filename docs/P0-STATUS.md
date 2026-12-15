# MailSkin P0 status

## Implemented on feat/p0-core
- WordPress plugin bootstrap and namespaced service loading.
- Admin settings for global enablement, opt-in email families, unknown-message fallback, logo, brand color and footer.
- Single-part text and HTML message rendering through the existing `wp_mail()` pipeline.
- Conservative HTML fragment sanitization and plain-text escaping.
- Full HTML documents are left sender-owned instead of being nested in a second document.
- Multipart, calendar and non-text messages are deliberately left untouched to protect attachments, CID images and custom MIME boundaries.
- Custom HTML body template with required `{{content}}` token and optional `{{site_name}}`, `{{year}}`, `{{logo}}`, `{{brand_color}}` tokens.
- Versioned JSON settings export/import with capability, nonce, schema and upload-size checks.
- Test email routed through `wp_mail()`, with UI feedback that does not claim inbox delivery.
- Classification, bypass and rendering extension filters.
- Uninstall cleanup.
- GitHub Actions PHP 8.1/8.2/8.3 syntax and package workflow; ZIP artifact generation.

## Still required before calling P0 complete
- A visual block editor with preview; current custom template field is a source textarea, not a visual editor.
- Reliable built-in Core and WooCommerce adapters using originating-plugin context; current fallback classification is deliberately best-effort.
- True `multipart/alternative` HTML + text generation with PHPMailer lifecycle tests.
- Per-email-type template inheritance and independent template management.
- Capture rules, preview/test workflows for each type, and privacy/retention controls.
- Automated WordPress + WooCommerce integration tests and actual install/activation/deactivation tests.
- Gmail, Outlook and mobile email-client rendering verification.
- Security review and accessibility review of the admin interface.

## Safety invariants
- Rendering exceptions preserve the original mail arguments.
- MailSkin never configures or replaces SMTP.
- Multipart/calendar/non-text mail is not rewritten.
- A successful `wp_mail()` call is not proof of recipient delivery.

Do not install this development build on a production site until the remaining acceptance items are tested.
