import { createRouter, createWebHistory } from 'vue-router';
import AppShell from '@/layouts/AppShell.vue';
import SystemFoundationView from '@/views/SystemFoundationView.vue';
import ModulePlaceholderView from '@/views/ModulePlaceholderView.vue';
import NotFoundView from '@/views/NotFoundView.vue';

export const routes = [
  {
    path: '/',
    component: AppShell,
    children: [
      { path: '', name: 'system-health', component: SystemFoundationView },
      { path: 'modules/:slug', name: 'module-placeholder', component: ModulePlaceholderView },
      { path: ':pathMatch(.*)*', name: 'not-found', component: NotFoundView },
    ],
  },
];

export function createAppRouter() {
  return createRouter({
    history: createWebHistory(),
    routes,
  });
}

export default createAppRouter();
