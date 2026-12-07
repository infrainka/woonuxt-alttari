<script lang="ts" setup>
import { StockStatusEnum, ProductTypesEnum, type AddToCartInput, type ProductAttributeInput } from '#gql/default';
import type { ExternalProduct, ProductDetail, Variation, VariationAttribute } from '#types/gql';

const route = useRoute();
const { storeSettings } = useAppConfig();
const { addToCart, isUpdatingCart, isAddingToCart, isOptimisticCartMode } = useCart();
const { frontEndUrl, getErrorMessage } = useHelpers();
const { t } = useI18n();
const gql = useWooGraphQL();
const slug = route.params.slug as string;

const { data, error } = await useAsyncGql('getProduct', { slug, frontEndUrl });
const product = ref<ProductDetail | null>(data.value?.product ?? null);
const quantity = ref<number>(1);
const activeVariation = ref<Variation | null>(null);
const variation = ref<VariationAttribute[]>([]);
const attrValues = ref<ProductAttributeInput[]>([]);

// NEW: holds fully-resolved related products, fetched separately after initial render
const relatedProducts = ref<{ nodes: any[] } | null>(null);

// getErrorMessage also handles session-reset errors; the raw message (it can contain the whole GraphQL query) is logged, never shown.
if (error.value) console.error(getErrorMessage(error.value));
const productLoadError = t('shop.productNotFound');

const normalizeMatchToken = (value?: string | null): string =>
  (value ?? '')
    .toString()
    .trim()
    .toLowerCase()
    .replace(/[\s-_]+/g, '');

const stripPaPrefix = (value?: string | null): string => (value ?? '').toString().replace(/^pa[_-]/i, '');

const normalizeMatchKey = (value?: string | null): string => normalizeMatchToken(stripPaPrefix(value));
const normalizeMatchValue = (value?: string | null): string => normalizeMatchToken(value);
type VariationSelection = Pick<VariationAttribute, 'name' | 'value'>;

const toSelectionName = (name?: string | null): string => {
  if (!name) return '';
  return name.charAt(0).toLowerCase() + name.slice(1);
};

const normalizedVariations = computed(() => {
  const nodes = product.value?.variations?.nodes ?? [];
  return nodes.map((node: Variation) => {
    const attrs: Record<string, string> = {};
    node.attributes?.nodes?.forEach((attr) => {
      const key = normalizeMatchKey(attr.name);
      if (!key) return;
      attrs[key] = normalizeMatchValue(attr.value);
    });

    const specificity = Object.values(attrs).filter(Boolean).length;
    return { variation: node, attrs, specificity };
  });
});

const findMatchingVariation = (selected: VariationSelection[]): Variation | null => {
  if (!selected?.length) return null;

  const selectedMap: Record<string, string> = {};
  selected.forEach((attr) => {
    const key = normalizeMatchKey(attr.name);
    if (!key) return;
    const value = normalizeMatchValue(attr.value);
    if (!value) return;
    selectedMap[key] = value;
  });

  if (Object.keys(selectedMap).length === 0) return null;

  let bestMatch: { variation: Variation; score: number } | null = null;

  for (const candidate of normalizedVariations.value) {
    let matches = true;
    let matchedSpecific = 0;

    for (const [key, value] of Object.entries(selectedMap)) {
      const candidateValue = candidate.attrs[key];
      if (!candidateValue) continue;
      if (candidateValue !== value) {
        matches = false;
        break;
      }
      matchedSpecific += 1;
    }

    if (!matches) continue;

    const score = matchedSpecific * 100 + candidate.specificity;
    if (!bestMatch || score > bestMatch.score) {
      bestMatch = { variation: candidate.variation, score };
    }
  }

  return bestMatch?.variation ?? null;
};

// Pre-select variation based on URL query params BEFORE component mounts
const queryParams = route.query;

const findVariationById = (value?: string | number | null): Variation | null => {
  if (!value || !product.value?.variations?.nodes?.length) return null;
  const parsed = typeof value === 'string' ? Number.parseInt(value, 10) : value;
  if (!parsed || Number.isNaN(parsed)) return null;
  return product.value?.variations?.nodes?.find((node: Variation) => node.databaseId === parsed) ?? null;
};

