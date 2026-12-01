<template>
  <div class="toast-host" aria-live="polite">
    <div v-for="t in toast.items" :key="t.id" class="toast-item" :class="t.tone">
      <span>{{ t.message }}</span>
      <button type="button" class="toast-close" aria-label="Close" @click="toast.dismiss(t.id)">&times;</button>
    </div>
  </div>
</template>

<script setup>
import { useToastStore } from '@/stores/toastStore';
const toast = useToastStore();
</script>

<style scoped>
.toast-host { position: fixed; right: 20px; bottom: 20px; z-index: 90; display: flex; flex-direction: column; gap: 8px; max-width: 360px; }
.toast-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 11px 14px; border-radius: 8px; font-size: 13.5px; font-weight: 600; box-shadow: 0 10px 25px rgba(0,0,0,0.16); color: #fff; background: #0f4c5c; }
.toast-item.ok { background: #166534; }
.toast-item.err { background: #991b1b; }
.toast-close { background: transparent; border: none; color: #fff; font-size: 18px; line-height: 1; cursor: pointer; }
@media print { .toast-host { display: none !important; } }
</style>
