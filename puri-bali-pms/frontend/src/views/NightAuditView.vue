<template>
  <div class="page">
    <h1>Idempotent Night Audit (M15)</h1>
    <p class="sub">Pre-audit blocker checks, automated room+tax posting, and atomic business date rollover.</p>

    <div v-if="msg" class="banner" :class="msgTone">{{ msg }}</div>

    <div v-if="preCheck" class="card">
      <div class="row-between">
        <div>
          <h3>Business Date: {{ preCheck.business_date }} &rarr; {{ preCheck.next_business_date }}</h3>
          <div class="meta">In-house reservations: {{ preCheck.in_house_reservations }}</div>
        </div>
        <button type="button" class="btn-primary" :disabled="!preCheck.can_run" @click="runAudit">
          Run Night Audit &amp; Rollover
        </button>
      </div>
      <div class="checks">
        <div class="chk">Pending Arrivals Blocker: <strong>{{ preCheck.hard_blockers.pending_arrivals }}</strong></div>
        <div class="chk">Pending Departures Blocker: <strong>{{ preCheck.hard_blockers.pending_departures }}</strong></div>
        <div class="chk">Open Cashier Shifts Warning: <strong>{{ preCheck.warnings.open_cashier_shifts }}</strong></div>
      </div>
    </div>

    <div class="card">
      <h3>Night Audit Execution History</h3>
      <div v-for="h in history" :key="h.id" class="list-row">
        <div>
          <strong>{{ h.business_date }} &rarr; {{ h.next_business_date }}</strong>
          <div class="meta">Rooms Posted: {{ h.rooms_posted_count }} &middot; By: {{ h.executed_by_name || 'System' }}</div>
        </div>
        <div class="amt">Rp {{ Number(h.room_revenue_posted).toLocaleString('id-ID') }} (+Tax Rp {{ Number(h.tax_posted).toLocaleString('id-ID') }})</div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { apiRequest } from '@/services/apiClient';

const preCheck = ref(null);
const history = ref([]);
const msg = ref('');
const msgTone = ref('info');

async function load() {
  const res = await apiRequest('/night-audit/status');
  preCheck.value = res.data.pre_check;
  history.value = res.data.history;
}

async function runAudit() {
  try {
    const res = await apiRequest('/night-audit/run', { method: 'POST' });
    msg.value = `Night Audit ${res.data.status}.`;
    msgTone.value = 'ok';
    await load();
  } catch (e) {
    msg.value = e.message || 'Night Audit blocked';
    msgTone.value = 'err';
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.sub { color: var(--color-text-muted); font-size: 13px; margin: -8px 0 0; }
.card { background: var(--color-bg-surface); border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; }
.row-between { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.checks { display: flex; gap: 16px; margin-top: 12px; flex-wrap: wrap; }
.chk { background: #f8fafc; padding: 8px 12px; border-radius: 6px; border: 1px solid var(--color-border); font-size: 13.5px; }
.list-row { display: flex; justify-content: space-between; padding: 10px; border: 1px solid var(--color-border); border-radius: 8px; margin-top: 8px; }
.meta { font-size: 12px; color: var(--color-text-muted); }
.amt { font-weight: 700; }
.btn-primary { background: var(--color-primary); color: #fff; border: none; padding: 10px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.btn-primary:disabled { opacity: 0.45; cursor: not-allowed; }
.banner { padding: 10px 14px; border-radius: 8px; font-weight: 600; }
.banner.ok { background: #dcfce7; color: #166534; }
.banner.err { background: #fee2e2; color: #991b1b; }
</style>
