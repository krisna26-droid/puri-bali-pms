import { createRouter, createWebHistory } from 'vue-router';
import AppShell from '@/layouts/AppShell.vue';
import LoginView from '@/views/LoginView.vue';
import SystemFoundationView from '@/views/SystemFoundationView.vue';
import DashboardView from '@/views/DashboardView.vue';
import TapeChartView from '@/views/TapeChartView.vue';
import FrontDeskView from '@/views/FrontDeskView.vue';
import HousekeepingBoardView from '@/views/HousekeepingBoardView.vue';
import MaintenanceView from '@/views/MaintenanceView.vue';
import FinanceFolioView from '@/views/FinanceFolioView.vue';
import NightAuditView from '@/views/NightAuditView.vue';
import ReportsAuditView from '@/views/ReportsAuditView.vue';
import DirectBookingView from '@/views/DirectBookingView.vue';
import ChannelManagerView from '@/views/ChannelManagerView.vue';
import PaymentGatewaysView from '@/views/PaymentGatewaysView.vue';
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
      { path: 'dashboard', name: 'dashboard', component: DashboardView, meta: { requiresAuth: true } },
      { path: 'tape-chart', name: 'tape-chart', component: TapeChartView, meta: { requiresAuth: true } },
      { path: 'front-desk', name: 'front-desk', component: FrontDeskView, meta: { requiresAuth: true } },
      { path: 'housekeeping', name: 'housekeeping', component: HousekeepingBoardView, meta: { requiresAuth: true } },
      { path: 'maintenance', name: 'maintenance', component: MaintenanceView, meta: { requiresAuth: true } },
      { path: 'finance', name: 'finance', component: FinanceFolioView, meta: { requiresAuth: true } },
      { path: 'payment-gateways', name: 'payment-gateways', component: PaymentGatewaysView, meta: { requiresAuth: true } },
      { path: 'night-audit', name: 'night-audit', component: NightAuditView, meta: { requiresAuth: true } },
      { path: 'reports', name: 'reports', component: ReportsAuditView, meta: { requiresAuth: true } },
      { path: 'booking-engine', name: 'booking-engine', component: DirectBookingView },
      { path: 'channel-manager', name: 'channel-manager', component: ChannelManagerView, meta: { requiresAuth: true } },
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
