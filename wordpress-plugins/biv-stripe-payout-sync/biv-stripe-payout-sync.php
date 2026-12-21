<?php
/**
 * Plugin Name: Bittiviidakon Stripe Payout Sync
 * Description: Fills in the real Stripe fee and payout ("Stripe Payout") on orders paid through the headless WooNuxt storefront, and flags orders where Stripe charged a different amount than the order total. Requires WooCommerce and the WooCommerce Stripe Gateway.
 * Version: 1.0.0
 * Author: Bittiviidakon
 * Text Domain: biv-stripe-payout-sync
 * Requires Plugins: woocommerce, woocommerce-gateway-stripe
 */

if (!defined('ABSPATH')) {
	exit;
}

define('BIV_SPS_SYNCED_META', '_biv_stripe_payout_synced');
define('BIV_SPS_MISMATCH_META', '_biv_stripe_amount_mismatch');
define('BIV_SPS_ACTION', 'biv_sps_sync_order');
define('BIV_SPS_GROUP', 'biv-stripe-payout-sync');
define('BIV_SPS_MAX_ATTEMPTS', 3);

/**
 * The storefront confirms the card payment in the browser, so the Stripe Gateway never sees the
 * charge and never records its fee/net. Look the numbers up from Stripe once the order is paid.
 */
function biv_sps_queue_sync($order_id) {
	$order_id = absint($order_id);
	if (!$order_id) {
		return;
	}

	// Action Scheduler ships with WooCommerce; running there keeps the Stripe API call out of checkout.
	if (function_exists('as_has_scheduled_action') && function_exists('as_schedule_single_action')) {
		$args = array($order_id, 1);
		if (!as_has_scheduled_action(BIV_SPS_ACTION, $args, BIV_SPS_GROUP)) {
			as_schedule_single_action(time() + 15, BIV_SPS_ACTION, $args, BIV_SPS_GROUP);
		}
		return;
	}

	biv_sps_run($order_id, BIV_SPS_MAX_ATTEMPTS);
}
add_action('woocommerce_payment_complete', 'biv_sps_queue_sync', 20);
add_action('woocommerce_order_status_processing', 'biv_sps_queue_sync', 20);
add_action('woocommerce_order_status_completed', 'biv_sps_queue_sync', 20);
add_action(BIV_SPS_ACTION, 'biv_sps_run', 10, 2);

function biv_sps_log($message) {
	if (function_exists('wc_get_logger')) {
		wc_get_logger()->info($message, array('source' => 'biv-stripe-payout-sync'));
	}
}

function biv_sps_get_intent_id($order) {
	foreach (array('_stripe_payment_intent_id', '_stripe_intent_id') as $key) {
		$value = $order->get_meta($key);
		if (is_string($value) && 0 === strpos($value, 'pi_')) {
			return $value;
		}
	}

	$transaction_id = (string) $order->get_transaction_id();
	return 0 === strpos($transaction_id, 'pi_') ? $transaction_id : '';
}

/**
 * Reads the charge from Stripe and returns what should be stored on the order.
 *
 * @return array{ok:bool, retry?:bool, reason?:string, fee?:string, net?:string, currency?:string, charged?:int, expected?:int, intent_currency?:string}
 */
function biv_sps_fetch($order) {
	if (!class_exists('WC_Stripe_API') || !class_exists('WC_Stripe_Helper')) {
		return array('ok' => false, 'reason' => 'WooCommerce Stripe Gateway is not active');
	}

	if (0 !== strpos((string) $order->get_payment_method(), 'stripe')) {
		return array('ok' => false, 'reason' => 'not a Stripe order');
	}

	$intent_id = biv_sps_get_intent_id($order);
	if ('' === $intent_id) {
		return array('ok' => false, 'reason' => 'no PaymentIntent id on the order');
	}

	$intent = WC_Stripe_API::request(array(), 'payment_intents/' . rawurlencode($intent_id) . '?expand[]=latest_charge', 'GET');
	if (!is_object($intent) || !empty($intent->error)) {
		return array('ok' => false, 'retry' => true, 'reason' => 'could not load the PaymentIntent from Stripe');
	}

	if ('succeeded' !== ($intent->status ?? '')) {
		return array('ok' => false, 'retry' => 'processing' === ($intent->status ?? ''), 'reason' => 'PaymentIntent status is ' . ($intent->status ?? 'unknown'));
	}

	$charge = $intent->latest_charge ?? null;
	$balance_transaction_id = is_object($charge) ? ($charge->balance_transaction ?? null) : null;
	if (is_object($balance_transaction_id)) {
		$balance_transaction_id = $balance_transaction_id->id ?? null;
	}
	if (empty($balance_transaction_id) || !is_string($balance_transaction_id)) {
		return array('ok' => false, 'retry' => true, 'reason' => 'the charge has no balance transaction yet');
	}

	$balance_transaction = WC_Stripe_API::retrieve('balance/history/' . rawurlencode($balance_transaction_id));
	if (!is_object($balance_transaction) || !empty($balance_transaction->error) || !isset($balance_transaction->fee, $balance_transaction->net, $balance_transaction->currency)) {
		return array('ok' => false, 'retry' => true, 'reason' => 'could not load the balance transaction from Stripe');
	}

	$charged = (int) ($intent->amount_received ?? 0);
	$expected = (int) WC_Stripe_Helper::get_stripe_amount($order->get_total(), $order->get_currency());

	return array(
		'ok' => true,
		'fee' => (string) WC_Stripe_Helper::format_balance_fee($balance_transaction, 'fee'),
		'net' => (string) WC_Stripe_Helper::format_balance_fee($balance_transaction, 'net'),
		'currency' => strtoupper((string) $balance_transaction->currency),
		'charged' => $charged,
		'expected' => $expected,
		'intent_currency' => strtoupper((string) ($intent->currency ?? '')),
	);
}

