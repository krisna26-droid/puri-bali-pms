import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import AppShell from '@/layouts/AppShell.vue';

describe('AppShell', () => {
  it('renders Puri Bali PMS Wave 2 branding and navigation items', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { template: '<div>Home</div>' } },
        { path: '/login', component: { template: '<div>Login</div>' } },
        { path: '/inventory', component: { template: '<div>Inv</div>' } },
        { path: '/booking-engine', component: { template: '<div>Booking</div>' } },
        { path: '/modules/:slug', component: { template: '<div>Module</div>' } },
      ],
    });
    await router.push('/');
    await router.isReady();

    const wrapper = mount(AppShell, {
      global: { plugins: [createPinia(), router] },
    });

    expect(wrapper.text()).toContain('Puri Bali PMS');
    expect(wrapper.text()).toContain('Wave 5 Complete');
    expect(wrapper.findAll('.nav-item').length).toBeGreaterThanOrEqual(3);
  });
});
