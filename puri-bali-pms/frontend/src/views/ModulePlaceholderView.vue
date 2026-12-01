<template>
  <section class="card">
    <div class="head">
      <h1>Module: {{ moduleTitle }}</h1>
      <StatusBadge label="Scheduled Post-Wave 0" tone="warning" />
    </div>
    <p>
      This operational domain is intentionally not implemented in <strong>Wave 0</strong>.
      Its backend namespace under <code>backend/app/Modules/</code> and frontend route shell are
      prepared in accordance with Puri Bali PMS Lite Blueprint v1.1.
    </p>
    <RouterLink to="/" class="back-link">← Return to System Health &amp; Status</RouterLink>
  </section>
</template>

<script setup>
import { computed } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import StatusBadge from '@/components/StatusBadge.vue';

const route = useRoute();
const moduleTitle = computed(() =>
  String(route.params.slug || 'Module')
    .split('-')
    .map((w) => w.charAt(0).toUpperCase() + w.slice(1))
    .join(' ')
);
</script>

<style scoped>
.card {
  background: var(--color-bg-surface); border: 1px solid var(--color-border);
  border-radius: var(--radius-md); padding: 24px; max-width: 720px;
}
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 12px; }
h1 { margin: 0; font-size: 20px; color: var(--color-primary); }
p { color: var(--color-text-muted); font-size: 14px; }
code { font-family: var(--font-mono); background: var(--color-primary-soft); padding: 2px 6px; border-radius: 4px; color: var(--color-primary); }
.back-link { display: inline-block; margin-top: 12px; color: var(--color-primary); font-weight: 600; font-size: 14px; }
</style>
