<template>
  <span class="status-badge" :class="`tone-${tone}`" role="status">
    <span class="status-dot" aria-hidden="true"></span>
    <slot>{{ label }}</slot>
  </span>
</template>

<script setup>
defineProps({
  label: { type: String, default: '' },
  tone: {
    type: String,
    default: 'info',
    validator: (v) => ['success', 'warning', 'danger', 'info'].includes(v),
  },
});
</script>

<style scoped>
.status-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.01em;
}
.status-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.tone-success { background: var(--color-status-success-bg); color: var(--color-status-success); }
.tone-warning { background: var(--color-status-warning-bg); color: var(--color-status-warning); }
.tone-danger  { background: var(--color-status-danger-bg);  color: var(--color-status-danger); }
.tone-info    { background: var(--color-status-info-bg);    color: var(--color-status-info); }
</style>
