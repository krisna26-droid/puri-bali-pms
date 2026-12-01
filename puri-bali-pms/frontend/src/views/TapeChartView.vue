<template>
  <section class="page">
    <div class="head">
      <div>
        <h1>Interactive Tape Chart / Reservation Calendar (M06)</h1>
        <p class="sub">14-day room-by-date occupancy grid with atomic overlap protection (A-004)</p>
      </div>
      <button type="button" class="btn-pri" @click="showNew = !showNew">{{ showNew ? 'Close Form' : '+ New Reservation' }}</button>
    </div>

    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <div v-if="successMsg" class="ok-bar">{{ successMsg }}</div>

    <form v-if="showNew" class="card form-grid" @submit.prevent="submitReservation">
      <select v-model="form.primary_guest_id" required>
        <option disabled value="">Select Guest</option>
        <option v-for="g in guests" :key="g.id" :value="g.id">{{ g.first_name }} {{ g.last_name }} ({{ g.email }})</option>
      </select>
      <select v-model="form.room_type_id" required>
        <option disabled value="">Select Room Type</option>
        <option v-for="rt in roomTypes" :key="rt.id" :value="rt.id">{{ rt.code }} — {{ rt.name }}</option>
      </select>
      <select v-model="form.rate_plan_id" required>
        <option disabled value="">Select Rate Plan</option>
        <option v-for="rp in ratePlans" :key="rp.id" :value="rp.id">{{ rp.code }} — {{ rp.name }}</option>
      </select>
      <select v-model="form.room_id">
        <option value="">Auto / Unassigned Room</option>
        <option v-for="r in filteredRooms" :key="r.id" :value="r.id">Room {{ r.room_number }} ({{ r.hk_status }})</option>
      </select>
      <input v-model="form.check_in_date" type="date" required />
      <input v-model="form.check_out_date" type="date" required />
      <button type="submit" class="btn-pri">Confirm Booking</button>
    </form>

    <LoadingState v-if="loading && !chart" message="Loading 14-day tape chart..." />

    <div v-if="chart" class="card table-wrap">
      <table class="tape">
        <thead>
          <tr>
            <th class="sticky-col">Room / HK</th>
            <th v-for="d in chart.dates" :key="d" class="date-col">{{ d.slice(5) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="rm in chart.rooms" :key="rm.id">
            <td class="sticky-col">
              <strong>{{ rm.room_number }}</strong> <span class="rt-code">{{ rm.room_type_code }}</span>
              <div class="hk-line">
                <StatusBadge :label="rm.hk_status" :tone="rm.hk_status === 'inspected' ? 'success' : 'warning'" />
                <span v-if="rm.is_rush" class="rush-tag">RUSH</span>
              </div>
            </td>
            <td v-for="d in chart.dates" :key="d" class="cell">
              <div v-if="stayFor(rm.id, d)" class="stay-pill" :class="`st-${stayFor(rm.id, d).operational_status}`" :title="`${stayFor(rm.id, d).confirmation_code} — ${stayFor(rm.id, d).first_name} ${stayFor(rm.id, d).last_name}`">
                {{ stayFor(rm.id, d).last_name }}
              </div>
            </td>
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
const successMsg = ref('');
const chart = ref(null);
const showNew = ref(false);
const guests = ref([]);
const roomTypes = ref([]);
const ratePlans = ref([]);

const form = ref({
  primary_guest_id: '',
  room_type_id: '',
  rate_plan_id: '',
  room_id: '',
  check_in_date: '2026-12-02',
  check_out_date: '2026-12-04',
});

const filteredRooms = computed(() => {
  if (!chart.value) return [];
  if (!form.value.room_type_id) return chart.value.rooms;
  return chart.value.rooms.filter((r) => r.room_type_id === form.value.room_type_id);
});

function stayFor(roomId, dateStr) {
  if (!chart.value) return null;
  return chart.value.stays.find((s) => s.room_id === roomId && dateStr >= s.start_date && dateStr < s.end_date) || null;
}

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const [tc, g, rt, rp] = await Promise.all([
      pmsService.getTapeChart('', 14),
      pmsService.getGuests(),
      pmsService.getRoomTypes(),
      pmsService.getRatePlans(),
    ]);
    chart.value = tc.data;
    guests.value = g.data;
    roomTypes.value = rt.data;
    ratePlans.value = rp.data;
    if (g.data[0] && !form.value.primary_guest_id) form.value.primary_guest_id = g.data[0].id;
    if (rt.data[0] && !form.value.room_type_id) form.value.room_type_id = rt.data[0].id;
    if (rp.data[0] && !form.value.rate_plan_id) form.value.rate_plan_id = rp.data[0].id;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function submitReservation() {
  error.value = null;
  successMsg.value = '';
  try {
    const payload = { ...form.value };
    if (!payload.room_id) delete payload.room_id;
    const res = await pmsService.createReservation(payload);
    successMsg.value = `Confirmed ${res.data.confirmation_code} — Total IDR ${Number(res.data.total_estimated).toLocaleString()}`;
    showNew.value = false;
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
.card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; }
.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; }
.form-grid select, .form-grid input { padding: 8px 10px; border: 1px solid var(--color-border); border-radius: 6px; font-size: 13px; }
.btn-pri { padding: 9px 14px; border: none; border-radius: 6px; background: var(--color-primary); color: #FFF; font-weight: 600; font-size: 13px; }
.ok-bar { padding: 10px 14px; background: var(--color-status-success-bg); color: var(--color-status-success); border-radius: 6px; font-weight: 600; font-size: 13.5px; }
.table-wrap { overflow-x: auto; padding: 0; }
table.tape { width: 100%; border-collapse: collapse; font-size: 12px; }
table.tape th, table.tape td { border: 1px solid var(--color-border); padding: 6px; text-align: center; }
table.tape th { background: var(--color-primary-soft); color: var(--color-primary); font-weight: 700; }
.sticky-col { text-align: left !important; min-width: 140px; background: #FFF; position: sticky; left: 0; z-index: 2; }
.rt-code { font-size: 11px; color: var(--color-text-muted); }
.hk-line { display: flex; align-items: center; gap: 6px; margin-top: 4px; }
.rush-tag { background: var(--color-accent); color: #FFF; font-size: 10px; font-weight: 700; padding: 1px 5px; border-radius: 4px; }
.date-col { min-width: 66px; }
.stay-pill { padding: 4px 5px; border-radius: 4px; font-size: 11px; font-weight: 700; color: #FFF; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 78px; }
.st-confirmed { background: #1D4ED8; }
.st-checked_in { background: #15803D; }
</style>
