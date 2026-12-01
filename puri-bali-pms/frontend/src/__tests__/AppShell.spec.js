import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import AppShell from '@/layouts/AppShell.vue';

describe('AppShell', () => {
  it('renders Puri Bali PMS branding and all 10 planned module navigation entries', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { template: '<div>Home</div>' } },
        { path: '/modules/:slug', component: { template: '<div>Module</div>' } },
      ],
    });
    await router.push('/');
    await router.isReady();

    const wrapper = mount(AppShell, {
      global: { plugins: [router] },
    });

    expect(wrapper.text()).toContain('Puri Bali PMS');
    expect(wrapper.text()).toContain('Blueprint v1.1');
    expect(wrapper.findAll('.nav-item').length).toBe(11); // 1 Foundation + 10 Planned Modules
  });
});
