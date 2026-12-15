=== MailSkin ===
Contributors: liseezn
Tags: email, email-template, woocommerce, branding
Requires at least: 6.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Brand WordPress transactional emails without replacing your mail transport.

== Description ==
MailSkin applies a responsive, configurable HTML email template to selected WordPress emails. The bundled universal template supports a hidden preheader, logo alignment, brand colors, footer HTML and optional social links. It does not configure SMTP or send mail through a separate transport. Test messages use wp_mail() and therefore follow the site's existing mail pipeline.

== Installation ==
1. Upload the mailskfr plugin folder to /wp-content/plugins/.
2. Activate MailSkin.
3. Visit Settings > MailSkin.
4. Configure the logo, template colors, preheader, footer, social links and enabled email types. Leave the custom template field blank to use the bundled responsive template.

== Important limitations ==
- Email type detection is heuristic unless a dedicated adapter is available.
- Existing multipart, calendar and non-text messages are deliberately left untouched. For eligible messages rendered by MailSkin, PHPMailer receives a generated plain-text alternative.
- Sender-owned complete HTML documents are left unchanged unless a custom MailSkin template override is set.
- Custom HTML templates are administrator-authored source templates; a visual drag-and-drop editor is not included yet.
- Existing complex email HTML may not render identically in every email client.
- wp_mail() success does not prove recipient delivery.
- Always test with a staging site before enabling fallback for all unknown mail.

== Changelog ==
= 0.1.0 =
* P0 development build. Validate on staging before production use.


Development note: P0 is in progress on `feat/p0-core`; see `docs/P0-STATUS.md` for verified scope and outstanding work.
