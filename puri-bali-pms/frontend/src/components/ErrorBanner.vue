<template>
  <div class="error-banner" role="alert">
    <div>
      <strong>{{ title }}</strong>
      <p class="error-msg">{{ message }}</p>
      <p v-if="correlationId" class="error-meta">Correlation ID: <code>{{ correlationId }}</code></p>
    </div>
    <button v-if="retryable" type="button" class="retry-btn" @click="$emit('retry')">Retry</button>
  </div>
</template>

<script setup>
defineProps({
  title: { type: String, default: 'System Communication Error' },
  message: { type: String, required: true },
  correlationId: { type: String, default: null },
  retryable: { type: Boolean, default: true },
});
defineEmits(['retry']);
</script>

<style scoped>
.error-banner {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  padding: 14px 18px;
  background: var(--color-status-danger-bg);
  border: 1px solid #FCA5A5;
  border-left: 4px solid var(--color-status-danger);
  border-radius: var(--radius-sm);
  color: #7F1D1D;
}
.error-msg { margin: 4px 0 0; font-size: 14px; }
.error-meta { margin: 6px 0 0; font-size: 12px; font-family: var(--font-mono); }
.retry-btn {
  padding: 6px 14px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--color-status-danger);
  background: #FFFFFF;
  color: var(--color-status-danger);
  font-weight: 600;
  font-size: 13px;
}
</style>
