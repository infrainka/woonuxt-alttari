<?php
if (!defined('ABSPATH')) {
	exit;
}

function biv_promo_admin_menu() {
	add_options_page('Promo Strip', 'Promo Strip', 'manage_options', 'biv-promo-strip', 'biv_promo_render_settings_page');
}
add_action('admin_menu', 'biv_promo_admin_menu');

function biv_promo_register_settings() {
	register_setting('biv_promo_settings_group', BIV_PROMO_OPTION, array('sanitize_callback' => 'biv_promo_sanitize_campaigns'));
}
add_action('admin_init', 'biv_promo_register_settings');

function biv_promo_admin_assets($hook) {
	if ($hook !== 'settings_page_biv-promo-strip') {
		return;
	}
	wp_enqueue_style('wp-color-picker');
	wp_enqueue_script('wp-color-picker');
	wp_add_inline_script('wp-color-picker', "jQuery(function($){ $('.biv-promo-color').wpColorPicker(); });");
}
add_action('admin_enqueue_scripts', 'biv_promo_admin_assets');

/** Renders one campaign's fields. Used both for existing rows (server-side) and, via its JS twin
 *  in the <script> block below, for rows added client-side with "Lisää kampanja". */
function biv_promo_render_campaign_row($index, $campaign) {
	$campaign = wp_parse_args($campaign, biv_promo_default_campaign());
	$name = 'biv_promo_campaigns[' . (int) $index . ']';
	?>
	<div class="biv-promo-admin-row" style="background:#fff; border:1px solid #ccd0d4; padding:18px; margin-bottom:18px; max-width:900px;">
		<input type="hidden" name="<?php echo esc_attr($name); ?>[id]" value="<?php echo esc_attr($campaign['id']); ?>">

		<p>
			<label><strong>Kampanjan nimi (vain omaan käyttöön):</strong><br>
			<input type="text" name="<?php echo esc_attr($name); ?>[label]" value="<?php echo esc_attr($campaign['label']); ?>" style="width:60%;" placeholder="esim. Joulu 2026"></label>
			&nbsp;&nbsp;
			<label><strong>Pikamalli:</strong>
			<select class="biv-promo-preset-select">
				<option value="">— valitse —</option>
				<?php foreach (biv_promo_season_presets() as $key => $preset) : ?>
					<option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($preset['label']); ?></option>
				<?php endforeach; ?>
			</select></label>
		</p>

		<p>
			<label><input type="checkbox" name="<?php echo esc_attr($name); ?>[enabled]" value="1" <?php checked($campaign['enabled']); ?>> <strong>Käytössä</strong></label>
		</p>

		<table class="form-table" style="margin-top:0;">
			<tr>
				<th style="width:160px;"><label>Sijainti</label></th>
				<td>
					<select name="<?php echo esc_attr($name); ?>[position]" class="biv-promo-position">
						<option value="top" <?php selected($campaign['position'], 'top'); ?>>Top (sivun yläreuna)</option>
						<option value="bottom" <?php selected($campaign['position'], 'bottom'); ?>>Bottom (sivun alareuna)</option>
					</select>
				</td>
			</tr>
			<tr>
				<th><label>Värivaihtoehto</label></th>
				<td>
					<select name="<?php echo esc_attr($name); ?>[theme]" class="biv-promo-theme">
						<option value="dark" <?php selected($campaign['theme'], 'dark'); ?>>Tumma — hillitty punainen reunus</option>
						<option value="burgundy" <?php selected($campaign['theme'], 'burgundy'); ?>>Burgundi</option>
					</select>
				</td>
			</tr>
			<tr>
				<th><label>Korostusväri (valinnainen)</label></th>
				<td>
					<input type="text" class="biv-promo-color biv-promo-accent" name="<?php echo esc_attr($name); ?>[accent_color]" value="<?php echo esc_attr($campaign['accent_color']); ?>">
					<p class="description">Ylikirjoittaa reunuksen värin, esim. vihreä jouluun tai pinkki ystävänpäivään. Tyhjä = teeman oletusväri.</p>
				</td>
			</tr>
			<tr>
				<th><label>Viesti</label></th>
				<td><input type="text" class="biv-promo-message" name="<?php echo esc_attr($name); ?>[message]" value="<?php echo esc_attr($campaign['message']); ?>" maxlength="90" style="width:100%;"></td>
			</tr>
			<tr>
				<th><label>Koodi (valinnainen)</label></th>
				<td><input type="text" class="biv-promo-code" name="<?php echo esc_attr($name); ?>[code]" value="<?php echo esc_attr($campaign['code']); ?>" maxlength="30"></td>
			</tr>
			<tr>
				<th><label>Linkin teksti (valinnainen)</label></th>
				<td><input type="text" name="<?php echo esc_attr($name); ?>[link_text]" value="<?php echo esc_attr($campaign['link_text']); ?>" maxlength="30"></td>
			</tr>
			<tr>
				<th><label>Linkin osoite (valinnainen)</label></th>
				<td><input type="text" name="<?php echo esc_attr($name); ?>[link_url]" value="<?php echo esc_attr($campaign['link_url']); ?>" style="width:60%;" placeholder="https://... tai /tuotteet"></td>
			</tr>
			<tr>
				<th><label>Alkaa (valinnainen)</label></th>
				<td><input type="date" name="<?php echo esc_attr($name); ?>[start_date]" value="<?php echo esc_attr($campaign['start_date']); ?>"></td>
			</tr>
			<tr>
				<th><label>Päättyy (valinnainen)</label></th>
				<td><input type="date" name="<?php echo esc_attr($name); ?>[end_date]" value="<?php echo esc_attr($campaign['end_date']); ?>"></td>
			</tr>
		</table>

		<button type="button" class="button biv-promo-remove-row">Poista kampanja</button>
	</div>
	<?php
}

