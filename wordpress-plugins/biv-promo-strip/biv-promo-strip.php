<?php
/**
 * Plugin Name: Bittiviidakon Promo Strip
 * Description: Seasonal sale banner (Christmas, Black Friday, etc.) with scheduling. Configure campaigns under Settings -> Promo Strip. Exposed to the headless WooNuxt storefront via WPGraphQL ("bivPromoStrip") and available locally as the [biv_promo_strip] shortcode.
 * Version: 1.0.0
 * Author: Bittiviidakon
 * Text Domain: biv-promo-strip
 */

if (!defined('ABSPATH')) {
	exit;
}

define('BIV_PROMO_VERSION', '1.0.0');
define('BIV_PROMO_PATH', plugin_dir_path(__FILE__));
define('BIV_PROMO_URL', plugin_dir_url(__FILE__));
define('BIV_PROMO_OPTION', 'biv_promo_campaigns');

require_once BIV_PROMO_PATH . 'includes/helpers.php';
require_once BIV_PROMO_PATH . 'includes/settings-page.php';
require_once BIV_PROMO_PATH . 'includes/graphql.php';
require_once BIV_PROMO_PATH . 'includes/shortcode.php';

function biv_promo_activate() {
	if (false === get_option(BIV_PROMO_OPTION)) {
		add_option(BIV_PROMO_OPTION, array());
	}
}
register_activation_hook(__FILE__, 'biv_promo_activate');
