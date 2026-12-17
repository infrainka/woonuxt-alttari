<script setup lang="ts">
const { consent, acceptAllCookies, acceptNecessaryCookies } = useCookieConsent();

const bannerRef = ref<HTMLElement | null>(null);

// Reserve space at the bottom of the page (via a CSS var read in app.vue) so the fixed banner never hides the footer.
// The banner's own "bottom" is offset by PromoStrip.vue's --promo-strip-bottom-offset so the two
// fixed bars stack instead of overlapping when a seasonal promo is also pinned to the bottom.
const updateBannerSpacing = () => {
  if (!import.meta.client) return;
  const height = !consent.value && bannerRef.value ? bannerRef.value.offsetHeight : 0;
  document.documentElement.style.setProperty('--cookie-banner-height', `${height}px`);
};

onMounted(() => {
  updateBannerSpacing();
  window.addEventListener('resize', updateBannerSpacing);
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', updateBannerSpacing);
  document.documentElement.style.removeProperty('--cookie-banner-height');
});
</script>

<template>
  <Transition name="fade" @after-enter="updateBannerSpacing" @after-leave="updateBannerSpacing">
    <div
      v-if="!consent"
      ref="bannerRef"
      role="dialog"
      aria-live="polite"
      aria-label="Cookie notice"
      class="fixed left-0 z-50 flex w-full flex-col items-center justify-between gap-4 border-t border-gray-200 bg-white/95 p-4 shadow-lg backdrop-blur-sm sm:flex-row"
      style="bottom: var(--promo-strip-bottom-offset, 0px)">
      <div class="cookie-banner-message max-w-3xl space-y-1 text-sm">
        <p>{{ $t('cookies.necessary') }}</p>
        <p>{{ $t('cookies.optional') }}</p>
        <p>
          {{ $t('cookies.changeChoice') }}
          <NuxtLink to="/privacy-policy" class="underline hover:text-primary">{{ $t('cookies.privacyLink') }}</NuxtLink>
        </p>
      </div>
      <div class="flex w-full shrink-0 flex-col gap-2 sm:w-auto sm:flex-row">
        <Button class="cookie-banner-btn-outline w-full sm:w-auto" size="sm" variant="outline" @click="acceptNecessaryCookies">{{
          $t('cookies.necessaryOnly')
        }}</Button>
        <Button class="w-full sm:w-auto" size="sm" @click="acceptAllCookies">{{ $t('cookies.accept') }}</Button>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
/* Avoid the site's global "text-gray-*" hover-only-visible rule; this text must stay readable at all times. */
.cookie-banner-message {
  color: #374151;
}

/* The ".cookie-banner-btn-outline" color override lives in main.css's shared @layer utilities block.
   It must NOT be declared here: component-scoped styles get inlined into <head> ahead of the main
   stylesheet during static generation, and a fresh "@layer utilities" here would register that layer
   name first, making it the lowest-priority layer site-wide and breaking Tailwind utilities everywhere. */
</style>

