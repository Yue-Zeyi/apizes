import { computed, ref } from 'vue';
import { request } from '../api/client';
import type {
  PaymentCapabilities,
  PaymentProductOption,
} from '../types/payment';

/** Shared payment capability state for recharge and package checkout surfaces. */
const usePaymentCapabilities = () => {
  const capabilities = ref<PaymentCapabilities | null>(null);
  const loading = ref(false);
  const products = computed<PaymentProductOption[]>(() =>
    (capabilities.value?.channels || []).flatMap((channel) =>
      channel.products.map((product) => ({ ...product, channel: channel.code }))
    )
  );
  const availableProducts = computed(() =>
    // A product can be authorized while its merchant credentials are still
    // incomplete. Only expose products that can complete a real checkout.
    products.value.filter((product) => product.orderable)
  );
  const load = async (): Promise<PaymentCapabilities | null> => {
    loading.value = true;
    try {
      capabilities.value = await request<PaymentCapabilities>({
        url: '/console/v1/payment-capabilities',
      });
      return capabilities.value;
    } catch {
      capabilities.value = null;
      return null;
    } finally {
      loading.value = false;
    }
  };
  return { capabilities, loading, products, availableProducts, load };
};

export default usePaymentCapabilities;
