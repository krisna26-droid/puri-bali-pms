<template>
  <div class="shell" :class="{ 'sidebar-open': mobileNavOpen }">
    <aside class="sidebar" aria-label="Primary Navigation">
      <div class="brand">
        <div class="brand-mark" aria-hidden="true">PB</div>
        <div>
          <div class="brand-name">Puri Bali PMS</div>
          <div class="brand-sub">Lite · Wave 5 Complete</div>
        </div>
      </div>

      <nav class="nav-list">
        <div class="nav-group-label">Active — Waves 0–5</div>
        <RouterLink to="/" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          System Health &amp; Status
        </RouterLink>
        <RouterLink v-if="auth.isAuthenticated" to="/dashboard" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Operational Dashboard</span>
          <span class="wave-pill active-pill">W2</span>
        </RouterLink>
        <RouterLink v-if="auth.can('reservations.view')" to="/tape-chart" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Tape Chart &amp; Bookings</span>
          <span class="wave-pill active-pill">W2</span>
        </RouterLink>
        <RouterLink v-if="auth.can('frontdesk.view')" to="/front-desk" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Front Desk Hub</span>
          <span class="wave-pill active-pill">W2</span>
        </RouterLink>
        <RouterLink v-if="auth.can('housekeeping.view')" to="/housekeeping" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Housekeeping Board</span>
          <span class="wave-pill active-pill">W3</span>
        </RouterLink>
        <RouterLink v-if="auth.can('maintenance.view')" to="/maintenance" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Maintenance &amp; OOS/OOO</span>
          <span class="wave-pill active-pill">W3</span>
        </RouterLink>
        <RouterLink to="/inventory" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Inventory, Rates &amp; Quote</span>
          <span class="wave-pill active-pill">W1</span>
        </RouterLink>
        <RouterLink v-if="auth.can('guests.view')" to="/guests" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Guest Directory &amp; Merge</span>
          <span class="wave-pill active-pill">W1</span>
        </RouterLink>
        <RouterLink v-if="auth.can('settings.view')" to="/settings/property" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Property &amp; Tax Rules</span>
          <span class="wave-pill active-pill">W1</span>
        </RouterLink>
        <RouterLink v-if="auth.can('staff.manage')" to="/settings/staff" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Staff &amp; RBAC Matrix</span>
          <span class="wave-pill active-pill">W1</span>
        </RouterLink>

        <RouterLink v-if="auth.can('finance.view')" to="/finance" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Folios, Payments &amp; AR</span>
          <span class="wave-pill active-pill">W4</span>
        </RouterLink>
        <RouterLink v-if="auth.can('finance.view')" to="/payment-gateways" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Xendit &amp; Flywire Hub</span>
          <span class="wave-pill active-pill">W7</span>
        </RouterLink>
        <RouterLink v-if="auth.can('night_audit.run')" to="/night-audit" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Night Audit</span>
          <span class="wave-pill active-pill">W4</span>
        </RouterLink>
        <RouterLink v-if="auth.can('reports.view')" to="/reports" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>18 Reports &amp; Audit</span>
          <span class="wave-pill active-pill">W4</span>
        </RouterLink>

        <RouterLink to="/booking-engine" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Direct Booking Engine</span>
          <span class="wave-pill active-pill">W5</span>
        </RouterLink>
        <RouterLink v-if="auth.can('channels.view')" to="/channel-manager" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          <span>Channel Manager &amp; OTA</span>
          <span class="wave-pill active-pill">W5</span>
        </RouterLink>
        <RouterLink
          v-for="mod in plannedNav"
          :key="mod.slug"
          :to="`/modules/${mod.slug}`"
          class="nav-item"
          active-class="active"
          @click="mobileNavOpen = false"
        >
          <span>{{ mod.label }}</span>
          <span class="wave-pill">{{ mod.wave }}</span>
        </RouterLink>
      </nav>
    </aside>

    <div class="main-col">
      <header class="topbar">
        <div class="topbar-left">
          <button type="button" class="menu-toggle" aria-label="Toggle navigation menu" @click="mobileNavOpen = !mobileNavOpen">☰</button>
          <select
            v-if="auth.properties.length > 0"
            class="prop-select"
            :value="auth.activePropertyId"
            aria-label="Active Property Switcher"
            @change="onSwitchProperty($event.target.value)"
          >
            <option v-for="p in auth.properties" :key="p.property_id" :value="p.property_id">
              {{ p.property_name }} ({{ p.role_code }})
            </option>
          </select>
          <span v-if="auth.activeProperty" class="bdate">Biz Date: {{ auth.activeProperty.current_business_date }}</span>
        </div>
        <div class="topbar-right">
          <StatusBadge v-if="auth.activeRole" :label="auth.activeRole" tone="info" />
          <span v-if="auth.user" class="user-name">{{ auth.user.full_name }}</span>
          <button v-if="auth.isAuthenticated" type="button" class="logout-btn" @click="onLogout">Sign Out</button>
          <RouterLink v-else to="/login" class="logout-btn">Sign In</RouterLink>
        </div>
      </header>

      <main class="content">
        <RouterView :key="auth.activePropertyId || 'anon'" />
      </main>
    </div>
    <ToastHost />
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink, RouterView, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import StatusBadge from '@/components/StatusBadge.vue';
import ToastHost from '@/components/ToastHost.vue';

