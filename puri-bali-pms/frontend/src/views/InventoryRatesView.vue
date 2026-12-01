<template>
  <section class="page">
    <div class="head">
      <h1>Inventory, Rooms &amp; Bali Tax Quote Engine (M04 / M05)</h1>
      <button v-if="auth.can('inventory.manage_setup')" type="button" class="btn-sec" @click="runDriftAudit">Run Drift Audit (A-007)</button>
    </div>

    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <div v-if="driftMsg" class="info-bar">{{ driftMsg }}</div>
    <LoadingState v-if="loading" message="Loading rooms, availability, and rates..." />

    <div class="card">
      <h2>Physical Rooms ({{ rooms.length }})</h2>
      <table>
        <thead><tr><th>Room #</th><th>Type</th><th>Occupancy</th><th>HK Status</th><th>Restriction</th><th v-if="hasRates">Base Rate</th></tr></thead>
        <tbody>
          <tr v-for="r in rooms" :key="r.id">
            <td><strong>{{ r.room_number }}</strong></td>
            <td>{{ r.room_type_name }}</td>
            <td>{{ r.occupancy_status }}</td>
            <td><StatusBadge :label="r.hk_status" :tone="r.hk_status === 'inspected' ? 'success' : 'warning'" /></td>
            <td>{{ r.restriction_status }}</td>
            <td v-if="hasRates">IDR {{ Number(r.base_rate).toLocaleString() }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="ratePlans.length > 0 && roomTypes.length > 0" class="card">
      <h2>Deterministic Bali Tax Quote Simulator (10% Service + 11% PB1)</h2>
      <div class="quote-row">
        <select v-model="selectedRt"><option v-for="rt in roomTypes" :key="rt.id" :value="rt.id">{{ rt.code }} — {{ rt.name }}</option></select>
        <select v-model="selectedRp"><option v-for="rp in ratePlans" :key="rp.id" :value="rp.id">{{ rp.code }} — {{ rp.name }}</option></select>
        <input v-model="checkIn" type="date" />
        <input v-model="checkOut" type="date" />
        <button type="button" class="btn-pri" @click="runQuote">Calculate Quote</button>
      </div>
      <div v-if="quoteResult" class="quote-summary">
        <div>Subtotal: <strong>IDR {{ Number(quoteResult.subtotal).toLocaleString() }}</strong></div>
        <div>Service (10%): <strong>IDR {{ Number(quoteResult.service_charge_total).toLocaleString() }}</strong></div>
        <div>Tax PB1 (11%): <strong>IDR {{ Number(quoteResult.tax_total).toLocaleString() }}</strong></div>
        <div>Grand Total: <strong>IDR {{ Number(quoteResult.grand_total).toLocaleString() }}</strong></div>
      </div>
    </div>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { pmsService } from '@/services/pmsService';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const auth = useAuthStore();
const loading = ref(false);
const error = ref(null);
const rooms = ref([]);
const roomTypes = ref([]);
const ratePlans = ref([]);
const selectedRt = ref('');
const selectedRp = ref('');
const checkIn = ref('2026-12-05');
const checkOut = ref('2026-12-07');
const quoteResult = ref(null);
const driftMsg = ref('');

const hasRates = computed(() => rooms.value.length > 0 && 'base_rate' in rooms.value[0]);

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const [rRes, rtRes] = await Promise.all([pmsService.getRooms(), pmsService.getRoomTypes()]);
    rooms.value = rRes.data;
    roomTypes.value = rtRes.data;
    if (rtRes.data[0]) selectedRt.value = rtRes.data[0].id;
    if (auth.can('rates.view')) {
      const rpRes = await pmsService.getRatePlans();
      ratePlans.value = rpRes.data;
      if (rpRes.data[0]) selectedRp.value = rpRes.data[0].id;
    }
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function runQuote() {
  try {
    const res = await pmsService.calculateQuote({
      room_type_id: selectedRt.value,
      rate_plan_id: selectedRp.value,
      check_in_date: checkIn.value,
      check_out_date: checkOut.value,
    });
    quoteResult.value = res.data;
  } catch (err) {
    error.value = err.message;
  }
}

async function runDriftAudit() {
  try {
    const res = await pmsService.auditDrift();
    driftMsg.value = `Drift Audit Complete: Checked ${res.data.buckets_checked} buckets, Drift Count = ${res.data.drift_count}.`;
  } catch (err) {
    error.value = err.message;
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 18px; }
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
h1 { margin: 0; font-size: 21px; color: var(--color-primary); }
h2 { margin: 0 0 12px; font-size: 16px; }
.card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 18px 20px; overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--color-border); }
th { background: var(--color-primary-soft); color: var(--color-primary); }
.quote-row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
.quote-row select, .quote-row input { padding: 8px 10px; border: 1px solid var(--color-border); border-radius: 6px; font-size: 13.5px; }
.btn-pri { padding: 8px 14px; border: none; border-radius: 6px; background: var(--color-primary); color: #FFF; font-weight: 600; }
.btn-sec { padding: 8px 14px; border: 1px solid var(--color-primary); border-radius: 6px; background: #FFF; color: var(--color-primary); font-weight: 600; }
.quote-summary { margin-top: 14px; display: flex; gap: 20px; flex-wrap: wrap; padding: 12px; background: var(--color-primary-soft); border-radius: 6px; font-size: 14px; }
.info-bar { padding: 10px 14px; background: var(--color-status-success-bg); color: var(--color-status-success); border-radius: 6px; font-weight: 600; font-size: 13.5px; }
</style>