const buildQuerySelections = (): VariationSelection[] => {
  if (!product.value?.attributes?.nodes?.length) return [];

  const selections: VariationSelection[] = [];
  for (const attr of product.value.attributes.nodes) {
    const key = toSelectionName(attr?.name);
    if (!key) continue;

    const rawQueryValue = queryParams[key];
    if (!rawQueryValue) continue;

    const value = Array.isArray(rawQueryValue) ? rawQueryValue[0] : rawQueryValue;
    const normalizedValue = normalizeMatchValue(value);
    if (!normalizedValue) continue;

    const isValidValue =
      attr.scope === 'LOCAL'
        ? (attr.options ?? []).some((option: string | null) => normalizeMatchValue(option ?? '') === normalizedValue)
        : 'terms' in attr && (attr.terms?.nodes ?? []).some((term) => normalizeMatchValue(term?.slug ?? '') === normalizedValue);

    if (!isValidValue) continue;

    selections.push({
      name: key,
      value: String(value),
    });
  }

  return selections;
};

const queryVariationId = queryParams.variationId ?? queryParams.variation;
const variationFromQuery = findVariationById(Array.isArray(queryVariationId) ? queryVariationId[0] : queryVariationId);

if (variationFromQuery?.attributes?.nodes?.length) {
  variation.value = variationFromQuery.attributes.nodes.map((attr: VariationAttribute) => ({
    name: attr.name || '',
    value: attr.value || '',
    attributeId: attr.attributeId ?? null,
    label: attr.label ?? attr.name ?? '',
  }));
  activeVariation.value = variationFromQuery;
} else {
  const initialSelections = buildQuerySelections();
  if (initialSelections.length > 0) {
    const matched = findMatchingVariation(initialSelections);
    if (matched?.attributes?.nodes?.length) {
      variation.value = matched.attributes.nodes.map((attr: VariationAttribute) => ({
        name: attr.name || '',
        value: attr.value || '',
        attributeId: attr.attributeId ?? null,
        label: attr.label ?? attr.name ?? '',
      }));
      activeVariation.value = matched;
    } else {
      variation.value = initialSelections.map((selection) => ({
        name: selection.name || '',
        value: selection.value || '',
        attributeId: null,
        label: selection.name || '',
      }));
    }
  }
}

const defaultAttributes = computed<{ nodes: VariationAttribute[] } | null>(() => {
  if (variation.value.length > 0) {
    return { nodes: variation.value };
  }
  return product.value?.defaultAttributes ? { nodes: product.value.defaultAttributes.nodes ?? [] } : null;
});

const isSimpleProduct = computed<boolean>(() => product.value?.type === ProductTypesEnum.Simple);
const isVariableProduct = computed<boolean>(() => product.value?.type === ProductTypesEnum.Variable);
const isExternalProduct = computed<boolean>(() => product.value?.type === ProductTypesEnum.External);
const externalProduct = computed<ExternalProduct | null>(() => (isExternalProduct.value ? (product.value as ExternalProduct) : null));
const shouldSkipStockRefresh = computed<boolean>(() => isExternalProduct.value);

const displayProduct = computed<ProductDetail | Variation>(() => activeVariation.value || product.value!);
const priceTarget = computed<ProductDetail | Variation>(() => activeVariation.value || product.value!);
const productImage = computed(() => product.value?.image || null);
const productGallery = computed(() => ({ nodes: product.value?.galleryImages?.nodes ?? [] }));
const averageRating = computed(() => product.value?.averageRating ?? 0);
const reviewCount = computed(() => product.value?.reviewCount ?? 0);

const selectProductInput = computed<AddToCartInput>(() => {
  const input: AddToCartInput = {
    productId: displayProduct.value.databaseId,
    quantity: quantity.value,
  };

  if (activeVariation.value) input.variationId = activeVariation.value.databaseId;
  else if (attrValues.value.length) input.variation = attrValues.value;

  return input;
});

const { trackViewContent, trackAddToCart } = useAnalyticsEvents();

// Price fields are formatted strings (e.g. "19,99 €"); rawPrice already reflects the current
// effective price (sale or regular), falling back to rawSalePrice/rawRegularPrice for safety.
// Variable-product price ranges come through as "10,20" — take the lower bound in that case.
const toNumericPrice = (target: ProductDetail | Variation): number => {
  const raw = target.rawPrice ?? target.rawSalePrice ?? target.rawRegularPrice ?? '0';
  const parsed = Number.parseFloat(String(raw).split(',')[0] ?? '0');
  return Number.isFinite(parsed) ? parsed : 0;
};

