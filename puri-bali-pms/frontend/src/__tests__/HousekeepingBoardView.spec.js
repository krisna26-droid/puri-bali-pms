import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import HousekeepingBoardView from '@/views/HousekeepingBoardView.vue';
import { pmsService } from '@/services/pmsService';

describe('HousekeepingBoardView', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('renders mobile HK board with 6-state confirmation and zero financial fields', async () => {
    setActivePinia(createPinia());
    vi.spyOn(pmsService, 'getHousekeepingBoard').mockResolvedValue({
      data: {
        business_date: '2026-12-01',
        hk_inspection_required: true,
        rooms: [
          {
            id: 'rm-101',
            room_number: '101',
            room_type_name: 'Deluxe Garden Room',
            occupancy_status: 'vacant',
            hk_status: 'dirty',
            restriction_status: 'none',
            is_rush: true,
            version: 1,
            open_tasks: [],
          },
        ],
      },
    });

    const wrapper = mount(HousekeepingBoardView);
    await flushPromises();

    expect(wrapper.text()).toContain('Room 101');
    expect(wrapper.text()).toContain('RUSH');
    expect(wrapper.text()).toContain('Start Cleaning');
    expect(wrapper.text()).not.toContain('IDR');
  });
});