function biv_sps_apply($order, array $data) {
	$helper = WC_Stripe_Order_Helper::get_instance();
	$helper->update_stripe_fee($order, (float) $data['fee']);
	$helper->update_stripe_net($order, (float) $data['net']);
	$helper->update_stripe_currency($order, $data['currency']);
	$order->update_meta_data(BIV_SPS_SYNCED_META, time());

	$same_currency = strtoupper($order->get_currency()) === $data['intent_currency'];
	if ($same_currency && $data['charged'] !== $data['expected'] && !$order->get_meta(BIV_SPS_MISMATCH_META)) {
		$order->update_meta_data(BIV_SPS_MISMATCH_META, $data['charged']);
		$order->add_order_note(
			sprintf(
				/* translators: 1: amount charged by Stripe, 2: order total */
				__('WARNING: Stripe charged %1$s but the order total is %2$s. Check this payment in the Stripe dashboard and refund the difference if needed.', 'biv-stripe-payout-sync'),
				wc_price($data['charged'] / 100, array('currency' => $order->get_currency())),
				wc_price((float) $order->get_total(), array('currency' => $order->get_currency()))
			)
		);
	}

	$order->save();
}

/**
 * Action Scheduler entry point.
 */
function biv_sps_run($order_id, $attempt = 1) {
	$order = wc_get_order($order_id);
	if (!$order || $order->get_meta(BIV_SPS_SYNCED_META)) {
		return;
	}

	try {
		$data = biv_sps_fetch($order);
	} catch (Throwable $error) {
		$data = array('ok' => false, 'retry' => true, 'reason' => $error->getMessage());
	}

	if (!empty($data['ok'])) {
		biv_sps_apply($order, $data);
		return;
	}

	biv_sps_log(sprintf('Order %d (attempt %d): %s', $order_id, $attempt, $data['reason'] ?? 'unknown error'));

	if (!empty($data['retry']) && $attempt < BIV_SPS_MAX_ATTEMPTS && function_exists('as_schedule_single_action')) {
		as_schedule_single_action(time() + 300 * $attempt, BIV_SPS_ACTION, array($order_id, $attempt + 1), BIV_SPS_GROUP);
	}
}

if (defined('WP_CLI') && WP_CLI) {
	/**
	 * Fills in Stripe fee/payout for existing orders (replaces any values already stored).
	 *
	 * ## OPTIONS
	 *
	 * [<order_id>...]
	 * : Order IDs to sync.
	 *
	 * [--all]
	 * : Sync every Stripe order that has not been synced yet, newest first.
	 *
	 * [--limit=<n>]
	 * : Maximum orders to process with --all. Default 100.
	 *
	 * [--dry-run]
	 * : Show what would be stored without changing anything.
	 *
	 * ## EXAMPLES
	 *
	 *     wp biv-stripe-payout sync 1234 --dry-run
	 *     wp biv-stripe-payout sync --all --limit=50
	 */
	function biv_sps_cli_sync($args, $assoc_args) {
		$dry_run = !empty($assoc_args['dry-run']);
		$ids = array_map('absint', $args);

		if (!empty($assoc_args['all'])) {
			$ids = wc_get_orders(array(
				'limit' => max(1, absint($assoc_args['limit'] ?? 100)),
				'payment_method' => 'stripe',
				'status' => array('wc-processing', 'wc-completed'),
				'orderby' => 'date',
				'order' => 'DESC',
				'return' => 'ids',
				'meta_query' => array(array('key' => BIV_SPS_SYNCED_META, 'compare' => 'NOT EXISTS')),
			));
		}

		if (!$ids) {
			WP_CLI::error('Give at least one order ID or use --all.');
		}

		foreach ($ids as $order_id) {
			$order = wc_get_order($order_id);
			if (!$order) {
				WP_CLI::warning("#$order_id: order not found");
				continue;
			}

			// A refund adds its own (negative) fee/net on top; overwriting would lose that adjustment.
			if ($order->get_refunds()) {
				WP_CLI::warning("#$order_id: skipped, the order has refunds");
				continue;
			}

			$data = biv_sps_fetch($order);
			if (empty($data['ok'])) {
				WP_CLI::warning("#$order_id: " . ($data['reason'] ?? 'failed'));
				continue;
			}

			$summary = sprintf('fee %s, net %s %s, Stripe charged %d vs order total %d (minor units)', $data['fee'], $data['net'], $data['currency'], $data['charged'], $data['expected']);
			if ($dry_run) {
				WP_CLI::log("#$order_id: would store $summary");
				continue;
			}

			biv_sps_apply($order, $data);
			WP_CLI::success("#$order_id: stored $summary");
		}
	}
	WP_CLI::add_command('biv-stripe-payout sync', 'biv_sps_cli_sync');
}
