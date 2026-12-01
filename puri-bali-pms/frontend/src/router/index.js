import { createRouter, createWebHistory } from 'vue-router';
import AppShell from '@/layouts/AppShell.vue';
import LoginView from '@/views/LoginView.vue';
import SystemFoundationView from '@/views/SystemFoundationView.vue';
import PropertiesSettingsView from '@/views/PropertiesSettingsView.vue';
import StaffRbacView from '@/views/StaffRbacView.vue';
import InventoryRatesView from '@/views/InventoryRatesView.vue';
import GuestDirectoryView from '@/views/GuestDirectoryView.vue';
import ModulePlaceholderView from '@/views/ModulePlaceholderView.vue';
import NotFoundView from '@/views/NotFoundView.vue';

export const routes = [
  { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
  {
    path: '/',
    component: AppShell,
    children: [
      { path: '', name: 'system-health', component: SystemFoundationView },
      { path: 'inventory', name: 'inventory-rates', component: InventoryRatesView, meta: { requiresAuth: true } },
      { path: 'guests', name: 'guests', component: GuestDirectoryView, meta: { requiresAuth: true } },
      { path: 'settings/property', name: 'property-settings', component: PropertiesSettingsView, meta: { requiresAuth: true } },
      { path: 'settings/staff', name: 'staff-rbac', component: StaffRbacView, meta: { requiresAuth: true } },
      { path: 'modules/:slug', name: 'module-placeholder', component: ModulePlaceholderView },
      { path: ':pathMatch(.*)*', name: 'not-found', component: NotFoundView },
    ],
  },
];

export function createAppRouter() {
  const router = createRouter({
    history: createWebHistory(),
    routes,
  });

  router.beforeEach((to) => {
    const hasToken = typeof localStorage !== 'undefined' && Boolean(localStorage.getItem('pms_token'));
    if (to.meta.requiresAuth && !hasToken) {
      return { name: 'login' };
    }
    return true;
  });

  return router;
}

export default createAppRouter();
