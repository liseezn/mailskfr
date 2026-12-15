<?php
namespace MailSkin;

if (!defined('ABSPATH')) { exit; }

final class Renderer {
    public function render(string $message, string $type, array $settings, bool $fallback = false): string {
        $message = trim($message);
        if ($message === '') { return $message; }

        // A complete document is owned by its sender. Do not nest another
        // html/body document or destroy document-level styles and metadata.
        if (preg_match('/<!doctype\\s+html|<html[\\s>]/i', $message)) {
            return apply_filters('mailskin_full_document', $message, $type, $settings);
        }

        $body = $this->is_html($message)
            ? wp_kses_post($message)
            : nl2br(esc_html($message), false);

        $logo = '';
        if (!empty($settings['logo'])) {
            $logo = '<img src="' . esc_url($settings['logo']) . '" width="160" alt="' .
                esc_attr(get_bloginfo('name')) . '" style="display:block;max-width:160px;height:auto;border:0;margin:0 auto 20px;">';
        } else {
            $logo = '<strong style="font-size:22px;">' . esc_html(get_bloginfo('name')) . '</strong>';
        }

        $color = sanitize_hex_color($settings['brand_color'] ?? '#2563eb') ?: '#2563eb';
        $footer = wp_kses_post($settings['footer'] ?? '');
        $site = esc_html(get_bloginfo('name'));
        $year = esc_html(wp_date('Y'));

        $custom_template = trim((string) ($settings['template_html'] ?? ''));
        if ($custom_template !== '' && strpos($custom_template, '{{content}}') !== false) {
            $tokens = [
                '{{content}}' => $body,
                '{{site_name}}' => $site,
                '{{year}}' => $year,
                '{{logo}}' => $logo,
                '{{brand_color}}' => esc_attr($color),
            ];
            $custom = strtr($custom_template, $tokens);
            return (string) apply_filters('mailskin_rendered_html', wp_kses_post($custom), $type, $settings, $fallback);
        }

        $html = '<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>' .
            '<body style="margin:0;padding:24px;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">' .
            '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td align="center">' .
            '<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border-collapse:collapse;">' .
            '<tr><td align="center" style="padding:28px 24px;border-bottom:3px solid ' . esc_attr($color) . ';">' . $logo . '</td></tr>' .
            '<tr><td style="padding:32px 28px;line-height:1.6;font-size:15px;">' . $body . '</td></tr>' .
            '<tr><td style="padding:20px 28px;background:#f9fafb;color:#6b7280;font-size:12px;text-align:center;">' .
            $footer . '<div style="margin-top:8px;">' . $site . ' &copy; ' . $year . '</div></td></tr>' .
            '</table></td></tr></table></body></html>';

        return (string) apply_filters('mailskin_rendered_html', $html, $type, $settings, $fallback);
    }

    public function to_plain_text(string $html): string {
        $text = preg_replace('/<\\s*br\\s*\\/?\\s*>/i', "\n", $html);
        $text = preg_replace('/<\\/\\s*(p|div|tr|h[1-6])\\s*>/i', "\n\n", (string) $text);
        $text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace("/[ \\t]+\\n/", "\n", (string) $text));
    }

    private function is_html(string $value): bool {
        return (bool) preg_match('/<\\/?[a-z][^>]*>/i', $value);
    }
}
