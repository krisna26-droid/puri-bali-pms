import { defineStore } from 'pinia';
import { ref } from 'vue';

export const useToastStore = defineStore('toast', () => {
  const items = ref([]);

  function push(message, tone = 'info', durationMs = 3500) {
    const id = `${Date.now()}_${Math.random().toString(36).slice(2, 6)}`;
    items.value.push({ id, message, tone });
    if (durationMs > 0) {
      setTimeout(() => dismiss(id), durationMs);
    }
  }

  function dismiss(id) {
    items.value = items.value.filter((t) => t.id !== id);
  }

  return { items, push, dismiss };
});
