# MailSkin P0 implementation contract

## Scope of this P0
- A WordPress plugin that transforms eligible single-part transactional messages through the existing `wp_mail()` pipeline.
- Global branding settings, explicit opt-in per email family, optional unknown-message fallback, and a test-send action.
- A conservative renderer that escapes plain text, sanitizes HTML fragments, and avoids nesting a second document around full HTML documents.
- A classification extension point: `mailskin_email_type`. Integrations should return stable IDs such as `core.password_reset`, `core.new_user`, or `woocommerce.order`.
- A bypass extension point: `mailskin_should_skip`.
- Render extension points: `mailskin_full_document` and `mailskin_rendered_html`.

## MIME safety
MailSkin intentionally does not rewrite multipart messages, calendar messages, or non-text content types. This protects attachments, inline CID images, and producer-owned multipart boundaries. This P0 does not claim to generate a true text/plain + text/html alternative. Do not enable it on production sites until representative mail flows have been tested.

## Adapter contract
An adapter must classify a message using reliable context from the originating plugin, not broad body keyword matching. It should return a stable type ID from the `mailskin_email_type` filter. WooCommerce subject-based detection remains best-effort and must not be treated as exhaustive.

## Failure behavior
If rendering throws, original arguments are returned. A `wp_mail()` true result means the mail pipeline accepted the message; it is not proof of inbox delivery.

## Verification
The GitHub Actions workflow runs PHP syntax checks on PHP 8.1–8.3 and produces a ZIP artifact for review. This is not a substitute for a live WordPress + WooCommerce integration test or Gmail/Outlook rendering test.
