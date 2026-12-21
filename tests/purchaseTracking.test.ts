import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { getTrackablePurchase, hasPurchaseBeenTracked, markPurchaseTracked, type PurchaseOrderLike } from '../woonuxt_base/app/utils/purchaseTracking.ts';

const paidOrder = (overrides: Partial<PurchaseOrderLike> = {}): PurchaseOrderLike => ({
  databaseId: 1234,
  orderNumber: '1234',
  status: 'PROCESSING',
  needsPayment: false,
  rawTotal: '55.22',
  lineItems: { nodes: [{ quantity: 2, rawTotal: '40.00', productId: 10, variationId: null, product: { node: { name: 'Necklace' } } }] },
  ...overrides,
});

const memoryStorage = () => {
  const data = new Map<string, string>();
  return { getItem: (key: string) => data.get(key) ?? null, setItem: (key: string, value: string) => void data.set(key, value) };
};

describe('getTrackablePurchase', () => {
  it('returns the purchase for processing and completed orders', () => {
    for (const status of ['PROCESSING', 'COMPLETED']) {
      const purchase = getTrackablePurchase(paidOrder({ status }));
      assert.deepEqual(purchase, {
        transactionId: '1234',
        value: 55.22,
        items: [{ id: '10', name: 'Necklace', price: 20, quantity: 2 }],
      });
    }
  });

  it('does not track orders whose payment is not confirmed or that are dead', () => {
    for (const status of ['PENDING', 'ON_HOLD', 'FAILED', 'CANCELLED', 'REFUNDED', 'CHECKOUT_DRAFT', null]) {
      assert.equal(getTrackablePurchase(paidOrder({ status })), null, String(status));
    }
    assert.equal(getTrackablePurchase(paidOrder({ needsPayment: true })), null);
  });

  it('does not track a missing or zero total (checkout fallback order has no rawTotal)', () => {
    for (const rawTotal of [undefined, null, '', '   ', '0', '0.00', 'abc', '-5']) {
      assert.equal(getTrackablePurchase(paidOrder({ rawTotal })), null, String(rawTotal));
    }
  });

  it('does not track orders without an id or without usable line items', () => {
    assert.equal(getTrackablePurchase(paidOrder({ databaseId: null, orderNumber: null })), null);
    assert.equal(getTrackablePurchase(paidOrder({ lineItems: { nodes: [] } })), null);
    assert.equal(getTrackablePurchase(paidOrder({ lineItems: null })), null);
    assert.equal(getTrackablePurchase(paidOrder({ lineItems: { nodes: [{ quantity: 1, rawTotal: '5', productId: null, variationId: null }] } })), null);
    assert.equal(getTrackablePurchase(null), null);
  });

  it('prefers the variation id, treats variationId 0 as absent, and defaults a bad quantity to 1', () => {
    const purchase = getTrackablePurchase(
      paidOrder({
        lineItems: {
          nodes: [
            { quantity: 1, rawTotal: '10', productId: 10, variationId: 77 },
            { quantity: 1, rawTotal: '10', productId: 11, variationId: 0 },
            { quantity: null, rawTotal: '10', productId: 12, variationId: null },
          ],
        },
      }),
    );
    assert.deepEqual(
      purchase?.items.map((item) => [item.id, item.quantity]),
      [
        ['77', 1],
        ['11', 1],
        ['12', 1],
      ],
    );
  });
});

describe('purchase tracked guard', () => {
  it('is only set once marked, per transaction', () => {
    const storage = memoryStorage();
    assert.equal(hasPurchaseBeenTracked(storage, '1234'), false);
    markPurchaseTracked(storage, '1234');
    assert.equal(hasPurchaseBeenTracked(storage, '1234'), true);
    assert.equal(hasPurchaseBeenTracked(storage, '9999'), false);
  });

  it('does not throw when storage is unavailable', () => {
    const broken = {
      getItem: () => {
        throw new Error('denied');
      },
      setItem: () => {
        throw new Error('denied');
      },
    };
    assert.equal(hasPurchaseBeenTracked(broken, '1'), false);
    assert.doesNotThrow(() => markPurchaseTracked(broken, '1'));
    assert.equal(hasPurchaseBeenTracked(null, '1'), false);
  });
});
