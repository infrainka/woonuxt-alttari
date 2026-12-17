<?php
if (!defined('ABSPATH')) {
	exit;
}

function biv_promo_enqueue_assets() {
	wp_register_style('biv-promo-style', BIV_PROMO_URL . 'assets/promo-strip.css', array(), BIV_PROMO_VERSION);
}
add_action('wp_enqueue_scripts', 'biv_promo_enqueue_assets');

/**
 * Renders the currently active campaign (if any) using the same colors as the frontend's dark/burgundy
 * themes. Only intended as an in-WordPress preview/fallback (e.g. on a classic page or a non-headless
 * install) — the headless WooNuxt storefront gets the same data via the "bivPromoStrip" GraphQL field.
 */
function biv_promo_shortcode() {
	$campaign = biv_promo_get_active_campaign();
	if (!$campaign) {
		return '';
	}

	wp_enqueue_style('biv-promo-style');

	$accent = $campaign['accent_color'] ?: '#a7001b';
	$classes = 'biv-promo-strip biv-promo-strip--' . esc_attr($campaign['theme']);

	ob_start();
	?>
	<div class="<?php echo esc_attr($classes); ?>" style="--biv-promo-accent: <?php echo esc_attr($accent); ?>;">
		<span class="biv-promo-message"><?php echo esc_html($campaign['message']); ?></span>
		<?php if (!empty($campaign['code'])) : ?>
			<span class="biv-promo-code"><?php echo esc_html__('Koodi:', 'biv-promo-strip'); ?> <?php echo esc_html($campaign['code']); ?></span>
		<?php endif; ?>
		<?php if (!empty($campaign['link_text']) && !empty($campaign['link_url'])) : ?>
			<a class="biv-promo-link" href="<?php echo esc_url($campaign['link_url']); ?>"><?php echo esc_html($campaign['link_text']); ?></a>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode('biv_promo_strip', 'biv_promo_shortcode');
