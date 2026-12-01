<template>
  <div class="shell" :class="{ 'sidebar-open': mobileNavOpen }">
    <aside class="sidebar" aria-label="Primary Navigation">
      <div class="brand">
        <div class="brand-mark" aria-hidden="true">PB</div>
        <div>
          <div class="brand-name">Puri Bali PMS</div>
          <div class="brand-sub">Lite · Wave 0 Shell</div>
        </div>
      </div>

      <nav class="nav-list">
        <div class="nav-group-label">Foundation</div>
        <RouterLink to="/" class="nav-item" active-class="active" @click="mobileNavOpen = false">
          System Health &amp; Status
        </RouterLink>

        <div class="nav-group-label">Planned Modules (Waves 1–5)</div>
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
          <button
            type="button"
            class="menu-toggle"
            aria-label="Toggle navigation menu"
            @click="mobileNavOpen = !mobileNavOpen"
          >
            ☰
          </button>
          <div>
            <span class="property-label">Default Timezone: Asia/Makassar (WITA)</span>
            <span class="sep" aria-hidden="true">·</span>
            <span class="property-label">Currency: IDR</span>
          </div>
        </div>
        <div class="topbar-right">
          <StatusBadge label="Blueprint v1.1" tone="info" />
          <StatusBadge label="Wave 0 Foundation" tone="warning" />
        </div>
      </header>

      <main class="content">
        <RouterView />
      </main>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { RouterLink, RouterView } from 'vue-router';
import StatusBadge from '@/components/StatusBadge.vue';

const mobileNavOpen = ref(false);

const plannedNav = [
  { slug: 'identity', label: 'Identity & RBAC', wave: 'W1' },
  { slug: 'property', label: 'Property & Settings', wave: 'W1' },
  { slug: 'inventory', label: 'Inventory & Rates', wave: 'W1' },
  { slug: 'reservation', label: 'Reservations & Tape Chart', wave: 'W2' },
  { slug: 'front-desk', label: 'Front Desk', wave: 'W2' },
  { slug: 'guest', label: 'Guest Directory', wave: 'W1' },
  { slug: 'housekeeping', label: 'Housekeeping & Maint', wave: 'W3' },
  { slug: 'finance', label: 'Folios, Payments & AR', wave: 'W4' },
  { slug: 'night-audit', label: 'Night Audit & Reports', wave: 'W4' },
  { slug: 'integrations', label: 'Xendit, Flywire & OTA', wave: 'W4/5' },
];
</script>

<style scoped>
.shell { display: flex; min-height: 100vh; }
.sidebar {
  width: 268px;
  flex-shrink: 0;
  background: var(--color-primary);
  color: #FFFFFF;
  display: flex;
  flex-direction: column;
  padding: 20px 14px;
}
.brand { display: flex; align-items: center; gap: 12px; padding: 4px 8px 18px; border-bottom: 1px solid rgba(255,255,255,0.14); }
.brand-mark {
  width: 38px; height: 38px; border-radius: 8px;
  background: var(--color-accent); color: #FFFFFF;
  font-weight: 800; display: grid; place-items: center; font-size: 15px;
}
.brand-name { font-weight: 700; font-size: 15px; }
.brand-sub { font-size: 12px; color: #CBD5E1; }
.nav-list { display: flex; flex-direction: column; gap: 4px; margin-top: 16px; }
.nav-group-label {
  font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em;
  color: #94A3B8; padding: 10px 10px 4px; font-weight: 700;
}
.nav-item {
  display: flex; justify-content: space-between; align-items: center;
  padding: 9px 10px; border-radius: var(--radius-sm);
  font-size: 13.5px; color: #E2E8F0; transition: background 0.15s;
}
.nav-item:hover { background: rgba(255,255,255,0.1); }
.nav-item.active { background: rgba(255,255,255,0.18); color: #FFFFFF; font-weight: 600; }
.wave-pill { font-size: 11px; padding: 1px 6px; border-radius: 4px; background: rgba(255,255,255,0.14); color: #E2E8F0; }

.main-col { flex: 1; display: flex; flex-direction: column; min-width: 0; }
.topbar {
  height: 60px; background: var(--color-bg-surface);
  border-bottom: 1px solid var(--color-border);
  padding: 0 24px; display: flex; align-items: center; justify-content: space-between; gap: 12px;
}
.topbar-left, .topbar-right { display: flex; align-items: center; gap: 10px; }
.property-label { font-size: 13px; color: var(--color-text-muted); font-weight: 500; }
.sep { color: var(--color-border); }
.menu-toggle {
  display: none; background: var(--color-primary-soft); color: var(--color-primary);
  border: 1px solid var(--color-border); border-radius: var(--radius-sm); padding: 6px 10px; font-size: 16px;
}
.content { padding: 24px; max-width: 1200px; width: 100%; }

@media (max-width: 900px) {
  .sidebar { position: fixed; inset: 0 auto 0 0; z-index: 40; transform: translateX(-100%); transition: transform 0.2s; }
  .shell.sidebar-open .sidebar { transform: translateX(0); }
  .menu-toggle { display: inline-flex; }
  .property-label { display: none; }
}
</style>
