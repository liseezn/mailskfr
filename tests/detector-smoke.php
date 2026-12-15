<?php
define('ABSPATH', __DIR__ . '/');
define('MAILSKIN_DIR', dirname(__DIR__) . '/');
function apply_filters($hook, $value, ...$args) { return $value; }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }
function get_option($key, $default = false) { return []; }

require MAILSKIN_DIR . 'includes/class-detector.php';
require MAILSKIN_DIR . 'includes/class-template-engine.php';
require MAILSKIN_DIR . 'includes/class-renderer.php';
require MAILSKIN_DIR . 'includes/class-mailskin.php';

$detector = new \MailSkin\Detector();
$cases = [
    [['headers' => ['X-MailSkin-Type: core.password_reset']], 'core.password_reset'],
    [['headers' => "From: site@example.com\r\nX-MailSkin-Type: core.new_user"], 'core.new_user'],
    [['headers' => ['X-MailSkin-Type: woocommerce.order']], 'woocommerce.order'],
    [['subject' => 'Reset password'], 'core.password_reset'],
    [['subject' => 'A routine message'], 'unknown'],
];

foreach ($cases as [$mail, $expected]) {
    $actual = $detector->detect($mail);
    if ($actual !== $expected) {
        fwrite(STDERR, "Detector smoke test failed. Expected {$expected}; got {$actual}.\n");
        exit(1);
    }
}

$plugin = \MailSkin\Plugin::instance();
$core_reset = $plugin->tag_password_reset_email(['subject' => 'Localized subject', 'headers' => []]);
$new_user = $plugin->tag_new_user_email(['subject' => 'Localized welcome', 'headers' => 'From: site@example.com']);
$woo = $plugin->tag_woocommerce_email('From: shop@example.com', 'customer_processing_order');
$woo_non_order = $plugin->tag_woocommerce_email('From: shop@example.com', 'customer_new_account');

$adapter_cases = [
    [$core_reset, 'core.password_reset'],
    [$new_user, 'core.new_user'],
    [['headers' => $woo], 'woocommerce.order'],
];
foreach ($adapter_cases as [$email, $expected]) {
    if ($detector->detect($email) !== $expected) {
        fwrite(STDERR, "Native adapter smoke test failed for {$expected}.\n");
        exit(1);
    }
}
if (strpos((string) $woo_non_order, 'X-MailSkin-Type') !== false) {
    fwrite(STDERR, "WooCommerce non-order email was incorrectly tagged.\n");
    exit(1);
}

$filtered = $plugin->filter_mail([
    'subject' => 'A localized transactional email',
    'message' => '<p>Keep this content unchanged.</p>',
    'headers' => ['X-MailSkin-Type: core.password_reset', 'X-Test-Header: retained'],
]);
$filtered_headers = is_array($filtered['headers']) ? $filtered['headers'] : [];
if (count(array_filter($filtered_headers, static function ($header) {
    return stripos((string) $header, 'X-MailSkin-Type:') === 0;
})) !== 0 || !in_array('X-Test-Header: retained', $filtered_headers, true)) {
    fwrite(STDERR, "Internal routing header was not safely removed.\\n");
    exit(1);
}

echo "Detector and native adapter smoke tests passed.\\n";
