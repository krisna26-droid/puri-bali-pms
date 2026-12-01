import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import NightAuditView from '@/views/NightAuditView.vue';

vi.mock('@/services/apiClient', () => ({
  apiRequest: vi.fn(() => Promise.resolve({
    data: {
      pre_check: {
        business_date: '2026-02-01',
        next_business_date: '2026-02-02',
        can_run: true,
        hard_blockers: { pending_arrivals: 0, pending_departures: 0 },
        warnings: { open_cashier_shifts: 0 },
        in_house_reservations: 1,
      },
      history: [],
    },
  })),
}));

describe('NightAuditView', () => {
  it('renders pre-check and rollover button', async () => {
    const wrapper = mount(NightAuditView, {
      global: { plugins: [createPinia()] },
    });
    await new Promise((r) => setTimeout(r, 20));
    expect(wrapper.text()).toContain('Idempotent Night Audit (M15)');
    expect(wrapper.text()).toContain('2026-02-01');
  });
});
