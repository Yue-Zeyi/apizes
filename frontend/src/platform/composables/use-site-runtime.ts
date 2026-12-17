import { computed, ref } from 'vue';
import { request } from '../api/client';
import type { RuntimeHealth } from '../utils/runtime-status';

export interface PublicSiteConfig {
  name: string;
  icp_number: string;
  logo_url: string;
  support_email: string;
  support_phone: string;
}

const DEFAULT_SITE_CONFIG: PublicSiteConfig = {
  name: 'Apizes',
  icp_number: '',
  logo_url: '',
  support_email: '',
  support_phone: '',
};

const normalizedText = (value: unknown, fallback = ''): string =>
  typeof value === 'string' && value.trim() ? value.trim() : fallback;

export const useSiteRuntime = () => {
  const siteConfig = ref<PublicSiteConfig>({ ...DEFAULT_SITE_CONFIG });
  const siteName = computed(() => siteConfig.value.name);
  const health = ref<RuntimeHealth | null>(null);
  const healthLoading = ref(false);
  const healthError = ref(false);
  const healthCheckedAt = ref<Date | null>(null);
  let siteConfigPromise: Promise<PublicSiteConfig> | null = null;
  let healthPromise: Promise<void> | null = null;

  const updateDocumentTitle = (): void => {
    if (typeof document !== 'undefined') {
      document.title = `${siteName.value} 控制台`;
    }
  };

  const loadSiteConfig = async (): Promise<PublicSiteConfig> => {
    if (siteConfigPromise) return siteConfigPromise;

    siteConfigPromise = (async () => {
      try {
        const data = await request<Partial<PublicSiteConfig>>({
          url: '/site-config',
        });
        siteConfig.value = {
          name: normalizedText(data.name, DEFAULT_SITE_CONFIG.name),
          icp_number: normalizedText(data.icp_number),
          logo_url: normalizedText(data.logo_url),
          support_email: normalizedText(data.support_email),
          support_phone: normalizedText(data.support_phone),
        };
        updateDocumentTitle();
        return siteConfig.value;
      } catch {
        updateDocumentTitle();
        return siteConfig.value;
      }
    })();

    try {
      return await siteConfigPromise;
    } finally {
      siteConfigPromise = null;
    }
  };

  const loadHealth = async (): Promise<void> => {
    if (healthPromise) {
      await healthPromise;
      return;
    }

    healthLoading.value = true;
    healthPromise = (async () => {
      try {
        health.value = await request<RuntimeHealth>({ url: '/health' });
        healthError.value = false;
        healthCheckedAt.value = new Date();
      } catch {
        healthError.value = true;
        healthCheckedAt.value = new Date();
      } finally {
        healthLoading.value = false;
      }
    })();

    try {
      await healthPromise;
    } finally {
      healthPromise = null;
    }
  };

  return {
    siteConfig,
    siteName,
    health,
    healthLoading,
    healthError,
    healthCheckedAt,
    loadSiteConfig,
    loadHealth,
  };
};
