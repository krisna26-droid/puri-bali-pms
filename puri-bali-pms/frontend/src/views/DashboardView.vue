<template>
  <section class="page">
    <div class="head">
      <div>
        <h1>Operational Dashboard</h1>
        <p v-if="summary" class="sub">{{ summary.property_name }} · Business Date: <strong>{{ summary.business_date }}</strong></p>
      </div>
      <div class="actions">
        <RouterLink to="/tape-chart" class="btn-pri">Open Tape Chart</RouterLink>
        <RouterLink to="/front-desk" class="btn-sec">Front Desk Queue</RouterLink>
      </div>
    </div>

    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <LoadingState v-if="loading && !summary" message="Loading operational KPIs..." />

    <div v-if="summary" class="kpi-grid">
      <div class="kpi"><div class="num">{{ summary.kpis.arrivals_today }}</div><div class="lbl">Arrivals Today</div></div>
      <div class="kpi"><div class="num">{{ summary.kpis.in_house }}</div><div class="lbl">In-House Stays</div></div>
      <div class="kpi"><div class="num">{{ summary.kpis.departures_today }}</div><div class="lbl">Departures Today</div></div>
      <div class="kpi"><div class="num">{{ summary.kpis.occupancy_pct }}%</div><div class="lbl">Occupancy</div></div>
      <div class="kpi ok"><div class="num">{{ summary.kpis.ready_vacant_rooms }}</div><div class="lbl">Ready Vacant Rooms</div></div>
      <div class="kpi warn"><div class="num">{{ summary.kpis.dirty_rooms }}</div><div class="lbl">Dirty Rooms (HK)</div></div>
    </div>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { pmsService } from '@/services/pmsService';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const loading = ref(false);
const error = ref(null);
const summary = ref(null);

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const res = await pmsService.getDashboardSummary();
    summary.value = res.data;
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
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
h1 { margin: 0; font-size: 22px; color: var(--color-primary); }
.sub { margin: 4px 0 0; font-size: 13.5px; color: var(--color-text-muted); }
.actions { display: flex; gap: 10px; }
.btn-pri { padding: 9px 14px; border-radius: 6px; background: var(--color-primary); color: #FFF; font-weight: 600; font-size: 13.5px; }
.btn-sec { padding: 9px 14px; border-radius: 6px; border: 1px solid var(--color-primary); background: #FFF; color: var(--color-primary); font-weight: 600; font-size: 13.5px; }
.kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; }
.kpi { background: #FFF; border: 1px solid var(--color-border); border-top: 4px solid var(--color-primary); border-radius: 10px; padding: 18px; }
.kpi.ok { border-top-color: var(--color-status-success); }
.kpi.warn { border-top-color: var(--color-accent); }
.num { font-size: 28px; font-weight: 800; color: var(--color-primary); }
.lbl { font-size: 13px; color: var(--color-text-muted); font-weight: 600; margin-top: 4px; }
</style>
