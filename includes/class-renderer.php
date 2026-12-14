<?php
namespace MailSkin;
if (!defined('ABSPATH')) { exit; }
final class Renderer {
    public function render(string $message, string $type, array $settings, bool $fallback): string {
        $logo = !empty($settings['logo']) ? '<img src="' . esc_url($settings['logo']) . '" width="160" alt="' . esc_attr(get_bloginfo('name')) . '" style="display:block;max-width:160px;height:auto;border:0;margin:0 auto 20px;">' : '<strong style="font-size:22px;">' . esc_html(get_bloginfo('name')) . '</strong>';
        $color = sanitize_hex_color($settings['brand_color'] ?? '#2563eb') ?: '#2563eb';
        $body = $this->is_html($message) ? wp_kses_post($message) : nl2br(esc_html($message));
        $footer = wp_kses_post($settings['footer'] ?? '');
        $year = esc_html(wp_date('Y'));
        $site = esc_html(get_bloginfo('name'));
        return '<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:24px;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td align="center"><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border-collapse:collapse;"><tr><td align="center" style="padding:28px 24px;border-bottom:3px solid ' . esc_attr($color) . ';">' . $logo . '</td></tr><tr><td style="padding:32px 28px;line-height:1.6;font-size:15px;">' . $body . '</td></tr><tr><td style="padding:20px 28px;background:#f9fafb;color:#6b7280;font-size:12px;text-align:center;">' . $footer . '<div style="margin-top:8px;">' . $site . ' &copy; ' . $year . '</div></td></tr></table></td></tr></table></body></html>';
    }
    private function is_html(string $value): bool {
        return $value !== wp_strip_all_tags($value);
    }
}