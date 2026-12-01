import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useAuthStore } from '@/stores/authStore';
import { pmsService } from '@/services/pmsService';

describe('authStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    localStorage.clear();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('stores token, active property, and evaluates RBAC permissions', async () => {
    vi.spyOn(pmsService, 'login').mockResolvedValue({
      data: {
        token: 'pms_test_token',
        user: { id: 'u1', full_name: 'Admin', email: 'admin@puribali.local' },
        properties: [{ property_id: 'p1', property_name: 'Sanur', role_code: 'ROL-01' }],
        active_property_id: 'p1',
      },
    });
    vi.spyOn(pmsService, 'me').mockResolvedValue({
      data: {
        user: { id: 'u1', full_name: 'Admin', email: 'admin@puribali.local' },
        active_property: { id: 'p1', name: 'Sanur', current_business_date: '2026-12-01' },
        active_role: 'ROL-01',
        permissions: ['*'],
        properties: [{ property_id: 'p1', property_name: 'Sanur', role_code: 'ROL-01' }],
      },
    });

    const store = useAuthStore();
    const ok = await store.login('admin@puribali.local', 'PuriBali2026!');

    expect(ok).toBe(true);
    expect(store.isAuthenticated).toBe(true);
    expect(store.activePropertyId).toBe('p1');
    expect(store.can('guests.merge')).toBe(true);
  });
});
