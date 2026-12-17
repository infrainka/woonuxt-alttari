<?php
if (!defined('ABSPATH')) {
	exit;
}

/**
 * Exposes the currently active campaign (see biv_promo_get_active_campaign()) as "bivPromoStrip"
 * on RootQuery, matching the plugin family's existing "biv*" naming (e.g. "bivFaqItems"). Guarded
 * so the site still loads if WPGraphQL is deactivated.
 */
function biv_promo_register_graphql() {
	if (!function_exists('register_graphql_object_type') || !function_exists('register_graphql_field')) {
		return;
	}

	register_graphql_object_type('BivPromoStrip', array(
		'description' => __('The seasonal promo strip currently scheduled to display on the storefront.', 'biv-promo-strip'),
		'fields' => array(
			'id' => array(
				'type' => 'String',
				'description' => __('Stable campaign identifier, used by the frontend to remember per-campaign dismissal.', 'biv-promo-strip'),
			),
			'enabled' => array(
				'type' => array('non_null' => 'Boolean'),
				'description' => __('Whether a campaign is currently live. False means the frontend should render nothing.', 'biv-promo-strip'),
			),
			'position' => array(
				'type' => 'String',
				'description' => __('Where the strip should be pinned: "top" or "bottom".', 'biv-promo-strip'),
			),
			'theme' => array(
				'type' => 'String',
				'description' => __('Color treatment: "dark" or "burgundy".', 'biv-promo-strip'),
			),
			'accentColor' => array(
				'type' => 'String',
				'description' => __('Optional hex color overriding the theme accent (e.g. a seasonal green or pink).', 'biv-promo-strip'),
			),
			'message' => array('type' => 'String'),
			'code' => array('type' => 'String'),
			'linkText' => array('type' => 'String'),
			'linkUrl' => array('type' => 'String'),
		),
	));

	register_graphql_field('RootQuery', 'bivPromoStrip', array(
		'type' => 'BivPromoStrip',
		'description' => __('Resolves the currently active seasonal promo campaign, if any.', 'biv-promo-strip'),
		'resolve' => function () {
			$campaign = biv_promo_get_active_campaign();

			if (!$campaign) {
				return array(
					'id' => '',
					'enabled' => false,
					'position' => 'top',
					'theme' => 'dark',
					'accentColor' => '',
					'message' => '',
					'code' => '',
					'linkText' => '',
					'linkUrl' => '',
				);
			}

			return array(
				'id' => $campaign['id'],
				'enabled' => true,
				'position' => $campaign['position'],
				'theme' => $campaign['theme'],
				'accentColor' => $campaign['accent_color'],
				'message' => $campaign['message'],
				'code' => $campaign['code'],
				'linkText' => $campaign['link_text'],
				'linkUrl' => $campaign['link_url'],
			);
		},
	));
}
add_action('graphql_register_types', 'biv_promo_register_graphql');
