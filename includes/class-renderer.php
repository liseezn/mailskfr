<?php
namespace MailSkin;

if (!defined('ABSPATH')) { exit; }

final class Renderer {
    private TemplateEngine $template_engine;

    public function __construct() {
        $this->template_engine = new TemplateEngine();
    }

    public function render(string $message, string $type, array $settings, bool $fallback = false, string $subject = ''): string {
        $message = trim($message);
        if ($message === '') { return $message; }

        $is_full_document = (bool) preg_match('/<!doctype\\s+html|<html[\\s>]/i', $message);
        $custom_template = trim((string) ($settings['template_html'] ?? ''));

        // If no MailSkin template was explicitly selected, leave complete
        // sender-owned documents untouched to avoid damaging custom layouts.
        if ($is_full_document && $custom_template === '') {
            return (string) apply_filters('mailskin_full_document', $message, $type, $settings);
        }

        $extra_head = '';
        $document_title = '';
        if ($is_full_document) {
            if (preg_match('/<title[^>]*>(.*?)<\\/title>/is', $message, $title_match)) {
                $document_title = trim(wp_strip_all_tags($title_match[1]));
            }
            if (preg_match_all('/<style\\b[^>]*>.*?<\\/style>/is', $message, $style_matches)) {
                $extra_head = implode("\n", $style_matches[0]);
            }
            if (preg_match('/<body\\b[^>]*>(.*?)<\\/body>/is', $message, $body_match)) {
                $message = $body_match[1];
            } else {
                return $message;
            }
        }

        $body = $this->is_html($message)
            ? wp_kses_post($message)
            : nl2br(esc_html($message), false);

        $defaults = [
            'bg_color' => '#f3f4f6',
            'container_bg' => '#ffffff',
            'border_color' => '#e5e7eb',
            'header_bg' => '#ffffff',
            'footer_bg' => '#f9fafb',
            'text_color' => '#1f2937',
            'muted_color' => '#6b7280',
            'link_color' => '#2563eb',
            'font_stack' => 'Arial, Helvetica, sans-serif',
            'logo_align' => 'center',
            'logo_width' => 160,
            'logo_max_width' => '160px',
        ];
        $options = wp_parse_args(is_array($settings['template_options'] ?? null) ? $settings['template_options'] : [], $defaults);
        foreach (['bg_color','container_bg','border_color','header_bg','footer_bg','text_color','muted_color','link_color'] as $key) {
            $options[$key] = sanitize_hex_color($options[$key]) ?: $defaults[$key];
        }

        $logo_url = !empty($settings['logo']) ? esc_url_raw($settings['logo']) : '';
        $logo_width = max(40, min(600, absint($options['logo_width'])));
        $logo_max_width = max(40, min(600, absint($options['logo_max_width']))) . 'px';
        $logo_align = in_array($options['logo_align'], ['left','center','right'], true) ? $options['logo_align'] : 'center';
        $font_stack = preg_replace('/[^a-zA-Z0-9 ,\'"-]/', '', (string) $options['font_stack']);
        if ($font_stack === '') { $font_stack = $defaults['font_stack']; }

        $site_name = get_bloginfo('name');
        $social_links = $this->normalize_social_links($settings['social_links'] ?? []);
        $preheader = trim((string) ($settings['preheader'] ?? ''));
        if ($preheader === '') {
            $preheader = wp_trim_words(wp_strip_all_tags($message), 18, '…');
        }

        $context = [
            'email_title' => esc_html($subject !== '' ? $subject : ($document_title !== '' ? $document_title : $site_name)),
            'preheader' => esc_html($preheader),
            'bg_color' => esc_attr($options['bg_color']),
            'container_bg' => esc_attr($options['container_bg']),
            'border_color' => esc_attr($options['border_color']),
            'header_bg' => esc_attr($options['header_bg']),
            'footer_bg' => esc_attr($options['footer_bg']),
            'text_color' => esc_attr($options['text_color']),
            'muted_color' => esc_attr($options['muted_color']),
            'link_color' => esc_attr($options['link_color']),
            'font_stack' => esc_attr($font_stack),
            'logo_align' => $logo_align,
            'logo_url' => $logo_url,
            'logo_width' => (string) $logo_width,
            'logo_max_width' => esc_attr($logo_max_width),
            'site_url' => esc_url(home_url('/')),
            'site_name' => esc_html($site_name),
            'year' => esc_html(wp_date('Y')),
            'content' => $body,
            'footer_html' => wp_kses_post($settings['footer'] ?? ''),
            'footer_social' => !empty($settings['footer_social']) && !empty($social_links),
            'social_links' => $social_links,
            'extra_head' => $extra_head,
        ];
        $context = apply_filters('mailskin_template_context', $context, $message, $type, $settings, $fallback);

        $template = $custom_template;
        if ($template === '') {
            $template_path = MAILSKIN_DIR . 'templates/default.html';
            $template = is_readable($template_path) ? (string) file_get_contents($template_path) : '';
        }
        if ($template === '' || strpos($template, '{{content}}') === false) {
            throw new \\RuntimeException('MailSkin template is missing or does not contain {{content}}.');
        }

        $html = $this->template_engine->render($template, $context);
        return (string) apply_filters('mailskin_rendered_html', $html, $type, $settings, $fallback);
    }

    private function normalize_social_links($links): array {
        if (!is_array($links)) { return []; }
        $result = [];
        foreach (array_slice($links, 0, 8) as $link) {
            if (!is_array($link)) { continue; }
            $url = esc_url_raw($link['url'] ?? '');
            $label = sanitize_text_field($link['label'] ?? '');
            if ($url === '' || $label === '') { continue; }
            $result[] = ['url' => esc_url($url), 'label' => esc_html($label)];
        }
        return $result;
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
