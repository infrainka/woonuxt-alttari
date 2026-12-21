export interface PurchaseOrderLike {
  databaseId?: number | null;
  orderNumber?: string | null;
  status?: string | null;
  needsPayment?: boolean | null;
  rawTotal?: string | null;
  lineItems?: {
    nodes?: Array<{
      quantity?: number | null;
      rawTotal?: string | null;
      productId?: number | null;
      variationId?: number | null;
      product?: { node?: { name?: string | null } | null } | null;
    }> | null;
  } | null;
}

export interface TrackablePurchase {
  transactionId: string;
  value: number;
  items: Array<{ id: string; name?: string | null; price: number; quantity: number }>;
}

// OrderStatusEnum values (kept as strings so this module stays free of generated imports).
// Pending and On-hold are deliberately excluded: they mean payment has not been confirmed yet.
const CONFIRMED_PURCHASE_STATUSES: ReadonlySet<string> = new Set(['PROCESSING', 'COMPLETED']);

const PURCHASE_TRACKED_STORAGE_PREFIX = 'woonuxt:purchase-tracked:';

/**
 * Returns the purchase payload for an order that is safe to report, or null when the order
 * should not be tracked (yet): payment not confirmed, no usable total (e.g. the checkout
 * fallback order has no `rawTotal`), or no line items.
 */
export function getTrackablePurchase(order: PurchaseOrderLike | null | undefined): TrackablePurchase | null {
  if (!order) return null;
  if (!order.status || !CONFIRMED_PURCHASE_STATUSES.has(order.status)) return null;
  if (order.needsPayment === true) return null;

  const rawTotal = typeof order.rawTotal === 'string' ? order.rawTotal.trim() : '';
  if (!rawTotal) return null;
  const value = Number.parseFloat(rawTotal);
  if (!Number.isFinite(value) || value <= 0) return null;

  const transactionId = String(order.databaseId || order.orderNumber || '');
  if (!transactionId) return null;

  const items = (order.lineItems?.nodes ?? []).flatMap((lineItem) => {
    // variationId can be 0/null for non-variable products, so fall back with || rather than ??
    const id = String(lineItem.variationId || lineItem.productId || '');
    if (!id) return [];
    const quantity = lineItem.quantity && lineItem.quantity > 0 ? lineItem.quantity : 1;
    const lineTotal = Number.parseFloat(lineItem.rawTotal || '0');
    return [{ id, name: lineItem.product?.node?.name, price: Number.isFinite(lineTotal) ? lineTotal / quantity : 0, quantity }];
  });
  if (!items.length) return null;

  return { transactionId, value, items };
}

type StorageLike = Pick<Storage, 'getItem' | 'setItem'>;

export function hasPurchaseBeenTracked(storage: StorageLike | null | undefined, transactionId: string): boolean {
  try {
    return storage?.getItem(PURCHASE_TRACKED_STORAGE_PREFIX + transactionId) === '1';
  } catch {
    return false;
  }
}

// Call only after the event was actually sent, so a skipped/declined attempt never blocks a later valid one.
export function markPurchaseTracked(storage: StorageLike | null | undefined, transactionId: string): void {
  try {
    storage?.setItem(PURCHASE_TRACKED_STORAGE_PREFIX + transactionId, '1');
  } catch {
    // Storage unavailable (private mode/quota); the in-page flag still prevents duplicates for this page view.
  }
}
