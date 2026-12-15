<?php
namespace MailSkin;

if (!defined('ABSPATH')) { exit; }

final class Plugin {
    private static ?Plugin $instance = null;
    private Detector $detector;
    private Renderer $renderer;
    private ?string $pending_alt_body = null;
    private ?string $pending_alt_html = null;

    private function __construct() {
        $this->detector = new Detector();
        $this->renderer = new Renderer();
    }

    public static function instance(): Plugin {
        return self::$instance ??= new self();
    }

    public function init(): void {
        add_filter('wp_mail', [$this, 'filter_mail'], 5);
        add_filter('pre_wp_mail', [$this, 'clear_alt_body_if_short_circuited'], PHP_INT_MAX, 2);
        add_action('phpmailer_init', [$this, 'add_alternative_body']);
        add_action('wp_mail_succeeded', [$this, 'clear_pending_alt_body']);
        add_action('wp_mail_failed', [$this, 'clear_pending_alt_body']);
        add_filter('retrieve_password_notification_email', [$this, 'tag_password_reset_email'], 10, 4);
        add_filter('wp_new_user_notification_email', [$this, 'tag_new_user_email'], 10, 3);
        add_filter('wp_new_user_notification_email_admin', [$this, 'tag_new_user_email'], 10, 3);
        add_filter('woocommerce_email_headers', [$this, 'tag_woocommerce_email'], 10, 4);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_mailskin_test', [$this, 'send_test']);
        add_action('admin_post_mailskin_export', [$this, 'export_settings']);
        add_action('admin_post_mailskin_import', [$this, 'import_settings']);
    }

    /**
     * Attach an internal type marker while WordPress/WooCommerce still knows
     * which notification is being composed. The marker is consumed by Detector.
     */
    public function tag_password_reset_email($email, $key = '', $user_login = '', $user_data = null) {
        return $this->tag_email_array($email, 'core.password_reset');
    }

    public function tag_new_user_email($email, $user = null, $blogname = '') {
        return $this->tag_email_array($email, 'core.new_user');
    }

    public function tag_woocommerce_email($headers, $email_id = '', $object = null, $email = null) {
        $order_email_ids = [
            'new_order', 'cancelled_order', 'failed_order',
            'customer_on_hold_order', 'customer_processing_order',
            'customer_completed_order', 'customer_refunded_order',
            'customer_invoice', 'customer_note',
        ];
        if (!in_array((string) $email_id, $order_email_ids, true)) {
            return $headers;
        }
        return $this->append_type_header($headers, 'woocommerce.order');
    }

    private function tag_email_array($email, string $type) {
        if (!is_array($email)) { return $email; }
        $email['headers'] = $this->append_type_header($email['headers'] ?? [], $type);
        return $email;
    }

    private function append_type_header($headers, string $type) {
        $marker = 'X-MailSkin-Type: ' . $type;
        if (is_array($headers)) {
            $headers[] = $marker;
            return $headers;
        }
        $headers = trim((string) $headers);
        return $headers === '' ? $marker : $headers . "\r\n" . $marker;
    }

    /**
     * Add a plain-text alternative only for messages MailSkin has transformed.
     * PHPMailer creates multipart/alternative when HTML mode and AltBody are set.
     */
    public function add_alternative_body($phpmailer): void {
        if (
            $this->pending_alt_body !== null &&
            $this->pending_alt_html !== null &&
            is_object($phpmailer) &&
            property_exists($phpmailer, 'AltBody') &&
            property_exists($phpmailer, 'Body') &&
            hash_equals($this->pending_alt_html, (string) $phpmailer->Body)
        ) {
            $phpmailer->AltBody = $this->pending_alt_body;
        }
        $this->pending_alt_body = null;
        $this->pending_alt_html = null;
    }

    public function clear_pending_alt_body($mail_data = null): void {
        $this->pending_alt_body = null;
        $this->pending_alt_html = null;
    }

