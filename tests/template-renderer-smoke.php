<?php
define('ABSPATH', __DIR__ . '/');
define('MAILSKIN_DIR', dirname(__DIR__) . '/');

function apply_filters($hook, $value, ...$args) { return $value; }
function get_option($key, $default = false) { return $GLOBALS['mailskin_test_settings'] ?? $default; }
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
    $words = preg_split('/\s+/', trim((string) $text));
    return count($words) > $num_words ? implode(' ', array_slice($words, 0, $num_words)) . ($more ?? '') : implode(' ', $words);
}

require MAILSKIN_DIR . 'includes/class-detector.php';
require MAILSKIN_DIR . 'includes/class-template-engine.php';
require MAILSKIN_DIR . 'includes/class-renderer.php';
require MAILSKIN_DIR . 'includes/class-mailskin.php';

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
    fwrite(STDERR, "Renderer did not prioritize the email-type template override.\n");
    exit(1);
}

$GLOBALS['mailskin_test_settings'] = [
    'enabled' => 1,
    'types' => ['core.password_reset' => 1],
];
$plugin = \MailSkin\Plugin::instance();
$transformed = $plugin->filter_mail([
    'subject' => 'Reset password',
    'message' => 'Reset request body',
    'headers' => ['Content-Type: text/plain; charset=UTF-8'],
]);
if (strpos($transformed['message'], '<!DOCTYPE html>') === false) {
    fwrite(STDERR, "Mail pipeline did not render the enabled message.\n");
    exit(1);
}
$fake_mailer = (object) ['AltBody' => '', 'Body' => $transformed['message']];
$plugin->add_alternative_body($fake_mailer);
if (strpos($fake_mailer->AltBody, 'Reset request body') === false) {
    fwrite(STDERR, "PHPMailer plain-text alternative was not generated.\n");
    exit(1);
}

$plugin->filter_mail([
    'subject' => 'Reset password',
    'message' => 'Should be discarded on preempt',
    'headers' => ['Content-Type: text/plain; charset=UTF-8'],
]);
$plugin->clear_alt_body_if_short_circuited(true, []);
$preempted_mailer = (object) ['AltBody' => '', 'Body' => 'different body'];
$plugin->add_alternative_body($preempted_mailer);
if ($preempted_mailer->AltBody !== '') {
    fwrite(STDERR, "Preempted wp_mail left a stale alternative body.\n");
    exit(1);
}

$multipart = $plugin->filter_mail([
    'subject' => 'Reset password',
    'message' => 'Do not alter multipart',
    'headers' => ['Content-Type: multipart/mixed; boundary=abc'],
]);
if ($multipart['message'] !== 'Do not alter multipart') {
    fwrite(STDERR, "Multipart message was unexpectedly rewritten.\n");
    exit(1);
}

echo "Renderer and PHPMailer lifecycle smoke tests passed.\n";
