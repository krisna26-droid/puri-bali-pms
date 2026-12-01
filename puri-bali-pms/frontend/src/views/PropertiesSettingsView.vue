<template>
  <section class="page">
    <h1>Property Operational Settings &amp; Versioned Tax Rules (M01)</h1>
    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <LoadingState v-if="loading" message="Loading property settings and tax rules..." />

    <div v-if="settingsData" class="card">
      <h2>{{ settingsData.property.name }} ({{ settingsData.property.code }})</h2>
      <p class="meta">Timezone: {{ settingsData.property.timezone }} · Currency: {{ settingsData.property.default_currency }} · Business Date: {{ settingsData.property.current_business_date }}</p>
      <div class="grid-2">
        <div><strong>HK Inspection Required:</strong> {{ settingsData.settings.hk_inspection_required ? 'Yes' : 'No' }}</div>
        <div><strong>Late Checkout Grace:</strong> {{ settingsData.settings.late_checkout_grace_minutes }} min</div>
        <div><strong>Refund Mgr Threshold:</strong> IDR {{ Number(settingsData.settings.refund_manager_threshold).toLocaleString() }}</div>
        <div><strong>Refund Owner Threshold:</strong> IDR {{ Number(settingsData.settings.refund_owner_threshold).toLocaleString() }}</div>
      </div>
    </div>

    <div class="card">
      <h2>Effective-Dated Tax &amp; Service Charge Rules (Blueprint v1.1 A-005 / ADR-014)</h2>
      <table>
        <thead><tr><th>Code</th><th>Ver</th><th>Name</th><th>Rate</th><th>Compounded</th><th>Effective From</th><th>Effective To</th></tr></thead>
        <tbody>
          <tr v-for="r in taxRules" :key="r.id">
            <td><code>{{ r.code }}</code></td>
            <td>v{{ r.version }}</td>
            <td>{{ r.name }}</td>
            <td>{{ r.rate }}%</td>
            <td>{{ r.is_compounded ? 'Yes' : 'No' }}</td>
            <td>{{ r.effective_from }}</td>
            <td>{{ r.effective_to || 'Open-ended' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { pmsService } from '@/services/pmsService';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const loading = ref(false);
const error = ref(null);
const settingsData = ref(null);
const taxRules = ref([]);

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const [s, t] = await Promise.all([pmsService.getSettings(), pmsService.getTaxRules()]);
    settingsData.value = s.data;
    taxRules.value = t.data;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 18px; }
h1 { margin: 0; font-size: 21px; color: var(--color-primary); }
h2 { margin: 0 0 10px; font-size: 16px; }
.meta { font-size: 13px; color: var(--color-text-muted); margin-bottom: 12px; }
.card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 18px 20px; }
.grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px; font-size: 14px; }
table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--color-border); }
th { background: var(--color-primary-soft); color: var(--color-primary); }
</style>
