<?php
namespace MailSkin;

if (!defined('ABSPATH')) { exit; }

/**
 * Conservative message classification. Integrations may provide an exact type
 * through the mailskin_email_type filter instead of relying on subject text.
 */
final class Detector {
    public function detect(array $mail): string {
        $explicit = apply_filters('mailskin_email_type', '', $mail);
        if (is_string($explicit) && preg_match('/^[a-z0-9_.-]+$/', $explicit)) {
            return $explicit;
        }

        $subject = trim(wp_strip_all_tags((string) ($mail['subject'] ?? '')));
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($subject) : strtolower($subject);

        // Core notifications have stable, localized subject filters upstream;
        // this conservative fallback recognizes common English defaults only.
        if (preg_match('/password.*(reset|change)|reset.*password/i', $normalized)) {
            return 'core.password_reset';
        }
        if (preg_match('/new (user|account)|your account/i', $normalized)) {
            return 'core.new_user';
        }

        if (function_exists('WC') && preg_match('/(order|退款|订单)/iu', $subject)) {
            return 'woocommerce.order';
        }
        return 'unknown';
    }
}
