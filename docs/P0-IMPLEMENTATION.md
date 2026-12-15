# MailSkin P0 implementation contract

## Universal template
The bundled `templates/default.html` is the default responsive email wrapper. It uses table-based layout, a 600px desktop container, a mobile media query, a hidden preheader, configurable logo alignment, branding colors, footer content and optional social links.

Template variables are prepared by the renderer before expansion. HTML body content and footer HTML are sanitized; scalar values are escaped or validated according to their use. The lightweight template engine supports:
- Scalar values: `{{email_title}}`
- Truthy sections: `{{#logo_url}}...{{/logo_url}}`
- Inverted sections: `{{^logo_url}}...{{/logo_url}}`
- Array sections: `{{#social_links}}...{{/social_links}}`

An optional full-document override can be entered by an administrator. Leave it blank to use the bundled default. The override is passed through a restricted HTML allowlist; scripts and event-handler attributes are not permitted. Template edits should be treated as privileged administrator content.

## Mail pipeline scope
MailSkin transforms eligible single-part text or HTML messages through the existing `wp_mail()` pipeline. It does not configure SMTP or replace the site's mail transport.

## MIME safety
Multipart messages, calendar messages and non-text content types are left untouched. This protects attachments, inline CID images and producer-owned multipart boundaries. MailSkin does not yet generate a true `multipart/alternative` pair.

## Adapter contract
Integrations should classify mail using reliable originating-plugin context and return stable IDs through `mailskin_email_type`. Broad body keyword matching is not a reliable adapter. WooCommerce subject-based detection remains best-effort.

## Failure behavior
If rendering throws, original mail arguments are returned. A `wp_mail()` true result means the mail pipeline accepted the message; it is not proof of inbox delivery.

## Verification
GitHub Actions runs PHP syntax checks on PHP 8.1–8.3, template-engine smoke tests and creates a ZIP artifact. This does not replace live WordPress/WooCommerce integration tests or Gmail/Outlook rendering tests.
