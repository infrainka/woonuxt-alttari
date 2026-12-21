# Bittiviidakon Stripe Payout Sync

Fills in the real **Stripe Fee** and **Stripe Payout** lines on WooCommerce orders paid through the
headless WooNuxt storefront.

## Why it exists

The storefront confirms the card payment in the browser, so the WooCommerce Stripe Gateway never
sees the charge and never records its fee or net amount. This plugin looks the numbers up from
Stripe once an order is paid and stores them the same way the Gateway does for its own orders.

It also checks that Stripe charged the same amount as the order total. If they differ (for example
the shipping method was changed after the payment was created), the order gets a **WARNING** note
and the `_biv_stripe_amount_mismatch` meta, so the order can be checked in Stripe and refunded.

## Install

1. Copy the `biv-stripe-payout-sync` folder to `wp-content/plugins/` on the WordPress site.
2. Activate **Bittiviidakon Stripe Payout Sync** (WooCommerce and the WooCommerce Stripe Gateway
   must be active).

New orders are handled automatically a few seconds after payment, in the background through Action
Scheduler. A failed lookup is retried twice (5 and 10 minutes later); failures are logged under
**WooCommerce → Status → Logs** (source `biv-stripe-payout-sync`).

## Existing orders (WP-CLI)

Old orders still carry the wrong values written by the storefront. Fix them with:

    wp biv-stripe-payout sync --all --dry-run --limit=20   # preview
    wp biv-stripe-payout sync --all                        # apply (newest 100 unsynced orders)
    wp biv-stripe-payout sync 1234 1235                    # specific orders

Orders that have refunds are skipped so the refund's fee adjustment is not overwritten.
