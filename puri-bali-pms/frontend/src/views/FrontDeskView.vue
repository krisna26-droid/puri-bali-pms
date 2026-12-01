<template>
  <section class="page">
    <div class="head">
      <div>
        <h1>Front Desk Operations Hub (M07)</h1>
        <p v-if="queue" class="sub">Business Date: <strong>{{ queue.business_date }}</strong> · 4-Gate Check-In &amp; Atomic Room Move / Check-Out</p>
      </div>
      <div class="tabs">
        <button type="button" :class="{ active: tab === 'arrivals' }" @click="tab = 'arrivals'">Arrivals ({{ queue?.arrivals?.length || 0 }})</button>
        <button type="button" :class="{ active: tab === 'in_house' }" @click="tab = 'in_house'">In-House ({{ queue?.in_house?.length || 0 }})</button>
        <button type="button" :class="{ active: tab === 'departures' }" @click="tab = 'departures'">Departures ({{ queue?.departures?.length || 0 }})</button>
      </div>
    </div>

    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <div v-if="feedback" class="ok-bar">{{ feedback }}</div>
    <LoadingState v-if="loading && !queue" message="Loading front desk queues..." />

    <div v-if="queue" class="card">
      <table>
        <thead>
          <tr>
            <th>Conf #</th>
            <th>Guest</th>
            <th>Stay Dates</th>
            <th>Room &amp; HK</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in activeRows" :key="row.id">
            <td><code>{{ row.confirmation_code }}</code></td>
            <td><strong>{{ row.first_name }} {{ row.last_name }}</strong></td>
            <td>{{ row.check_in_date }} → {{ row.check_out_date }}</td>
            <td>
              <span v-if="row.room_number">Room {{ row.room_number }}</span>
              <span v-else class="muted">Unassigned</span>
              <StatusBadge v-if="row.hk_status" :label="row.hk_status" :tone="row.hk_status === 'inspected' ? 'success' : 'warning'" />
            </td>
            <td><StatusBadge :label="row.operational_status" tone="info" /></td>
            <td class="act-cell">
              <button v-if="row.operational_status === 'confirmed'" type="button" class="btn-pri" @click="doCheckIn(row.id)">Check In</button>
              <button v-if="row.operational_status === 'confirmed' && row.assigned_room_id && row.hk_status === 'dirty'" type="button" class="btn-warn" @click="doRush(row.assigned_room_id)">Pin Rush</button>
              <button v-if="row.operational_status === 'confirmed'" type="button" class="btn-sec" @click="doCancel(row.id)">Cancel</button>
              <button v-if="row.operational_status === 'checked_in'" type="button" class="btn-pri" @click="doCheckOut(row.id)">Check Out</button>
            </td>
          </tr>
          <tr v-if="activeRows.length === 0">
            <td colspan="6" class="empty">No reservations in this queue for {{ queue.business_date }}.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { pmsService } from '@/services/pmsService';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const loading = ref(false);
const error = ref(null);
const feedback = ref('');
const queue = ref(null);
const tab = ref('arrivals');

const activeRows = computed(() => {
  if (!queue.value) return [];
  return queue.value[tab.value] || [];
});

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const res = await pmsService.getFrontDeskQueue();
    queue.value = res.data;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function doCheckIn(id) {
  error.value = null;
  feedback.value = '';
  try {
    const res = await pmsService.checkInReservation(id);
    feedback.value = res.message;
    await load();
  } catch (err) {
    error.value = err.message;
  }
}

async function doRush(roomId) {
  error.value = null;
  try {
    const res = await pmsService.pinRushRoom(roomId);
    feedback.value = res.message;
    await load();
  } catch (err) {
    error.value = err.message;
  }
}

async function doCancel(id) {
  error.value = null;
  try {
    const res = await pmsService.cancelReservation(id, 'Cancelled at Front Desk');
    feedback.value = res.message;
    await load();
  } catch (err) {
    error.value = err.message;
  }
}

async function doCheckOut(id) {
  error.value = null;
  try {
    const res = await pmsService.checkOutReservation(id);
    feedback.value = res.message;
    await load();
  } catch (err) {
    error.value = err.message;
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
h1 { margin: 0; font-size: 21px; color: var(--color-primary); }
.sub { margin: 4px 0 0; font-size: 13px; color: var(--color-text-muted); }
.tabs { display: flex; gap: 6px; }
.tabs button { padding: 8px 14px; border: 1px solid var(--color-border); background: #FFF; border-radius: 6px; font-weight: 600; font-size: 13px; }
.tabs button.active { background: var(--color-primary); color: #FFF; border-color: var(--color-primary); }
.card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
th, td { text-align: left; padding: 10px; border-bottom: 1px solid var(--color-border); }
th { background: var(--color-primary-soft); color: var(--color-primary); }
.act-cell { display: flex; gap: 6px; flex-wrap: wrap; }
.btn-pri { padding: 6px 10px; border: none; border-radius: 5px; background: var(--color-primary); color: #FFF; font-size: 12px; font-weight: 600; }
.btn-warn { padding: 6px 10px; border: none; border-radius: 5px; background: var(--color-accent); color: #FFF; font-size: 12px; font-weight: 600; }
.btn-sec { padding: 6px 10px; border: 1px solid var(--color-border); border-radius: 5px; background: #FFF; font-size: 12px; font-weight: 600; }
.ok-bar { padding: 10px 14px; background: var(--color-status-success-bg); color: var(--color-status-success); border-radius: 6px; font-weight: 600; font-size: 13.5px; }
.empty, .muted { color: var(--color-text-muted); }
</style>