const router = useRouter();
const auth = useAuthStore();
const mobileNavOpen = ref(false);

const plannedNav = [];

onMounted(() => {
  if (auth.isAuthenticated && !auth.user) {
    auth.fetchSession();
  }
});

async function onSwitchProperty(propertyId) {
  await auth.switchProperty(propertyId);
}

async function onLogout() {
  await auth.logout();
  router.push('/login');
}
</script>

<style scoped>
.shell { display: flex; min-height: 100vh; }
.sidebar { width: 268px; flex-shrink: 0; background: var(--color-primary); color: #FFF; display: flex; flex-direction: column; padding: 20px 14px; }
.brand { display: flex; align-items: center; gap: 12px; padding: 4px 8px 18px; border-bottom: 1px solid rgba(255,255,255,0.14); }
.brand-mark { width: 38px; height: 38px; border-radius: 8px; background: var(--color-accent); color: #FFF; font-weight: 800; display: grid; place-items: center; font-size: 15px; }
.brand-name { font-weight: 700; font-size: 15px; }
.brand-sub { font-size: 12px; color: #CBD5E1; }
.nav-list { display: flex; flex-direction: column; gap: 4px; margin-top: 16px; }
.nav-group-label { font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #94A3B8; padding: 10px 10px 4px; font-weight: 700; }
.nav-item { display: flex; justify-content: space-between; align-items: center; padding: 9px 10px; border-radius: var(--radius-sm); font-size: 13.5px; color: #E2E8F0; }
.nav-item:hover { background: rgba(255,255,255,0.1); }
.nav-item.active { background: rgba(255,255,255,0.18); color: #FFF; font-weight: 600; }
.wave-pill { font-size: 11px; padding: 1px 6px; border-radius: 4px; background: rgba(255,255,255,0.14); color: #E2E8F0; }
.active-pill { background: var(--color-accent); color: #FFF; font-weight: 700; }
.main-col { flex: 1; display: flex; flex-direction: column; min-width: 0; }
.topbar { height: 60px; background: var(--color-bg-surface); border-bottom: 1px solid var(--color-border); padding: 0 24px; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.topbar-left, .topbar-right { display: flex; align-items: center; gap: 10px; }
.prop-select { padding: 6px 10px; border-radius: 6px; border: 1px solid var(--color-border); font-size: 13px; font-weight: 600; color: var(--color-primary); background: var(--color-primary-soft); }
.bdate, .user-name { font-size: 13px; color: var(--color-text-muted); font-weight: 500; }
.logout-btn { padding: 6px 12px; border-radius: 6px; border: 1px solid var(--color-border); background: #FFF; font-size: 13px; font-weight: 600; color: var(--color-primary); }
.menu-toggle { display: none; background: var(--color-primary-soft); color: var(--color-primary); border: 1px solid var(--color-border); border-radius: var(--radius-sm); padding: 6px 10px; font-size: 16px; }
.content { padding: 24px; max-width: 1240px; width: 100%; }
@media (max-width: 900px) {
  .sidebar { position: fixed; inset: 0 auto 0 0; z-index: 40; transform: translateX(-100%); transition: transform 0.2s; }
  .shell.sidebar-open .sidebar { transform: translateX(0); }
  .menu-toggle { display: inline-flex; }
  .bdate, .user-name { display: none; }
}
</style>
