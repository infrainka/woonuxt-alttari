# Bittiviidakon Promo Strip

A WordPress plugin for Alttari's seasonal sale banner (Joulu, Black Friday, Ystävänpäivä, etc.). It
follows the same pattern as the other `biv-*` plugins already running this site (e.g.
`biv-faq-accordion`): a small settings page under **Settings → Promo Strip**, plus a custom field
exposed over WPGraphQL so the headless WooNuxt storefront can read it.

## What it does

* You create one or more **campaigns** (e.g. "Joulu 2026", "Black Friday"), each with its own
  message, discount code, optional link, color theme, position (top/bottom of the page), and an
  optional **start/end date**.
* Campaigns with dates automatically turn on and off on their own — no need to remember to flip a
  switch on 1 Dec and back off on 27 Dec.
* You can also leave a campaign's dates empty to make it an "always on" fallback banner (e.g. a
  permanent shipping message) that automatically steps aside whenever a dated campaign is live.
* If more than one campaign happens to be live at once, a dated one always wins over an "always on"
  one; ties beyond that are broken by the row order in the admin list.
* The WooNuxt storefront polls this automatically — editing a campaign takes effect immediately on
  the live site, no rebuild/redeploy needed.

## Install

1. Zip the `biv-promo-strip` folder (or copy it as-is) into `wp-content/plugins/biv-promo-strip/`
   on the WordPress site.
2. Activate **Bittiviidakon Promo Strip** under Plugins.
3. Make sure **WPGraphQL** is active (the plugin registers its `bivPromoStrip` field through it; if
   WPGraphQL is missing or deactivated, the plugin simply won't expose that field and the
   storefront banner stays hidden — nothing breaks).
4. Go to **Settings → Promo Strip** and add a campaign.

## Using the quick season presets

Each campaign row has a **Pikamalli** (quick template) dropdown with ready-made Finnish copy for
Joulu, Black Friday, Ystävänpäivä, Pääsiäinen, Kesäale and Uutuus. Picking one fills in the label,
message, code, theme and accent color — review/edit everything before saving, then add the dates
and click **Tallenna asetukset**.

## Fields per campaign

| Field | Notes |
| --- | --- |
| Kampanjan nimi | Internal label only, never shown to shoppers. |
| Käytössä | Master on/off switch for this campaign. |
| Sijainti | `top` or `bottom` of the page. |
| Värivaihtoehto | `dark` (near-black, red hairline by default) or `burgundy`. |
| Korostusväri | Optional hex override for the hairline accent, e.g. a seasonal green or pink. |
| Viesti | The banner text. |
| Koodi | Optional discount code shown next to the message. |
| Linkin teksti / osoite | Optional call-to-action link (both must be set to show). |
| Alkaa / Päättyy | Optional schedule. Leave both empty for an always-on banner. |

## How the storefront gets this data

The plugin registers a `bivPromoStrip` field on WPGraphQL's `RootQuery`, resolving to whichever
campaign is currently live (or `enabled: false` if none is). The WooNuxt frontend's
`usePromoStrip` composable (`woonuxt_base/app/composables/usePromoStrip.ts`) queries it directly —
the same way the existing `FaqAccordion.vue` component queries `bivFaqItems` — and
`PromoStrip.vue` renders it as a fixed bar pinned to the top or bottom of the viewport, shifting
the sticky header/cookie banner out of the way so nothing overlaps. Closing the strip only hides
it for that browser tab session; a small "Tarjous" tab then appears (bottom-left) so the shopper
can bring it back without reloading.

## Local preview before installing on WordPress

`[biv_promo_strip]` is also available as a WordPress shortcode, so you can sanity-check a
campaign's copy and colors on any WordPress page before it goes live on the storefront.

## Not included

The design reference used while building this plugin (a local-only HTML mock-up reviewed
separately) is not bundled here: it used Alttari homepage/product photos solely as a visual
stand-in for that review, and those image rights were never confirmed for reuse. This plugin and
the WooNuxt component ship with no bundled images — only CSS colors.
