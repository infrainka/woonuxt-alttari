<script setup lang="ts">
import type { Product } from '#types/gql';

const { setProducts, updateProductList, fetchAllProducts } = useProducts();
const { storeSettings, shortDescription } = useAppConfig();
const { stripHtml, frontEndUrl } = useHelpers();
const route = useRoute();
const routeSlug = route.params.slug ?? route.params.categorySlug;
const slug = Array.isArray(routeSlug) ? routeSlug[0] : routeSlug;
// 'kaikki' means "all", so it's not a real WooCommerce category to filter by
const categorySlug = slug === 'kaikki' ? undefined : slug;

// WooCommerce traverses hierarchical categories automatically, so e.g. 'kaulakorut' (no products
// of its own) returns every product from its 'pienet-kaulakorut' and 'suuret-kaulakorut' children.
const [{ data, error, status }, { data: categoryData }] = await Promise.all([
  useAsyncData(`products-category-${categorySlug ?? 'all'}`, () => fetchAllProducts({ slug: categorySlug ? [categorySlug] : undefined })),
  // Category name/description come from WooCommerce (Products > Categories in WP admin), so the
  // shop owner can edit this page's title, meta description and intro text without touching code.
  useAsyncGql('getProductCategoryDetails', { slug: categorySlug ?? '' }),
]);
const productsInCategory = computed<Product[]>(() => data.value ?? []);
const isLoading = computed<boolean>(() => status.value === 'idle' || status.value === 'pending');
const hasError = computed<boolean>(() => Boolean(error.value));

const category = computed(() => categoryData.value?.productCategory ?? null);
const metaDescription = computed(() => {
  const text = stripHtml(category.value?.description).trim();
  if (!text) return shortDescription;
  return text.length > 160 ? `${text.slice(0, 157)}...` : text;
});
// Canonical ignores filter/sort query params so every query combination on a category page
// (and its /page/:pageNumber variants) points back at the same indexable URL.
const canonical = computed(() => toCanonicalUrl(frontEndUrl ? `${frontEndUrl}${route.path}` : route.path));

watchEffect(() => {
  setProducts(productsInCategory.value);
});

onMounted(() => {
  if (Object.keys(route.query).length > 0) updateProductList();
});

watch(
  () => route.query,
  () => {
    if (!['product-category-slug', 'product-category-page', 'product-category-page-pager'].includes(String(route.name))) return;
    updateProductList();
  },
);

useHead({
  title: category.value?.name || 'Products',
  meta: [{ name: 'description', content: metaDescription.value }],
  link: [{ rel: 'canonical', href: canonical.value }],
});
</script>

<template>
  <div v-if="isLoading" class="container flex items-center justify-center min-h-96">
    <LoadingIcon size="32" stroke="3" />
  </div>
  <div v-else-if="productsInCategory.length" class="container flex items-start gap-16">
    <Filters v-if="storeSettings.showFilters" :hide-categories="true" />

    <div class="w-full">
      <div v-if="category" class="mt-8">
        <h1 class="text-2xl font-bold md:text-3xl">{{ category.name }}</h1>
        <div v-if="category.description" class="prose prose-invert max-w-2xl mt-4 text-gray-400" v-html="category.description"></div>
        <NuxtLink to="/products" class="inline-block mt-4 font-semibold text-primary underline hover:text-primary-dark">{{ $t('shop.viewAllJewelry') }}</NuxtLink>
      </div>
      <div class="flex items-center justify-between w-full gap-4 mt-8 md:gap-8">
        <ProductResultCount />
        <OrderByDropdown v-if="storeSettings.showOrderByDropdown" class="hidden md:inline-flex" />
        <ShowFilterTrigger v-if="storeSettings.showFilters" class="md:hidden" />
      </div>
      <ProductGrid />
    </div>
  </div>
  <NoProductsFound v-else-if="hasError">We couldn't load products in this category. Please refresh and try again.</NoProductsFound>
  <NoProductsFound v-else>No products found in this category. Please try adjusting your filters or check back later.</NoProductsFound>
</template>
