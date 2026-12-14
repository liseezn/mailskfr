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
    }
    public function filter_mail(array $args): array {
        $settings = get_option('mailskin_settings', []);
        if (!is_array($settings) || empty($settings['enabled']) || !empty($args['mailskin_skip'])) {
            return $args;
        }
        if (defined('MAILSKIN_RENDERING') && MAILSKIN_RENDERING) { return $args; }
        $type = $this->detector->detect($args);
        $enabled = isset($settings['types']) && is_array($settings['types']) ? $settings['types'] : ['core.password_reset'=>1,'core.new_user'=>1,'woocommerce.*'=>1];
        $known_enabled = !empty($enabled[$type]) || ($type === 'woocommerce.unknown' && !empty($enabled['woocommerce.*']));
        $is_unknown = $type === 'unknown';
        if (!$known_enabled && !($is_unknown && !empty($settings['fallback_enabled']))) { return $args; }
        try {
            $args['message'] = $this->renderer->render((string)($args['message'] ?? ''), $type, $settings, $is_unknown);
            $headers = $args['headers'] ?? [];
            if (!is_array($headers)) { $headers = preg_split('/\r?\n/', (string)$headers) ?: []; }
            $headers = array_values(array_filter($headers, static fn($h) => stripos((string)$h, 'Content-Type:') !== 0));
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
            $args['headers'] = $headers;
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) { error_log('MailSkin render failed: ' . $e->getMessage()); }
        }
        return $args;
    }
    public function register_settings(): void {
        register_setting('mailskin', 'mailskin_settings', [
            'type'=>'array', 'sanitize_callback'=>[$this, 'sanitize_settings'], 'default'=>[]
        ]);
    }
    public function sanitize_settings($input): array {
        $input = is_array($input) ? $input : [];
        return [
            'enabled'=>!empty($input['enabled']) ? 1 : 0,
            'fallback_enabled'=>!empty($input['fallback_enabled']) ? 1 : 0,
            'logo'=>isset($input['logo']) ? esc_url_raw($input['logo']) : '',
            'brand_color'=>sanitize_hex_color($input['brand_color'] ?? '#2563eb') ?: '#2563eb',
            'footer'=>wp_kses_post($input['footer'] ?? ''),
            'types'=>[
                'core.password_reset'=>!empty($input['core_password_reset']) ? 1 : 0,
                'core.new_user'=>!empty($input['core_new_user']) ? 1 : 0,
                'woocommerce.*'=>!empty($input['woocommerce']) ? 1 : 0,
            ],
        ];
    }
    public function admin_menu(): void {
        add_options_page('MailSkin', 'MailSkin', 'manage_options', 'mailskin', [$this, 'settings_page']);
    }
    public function settings_page(): void {
        if (!current_user_can('manage_options')) { return; }
        $s = get_option('mailskin_settings', []);
        ?>
        <div class="wrap"><h1>MailSkin</h1>
        <p><?php esc_html_e('Brand transactional emails while leaving delivery to your existing mail plugin.', 'mailskin'); ?></p>
        <form method="post" action="options.php">
        <?php settings_fields('mailskin'); ?>
        <table class="form-table"><tbody>
        <tr><th scope="row">Enable rendering</th><td><label><input type="checkbox" name="mailskin_settings[enabled]" value="1" <?php checked(!empty($s['enabled'])); ?>> Enable MailSkin</label></td></tr>
        <tr><th scope="row">Fallback</th><td><label><input type="checkbox" name="mailskin_settings[fallback_enabled]" value="1" <?php checked(!empty($s['fallback_enabled'])); ?>> Wrap unrecognized emails</label></td></tr>
        <tr><th scope="row">Logo URL</th><td><input class="regular-text" type="url" name="mailskin_settings[logo]" value="<?php echo esc_attr($s['logo'] ?? ''); ?>"></td></tr>
        <tr><th scope="row">Brand color</th><td><input type="color" name="mailskin_settings[brand_color]" value="<?php echo esc_attr($s['brand_color'] ?? '#2563eb'); ?>"></td></tr>
        <tr><th scope="row">Footer HTML</th><td><textarea class="large-text" rows="4" name="mailskin_settings[footer]"><?php echo esc_textarea($s['footer'] ?? ''); ?></textarea></td></tr>
        <tr><th scope="row">Email types</th><td>
        <label><input type="checkbox" name="mailskin_settings[core_password_reset]" value="1" <?php checked(!empty($s['types']['core.password_reset'])); ?>> Password reset</label><br>
        <label><input type="checkbox" name="mailskin_settings[core_new_user]" value="1" <?php checked(!empty($s['types']['core.new_user'])); ?>> New user</label><br>
        <label><input type="checkbox" name="mailskin_settings[woocommerce]" value="1" <?php checked(!empty($s['types']['woocommerce.*'])); ?>> WooCommerce emails</label>
        </td></tr></tbody></table><?php submit_button(); ?></form>
        <hr><h2>Send a test email</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="mailskin_test"><?php wp_nonce_field('mailskin_test'); ?>
        <p><input type="email" name="recipient" required value="<?php echo esc_attr(get_option('admin_email')); ?>"></p>
        <?php submit_button('Send test'); ?></form></div>
        <?php
    }
    public function send_test(): void {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'mailskin')); }
        check_admin_referer('mailskin_test');
        $to = sanitize_email(wp_unslash($_POST['recipient'] ?? ''));
        if (!is_email($to)) { wp_die(esc_html__('Invalid recipient.', 'mailskin')); }
        $sent = wp_mail($to, '[MailSkin] Test email', '<p>MailSkin test message.</p>');
        $url = add_query_arg(['page'=>'mailskin','mailskin_test'=>$sent ? 'sent' : 'failed'], admin_url('options-general.php'));
        wp_safe_redirect($url); exit;
    }
}