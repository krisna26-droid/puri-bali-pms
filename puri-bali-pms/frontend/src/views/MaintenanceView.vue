<template>
  <section class="page">
    <h1>Maintenance Tickets &amp; Room Restrictions (OOS / OOO · M10)</h1>
    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <div v-if="feedback" class="ok-bar">{{ feedback }}</div>
    <LoadingState v-if="loading" message="Loading maintenance queue and room restrictions..." />

    <div class="card">
      <h2>Maintenance Work Orders ({{ tickets.length }})</h2>
      <table>
        <thead><tr><th>Ticket #</th><th>Room</th><th>Title</th><th>Severity</th><th>Status</th><th v-if="showCost">Est. Cost</th></tr></thead>
        <tbody>
          <tr v-for="t in tickets" :key="t.id">
            <td><code>{{ t.ticket_number }}</code></td>
            <td>{{ t.room_number || 'Common Area' }}</td>
            <td><strong>{{ t.title }}</strong></td>
            <td><StatusBadge :label="t.severity" :tone="t.severity === 'critical' ? 'danger' : 'warning'" /></td>
            <td><StatusBadge :label="t.status" tone="info" /></td>
            <td v-if="showCost">{{ t.estimated_cost ? `IDR ${Number(t.estimated_cost).toLocaleString()}` : '—' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h2>Active &amp; Historical OOS / OOO Restrictions ({{ restrictions.length }})</h2>
      <table>
        <thead><tr><th>Room</th><th>Type</th><th>Date Range</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          <tr v-for="r in restrictions" :key="r.id">
            <td><strong>Room {{ r.room_number }}</strong></td>
            <td><StatusBadge :label="r.restriction_type.toUpperCase()" :tone="r.restriction_type === 'ooo' ? 'danger' : 'warning'" /></td>
            <td>{{ r.start_date }} → {{ r.end_date }}</td>
            <td>{{ r.reason }}</td>
            <td><StatusBadge :label="r.status" :tone="r.status === 'active' ? 'danger' : 'success'" /></td>
            <td>
              <button v-if="r.status === 'active' && auth.can('restrictions.release')" type="button" class="btn-pri" @click="release(r.id)">Release to HK (Dirty)</button>
            </td>
          </tr>
          <tr v-if="restrictions.length === 0"><td colspan="6" class="muted">No OOS/OOO room restrictions recorded yet.</td></tr>
        </tbody>
      </table>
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
const feedback = ref('');
const tickets = ref([]);
const restrictions = ref([]);

const showCost = computed(() => tickets.value.length > 0 && 'estimated_cost' in tickets.value[0]);

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const [tRes, rRes] = await Promise.all([pmsService.getMaintenanceTickets(), pmsService.getRoomRestrictions()]);
    tickets.value = tRes.data;
    restrictions.value = rRes.data;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function release(id) {
  error.value = null;
  try {
    const res = await pmsService.releaseRoomRestriction(id);
    feedback.value = res.message;
    await load();
  } catch (err) {
    error.value = err.message;
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 18px; }
h1 { margin: 0; font-size: 21px; color: var(--color-primary); }
h2 { margin: 0 0 12px; font-size: 16px; }
.card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 18px 20px; overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--color-border); }
th { background: var(--color-primary-soft); color: var(--color-primary); }
.btn-pri { padding: 6px 12px; border: none; border-radius: 5px; background: var(--color-primary); color: #FFF; font-size: 12px; font-weight: 600; }
.ok-bar { padding: 10px 14px; background: var(--color-status-success-bg); color: var(--color-status-success); border-radius: 6px; font-weight: 600; }
.muted { color: var(--color-text-muted); }
</style>
