<?php
define('ABSPATH', __DIR__ . '/');
define('MAILSKIN_DIR', dirname(__DIR__) . '/');

function apply_filters($hook, $value, ...$args) { return $value; }
function wp_kses_post($value) { return strip_tags((string) $value, '<p><br><strong><em><a><ul><ol><li><div><span><table><tr><td><img>'); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_url($value) { return htmlspecialchars((string) filter_var($value, FILTER_SANITIZE_URL), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function esc_url_raw($value) { return (string) filter_var($value, FILTER_SANITIZE_URL); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function sanitize_hex_color($value) { return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) ? $value : null; }
function get_bloginfo($key) { return $key === 'name' ? 'MailSkin Demo' : ''; }
function wp_date($format) { return '2026'; }
function absint($value) { return abs((int) $value); }
function wp_parse_args($args, $defaults) { return array_merge($defaults, is_array($args) ? $args : []); }
function home_url($path = '/') { return 'https://example.com' . $path; }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }
function wp_trim_words($text, $num_words = 55, $more = null) {
    $words = preg_split('/\\s+/', trim((string) $text));
    return count($words) > $num_words ? implode(' ', array_slice($words, 0, $num_words)) . ($more ?? '') : implode(' ', $words);
}

require MAILSKIN_DIR . 'includes/class-template-engine.php';
require MAILSKIN_DIR . 'includes/class-renderer.php';

$renderer = new \MailSkin\Renderer();
$html = $renderer->render('<p>Hello <strong>there</strong>.</p>', 'test', [
    'logo' => 'https://example.com/logo.png',
    'footer' => '<p>Support team</p>',
    'footer_social' => 1,
    'social_links' => [
        ['url' => 'https://example.com', 'label' => 'Website'],
        ['url' => 'https://example.org', 'label' => 'Community'],
    ],
], false, 'Order confirmation');

$checks = [
    '<!DOCTYPE html>' => 'doctype',
    '<title>Order confirmation</title>' => 'subject title',
    'max-width:600px' => 'responsive container',
    '@media screen and (max-width: 600px)' => 'mobile CSS',
    'Hello <strong>there</strong>.' => 'HTML body content',
    'https://example.com/logo.png' => 'logo URL',
    'Support team' => 'footer HTML',
    '>Website</a>' => 'social link label',
];
foreach ($checks as $needle => $label) {
    if (strpos($html, $needle) === false) {
        fwrite(STDERR, "Renderer smoke test failed: missing {$label}.\n");
        exit(1);
    }
}
if (strpos($html, '{{') !== false) {
    fwrite(STDERR, "Renderer smoke test failed: unresolved template token.\n");
    exit(1);
}
$specific = $renderer->render('<p>Reset request body</p>', 'core.password_reset', [
    'template_html' => '<html><body><div class="global">{{content}}</div></body></html>',
    'template_overrides' => [
        'core.password_reset' => '<html><body><section><strong>Reset-specific</strong>{{content}}</section></body></html>',
    ],
], false, 'Reset your password');
if (strpos($specific, 'Reset-specific') === false || strpos($specific, 'global') !== false) {
    fwrite(STDERR, "Renderer did not prioritize the email-type template override.\\n");
    exit(1);
}

echo "Renderer smoke tests passed.\\n";