const handleAddToCart = (): void => {
  if (!product.value) return;
  if (unselectedAttributes.value.length > 0) return;

  trackAddToCart({
    id: String(displayProduct.value.databaseId ?? product.value.databaseId ?? ''),
    name: product.value.name,
    price: toNumericPrice(displayProduct.value),
    quantity: quantity.value,
  });

  void addToCart(selectProductInput.value, { product: product.value, variation: activeVariation.value });
};

// ViewContent fires once per product page load. It uses the same ID as AddToCart (the variation
// ID when a variation is preselected via the URL, otherwise the product ID).
onMounted(() => {
  if (!product.value) return;
  trackViewContent({
    id: String(displayProduct.value.databaseId ?? product.value.databaseId ?? ''),
    name: product.value.name,
    price: toNumericPrice(displayProduct.value),
    quantity: 1,
  });
});

const updateSelectedVariations = (variations: VariationAttribute[]): void => {
  if (!product.value?.variations) return;

  attrValues.value = variations.map((el) => ({ attributeName: el.name || '', attributeValue: el.value }));
  activeVariation.value = findMatchingVariation(variations);
  variation.value = variations;

  // Update URL with current selections for persistence and sharing (client-side only)
  if (import.meta.client) {
    const query: Record<string, string> = {};
    variations.forEach((v) => {
      if (v.name && v.value) {
        query[v.name] = v.value;
      }
    });
    if (activeVariation.value?.databaseId) {
      query.variationId = String(activeVariation.value.databaseId);
    }

    // Build new URL with query params
    const url = new URL(window.location.href);
    url.search = new URLSearchParams(query).toString();

    // Use replaceState to update URL without triggering navigation/scroll
    window.history.replaceState({ ...window.history.state }, '', url.toString());
  }
};

const mergeLiveStockStatus = (payload: ProductDetail): void => {
  if (product.value) {
    product.value = {
      ...product.value,
      stockStatus: payload.stockStatus ?? product.value.stockStatus,
      variations: product.value.variations
        ? {
            ...product.value.variations,
            nodes:
              product.value.variations.nodes?.map((node, index) => ({
                ...node,
                stockStatus: payload.variations?.nodes?.[index]?.stockStatus || node.stockStatus,
              })) ?? [],
          }
        : undefined,
    };
  }
};

const refreshStockStatus = async (): Promise<void> => {
  try {
    const { product } = await gql.getStockStatus({ slug });
    if (product) mergeLiveStockStatus(product as ProductDetail);
  } catch (error: any) {
    const errorMessage = error?.gqlErrors?.[0]?.message;
    if (errorMessage) console.error(errorMessage);
  }
};

// NEW: fetch full related-product cards after initial render, using the
// lightweight IDs already returned by the main getProduct query
const fetchRelatedProducts = async (): Promise<void> => {
  const ids = product.value?.related?.nodes?.map((n) => n.databaseId).filter(Boolean) ?? [];
  if (!ids.length) return;
  try {
    const { products } = await gql.getRelatedProducts({ ids });
    relatedProducts.value = products ?? null;
  } catch (error: any) {
    const errorMessage = error?.gqlErrors?.[0]?.message;
    if (errorMessage) console.error(errorMessage);
  }
};

onMounted(() => {
  if (!shouldSkipStockRefresh.value) void refreshStockStatus();
  if (storeSettings.showRelatedProducts) void fetchRelatedProducts(); // NEW
});

const stockStatus = computed(() => {
  if (isVariableProduct.value) {
    return activeVariation.value?.stockStatus ?? product.value?.stockStatus ?? StockStatusEnum.OutOfStock;
  }
  return product.value?.stockStatus ?? StockStatusEnum.OutOfStock;
});