    public function clear_alt_body_if_short_circuited($preempt, $mail_atts = [] ) {
        if ($preempt !== null) {
            $this->pending_alt_body = null;
            $this->pending_alt_html = null;
        }
        return $preempt;
    }

    public function filter_mail(array $args): array {
        $settings = get_option('mailskin_settings', []);
        $headers = $this->normalize_headers($args['headers'] ?? []);
        $type = $this->detector->detect($args);

        // Adapter markers are internal routing metadata, never an outbound mail header.
        $clean_headers = array_values(array_filter($headers, static function ($header) {
            return stripos(trim((string) $header), 'x-mailskin-type:') !== 0;
        }));
        if ($clean_headers !== $headers) {
            $headers = $clean_headers;
            $args['headers'] = $headers;
        }

        if (!is_array($settings) || empty($settings['enabled']) || !empty($args['mailskin_skip'])) {
            return $args;
        }
        if (apply_filters('mailskin_should_skip', false, $args, $settings)) {
            return $args;
        }

        $content_type = $this->content_type($headers);

        // Do not rewrite multipart messages: attachments, alternative bodies,
        // inline images and custom MIME boundaries belong to the mail producer.
        if (stripos($content_type, 'multipart/') === 0 || stripos($content_type, 'text/calendar') === 0) {
            return $args;
        }
        if ($content_type !== '' && stripos($content_type, 'text/html') !== 0 && stripos($content_type, 'text/plain') !== 0) {
            return $args;
        }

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
            $rendered = $this->renderer->render($original, $type, $settings, $is_unknown, (string) ($args['subject'] ?? ''));
            if ($rendered === $original) {
                // Full HTML documents and intentionally untouched content keep
                // their existing content-type and sender-owned markup.
                return $args;
            }
            $this->pending_alt_html = $rendered;
            $this->pending_alt_body = $this->renderer->to_plain_text($rendered);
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
            'template_html' => $this->sanitize_email_template($input['template_html'] ?? ''),
            'template_overrides' => $this->sanitize_template_overrides($input['template_overrides'] ?? []),
            'preheader' => sanitize_text_field($input['preheader'] ?? ''),
            'footer_social' => !empty($input['footer_social']) ? 1 : 0,
            'social_links' => $this->sanitize_social_links($input['social_links_json'] ?? ''),
            'template_options' => [
                'bg_color' => sanitize_hex_color($input['bg_color'] ?? '#f3f4f6') ?: '#f3f4f6',
                'container_bg' => sanitize_hex_color($input['container_bg'] ?? '#ffffff') ?: '#ffffff',
                'border_color' => sanitize_hex_color($input['border_color'] ?? '#e5e7eb') ?: '#e5e7eb',
                'header_bg' => sanitize_hex_color($input['header_bg'] ?? '#ffffff') ?: '#ffffff',
                'footer_bg' => sanitize_hex_color($input['footer_bg'] ?? '#f9fafb') ?: '#f9fafb',
                'text_color' => sanitize_hex_color($input['text_color'] ?? '#1f2937') ?: '#1f2937',
                'muted_color' => sanitize_hex_color($input['muted_color'] ?? '#6b7280') ?: '#6b7280',
                'link_color' => sanitize_hex_color($input['link_color'] ?? '#2563eb') ?: '#2563eb',
                'font_stack' => sanitize_text_field($input['font_stack'] ?? 'Arial, Helvetica, sans-serif'),
                'logo_align' => in_array(($input['logo_align'] ?? 'center'), ['left','center','right'], true) ? $input['logo_align'] : 'center',
                'logo_width' => max(40, min(600, absint($input['logo_width'] ?? 160))),
                'logo_max_width' => max(40, min(600, absint($input['logo_max_width'] ?? 160))),
            ],
            'types' => [
                'core.password_reset' => !empty($input['core_password_reset']) || !empty($types['core.password_reset']) ? 1 : 0,
                'core.new_user' => !empty($input['core_new_user']) || !empty($types['core.new_user']) ? 1 : 0,
                'woocommerce.*' => !empty($input['woocommerce']) || !empty($types['woocommerce.*']) ? 1 : 0,
            ],
        ];
    }


    private function sanitize_template_overrides($overrides): array {
        if (!is_array($overrides)) { return []; }
        $allowed_types = ['core.password_reset', 'core.new_user', 'woocommerce.order'];
        $clean = [];
        foreach ($allowed_types as $type) {
            $clean[$type] = $this->sanitize_email_template($overrides[$type] ?? '');
        }
        return $clean;
    }


    private function sanitize_email_template($template): string {
        if (!is_string($template) || trim($template) === '') { return ''; }
        $allowed = wp_kses_allowed_html('post');
        $allowed['html'] = ['lang' => true];
        $allowed['head'] = [];
        $allowed['title'] = [];
        $allowed['style'] = ['type' => true, 'media' => true];
        $allowed['body'] = ['style' => true, 'class' => true];
        $allowed['meta'] = ['charset' => true, 'name' => true, 'content' => true, 'http-equiv' => true];
        $allowed['table'] = ['role' => true, 'width' => true, 'cellpadding' => true, 'cellspacing' => true, 'border' => true, 'align' => true, 'class' => true, 'style' => true];
        $allowed['tr'] = ['align' => true, 'valign' => true, 'class' => true, 'style' => true];
        $allowed['td'] = ['align' => true, 'valign' => true, 'width' => true, 'colspan' => true, 'rowspan' => true, 'class' => true, 'style' => true];
        $allowed['th'] = $allowed['td'];
        $allowed['a'] = ['href' => true, 'target' => true, 'rel' => true, 'class' => true, 'style' => true];
        $allowed['img'] = ['src' => true, 'alt' => true, 'width' => true, 'height' => true, 'border' => true, 'class' => true, 'style' => true];
        $allowed['div'] = ['class' => true, 'style' => true, 'align' => true];
        $allowed['span'] = ['class' => true, 'style' => true];
        $has_doctype = (bool) preg_match('/^\\s*<!doctype\\s+html\\b/i', $template);
        $clean = wp_kses($template, $allowed, ['http', 'https', 'mailto']);
        return ($has_doctype ? "<!DOCTYPE html>\\n" : '') . $clean;
    }

    private function sanitize_social_links($json): array {
        if (!is_string($json) || trim($json) === '') { return []; }
        $decoded = json_decode(wp_unslash($json), true);
        if (!is_array($decoded)) { return []; }
        $links = [];
        foreach (array_slice($decoded, 0, 8) as $item) {
            if (!is_array($item)) { continue; }
            $url = esc_url_raw($item['url'] ?? '');
            $label = sanitize_text_field($item['label'] ?? '');
            if ($url !== '' && $label !== '') { $links[] = ['url' => $url, 'label' => $label]; }
        }
        return $links;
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
                    <tr><th scope="row"><?php esc_html_e('Preheader text', 'mailskin'); ?></th><td><input class="regular-text" type="text" name="mailskin_settings[preheader]" value="<?php echo esc_attr($s['preheader'] ?? ''); ?>"><p class="description"><?php esc_html_e('Optional inbox preview text. Leave blank to derive it from the message.', 'mailskin'); ?></p></td></tr>
                    <?php $o = is_array($s['template_options'] ?? null) ? $s['template_options'] : []; ?>
                    <tr><th scope="row"><?php esc_html_e('Template colors', 'mailskin'); ?></th><td>
                        <?php foreach (['bg_color'=>'Page background','container_bg'=>'Content background','border_color'=>'Border','header_bg'=>'Header background','footer_bg'=>'Footer background','text_color'=>'Text','muted_color'=>'Muted text','link_color'=>'Links'] as $key => $label): ?>
                            <label style="display:inline-block;min-width:190px;margin:0 12px 8px 0;"><?php echo esc_html($label); ?> <input type="color" name="mailskin_settings[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($o[$key] ?? ['bg_color'=>'#f3f4f6','container_bg'=>'#ffffff','border_color'=>'#e5e7eb','header_bg'=>'#ffffff','footer_bg'=>'#f9fafb','text_color'=>'#1f2937','muted_color'=>'#6b7280','link_color'=>'#2563eb'][$key]); ?>"></label>
                        <?php endforeach; ?>
                    </td></tr>
                    <tr><th scope="row"><?php esc_html_e('Logo layout', 'mailskin'); ?></th><td>
                        <select name="mailskin_settings[logo_align]"><option value="left" <?php selected($o['logo_align'] ?? 'center','left'); ?>>Left</option><option value="center" <?php selected($o['logo_align'] ?? 'center','center'); ?>>Center</option><option value="right" <?php selected($o['logo_align'] ?? 'center','right'); ?>>Right</option></select>
                        <label><?php esc_html_e('Width', 'mailskin'); ?> <input type="number" min="40" max="600" name="mailskin_settings[logo_width]" value="<?php echo esc_attr($o['logo_width'] ?? 160); ?>" style="width:80px;"></label>
                        <label><?php esc_html_e('Max width', 'mailskin'); ?> <input type="number" min="40" max="600" name="mailskin_settings[logo_max_width]" value="<?php echo esc_attr($o['logo_max_width'] ?? 160); ?>" style="width:80px;"></label>
                    </td></tr>
                    <tr><th scope="row"><?php esc_html_e('Font stack', 'mailskin'); ?></th><td><input class="regular-text" name="mailskin_settings[font_stack]" value="<?php echo esc_attr($o['font_stack'] ?? 'Arial, Helvetica, sans-serif'); ?>"></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Footer HTML', 'mailskin'); ?></th><td><textarea class="large-text" rows="4" name="mailskin_settings[footer]"><?php echo esc_textarea($s['footer'] ?? ''); ?></textarea></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Social links', 'mailskin'); ?></th><td>
                        <label><input type="checkbox" name="mailskin_settings[footer_social]" value="1" <?php checked(!empty($s['footer_social'])); ?>> <?php esc_html_e('Show social links in footer', 'mailskin'); ?></label>
                        <textarea class="large-text code" rows="5" name="mailskin_settings[social_links_json]"><?php echo esc_textarea(wp_json_encode($s['social_links'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></textarea>
                        <p class="description"><?php esc_html_e('JSON array, for example: [{"label":"Website","url":"https://example.com"},{"label":"Instagram","url":"https://instagram.com/example"}]. Maximum 8 links.', 'mailskin'); ?></p>
                    </td></tr>
                    <tr><th scope="row"><?php esc_html_e('Custom HTML template', 'mailskin'); ?></th><td><textarea class="large-text code" rows="12" name="mailskin_settings[template_html]"><?php echo esc_textarea($s['template_html'] ?? ''); ?></textarea><p class="description"><?php esc_html_e('Optional full HTML document override. Leave blank to use the built-in responsive template. Supports {{content}}, {{email_title}}, {{preheader}}, {{site_name}}, {{year}}, {{logo_url}}, {{site_url}}, {{footer_html}}, {{bg_color}} and other theme tokens; {{#name}}...{{/name}}, {{^name}}...{{/name}} and array sections such as {{#social_links}}...{{/social_links}} are supported. Only administrators can edit templates.', 'mailskin'); ?></p></td></tr>
                    <tr><th scope="row"><?php esc_html_e('Per-type templates', 'mailskin'); ?></th><td>
                        <p class="description"><?php esc_html_e('Optional overrides for individual email types. Leave a field blank to inherit the global custom template, or the built-in template when the global field is also blank.', 'mailskin'); ?></p>
                        <?php foreach (['core.password_reset'=>'Password reset','core.new_user'=>'New user','woocommerce.order'=>'WooCommerce order'] as $template_type => $template_label): ?>
                            <p><strong><?php echo esc_html($template_label); ?></strong><br>
                            <textarea class="large-text code" rows="6" name="mailskin_settings[template_overrides][<?php echo esc_attr($template_type); ?>]"><?php echo esc_textarea($s['template_overrides'][$template_type] ?? ''); ?></textarea></p>
                        <?php endforeach; ?>
                    </td></tr>
                    <tr><th scope="row"><?php esc_html_e('Email types', 'mailskin'); ?></th><td>
                        <label><input type="checkbox" name="mailskin_settings[core_password_reset]" value="1" <?php checked(!empty($types['core.password_reset'])); ?>> <?php esc_html_e('Password reset', 'mailskin'); ?></label><br>
                        <label><input type="checkbox" name="mailskin_settings[core_new_user]" value="1" <?php checked(!empty($types['core.new_user'])); ?>> <?php esc_html_e('New user', 'mailskin'); ?></label><br>
                        <label><input type="checkbox" name="mailskin_settings[woocommerce]" value="1" <?php checked(!empty($types['woocommerce.*'])); ?>> <?php esc_html_e('WooCommerce order emails (best-effort detection)', 'mailskin'); ?></label>
                    </td></tr>
                </tbody></table>
                <?php submit_button(); ?>
            </form>
            <hr><h2><?php esc_html_e('Template preview', 'mailskin'); ?></h2>
            <p class="description"><?php esc_html_e('Preview uses the currently saved settings and sample content. Save changes above before refreshing this preview. The preview does not send an email.', 'mailskin'); ?></p>
            <?php
            try {
                $preview_html = $this->renderer->render(
                    '<h1>Thanks for your order</h1><p>Hello Alex,</p><p>Your order <strong>#MS-1042</strong> has been received. We are preparing it now.</p><table role="presentation" width="100%" cellpadding="8" cellspacing="0"><tr><td>Everyday Backpack</td><td align="right">$49.00</td></tr><tr><td><strong>Total</strong></td><td align="right"><strong>$49.00</strong></td></tr></table><p><a href="https://example.com/orders/MS-1042">View your order</a></p>',
                    'preview.sample',
                    $s,
                    false,
                    '[MailSkin] Your order is confirmed'
                );
            } catch (\Throwable $preview_error) {
                $preview_html = '';
                echo '<div class="notice notice-error inline"><p>' . esc_html__('The preview could not be rendered. Check the custom template and its required {{content}} token.', 'mailskin') . '</p></div>';
            }
            ?>
            <?php if ($preview_html !== ''): ?>
                <div style="max-width:760px;border:1px solid #c3c4c7;background:#fff;padding:8px;">
                    <iframe title="<?php esc_attr_e('MailSkin email template preview', 'mailskin'); ?>" sandbox="" referrerpolicy="no-referrer" style="display:block;width:100%;height:720px;border:0;background:#f3f4f6;" srcdoc="<?php echo esc_attr($preview_html); ?>"></iframe>
                </div>
            <?php endif; ?>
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
        $settings = get_option('mailskin_settings', []);
        $settings = is_array($settings) ? $settings : [];
        try {
            $message = $this->renderer->render(
                '<h1>MailSkin test message</h1><p>This is a sample email rendered with your saved MailSkin settings.</p><p><strong>Order reference:</strong> MS-TEST-1042</p><p><a href="https://example.com">Example link</a></p>',
                'preview.test',
                $settings,
                false,
                '[MailSkin] Test email'
            );
        } catch (\Throwable $e) {
            wp_die(esc_html__('MailSkin could not render the test email. Check your custom template and required {{content}} token.', 'mailskin'));
        }
        // The extra marker is consumed by MailSkin's wp_mail filter and ignored
        // by WordPress itself. It prevents a second rendering pass.
        $sent = wp_mail([
            'to' => $to,
            'subject' => '[MailSkin] Test email',
            'message' => $message,
            'headers' => ['Content-Type: text/html; charset=UTF-8'],
            'mailskin_skip' => true,
        ]);
        $url = add_query_arg(['page' => 'mailskin', 'mailskin_test' => $sent ? 'sent' : 'failed'], admin_url('options-general.php'));
        wp_safe_redirect($url);
        exit;
    }
}
