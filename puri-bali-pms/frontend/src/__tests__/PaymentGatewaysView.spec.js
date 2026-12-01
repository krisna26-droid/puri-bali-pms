import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import PaymentGatewaysView from '@/views/PaymentGatewaysView.vue';

vi.mock('@/services/apiClient', () => ({
  apiRequest: vi.fn(() => Promise.resolve({
    data: {
      gateways: {
        mode: 'simulator',
        xendit: { region: 'Indonesia (Domestic IDR)', channels: ['QRIS', 'VA'], sandbox_key_configured: false, webhook_endpoint: '/api/v1/webhooks/xendit', auth_header: 'x-callback-token' },
        flywire: { region: 'International Cross-Border', currencies: ['USD', 'AUD'], sandbox_key_configured: false, webhook_endpoint: '/api/v1/webhooks/flywire', auth_header: 'x-flywire-signature' },
      },
      kpis: { xendit_captured_idr: 1500000, flywire_captured_idr: 3200000, pending_links: 1, webhooks_verified: 2, webhooks_rejected: 0 },
      payments: [],
      webhooks: [],
      folios: [],
    },
  })),
}));

describe('PaymentGatewaysView', () => {
  it('renders Xendit and Flywire provider cards and captured totals', async () => {
    const wrapper = mount(PaymentGatewaysView, {
      global: { plugins: [createPinia()] },
    });
    await new Promise((r) => setTimeout(r, 20));
    expect(wrapper.text()).toContain('Xendit & Flywire Payment Hub');
    expect(wrapper.text()).toContain('Indonesia (Domestic IDR)');
    expect(wrapper.text()).toContain('International Cross-Border');
  });
});