// Classify an attribute as a ring "size" or a chain/necklace "length" selector, based on its
// taxonomy/local name and label (e.g. "pa_koko"/"Koko" vs "pa_pituus"/"Ketjun pituus").
const classifyAttribute = (attr: { name?: string | null; label?: string | null }): 'size' | 'length' | null => {
  const haystack = normalizeMatchToken(`${attr?.name ?? ''} ${attr?.label ?? ''}`);
  if (!haystack) return null;
  if (haystack.includes('pituus') || haystack.includes('length')) return 'length';
  if (haystack.includes('koko') || haystack.includes('size')) return 'size';
  return null;
};

// Attributes that the customer still needs to pick a value for before this variation can be added to cart.
// Attributes not flagged "used for variations" (e.g. "kokoelmat"/collection) are informational only and never required.
const unselectedAttributes = computed(() => {
  if (!isVariableProduct.value || !product.value?.attributes?.nodes?.length) return [];

  const selectedByKey = new Map(variation.value.map((v) => [normalizeMatchKey(v.name), v.value]));
  return product.value.attributes.nodes.filter((attr) => attr?.variation && !selectedByKey.get(normalizeMatchKey(attr?.name)));
});

const missingSelectionWarning = computed<string | null>(() => {
  const missing = unselectedAttributes.value;
  if (!missing.length) return null;

  const classifications = new Set(missing.map(classifyAttribute));
  if (classifications.size === 1) {
    const [only] = classifications;
    if (only === 'size') return t('shop.selectSizeWarning');
    if (only === 'length') return t('shop.selectLengthWarning');
  }

  const attributeNames = missing.map((attr) => attr?.label || attr?.name).filter(Boolean).join(', ');
  return t('shop.selectAttributeWarning', { attribute: attributeNames });
});

const disabledAddToCart = computed(() => {
  const canPurchaseWithCurrentStock = stockStatus.value === StockStatusEnum.InStock || stockStatus.value === StockStatusEnum.OnBackorder;
  const isInvalidType = !displayProduct.value;
  const isCartUpdating = isOptimisticCartMode.value ? false : isUpdatingCart.value || isAddingToCart.value;
  const hasMissingSelection = unselectedAttributes.value.length > 0;
  return !canPurchaseWithCurrentStock || isCartUpdating || isInvalidType || hasMissingSelection;
});

const addToCartLoading = computed(() => (isOptimisticCartMode.value ? false : isUpdatingCart.value));
</script>

