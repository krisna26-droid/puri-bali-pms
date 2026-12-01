<template>
  <div class="page">
    <div class="row-between">
      <div>
        <h1>Xendit &amp; Flywire Payment Hub (M12)</h1>
        <p class="sub">Domestic IDR (QRIS/VA/Cards) &amp; Cross-Border FX Checkout, Webhook Inspector &amp; Gateway Refunds.</p>
      </div>
      <span v-if="data" class="mode-pill">Mode: {{ data.gateways.mode.toUpperCase() }}</span>
    </div>

    <div v-if="msg" class="banner" :class="msgTone">{{ msg }}</div>

    <!-- PROVIDER CARDS -->
    <div v-if="data" class="grid-2">
      <div class="card provider-card xendit">
        <div class="row-between">
          <h3>Xendit &mdash; {{ data.gateways.xendit.region }}</h3>
          <span class="pill">{{ data.gateways.xendit.sandbox_key_configured ? 'Sandbox Key Set' : 'Simulator Ready' }}</span>
        </div>
        <div class="kpi">Rp {{ Number(data.kpis.xendit_captured_idr).toLocaleString('id-ID') }} <span>captured</span></div>
        <div class="meta">Channels: {{ data.gateways.xendit.channels.join(', ') }}</div>
        <div class="meta">Webhook: <code>POST {{ data.gateways.xendit.webhook_endpoint }}</code> (Header: <code>{{ data.gateways.xendit.auth_header }}</code>)</div>
      </div>

      <div class="card provider-card flywire">
        <div class="row-between">
          <h3>Flywire &mdash; {{ data.gateways.flywire.region }}</h3>
          <span class="pill">{{ data.gateways.flywire.sandbox_key_configured ? 'Sandbox Key Set' : 'Simulator Ready' }}</span>
        </div>
        <div class="kpi">Rp {{ Number(data.kpis.flywire_captured_idr).toLocaleString('id-ID') }} <span>captured</span></div>
        <div class="meta">Currencies: {{ data.gateways.flywire.currencies.join(', ') }} &rarr; IDR</div>
        <div class="meta">Webhook: <code>POST {{ data.gateways.flywire.webhook_endpoint }}</code> (Header: <code>{{ data.gateways.flywire.auth_header }}</code>)</div>
      </div>
    </div>

    <!-- QUICK CREATE LINK -->
    <div v-if="data" class="card">
      <h3>Create Xendit / Flywire Payment Link</h3>
      <form class="inline-form" @submit.prevent="createLink">
        <select v-model="linkForm.folio_id" required>
          <option v-for="f in data.folios" :key="f.id" :value="f.id">
            {{ f.folio_number }} (Bal: Rp {{ Number(f.balance).toLocaleString('id-ID') }})
          </option>
        </select>
        <select v-model="linkForm.provider" @change="onProviderChange">
          <option value="xendit">Xendit (Domestic IDR)</option>
          <option value="flywire">Flywire (Cross-Border FX)</option>
        </select>
        <select v-model="linkForm.payer_currency">
          <option v-if="linkForm.provider === 'xendit'" value="IDR">IDR</option>
          <template v-else>
            <option value="USD">USD</option>
            <option value="AUD">AUD</option>
            <option value="EUR">EUR</option>
            <option value="SGD">SGD</option>
          </template>
        </select>
        <input v-model.number="linkForm.amount" type="number" min="10000" placeholder="Amount IDR" required />
        <button type="submit" class="btn-primary">Generate Payment Link</button>
      </form>
    </div>

    <!-- TRANSACTIONS & WEBHOOK INSPECTOR -->
    <div v-if="data" class="grid-2">
      <div class="card">
        <h3>Gateway Transactions ({{ data.payments.length }})</h3>
        <div v-if="data.payments.length === 0" class="meta">No Xendit or Flywire transactions yet. Create a link above to test!</div>
        <div v-for="p in data.payments" :key="p.id" class="list-row">
          <div>
            <strong>{{ p.provider.toUpperCase() }}</strong> &middot; {{ p.folio_number }} &middot; <code>{{ p.provider_transaction_id }}</code>
            <div class="meta">
              {{ p.direction }} &middot; Rp {{ Number(p.amount).toLocaleString('id-ID') }}
              <span v-if="p.original_currency && p.original_currency !== 'IDR'">({{ p.original_currency }} {{ p.original_amount }})</span>
              &middot; Status: <strong>{{ p.status }}</strong>
            </div>
          </div>
          <div class="btn-group">
            <button v-if="p.status === 'pending'" type="button" class="btn-primary" @click="simulateWebhook(p)">Simulate Paid Webhook</button>
            <button v-if="p.status === 'captured' && p.direction === 'payment'" type="button" class="btn-sec" @click="refundPayment(p)">Refund</button>
          </div>
        </div>
      </div>

      <div class="card">
        <h3>Live Webhook Event Log ({{ data.kpis.webhooks_verified }} verified / {{ data.kpis.webhooks_rejected }} rejected)</h3>
        <div v-if="data.webhooks.length === 0" class="meta">No webhook events received yet.</div>
        <div v-for="w in data.webhooks" :key="w.id" class="list-row">
          <div>
            <strong>{{ w.provider.toUpperCase() }}</strong> &middot; <code>{{ w.event_id }}</code>
            <div class="meta">{{ w.event_type }} &middot; {{ w.created_at }}</div>
          </div>
          <span class="pill" :class="w.signature_valid ? 'ok-pill' : 'err-pill'">{{ w.processing_status }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { apiRequest } from '@/services/apiClient';

const data = ref(null);
const msg = ref('');
const msgTone = ref('ok');
const linkForm = ref({ folio_id: '', provider: 'xendit', payer_currency: 'IDR', amount: 500000 });

function onProviderChange() {
  linkForm.value.payer_currency = linkForm.value.provider === 'xendit' ? 'IDR' : 'USD';
}

async function load() {
  const res = await apiRequest('/payment-gateways/overview');
  data.value = res.data;
  if (!linkForm.value.folio_id && res.data.folios.length > 0) {
    linkForm.value.folio_id = res.data.folios[0].id;
    linkForm.value.amount = Math.max(100000, Number(res.data.folios[0].balance || 500000));
  }
}

async function createLink() {
  try {
    const res = await apiRequest(`/finance/folios/${linkForm.value.folio_id}/gateway-link`, {
      method: 'POST',
      body: JSON.stringify({
        provider: linkForm.value.provider,
        amount: linkForm.value.amount,
        payer_currency: linkForm.value.payer_currency,
      }),
    });
    msg.value = `${linkForm.value.provider.toUpperCase()} checkout link created: ${res.data.checkout_url}`;
    msgTone.value = 'ok';
    await load();
  } catch (e) {
    msg.value = e.message || 'Failed to create payment link';
    msgTone.value = 'err';
  }
}

async function simulateWebhook(p) {
  try {
    const hdrs = p.provider === 'xendit'
      ? { 'x-callback-token': 'xendit_dev_callback_token' }
      : { 'x-flywire-signature': 'flywire_dev_sig_valid' };
    await apiRequest(`/webhooks/${p.provider}`, {
      method: 'POST',
      headers: hdrs,
      body: JSON.stringify({
        event_id: `hub_${p.provider}_${Date.now()}`,
        provider_transaction_id: p.provider_transaction_id,
        status: 'PAID',
      }),
    });
    msg.value = `Verified ${p.provider.toUpperCase()} webhook captured & folio updated!`;
    msgTone.value = 'ok';
    await load();
  } catch (e) {
    msg.value = e.message || 'Webhook simulation failed';
    msgTone.value = 'err';
  }
}

async function refundPayment(p) {
  try {
    await apiRequest(`/payment-gateways/payments/${p.id}/refund`, {
      method: 'POST',
      body: JSON.stringify({ amount: Number(p.amount), reason: 'Gateway refund initiated from Payment Hub' }),
    });
    msg.value = `Gateway refund processed for ${p.provider.toUpperCase()} (${p.provider_transaction_id}).`;
    msgTone.value = 'ok';
    await load();
  } catch (e) {
    msg.value = e.message || 'Gateway refund failed (requires Manager/Finance SoD permission)';
    msgTone.value = 'err';
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.sub { color: var(--color-text-muted); font-size: 13px; margin: 4px 0 0; }
.row-between { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 960px) { .grid-2 { grid-template-columns: 1fr; } }
.card { background: var(--color-bg-surface); border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; }
.provider-card.xendit { border-top: 4px solid #0ea5e9; }
.provider-card.flywire { border-top: 4px solid #6366f1; }
.kpi { font-size: 22px; font-weight: 800; color: var(--color-primary); margin: 10px 0 6px; }
.kpi span { font-size: 12.5px; font-weight: 500; color: var(--color-text-muted); }
.meta { font-size: 12px; color: var(--color-text-muted); margin-top: 4px; }
.mode-pill { background: #0f4c5c; color: #fff; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.pill { background: #e0f2fe; color: #075985; padding: 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 700; }
.ok-pill { background: #dcfce7; color: #166534; }
.err-pill { background: #fee2e2; color: #991b1b; }
.inline-form { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px; }
.inline-form select, .inline-form input { padding: 8px 10px; border: 1px solid var(--color-border); border-radius: 6px; }
.list-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px; border: 1px solid var(--color-border); border-radius: 8px; margin-top: 8px; flex-wrap: wrap; }
.btn-group { display: flex; gap: 6px; }
.btn-primary { background: var(--color-primary); color: #fff; border: none; padding: 7px 12px; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 12.5px; }
.btn-sec { background: #fff; color: var(--color-primary); border: 1px solid var(--color-border); padding: 7px 12px; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 12.5px; }
.banner { padding: 10px 14px; border-radius: 8px; font-weight: 600; font-size: 13.5px; }
.banner.ok { background: #dcfce7; color: #166534; }
.banner.err { background: #fee2e2; color: #991b1b; }
</style>
