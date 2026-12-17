export interface PromoStripCampaign {
  id: string;
  enabled: boolean;
  position: 'top' | 'bottom';
  theme: 'dark' | 'burgundy';
  accentColor: string;
  message: string;
  code: string;
  linkText: string;
  linkUrl: string;
}

const DISMISS_PREFIX = 'alttari-promo-dismissed:';

// The "bivPromoStrip" GraphQL field doesn't exist in the generated SDK (it ships with the
// optional "Bittiviidakon Promo Strip" WordPress plugin, so the typed schema can't assume it's
// present). It's queried the same way FaqAccordion.vue queries "bivFaqItems": a plain fetch
// against the GraphQL endpoint, so the storefront still works fine if the plugin isn't installed.
const getGraphqlEndpoint = (): string => {
  const config = useRuntimeConfig();
  const gqlClient = config.public?.['graphql-client' as keyof typeof config.public] as
    | { clients?: { default?: { host?: string } | string } }
    | undefined;
  const defaultClient = gqlClient?.clients?.default;
  const host = typeof defaultClient === 'string' ? defaultClient : defaultClient?.host;
  return host || '';
};

/**
 * @name usePromoStrip
 * @description Fetches the currently active seasonal promo campaign (Christmas, Black Friday,
 * etc.) from the "Bittiviidakon Promo Strip" WordPress plugin, and tracks per-campaign dismissal
 * for the current browser tab session (sessionStorage, keyed by campaign id so a newly scheduled
 * campaign is always shown at least once even if an earlier one was dismissed this session).
 */
export function usePromoStrip() {
  const query = `query GetBivPromoStrip {
    bivPromoStrip {
      id
      enabled
      position
      theme
      accentColor
      message
      code
      linkText
      linkUrl
    }
  }`;

  const { data } = useAsyncData<PromoStripCampaign | null>(
    'biv-promo-strip',
    async () => {
      const endpoint = getGraphqlEndpoint();
      if (!endpoint) return null;

      try {
        const response = await $fetch<{ data?: { bivPromoStrip?: PromoStripCampaign } }>(endpoint, {
          method: 'POST',
          body: { query },
        });
        return response?.data?.bivPromoStrip ?? null;
      } catch {
        // Plugin not installed, or WPGraphQL unreachable: fail silently, banner stays hidden.
        return null;
      }
    },
    { default: () => null },
  );

  const dismissedId = useState<string | null>('promo-strip-dismissed-id', () => null);

  onMounted(() => {
    if (!import.meta.client) return;
    const campaignId = data.value?.id;
    if (!campaignId) return;
    if (sessionStorage.getItem(DISMISS_PREFIX + campaignId) === '1') {
      dismissedId.value = campaignId;
    }
  });

  const campaign = computed<PromoStripCampaign | null>(() => (data.value?.enabled ? data.value : null));

  // "Dismissed" means there's a live campaign the visitor closed this tab session — distinct from
  // there being no campaign at all — so the UI can offer a small "bring it back" reopen control.
  const isDismissed = computed<boolean>(() => !!campaign.value && campaign.value.id === dismissedId.value);

  const isVisible = computed<boolean>(() => !!campaign.value && !isDismissed.value);

  const dismiss = (): void => {
    const campaignId = campaign.value?.id;
    if (!campaignId) return;
    dismissedId.value = campaignId;
    if (import.meta.client) sessionStorage.setItem(DISMISS_PREFIX + campaignId, '1');
  };

  const reopen = (): void => {
    const campaignId = campaign.value?.id;
    dismissedId.value = null;
    if (import.meta.client && campaignId) sessionStorage.removeItem(DISMISS_PREFIX + campaignId);
  };

  return { campaign, isVisible, isDismissed, dismiss, reopen };
}
