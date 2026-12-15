<?php
define('ABSPATH', __DIR__ . '/');
function apply_filters($hook, $value, ...$args) { return $value; }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }

require dirname(__DIR__) . '/includes/class-detector.php';

$detector = new \\MailSkin\\Detector();
$cases = [
    [['headers' => ['X-MailSkin-Type: core.password_reset']], 'core.password_reset'],
    [['headers' => "From: site@example.com\\r\\nX-MailSkin-Type: core.new_user"], 'core.new_user'],
    [['headers' => ['X-MailSkin-Type: woocommerce.order']], 'woocommerce.order'],
    [['subject' => 'Reset password'], 'core.password_reset'],
    [['subject' => 'A routine message'], 'unknown'],
];

foreach ($cases as [$mail, $expected]) {
    $actual = $detector->detect($mail);
    if ($actual !== $expected) {
        fwrite(STDERR, "Detector smoke test failed. Expected {$expected}; got {$actual}.\\n");
        exit(1);
    }
}

echo "Detector smoke tests passed.\\n";
