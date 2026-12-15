<?php
/**
 * Plugin Name: MailSkin
 * Plugin URI: https://github.com/liseezn/mailskfr
 * Description: Brand and render WordPress transactional emails without replacing your mail transport.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: liseezn
 * License: GPL-2.0-or-later
 * Text Domain: mailskin
 */
if (!defined('ABSPATH')) { exit; }

define('MAILSKIN_VERSION', '0.1.0');
define('MAILSKIN_FILE', __FILE__);
define('MAILSKIN_DIR', plugin_dir_path(__FILE__));
define('MAILSKIN_URL', plugin_dir_url(__FILE__));

require_once MAILSKIN_DIR . 'includes/class-detector.php';
require_once MAILSKIN_DIR . 'includes/class-template-engine.php';
require_once MAILSKIN_DIR . 'includes/class-renderer.php';
require_once MAILSKIN_DIR . 'includes/class-mailskin.php';

add_action('plugins_loaded', static function (): void {
    \MailSkin\Plugin::instance()->init();
}, 20);
