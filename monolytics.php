<?php
/**
 * Plugin Name: Monolytics – Session Replay & Surveys
 * Plugin URI:  https://monolytics.app/integrations/wordpress/
 * Description: Connect your WordPress site to Monolytics and manage the installation directly from your WordPress admin panel.
 * Version: 1.6.0
 * Author: Monolytics
 * Author URI: https://monolytics.app/
 * Text Domain: monolytics
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined('ABSPATH') || exit;

define('MONOLYTICS_PLUGIN_VERSION', '1.6.0');
define('MONOLYTICS_PLUGIN_FILE', __FILE__);
define('MONOLYTICS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MONOLYTICS_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once MONOLYTICS_PLUGIN_DIR . 'src/Autoloader.php';

\MonolyticsWordPress\Autoloader::register();
\MonolyticsWordPress\Plugin::boot(__FILE__);
