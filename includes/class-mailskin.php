<?php
namespace MailSkin;

if (!defined('ABSPATH')) { exit; }

final class Plugin {
    private static ?Plugin $instance = null;
    private Detector $detector;
    private Renderer $renderer;

    private function __construct() {
        $this->detector = new Detector();
        $this->renderer = new Renderer();
    }

    public static function instance(): Plugin {
        return self::$instance ??= new self();
    }

    public function init(): void {
        add_filter('wp_mail', [$this, 'filter_mail'], 5);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_mailskin_test', [$this, 'send_test']);
        add_action('admin_post_mailskin_export', [$this, 'export_settings']);
        add_action('admin_post_mailskin_import', [$this, 'import_settings']);
    }

    public function filter_mail(array $args): array {
        $settings = get_option('mailskin_settings', []);
        if (!is_array($settings) || empty($settings['enabled']) || !empty($args['mailskin_skip'])) {
            return $args;
        }
        if (apply_filters('mailskin_should_skip', false, $args, $settings)) {
            return $args;
        }

        $headers = $this->normalize_headers($args['headers'] ?? []);
        $content_type = $this->content_type($headers);

        // Do not rewrite multipart messages: attachments, alternative bodies,
        // inline images and custom MIME boundaries belong to the mail producer.
        if (stripos($content_type, 'multipart/') === 0 || stripos($content_type, 'text/calendar') === 0) {
            return $args;
        }
        if ($content_type !== '' && stripos($content_type, 'text/html') !== 0 && stripos($content_type, 'text/plain') !== 0) {
            return $args;
        }

        $type = $this->detector->detect($args);
        $types = isset($settings['types']) && is_array($settings['types']) ? $settings['types'] : [];
        $is_unknown = $type === 'unknown';
        $is_enabled = !empty($types[$type]);
        if (strpos($type, 'woocommerce.') === 0) {
            $is_enabled = $is_enabled || !empty($types['woocommerce.*']);
        }
        if (!$is_enabled && !($is_unknown && !empty($settings['fallback_enabled']))) {
            return $args;
        }

        try {
            $original = (string) ($args['message'] ?? '');
            $rendered = $this->renderer->render($original, $type, $settings, $is_unknown);
            if ($rendered === $original) {
                // Full HTML documents and intentionally untouched content keep
                // their existing content-type and sender-owned markup.
                return $args;
            }
            $args['message'] = $rendered;
            $headers = array_values(array_filter($headers, static function ($header) {
                return stripos(trim((string) $header), 'content-type:') !== 0;
            }));
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
            $args['headers'] = $headers;
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('MailSkin render failed; original message retained: ' . $e->getMessage());
            }
        }
        return $args;
    }

    private function normalize_headers($headers): array {
        if (is_string($headers)) {
            $headers = preg_split('/\\r?\\n/', $headers) ?: [];
        }
        if (!is_array($headers)) { return []; }
        $normalized = [];
        foreach ($headers as $key => $value) {
            if (is_string($key) && !is_int($key)) {
                $normalized[] = $key . ': ' . (string) $value;
            } else {
                $normalized[] = (string) $value;
            }
        }
        return $normalized;
    }

    private function content_type(array $headers): string {
        foreach ($headers as $header) {
            if (preg_match('/^\\s*content-type\\s*:\\s*([^;]+)/i', (string) $header, $match)) {
                return trim($match[1]);
            }
        }
        return '';
    }

    public function register_settings(): void {
        register_setting('mailskin', 'mailskin_settings', [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize_settings'],
            'default' => [],
        ]);
    }

    public function sanitize_settings($input): array {
        $input = is_array($input) ? $input : [];
        $types = is_array($input['types'] ?? null) ? $input['types'] : [];
        return [
            'enabled' => !empty($input['enabled']) ? 1 : 0,
            'fallback_enabled' => !empty($input['fallback_enabled']) ? 1 : 0,
            'logo' => isset($input['logo']) ? esc_url_raw($input['logo']) : '',
            'brand_color' => sanitize_hex_color($input['brand_color'] ?? '#2563eb') ?: '#2563eb',
            'footer' => wp_kses_post($input['footer'] ?? ''),
            'template_html' => wp_kses_post($input['template_html'] ?? ''),
            'types' => [
                'core.password_reset' => !empty($input['core_password_reset']) || !empty($types['core.password_reset']) ? 1 : 0,
                'core.new_user' => !empty($input['core_new_user']) || !empty($types['core.new_user']) ? 1 : 0,
                'woocommerce.*' => !empty($input['woocommerce']) || !empty($types['woocommerce.*']) ? 1 : 0,
            ],
        ];
    }

    public function admin_menu(): void {
        add_options_page('MailSkin', 'MailSkin', 'manage_options', 'mailskin', [$this, 'settings_page']);
    }

    public function settings_page(): void {
        if (!current_user_can('manage_options')) { return; }
        $s = get_option('mailskin_settings', []);
        $s = is_array($s) ? $s : [];
        $types = is_array($s['types'] ?? null) ? $s['types'] : [];
        ?>
        <div class="wrap">
            <h1>MailSkin</h1>
            <p><?php esc_html_e('Brand selected WordPress emails while leaving delivery to your existing mail plugin.', 'mailskin'); ?></p>
            <?php if (isset($_GET['mailskin_test'])): ?>
                <div class="notice notice-<?php echo sanitize_key(wp_unslash($_GET['mailskin_test'])) === 'sent' ? 'success' : 'error'; ?> is-dismissible"><p><?php echo sanitize_key(wp_unslash($_GET['mailskin_test'])) === 'sent' ? esc_html__('wp_mail() accepted the test message. This does not confirm delivery.', 'mailskin') : esc_html__('wp_mail() reported that the test message could not be sent.', 'mailskin'); ?></p></div>
            <?php endif; ?>
            <form method="post" action="options.php">
                <?php settings_fields('mailskin'); ?>
                <table class="form-table"><tbody>
                    <tr><th scope="row"><?php esc_html_e('Rendering', 'mailskin'); ?></th><td><label><input type="checkbox" name="mailskin_settings[enabled]" value="1" <?php checked(!empty($s['enabled'])); ?>> <?php esc_html_e('Enable MailSkin', 'mailskin'); ?></label></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Fallback', 'mailskin'); ?></th><td><label><input type="checkbox" name="mailskin_settings[fallback_enabled]" value="1" <?php checked(!empty($s['fallback_enabled'])); ?>> <?php esc_html_e('Wrap unrecognized emails (test carefully)', 'mailskin'); ?></label></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Logo URL', 'mailskin'); ?></th><td><input class="regular-text" type="url" name="mailskin_settings[logo]" value="<?php echo esc_attr($s['logo'] ?? ''); ?>"></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Brand color', 'mailskin'); ?></th><td><input type="color" name="mailskin_settings[brand_color]" value="<?php echo esc_attr($s['brand_color'] ?? '#2563eb'); ?>"></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Footer HTML', 'mailskin'); ?></th><td><textarea class="large-text" rows="4" name="mailskin_settings[footer]"><?php echo esc_textarea($s['footer'] ?? ''); ?></textarea></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Custom HTML template', 'mailskin'); ?></th><td><textarea class="large-text code" rows="12" name="mailskin_settings[template_html]"><?php echo esc_textarea($s['template_html'] ?? ''); ?></textarea><p class="description"><?php esc_html_e('Optional email body template. Must contain {{content}}. Tokens: {{site_name}}, {{year}}, {{logo}}, {{brand_color}}. HTML is sanitized before use.', 'mailskin'); ?></p></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Email types', 'mailskin'); ?></th><td>
                        <label><input type="checkbox" name="mailskin_settings[core_password_reset]" value="1" <?php checked(!empty($types['core.password_reset'])); ?>> <?php esc_html_e('Password reset', 'mailskin'); ?></label><br>
                        <label><input type="checkbox" name="mailskin_settings[core_new_user]" value="1" <?php checked(!empty($types['core.new_user'])); ?>> <?php esc_html_e('New user', 'mailskin'); ?></label><br>
                        <label><input type="checkbox" name="mailskin_settings[woocommerce]" value="1" <?php checked(!empty($types['woocommerce.*'])); ?>> <?php esc_html_e('WooCommerce order emails (best-effort detection)', 'mailskin'); ?></label>
                    </td></tr>
                </tbody></table>
                <?php submit_button(); ?>
            </form>
            <hr><h2><?php esc_html_e('Send a test email', 'mailskin'); ?></h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mailskin_export">
                <?php wp_nonce_field('mailskin_export'); ?>
                <?php submit_button(__('Export settings JSON', 'mailskin'), 'secondary'); ?>
            </form>
            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mailskin_import">
                <?php wp_nonce_field('mailskin_import'); ?>
                <p><input type="file" name="settings_file" accept="application/json,.json" required></p>
                <?php submit_button(__('Import settings JSON', 'mailskin'), 'secondary'); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mailskin_test">
                <?php wp_nonce_field('mailskin_test'); ?>
                <p><input type="email" name="recipient" required value="<?php echo esc_attr(get_option('admin_email')); ?>"></p>
                <?php submit_button(__('Send test', 'mailskin')); ?>
            </form>
        </div>
        <?php
    }


    public function export_settings(): void {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'mailskin')); }
        check_admin_referer('mailskin_export');
        $payload = [
            'schema_version' => 1,
            'plugin' => 'MailSkin',
            'settings' => get_option('mailskin_settings', []),
        ];
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="mailskfr-settings.json"');
        echo wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function import_settings(): void {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'mailskin')); }
        check_admin_referer('mailskin_import');
        $file = $_FILES['settings_file'] ?? null;
        if (!is_array($file) || !empty($file['error']) || empty($file['tmp_name']) || (int) ($file['size'] ?? 0) > 262144) {
            wp_die(esc_html__('Upload a valid JSON file smaller than 256 KB.', 'mailskin'));
        }
        $raw = file_get_contents($file['tmp_name']);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded) || (int) ($decoded['schema_version'] ?? 0) !== 1 || !is_array($decoded['settings'] ?? null)) {
            wp_die(esc_html__('Invalid or unsupported MailSkin settings JSON.', 'mailskin'));
        }
        update_option('mailskin_settings', $this->sanitize_settings($decoded['settings']));
        $url = add_query_arg(['page' => 'mailskin', 'mailskin_import' => 'success'], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }

    public function send_test(): void {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'mailskin')); }
        check_admin_referer('mailskin_test');
        $to = sanitize_email(wp_unslash($_POST['recipient'] ?? ''));
        if (!is_email($to)) { wp_die(esc_html__('Invalid recipient.', 'mailskin')); }
        $sent = wp_mail($to, '[MailSkin] Test email', '<p>MailSkin test message.</p>', ['Content-Type: text/html; charset=UTF-8']);
        $url = add_query_arg(['page' => 'mailskin', 'mailskin_test' => $sent ? 'sent' : 'failed'], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }
}