function biv_promo_render_settings_page() {
	if (!current_user_can('manage_options')) {
		return;
	}

	$campaigns = get_option(BIV_PROMO_OPTION, array());
	if (!is_array($campaigns)) {
		$campaigns = array();
	}

	$active = biv_promo_get_active_campaign();
	?>
	<div class="wrap">
		<h1>Promo Strip</h1>
		<p>Hallitse verkkokaupan yläpalkin/alapalkin kampanjaviestejä (esim. Joulu, Black Friday). Näkyy automaattisesti verkkokaupan etusivulla WPGraphQL-kentän <code>bivPromoStrip</code> kautta, ja paikallisesti WordPressissä lyhytkoodilla <code>[biv_promo_strip]</code>.</p>

		<?php if ($active) : ?>
			<div class="notice notice-success" style="padding:10px 12px;">
				<strong>Juuri nyt näkyvissä:</strong> <?php echo esc_html($active['label'] ?: $active['message']); ?>
			</div>
		<?php else : ?>
			<div class="notice notice-info" style="padding:10px 12px;">
				<strong>Ei aktiivista kampanjaa juuri nyt.</strong> Tiedote ei näy verkkokaupassa.
			</div>
		<?php endif; ?>

		<p class="description">
			Jos kampanjalle ei aseteta alkamis-/päättymispäivää, se on päällä aina kun "Käytössä" on valittuna. Jos useampi kampanja osuu samaan päivään, päivämäärällinen (ajastettu) kampanja ohittaa aina ajastamattoman — näin joulumyynti käynnistyy ja päättyy automaattisesti ilman, että pysyvä tiedote pitää muistaa kytkeä pois.
		</p>

		<form method="post" action="options.php">
			<?php settings_fields('biv_promo_settings_group'); ?>

			<div id="biv-promo-rows-wrapper">
				<?php foreach ($campaigns as $index => $campaign) : ?>
					<?php biv_promo_render_campaign_row($index, $campaign); ?>
				<?php endforeach; ?>
			</div>

			<button type="button" class="button button-primary" id="biv-promo-add-row">Lisää kampanja</button>
			<?php submit_button('Tallenna asetukset'); ?>
		</form>
	</div>

	<script>
	document.addEventListener('DOMContentLoaded', function () {
		var wrapper = document.getElementById('biv-promo-rows-wrapper');
		var addButton = document.getElementById('biv-promo-add-row');
		var index = <?php echo (int) count($campaigns); ?>;
		var presets = <?php echo wp_json_encode(biv_promo_season_presets()); ?>;

		function rowTemplate(i) {
			var presetOptions = Object.keys(presets).map(function (key) {
				return '<option value="' + key + '">' + presets[key].label + '</option>';
			}).join('');

			return '' +
				'<div class="biv-promo-admin-row" style="background:#fff; border:1px solid #ccd0d4; padding:18px; margin-bottom:18px; max-width:900px;">' +
					'<input type="hidden" name="biv_promo_campaigns[' + i + '][id]" value="">' +
					'<p>' +
						'<label><strong>Kampanjan nimi (vain omaan käyttöön):</strong><br>' +
						'<input type="text" name="biv_promo_campaigns[' + i + '][label]" value="" style="width:60%;" placeholder="esim. Joulu 2026"></label>' +
						'&nbsp;&nbsp;' +
						'<label><strong>Pikamalli:</strong> <select class="biv-promo-preset-select"><option value="">— valitse —</option>' + presetOptions + '</select></label>' +
					'</p>' +
					'<p><label><input type="checkbox" name="biv_promo_campaigns[' + i + '][enabled]" value="1"> <strong>Käytössä</strong></label></p>' +
					'<table class="form-table" style="margin-top:0;">' +
						'<tr><th style="width:160px;"><label>Sijainti</label></th><td>' +
							'<select name="biv_promo_campaigns[' + i + '][position]" class="biv-promo-position">' +
								'<option value="top">Top (sivun yläreuna)</option>' +
								'<option value="bottom">Bottom (sivun alareuna)</option>' +
							'</select>' +
						'</td></tr>' +
						'<tr><th><label>Värivaihtoehto</label></th><td>' +
							'<select name="biv_promo_campaigns[' + i + '][theme]" class="biv-promo-theme">' +
								'<option value="dark">Tumma — hillitty punainen reunus</option>' +
								'<option value="burgundy">Burgundi</option>' +
							'</select>' +
						'</td></tr>' +
						'<tr><th><label>Korostusväri (valinnainen)</label></th><td>' +
							'<input type="text" class="biv-promo-color biv-promo-accent" name="biv_promo_campaigns[' + i + '][accent_color]" value="">' +
							'<p class="description">Ylikirjoittaa reunuksen värin, esim. vihreä jouluun tai pinkki ystävänpäivään. Tyhjä = teeman oletusväri.</p>' +
						'</td></tr>' +
						'<tr><th><label>Viesti</label></th><td><input type="text" class="biv-promo-message" name="biv_promo_campaigns[' + i + '][message]" value="" maxlength="90" style="width:100%;"></td></tr>' +
						'<tr><th><label>Koodi (valinnainen)</label></th><td><input type="text" class="biv-promo-code" name="biv_promo_campaigns[' + i + '][code]" value="" maxlength="30"></td></tr>' +
						'<tr><th><label>Linkin teksti (valinnainen)</label></th><td><input type="text" name="biv_promo_campaigns[' + i + '][link_text]" value="" maxlength="30"></td></tr>' +
						'<tr><th><label>Linkin osoite (valinnainen)</label></th><td><input type="text" name="biv_promo_campaigns[' + i + '][link_url]" value="" style="width:60%;" placeholder="https://... tai /tuotteet"></td></tr>' +
						'<tr><th><label>Alkaa (valinnainen)</label></th><td><input type="date" name="biv_promo_campaigns[' + i + '][start_date]" value=""></td></tr>' +
						'<tr><th><label>Päättyy (valinnainen)</label></th><td><input type="date" name="biv_promo_campaigns[' + i + '][end_date]" value=""></td></tr>' +
					'</table>' +
					'<button type="button" class="button biv-promo-remove-row">Poista kampanja</button>' +
				'</div>';
		}

		addButton.addEventListener('click', function () {
			wrapper.insertAdjacentHTML('beforeend', rowTemplate(index));
			initColorPickers();
			index++;
		});

		wrapper.addEventListener('click', function (e) {
			if (e.target.classList.contains('biv-promo-remove-row')) {
				e.target.closest('.biv-promo-admin-row').remove();
			}
		});

		// Quick-fill a row's label/theme/accent/message/code from a preset. Copy only — the admin
		// can still edit every field afterwards, and nothing saves until the form is submitted.
		wrapper.addEventListener('change', function (e) {
			if (!e.target.classList.contains('biv-promo-preset-select')) {
				return;
			}
			var preset = presets[e.target.value];
			if (!preset) {
				return;
			}
			var row = e.target.closest('.biv-promo-admin-row');
			row.querySelector('input[name$="[label]"]').value = preset.label;
			row.querySelector('.biv-promo-message').value = preset.message;
			row.querySelector('.biv-promo-code').value = preset.code;
			row.querySelector('.biv-promo-theme').value = preset.theme;
			var accentField = row.querySelector('.biv-promo-accent');
			accentField.value = preset.accent_color;
			if (window.jQuery && jQuery.fn.wpColorPicker) {
				jQuery(accentField).wpColorPicker('color', preset.accent_color);
			}
		});

		function initColorPickers() {
			if (window.jQuery && jQuery.fn.wpColorPicker) {
				jQuery('.biv-promo-color').wpColorPicker();
			}
		}
	});
	</script>
	<?php
}
