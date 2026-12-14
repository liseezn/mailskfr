<?php
namespace MailSkin;
if (!defined('ABSPATH')) { exit; }
final class Detector {
    public function detect(array $mail): string {
        $subject = strtolower((string)($mail['subject'] ?? ''));
        $message = strtolower(wp_strip_all_tags((string)($mail['message'] ?? '')));
        $combined = $subject . ' ' . $message;
        if (str_contains($combined, 'password') && (str_contains($combined, 'reset') || str_contains($combined, 'reset your'))) { return 'core.password_reset'; }
        if (str_contains($combined, 'new user') || str_contains($combined, 'new account')) { return 'core.new_user'; }
        if (function_exists('WC') && (str_contains($subject, 'order') || str_contains($combined, 'order number') || str_contains($combined, 'order #'))) { return 'woocommerce.unknown'; }
        return 'unknown';
    }
}