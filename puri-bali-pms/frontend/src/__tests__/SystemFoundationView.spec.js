import { describe, it, expect, vi, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import SystemFoundationView from '@/views/SystemFoundationView.vue';
import { healthService } from '@/services/healthService';

describe('SystemFoundationView', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('fetches and renders live MySQL 8.4 and Redis diagnostics', async () => {
    setActivePinia(createPinia());

    vi.spyOn(healthService, 'getReadiness').mockResolvedValue({
      data: {
        overall_status: 'ready',
        application: { status: 'up', laravel_version: '12.0.0', php_version: '8.3.14', environment: 'local', blueprint_version: '1.1' },
        dependencies: {
          database: { status: 'up', driver: 'mysql', version: '8.4.3', engine: 'InnoDB', charset: 'utf8mb4', latency_ms: 2.1 },
          redis: { status: 'up', driver: 'redis', ping: 'PONG', cache_store: 'redis', queue_connection: 'redis', latency_ms: 0.9 },
        },
      },
      meta: { timestamp: '2026-12-01T00:00:00Z' },
    });
    vi.spyOn(healthService, 'getSystemInfo').mockResolvedValue({
      data: { modules: [{ code: 'Identity', wave: 'Wave 0/1', status: 'scaffolded', description: 'Auth & RBAC' }] },
      meta: {},
    });

    const wrapper = mount(SystemFoundationView);
    await flushPromises();

    expect(wrapper.text()).toContain('8.4.3');
    expect(wrapper.text()).toContain('InnoDB');
    expect(wrapper.text()).toContain('PONG');
    expect(wrapper.text()).toContain('Identity');
  });
});
