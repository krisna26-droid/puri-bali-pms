import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import FrontDeskView from '@/views/FrontDeskView.vue';
import { pmsService } from '@/services/pmsService';

describe('FrontDeskView', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('renders arrivals queue with room HK status and 4-gate check-in button', async () => {
    vi.spyOn(pmsService, 'getFrontDeskQueue').mockResolvedValue({
      data: {
        business_date: '2026-12-01',
        arrivals: [
          {
            id: 'res-1',
            confirmation_code: 'PB-TEST001',
            first_name: 'Sarah',
            last_name: 'Mitchell',
            check_in_date: '2026-12-01',
            check_out_date: '2026-12-03',
            room_number: '202',
            hk_status: 'inspected',
            operational_status: 'confirmed',
          },
        ],
        in_house: [],
        departures: [],
      },
    });

    const wrapper = mount(FrontDeskView);
    await flushPromises();

    expect(wrapper.text()).toContain('PB-TEST001');
    expect(wrapper.text()).toContain('Sarah Mitchell');
    expect(wrapper.text()).toContain('Room 202');
    expect(wrapper.text()).toContain('Check In');
  });
});