<template>
  <main class="container relative py-6 xl:max-w-7xl">
    <div v-if="product">
      <SEOHead :info="product" />
      <Breadcrumb v-if="storeSettings.showBreadcrumbOnSingleProduct" :product class="mb-6" />

      <div class="grid grid-cols-1 gap-10 md:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(26rem,34rem)] lg:gap-24">
        <ProductImageGallery
          v-if="productImage"
          class="relative w-full min-w-0"
          :main-image="productImage"
          :gallery="productGallery"
          :node="displayProduct"
          :active-variation="activeVariation" />
        <NuxtImg
          v-else
          class="relative aspect-square w-full min-w-0 rounded-xl object-cover skeleton"
          src="/images/placeholder.jpg"
          :alt="product?.name || 'Product'" />

        <div class="w-full min-w-0 md:py-2">
          <!-- Hook: Before product title -->
          <HookOutlet name="product.summary.beforeTitle" :ctx="{ product: displayProduct }" as="div" />

          <div class="flex justify-between mb-4">
            <div class="flex-1">
              <h1 class="flex flex-wrap items-center gap-2 mb-2 text-2xl font-sesmibold">
                {{ displayProduct.name }}
                <LazyWPAdminLink :link="`/wp-admin/post.php?post=${product.databaseId}&action=edit`">Edit</LazyWPAdminLink>
              </h1>
              <StarRating v-if="false" :rating="averageRating" :count="reviewCount" />
            </div>
            <ProductPrice class="text-xl" :sale-price="priceTarget?.salePrice" :regular-price="priceTarget?.regularPrice" />
          </div>

          <!-- Hook: After product price -->
          <HookOutlet name="product.summary.afterPrice" :ctx="{ product: displayProduct }" as="div" />

          <div class="grid gap-2 my-8 text-sm empty:hidden">
            <div v-if="!isExternalProduct" class="flex items-center gap-2">
              <span class="text-gray-400">{{ $t('shop.availability') }}: </span>
              <StockStatus :stock-status="stockStatus" />
            </div>
            <div v-if="storeSettings.showSKU && product?.sku" class="flex items-center gap-2">
              <span class="text-gray-400">{{ $t('shop.sku') }}: </span>
              <span class="">{{ product?.sku || 'N/A' }}</span>
            </div>
          </div>

          <div class="mb-8" v-html="product.shortDescription || product.description"></div>

          <hr class="border-gray-300" />

          <form @submit.prevent="handleAddToCart">
            <AttributeSelections
              v-if="isVariableProduct && product?.attributes?.nodes?.length && product?.variations"
              class="mt-4 mb-8"
              :attributes="product.attributes.nodes"
              :default-attributes="defaultAttributes"
              :variations="product.variations.nodes"
              @attrs-changed="updateSelectedVariations" />
            <p v-if="isVariableProduct && missingSelectionWarning" class="mb-4 text-sm font-medium text-red-600" role="alert">
              {{ missingSelectionWarning }}
            </p>
            <div
              v-if="isVariableProduct || isSimpleProduct"
              class="fixed bottom-0 left-0 z-10 flex items-center w-full gap-4 p-4 mt-12 shadow-lg bg-white/90 md:static md:bg-transparent md:p-0 md:shadow-none">
              <input
                v-model="quantity"
                type="number"
                min="1"
                aria-label="Quantity"
                class="flex items-center justify-center w-20 gap-4 p-2 text-left bg-white border border-gray-300 rounded-lg focus:outline-hidden" />
              <Button class="flex-1 w-full" :disabled="disabledAddToCart" :loading="addToCartLoading" type="submit">
                {{ $t('shop.addToCart') }}
              </Button>
            </div>

            <a
              v-if="externalProduct?.externalUrl"
              :href="externalProduct.externalUrl"
              target="_blank"
              class="rounded-lg flex font-bold bg-gray-800 text-white text-center min-w-37.5 p-2.5 gap-4 items-center justify-center focus:outline-hidden hover:bg-gray-700">
              {{ externalProduct?.buttonText || 'View product' }}
            </a>
          </form>

          <div v-if="storeSettings.showProductCategoriesOnSingleProduct && product.productCategories">
            <div class="grid gap-2 my-8 text-sm">
              <div class="flex items-center gap-2">
                <span class="text-gray-400">{{ $t('shop.category', 2) }}:</span>
                <div class="product-categories">
                  <NuxtLink
                    v-for="category in product.productCategories.nodes"
                    :key="category.databaseId"
                    :to="`/product-category/${decodeURIComponent(category?.slug || '')}`"
                    class="hover:text-primary"
                    :title="category.name || ''"
                    >{{ category.name }}<span class="comma">, </span>
                  </NuxtLink>
                </div>
              </div>
            </div>
            <hr class="border-gray-300" />
          </div>

          <div class="flex flex-wrap gap-4">
            <WishlistButton :product />
            <ShareButton :product />
          </div>
        </div>
      </div>
      <!-- CHANGED: was v-if="product.description || product.reviews" -->
      <div v-if="product.description || storeSettings.showReviews" class="my-32">
        <ProductTabs :product />

        <!-- Hook: After product tabs -->
        <HookOutlet name="product.tabs.after" :ctx="{ product }" as="div" />
      </div>
      <!-- CHANGED: was v-if="product.related && storeSettings.showRelatedProducts", :products="product.related.nodes" -->
      <div v-if="relatedProducts?.nodes?.length && storeSettings.showRelatedProducts" class="my-32">
        <div class="mb-4 text-xl font-semibold">{{ $t('shop.youMayLike') }}</div>
        <LazyProductRow :products="relatedProducts.nodes" class="grid-cols-2 md:grid-cols-4 lg:grid-cols-5" />
      </div>
    </div>
    <div v-else class="my-24 text-center text-gray-500">
      {{ productLoadError }}
    </div>
  </main>
</template>

<style scoped>
.product-categories > a:last-child .comma {
  display: none;
}

input[type='number']::-webkit-inner-spin-button,
input[type='number']::-webkit-outer-spin-button {
  opacity: 1;
}

/* Dark mode uses color-scheme to style native controls */
.dark input[type='number'] {
  color-scheme: dark;
}

:deep(.prose),
:deep(.prose p),
:deep(.prose strong),
:deep(.prose span) {
  color: white !important;
}
</style>
