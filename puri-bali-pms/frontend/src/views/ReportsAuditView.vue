<template>
  <div class="page">
    <h1>18 Reports &amp; Tamper-Evident Audit Trail (M16)</h1>
    <div class="grid-2">
      <div class="card">
        <h3>Operational &amp; Financial Reports ({{ catalog.length }})</h3>
        <div class="controls">
          <select v-model="selectedCode" @change="runReport">
            <option v-for="r in catalog" :key="r.code" :value="r.code">{{ r.code }} — {{ r.name }}</option>
          </select>
          <button type="button" class="btn-sec" @click="exportCsv">Export CSV</button>
        </div>
        <div v-if="reportData" class="table-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th v-for="col in columns" :key="col">{{ col }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in reportData.rows.slice(0, 15)" :key="idx">
                <td v-for="col in columns" :key="col">{{ row[col] }}</td>
              </tr>
            </tbody>
          </table>
          <div v-if="reportData.rows.length === 0" class="meta">No rows for this report yet.</div>
        </div>
      </div>

      <div class="card">
        <div class="row-between">
          <h3>SHA-256 Audit Trail</h3>
          <button type="button" class="btn-primary" @click="verifyChain">Verify Hash Chain</button>
        </div>
        <div v-if="chainResult" class="banner" :class="chainResult.chain_valid ? 'ok' : 'err'">
          Chain Valid: {{ chainResult.chain_valid ? 'YES' : 'BROKEN' }} ({{ chainResult.verified_records }}/{{ chainResult.total_records }} verified)
        </div>
        <div v-for="l in logs.slice(0, 15)" :key="l.id" class="log-row">
          <div><strong>{{ l.event_code }}</strong> ({{ l.entity_type }})</div>
          <div class="meta">{{ l.actor_role }} &middot; {{ l.created_at }} &middot; Hash: {{ l.entry_hash.slice(0, 14) }}...</div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiRequest } from '@/services/apiClient';
import { env } from '@/config/env';

const catalog = ref([]);
const selectedCode = ref('RPT-04');
const reportData = ref(null);
const logs = ref([]);
const chainResult = ref(null);

const columns = computed(() => {
  if (!reportData.value?.rows?.length) return [];
  return Object.keys(reportData.value.rows[0]);
});

async function load() {
  const [cRes, lRes] = await Promise.all([
    apiRequest('/reports/catalog'),
    apiRequest('/audit-logs'),
  ]);
  catalog.value = cRes.data.reports;
  logs.value = lRes.data.logs;
  await runReport();
}

async function runReport() {
  const res = await apiRequest(`/reports/${selectedCode.value}`);
  reportData.value = res.data;
}

async function exportCsv() {
  const token = localStorage.getItem('pms_token');
  const propId = localStorage.getItem('pms_active_property_id');
  const resp = await fetch(`${env.apiBaseUrl}/reports/${selectedCode.value}?format=csv`, {
    headers: { ...(token ? { Authorization: `Bearer ${token}` } : {}), ...(propId ? { 'X-Property-ID': propId } : {}) },
  });
  const blob = await resp.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `${selectedCode.value}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

async function verifyChain() {
  const res = await apiRequest('/audit-logs/verify-chain');
  chainResult.value = res.data;
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.grid-2 { display: grid; grid-template-columns: 1.2fr 1fr; gap: 16px; }
@media (max-width: 960px) { .grid-2 { grid-template-columns: 1fr; } }
.card { background: var(--color-bg-surface); border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; overflow: hidden; }
.controls { display: flex; gap: 8px; margin: 10px 0; }
.controls select { flex: 1; padding: 8px; border: 1px solid var(--color-border); border-radius: 6px; }
.table-wrap { overflow-x: auto; }
.tbl { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.tbl th, .tbl td { border-bottom: 1px solid var(--color-border); padding: 6px 8px; text-align: left; }
.row-between { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.btn-primary { background: var(--color-primary); color: #fff; border: none; padding: 8px 12px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.btn-sec { background: #fff; color: var(--color-primary); border: 1px solid var(--color-border); padding: 8px 12px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.log-row { padding: 8px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
.meta { font-size: 11.5px; color: var(--color-text-muted); }
.banner { padding: 8px 12px; border-radius: 6px; font-weight: 600; margin-bottom: 10px; font-size: 13px; }
.banner.ok { background: #dcfce7; color: #166534; }
.banner.err { background: #fee2e2; color: #991b1b; }
</style>
