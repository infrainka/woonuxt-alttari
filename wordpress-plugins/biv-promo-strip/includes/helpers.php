<?php
if (!defined('ABSPATH')) {
	exit;
}

function biv_promo_default_campaign() {
	return array(
		'id'           => '',
		'label'        => '',
		'enabled'      => false,
		'start_date'   => '',
		'end_date'     => '',
		'position'     => 'top',
		'theme'        => 'dark',
		'accent_color' => '',
		'message'      => '',
		'code'         => '',
		'link_text'    => '',
		'link_url'     => '',
	);
}

/**
 * Finnish seasonal quick-fill templates offered in the admin UI ("Pikamalli" dropdown per row).
 * Picking one only fills the row's fields client-side; nothing is saved or activated until the
 * admin reviews it, sets dates if desired, and clicks "Tallenna asetukset".
 */
function biv_promo_season_presets() {
	return array(
		'joulu'        => array('label' => 'Joulu', 'message' => 'Jouluale −15 %', 'code' => 'JOULU15', 'theme' => 'dark', 'accent_color' => '#1f7a4d'),
		'black_friday' => array('label' => 'Black Friday', 'message' => 'Black Friday −20 %', 'code' => 'BF20', 'theme' => 'dark', 'accent_color' => '#000000'),
		'ystavanpaiva' => array('label' => 'Ystävänpäivä', 'message' => 'Ystävänpäivätarjous −10 %', 'code' => 'YSTAVA10', 'theme' => 'burgundy', 'accent_color' => '#c21858'),
		'paasiainen'   => array('label' => 'Pääsiäinen', 'message' => 'Pääsiäisale −10 %', 'code' => 'PAASIAINEN10', 'theme' => 'dark', 'accent_color' => '#a7001b'),
		'kesaale'      => array('label' => 'Kesäale', 'message' => 'Kesäale −20 %', 'code' => 'KESA20', 'theme' => 'dark', 'accent_color' => '#a7001b'),
		'uutuus'       => array('label' => 'Uutuus', 'message' => 'Uutuuksia valikoimassa', 'code' => '', 'theme' => 'dark', 'accent_color' => '#a7001b'),
	);
}

/** Strict Y-m-d validation for the <input type="date"> values the settings page submits. */
function biv_promo_sanitize_date($value) {
	$value = trim((string) $value);
	if ($value === '') {
		return '';
	}
	$date = DateTime::createFromFormat('Y-m-d', $value);
	return ($date && $date->format('Y-m-d') === $value) ? $value : '';
}

function biv_promo_sanitize_campaigns($input) {
	$clean = array();
	if (!is_array($input)) {
		return $clean;
	}

	foreach ($input as $row) {
		if (!is_array($row)) {
			continue;
		}

		$id = sanitize_key($row['id'] ?? '');
		if ($id === '') {
			$id = uniqid('biv_promo_', false);
		}

		$position = in_array($row['position'] ?? '', array('top', 'bottom'), true) ? $row['position'] : 'top';
		$theme = in_array($row['theme'] ?? '', array('dark', 'burgundy'), true) ? $row['theme'] : 'dark';

		$clean[] = array(
			'id'           => $id,
			'label'        => sanitize_text_field($row['label'] ?? ''),
			'enabled'      => !empty($row['enabled']),
			'start_date'   => biv_promo_sanitize_date($row['start_date'] ?? ''),
			'end_date'     => biv_promo_sanitize_date($row['end_date'] ?? ''),
			'position'     => $position,
			'theme'        => $theme,
			'accent_color' => sanitize_hex_color($row['accent_color'] ?? '') ?: '',
			'message'      => sanitize_text_field($row['message'] ?? ''),
			'code'         => sanitize_text_field($row['code'] ?? ''),
			'link_text'    => sanitize_text_field($row['link_text'] ?? ''),
			'link_url'     => !empty($row['link_url']) ? esc_url_raw($row['link_url']) : '',
		);
	}

	return $clean;
}

/** Whether a campaign's schedule covers $today (a site-local "Y-m-d" date). Campaigns without any
 *  dates set are always live while enabled, so a manual "always on" fallback banner stays supported. */
function biv_promo_is_campaign_live($campaign, $today) {
	if (empty($campaign['enabled'])) {
		return false;
	}
	if (!empty($campaign['start_date']) && $today < $campaign['start_date']) {
		return false;
	}
	if (!empty($campaign['end_date']) && $today > $campaign['end_date']) {
		return false;
	}
	return true;
}

/**
 * Resolve the single campaign to display right now. Scheduled (dated) campaigns take priority over
 * "always on" ones so a Christmas sale automatically takes over from a generic banner while it runs,
 * and automatically reverts once its end date passes. List order (top to bottom in the admin) breaks
 * remaining ties.
 */
function biv_promo_get_active_campaign() {
	$campaigns = get_option(BIV_PROMO_OPTION, array());
	if (!is_array($campaigns) || empty($campaigns)) {
		return null;
	}

	$today = current_time('Y-m-d');
	$live = array_values(array_filter($campaigns, function ($campaign) use ($today) {
		return biv_promo_is_campaign_live($campaign, $today);
	}));

	if (empty($live)) {
		return null;
	}

	foreach ($live as $campaign) {
		if (!empty($campaign['start_date']) || !empty($campaign['end_date'])) {
			return $campaign;
		}
	}

	return $live[0];
}
