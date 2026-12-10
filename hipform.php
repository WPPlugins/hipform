<?php
/**
 * Plugin Name:       Hipform – Healthcare Form Embedder by hipaaform.ai
 * Plugin URI:        https://app.hipaaform.ai/docs/wordpress
 * Description:       Embed secure, HIPAA-ready forms from hipaaform.ai with a block, an Elementor widget or a shortcode. Submissions are sent straight to hipaaform.ai and are never stored in WordPress.
 * Version:           1.0.3
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            hipaaform.ai
 * Author URI:        https://hipaaform.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hipform
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HIPAAFORM_VERSION', '1.0.3' );
define( 'HIPAAFORM_DEFAULT_HOST', 'https://app.hipaaform.ai' );
define( 'HIPAAFORM_FILE', __FILE__ );
define( 'HIPAAFORM_DIR', plugin_dir_path( __FILE__ ) );

require_once HIPAAFORM_DIR . 'includes/render.php';
require_once HIPAAFORM_DIR . 'includes/compat.php';
require_once HIPAAFORM_DIR . 'includes/connection.php';
require_once HIPAAFORM_DIR . 'includes/checks.php';
require_once HIPAAFORM_DIR . 'includes/block.php';
require_once HIPAAFORM_DIR . 'includes/builders.php';

if ( is_admin() ) {
	require_once HIPAAFORM_DIR . 'includes/admin.php';
}

// Copies downloaded from hipaaform.ai carry their own update check; copies from WordPress.org update from there.
if ( file_exists( HIPAAFORM_DIR . 'updater.php' ) ) {
	require_once HIPAAFORM_DIR . 'updater.php';
}
