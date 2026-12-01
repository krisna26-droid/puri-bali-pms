<template>
  <div class="page">
    <div class="row-between">
      <div>
        <h1>Channel Manager Lite &amp; OTA Simulator (M18)</h1>
        <p class="sub">14-day ARI Push Sync &amp; idempotent inbound OTA booking webhooks (Booking.com / Agoda).</p>
      </div>
    </div>

    <div v-if="msg" class="banner" :class="msgTone">{{ msg }}</div>

    <div class="grid-2">
      <div v-for="ch in channels" :key="ch.id" class="card">
        <div class="row-between">
          <h3>{{ ch.channel_name }} ({{ ch.channel_code }})</h3>
          <span class="pill">{{ ch.status }}</span>
        </div>
        <div class="meta">Commission: {{ ch.commission_pct }}% &middot; Last Sync: {{ ch.last_synced_at || 'Never' }}</div>
        <div class="btn-group">
          <button type="button" class="btn-primary" @click="pushAri(ch)">Push 14-Day ARI</button>
          <button type="button" class="btn-sec" @click="simulateInbound(ch)">Simulate OTA Booking</button>
        </div>
      </div>
    </div>

    <div class="card">
      <h3>Recent OTA Sync &amp; Webhook Logs</h3>
      <div v-for="l in logs" :key="l.id" class="list-row">
        <div>
          <strong>{{ l.channel_name }}</strong> &middot; {{ l.direction }}
          <span v-if="l.external_booking_id"> (#{{ l.external_booking_id }})</span>
          <div class="meta">{{ l.response_summary }} &middot; {{ l.synced_at }}</div>
        </div>
        <span class="pill">{{ l.status }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { apiRequest } from '@/services/apiClient';
import { useAuthStore } from '@/stores/authStore';

const auth = useAuthStore();
const channels = ref([]);
const mappings = ref([]);
const logs = ref([]);
const msg = ref('');
const msgTone = ref('ok');

async function load() {
  const res = await apiRequest('/channels');
  channels.value = res.data.channels;
  mappings.value = res.data.mappings;
  logs.value = res.data.logs;
}

async function pushAri(ch) {
  try {
    const res = await apiRequest(`/channels/${ch.id}/push-ari`, { method: 'POST' });
    msg.value = `ARI pushed to ${ch.channel_name} (${res.data.mapped_room_types} room types).`;
    msgTone.value = 'ok';
    await load();
  } catch (e) {
    msg.value = e.message || 'ARI push failed';
    msgTone.value = 'err';
  }
}

async function simulateInbound(ch) {
  try {
    const map = mappings.value.find((m) => m.ota_channel_id === ch.id);
    const propCode = auth.activeProperty?.property_code || 'PBH-SANUR';
    const bDate = auth.activeProperty?.current_business_date || '2026-02-01';
    const outDate = new Date(new Date(bDate).getTime() + 2 * 86400000).toISOString().slice(0, 10);
    const extId = `${ch.channel_code.slice(0, 3)}-${Date.now()}`;
    const res = await apiRequest(`/webhooks/ota/${ch.channel_code}`, {
      method: 'POST',
      headers: { 'X-OTA-Secret': ch.api_webhook_secret },
      body: JSON.stringify({
        property_code: propCode,
        external_booking_id: extId,
        external_room_id: map?.external_room_id || `${ch.channel_code}_DLX-GRD`,
        check_in_date: bDate,
        check_out_date: outDate,
        guest_full_name: `Simulated ${ch.channel_name} Guest`,
        guest_email: `ota.${Date.now()}@example.com`,
        adults: 2,
      }),
    });
    msg.value = `Inbound OTA booking ingested as ${res.data.confirmation_code}.`;
    msgTone.value = 'ok';
    await load();
  } catch (e) {
    msg.value = e.message || 'Simulated OTA booking failed';
    msgTone.value = 'err';
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.sub { color: var(--color-text-muted); font-size: 13px; margin: 4px 0 0; }
.grid-2 { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; }
.card { background: var(--color-bg-surface); border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; }
.row-between { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
.meta { font-size: 12.5px; color: var(--color-text-muted); margin: 8px 0 12px; }
.btn-group { display: flex; gap: 8px; flex-wrap: wrap; }
.btn-primary { background: var(--color-primary); color: #fff; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.btn-sec { background: #fff; color: var(--color-primary); border: 1px solid var(--color-border); padding: 8px 12px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.pill { background: #e0f2fe; color: #075985; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.list-row { display: flex; justify-content: space-between; align-items: center; padding: 10px; border: 1px solid var(--color-border); border-radius: 8px; margin-top: 8px; }
.banner { padding: 10px 14px; border-radius: 8px; font-weight: 600; }
.banner.ok { background: #dcfce7; color: #166534; }
.banner.err { background: #fee2e2; color: #991b1b; }
</style>
