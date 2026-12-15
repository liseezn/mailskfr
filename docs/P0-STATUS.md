# MailSkin P0 status

## Implemented on feat/p0-core
- WordPress plugin bootstrap and namespaced service loading.
- Responsive universal HTML email template in `templates/default.html`, based on the supplied design.
- Template engine supports escaped/prepared scalar context values, truthy sections, inverted sections and array sections.
- Template variables include title, preheader, site identity, logo, colors, content, footer HTML, year and social links.
- Admin settings for page/container/header/footer colors, typography, logo alignment and dimensions, preheader, footer HTML and social links.
- Optional administrator-authored full HTML template override; blank uses the bundled default.
- Per-email-type template overrides for password reset, new-user and WooCommerce order mail, with blank fields inheriting the global template.
- Single-part text and HTML message rendering through the existing `wp_mail()` pipeline.
- PHPMailer receives a generated plain-text `AltBody` for MailSkin-rendered HTML, creating a multipart/alternative message; the alternative is bound to the exact rendered HTML body and cleared on success, failure or preempted sends.
- Plain text is escaped; HTML message fragments are sanitized before insertion.
- Full sender-owned HTML documents remain untouched when no MailSkin template override is selected; when an override is selected, the body is extracted and rendered inside that template.
- Multipart, calendar and non-text messages are deliberately left untouched to protect attachments, CID images and custom MIME boundaries.
- Versioned JSON settings export/import with capability, nonce, schema and upload-size checks.
- Saved-settings browser preview rendered in a sandboxed iframe; it uses sample content and does not send mail.
- Native email-type markers from WordPress password-reset/new-user hooks and WooCommerce order-email header hook; subject matching remains only a fallback.
- Test email is rendered directly from saved settings and sent through `wp_mail()` with a one-call skip marker to prevent double wrapping.
- Internal adapter headers are stripped before transport, including when rendering is disabled or a message is otherwise skipped.
- Classification, bypass and rendering extension filters.
- Uninstall cleanup.
- GitHub Actions PHP 8.1/8.2/8.3 syntax checks, template-engine, renderer, detector, native-adapter and per-type inheritance smoke tests, plus installable ZIP artifact generation.

## Still required before calling P0 complete
- Visual drag-and-drop/block editor; the current editor remains source-based, although a sandboxed browser preview is now available.
- Live WordPress/WooCommerce integration tests to verify adapter hook signatures and the actual outgoing header path; adapters are implemented but not yet proven against installed plugin versions.
- Real PHPMailer/WordPress integration tests for MIME boundary generation and transport compatibility; current lifecycle tests use a fake PHPMailer-compatible object.
- Independent templates for additional email types beyond the initial Core and WooCommerce order set.
- No email-content capture or retention subsystem is implemented; message bodies are not persisted. If capture/storage is added later, explicit opt-in and retention/deletion controls must be defined first.
- Automated WordPress + WooCommerce integration tests and actual install/activation/deactivation tests.
- Gmail, Outlook and mobile email-client rendering verification.
- Security and accessibility review of the admin interface and template sanitizer.

## Safety invariants
- Rendering exceptions preserve the original mail arguments.
- MailSkin never configures or replaces SMTP.
- Multipart/calendar/non-text mail is not rewritten.
- A successful `wp_mail()` call is not proof of recipient delivery.
- Sender-provided head CSS is not copied into the trusted template head.

Do not install this development build on a production site until the remaining acceptance items are tested.
