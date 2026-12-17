<script setup lang="ts">
const { campaign, isVisible, isDismissed, dismiss, reopen } = usePromoStrip();

const stripRef = ref<HTMLElement | null>(null);

// Mirrors CookieConsent.vue's approach: write the strip's height to a CSS var (read by app.vue,
// AppHeader.vue and CookieConsent.vue) so the sticky header and page content shift out of the way
// instead of being covered by this fixed-position banner. Only one of the two vars is ever
// non-zero at a time, since a campaign is pinned to either "top" or "bottom", never both.
const updateStripSpacing = () => {
  if (!import.meta.client) return;
  const height = isVisible.value && stripRef.value ? stripRef.value.offsetHeight : 0;
  const topOffset = isVisible.value && campaign.value?.position === 'bottom' ? 0 : height;
  const bottomOffset = isVisible.value && campaign.value?.position === 'bottom' ? height : 0;
  document.documentElement.style.setProperty('--promo-strip-top-offset', `${topOffset}px`);
  document.documentElement.style.setProperty('--promo-strip-bottom-offset', `${bottomOffset}px`);
};

let resizeObserver: ResizeObserver | null = null;

onMounted(() => {
  updateStripSpacing();
  window.addEventListener('resize', updateStripSpacing);
  if (stripRef.value) {
    resizeObserver = new ResizeObserver(updateStripSpacing);
    resizeObserver.observe(stripRef.value);
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', updateStripSpacing);
  resizeObserver?.disconnect();
  document.documentElement.style.removeProperty('--promo-strip-top-offset');
  document.documentElement.style.removeProperty('--promo-strip-bottom-offset');
});

watch([isVisible, () => campaign.value?.position], () => nextTick(updateStripSpacing));
</script>

<template>
  <Transition name="fade" @after-enter="updateStripSpacing" @after-leave="updateStripSpacing">
    <div
      v-if="isVisible && campaign"
      ref="stripRef"
      role="region"
      aria-label="Tarjoustiedote"
      class="promo-strip fixed left-0 right-0 z-[45] flex flex-wrap items-center justify-center gap-x-4 gap-y-1 px-12 py-3 text-center text-sm font-bold text-white sm:text-[15px]"
      :class="[campaign.theme === 'burgundy' ? 'promo-strip--burgundy' : 'promo-strip--dark', campaign.position === 'bottom' ? 'bottom-0' : 'top-0']"
      :style="{ '--promo-strip-accent': campaign.accentColor || '#a7001b' }">
      <span class="max-h-[2.7em] overflow-hidden">
        <span>{{ campaign.message }}</span>
        <span v-if="campaign.code"> &nbsp;Koodi: {{ campaign.code }}</span>
      </span>
      <a v-if="campaign.linkText && campaign.linkUrl" :href="campaign.linkUrl" class="underline underline-offset-2">{{ campaign.linkText }}</a>
      <button
        type="button"
        aria-label="Sulje tiedote"
        class="absolute right-2 top-1/2 flex min-h-11 min-w-11 -translate-y-1/2 items-center justify-center bg-transparent text-2xl text-white"
        @click="dismiss">
        &times;
      </button>
    </div>
  </Transition>

  <!-- Small reopen tab for a dismissed-but-still-active campaign. Fixed bottom-left regardless of
       the strip's own top/bottom position, and offset above the cookie banner so the two never
       overlap; disappears again once the campaign is reopened or stops being live. -->
  <Transition name="fade">
    <button
      v-if="campaign && isDismissed"
      type="button"
      title="Näytä tarjous uudelleen"
      aria-label="Näytä tarjous uudelleen"
      class="fixed left-4 z-[45] flex items-center gap-1.5 rounded-full bg-black px-3 py-2 text-xs font-bold text-white shadow-lg ring-1 ring-white/20 transition-transform hover:scale-105"
      style="bottom: calc(1rem + var(--cookie-banner-height, 0px))"
      @click="reopen">
      <Icon name="mdi:tag-outline" size="16" />
      <span>Tarjous</span>
    </button>
  </Transition>
</template>

<style scoped>
/* Gradient top/bottom hairline accent (mirrors the reviewed design reference): visible only on
   the strip's horizontal edges, so border-left/right are deliberately left unset (default "none"). */
.promo-strip--dark {
  background: #171719;
  border-top: 2px solid transparent;
  border-bottom: 2px solid transparent;
  border-image: linear-gradient(to right, transparent 0%, var(--promo-strip-accent) 18%, var(--promo-strip-accent) 82%, transparent 100%) 1;
}

.promo-strip--burgundy {
  background: #680c25;
  border-top: 2px solid transparent;
  border-bottom: 2px solid transparent;
  border-image: linear-gradient(to right, transparent 0%, #000 18%, #000 82%, transparent 100%) 1;
}
</style>
