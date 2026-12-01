import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import DirectBookingView from '@/views/DirectBookingView.vue';

vi.mock('@/services/apiClient', () => ({
  apiRequest: vi.fn(() => Promise.resolve({
    data: {
      check_in: '2026-02-01',
      check_out: '2026-02-03',
      promo_valid: true,
      offers: [
        {
          room_type_id: 'rt-1',
          room_type_name: 'Deluxe Garden',
          rate_plan_id: 'rp-1',
          rate_plan_name: 'Best Available Rate',
          sellable_rooms: 5,
          subtotal: '2400000.00',
          service_charge: '240000.00',
          tax_amount: '290400.00',
          promo_applied: 'BALI15',
          discount_amount: '439560.00',
          final_total: '2490840.00',
        },
      ],
    },
  })),
}));

describe('DirectBookingView', () => {
  it('renders direct booking offers and BALI15 promo discount', async () => {
    const wrapper = mount(DirectBookingView, {
      global: { plugins: [createPinia()] },
    });
    await new Promise((r) => setTimeout(r, 20));
    expect(wrapper.text()).toContain('Direct Booking Engine Lite (M17)');
    expect(wrapper.text()).toContain('Deluxe Garden');
    expect(wrapper.text()).toContain('BALI15');
  });
});
