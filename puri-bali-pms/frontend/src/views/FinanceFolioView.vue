<template>
  <div class="page">
    <div class="page-head">
      <div>
        <h1>Folios, Payments &amp; Direct Bill AR</h1>
        <p class="sub">M11 Multi-Folio &middot; M12 Xendit/Flywire &middot; M13 SoD Approvals &middot; M14 Cashier &amp; AR</p>
      </div>
      <div class="tabs">
        <button v-for="t in ['folios', 'approvals', 'shifts', 'ar']" :key="t" type="button" class="tab-btn" :class="{ active: tab === t }" @click="tab = t">
          {{ tabLabels[t] }}
        </button>
      </div>
    </div>

    <div v-if="banner" class="banner" :class="bannerTone">{{ banner }}</div>

    <!-- FOLIOS TAB -->
    <div v-if="tab === 'folios'" class="grid-2">
      <div class="card">
        <h3>Property Folios</h3>
        <div v-for="f in folios" :key="f.id" class="list-row" :class="{ selected: selectedFolio?.folio?.id === f.id }" @click="loadFolio(f.id)">
          <div>
            <strong>{{ f.folio_number }}</strong> &middot; {{ f.guest_name || f.label }}
            <div class="meta">{{ f.confirmation_code || f.folio_type }} &middot; Status: {{ f.status }}</div>
          </div>
          <div class="amt">Rp {{ Number(f.balance).toLocaleString('id-ID') }}</div>
        </div>
      </div>

      <div v-if="selectedFolio" class="card">
        <div class="row-between">
          <h3>{{ selectedFolio.folio.folio_number }} ({{ selectedFolio.folio.status }})</h3>
          <strong>Balance: Rp {{ Number(selectedFolio.folio.balance).toLocaleString('id-ID') }}</strong>
        </div>

        <form class="inline-form" @submit.prevent="postCharge">
          <select v-model="chargeForm.item_type">
            <option value="fnb">F&amp;B</option>
            <option value="spa">Spa</option>
            <option value="minibar">Minibar</option>
            <option value="room_charge">Room Charge</option>
          </select>
          <input v-model="chargeForm.description" placeholder="Charge description" required />
          <input v-model.number="chargeForm.unit_amount" type="number" min="1000" placeholder="Amount IDR" required />
          <button type="submit" class="btn-primary">Post (+Bali Tax)</button>
        </form>

        <div class="pay-actions">
          <button type="button" class="btn-sec" @click="recordCash">Cash Full Pay</button>
          <button type="button" class="btn-sec" @click="createGateway('xendit', 'IDR')">Xendit Link (IDR)</button>
          <button type="button" class="btn-sec" @click="createGateway('flywire', 'USD')">Flywire Link (USD)</button>
          <button type="button" class="btn-sec" @click="showInvoice = true">Print Tax Invoice</button>
        </div>

        <div v-if="lastGateway" class="gw-box">
          <div>Link: <code>{{ lastGateway.checkout_url }}</code></div>
          <button type="button" class="btn-primary" @click="simulateWebhook(lastGateway.payment)">Simulate Verified Webhook</button>
        </div>

        <h4>Line Items</h4>
        <div v-for="it in selectedFolio.items" :key="it.id" class="item-line" :class="{ voided: it.is_voided }">
          <span>{{ it.description }} ({{ it.business_date }})</span>
          <span>Rp {{ Number(it.total_amount).toLocaleString('id-ID') }}</span>
        </div>
      </div>
    </div>

    <!-- SOD APPROVALS TAB -->
    <div v-if="tab === 'approvals'" class="card">
      <h3>Segregation of Duties (SoD) Refund &amp; Adjustment Queue (BR-047)</h3>
      <form class="inline-form" @submit.prevent="createRefundRequest">
        <select v-model="refundForm.folio_id" required>
          <option v-for="f in folios" :key="f.id" :value="f.id">{{ f.folio_number }}</option>
        </select>
        <input v-model.number="refundForm.amount" type="number" min="1000" placeholder="Refund Amount" required />
        <input v-model="refundForm.reason" placeholder="Reason (min 5 chars)" required />
        <button type="submit" class="btn-primary">Request Refund</button>
      </form>

      <div v-for="a in approvals" :key="a.id" class="list-row">
        <div>
          <strong>{{ a.folio_number }}</strong> &middot; {{ a.request_type }} &middot; Rp {{ Number(a.amount).toLocaleString('id-ID') }}
          <div class="meta">Requested by: {{ a.requested_by_name }} &middot; {{ a.reason }} &middot; Status: {{ a.status }}</div>
        </div>
        <div v-if="a.status === 'pending'" class="btn-group">
          <button type="button" class="btn-primary" @click="decideApproval(a.id, 'approved')">Approve</button>
          <button type="button" class="btn-sec" @click="decideApproval(a.id, 'rejected')">Reject</button>
        </div>
      </div>
    </div>

    <!-- CASHIER SHIFTS TAB -->
    <div v-if="tab === 'shifts'" class="card">
      <h3>Cashier Shifts (X/Z Drawer Reconciliation)</h3>
      <form class="inline-form" @submit.prevent="openShift">
        <input v-model.number="shiftFloat" type="number" min="0" placeholder="Opening Float IDR" required />
        <button type="submit" class="btn-primary">Open Shift</button>
      </form>
      <div v-for="s in shifts" :key="s.id" class="list-row">
        <div>
          <strong>{{ s.shift_code }}</strong> ({{ s.cashier_name }}) &middot; {{ s.business_date }}
          <div class="meta">Expected Cash: Rp {{ Number(s.expected_cash).toLocaleString('id-ID') }} &middot; Status: {{ s.status }}</div>
        </div>
        <button v-if="s.status === 'open'" type="button" class="btn-sec" @click="closeShift(s)">Close Shift</button>
      </div>
    </div>

    <!-- AR LEDGER TAB -->
    <div v-if="tab === 'ar'" class="card">
      <h3>Direct Bill AR Corporate Accounts</h3>
      <div v-for="acc in arAccounts" :key="acc.id" class="list-row">
        <div><strong>{{ acc.company_name }}</strong> ({{ acc.account_code }})</div>
        <div>Balance: Rp {{ Number(acc.current_balance).toLocaleString('id-ID') }} / Limit Rp {{ Number(acc.credit_limit).toLocaleString('id-ID') }}</div>
      </div>
    </div>

    <!-- PRINTABLE BALI TAX INVOICE MODAL -->
    <div v-if="showInvoice && selectedFolio" class="modal-backdrop" @click.self="showInvoice = false">
      <div class="invoice-sheet">
        <div class="row-between">
          <div>
            <h2>PURI BALI RESORT &amp; VILLAS</h2>
            <div class="meta">Official Tax Invoice &middot; {{ selectedFolio.folio.folio_number }}</div>
          </div>
          <div class="no-print btn-group">
            <button type="button" class="btn-primary" @click="printInvoice">Print / Save PDF</button>
            <button type="button" class="btn-sec" @click="showInvoice = false">Close</button>
          </div>
        </div>
        <hr />
        <div v-for="it in selectedFolio.items.filter((x) => !x.is_voided)" :key="it.id" class="item-line">
          <span>{{ it.business_date }} &middot; {{ it.description }}</span>
          <span>Rp {{ Number(it.total_amount).toLocaleString('id-ID') }}</span>
        </div>
        <div class="invoice-totals">
          <div>Total Charges: <strong>Rp {{ Number(selectedFolio.folio.total_charges).toLocaleString('id-ID') }}</strong></div>
          <div>Total Payments: <strong>Rp {{ Number(selectedFolio.folio.total_payments).toLocaleString('id-ID') }}</strong></div>
          <div>Balance Due: <strong>Rp {{ Number(selectedFolio.folio.balance).toLocaleString('id-ID') }}</strong></div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { apiRequest } from '@/services/apiClient';

const tab = ref('folios');
const tabLabels = { folios: 'Folios & Gateways', approvals: 'SoD Approvals', shifts: 'Cashier Shifts', ar: 'Direct Bill AR' };
const folios = ref([]);
const selectedFolio = ref(null);
const approvals = ref([]);
const shifts = ref([]);
const arAccounts = ref([]);
const lastGateway = ref(null);
const banner = ref('');
const bannerTone = ref('info');
const showInvoice = ref(false);
function printInvoice() { window.print(); }

const chargeForm = ref({ item_type: 'fnb', description: '', unit_amount: 150000 });
const refundForm = ref({ folio_id: '', amount: 100000, reason: '' });
const shiftFloat = ref(500000);

function notify(msg, tone = 'info') {
  banner.value = msg;
  bannerTone.value = tone;
}

async function loadAll() {
  const [fRes, aRes, sRes, arRes] = await Promise.all([
    apiRequest('/finance/folios'),
    apiRequest('/finance/approvals'),
    apiRequest('/finance/shifts'),
    apiRequest('/finance/ar-accounts'),
  ]);
  folios.value = fRes.data.folios;
  approvals.value = aRes.data.approvals;
  shifts.value = sRes.data.shifts;
  arAccounts.value = arRes.data.accounts;
  if (folios.value.length > 0) {
    refundForm.value.folio_id = folios.value[0].id;
    await loadFolio(folios.value[0].id);
  }
}

async function loadFolio(id) {
  const res = await apiRequest(`/finance/folios/${id}`);
  selectedFolio.value = res.data;
}

async function postCharge() {
  try {
    await apiRequest(`/finance/folios/${selectedFolio.value.folio.id}/charges`, {
      method: 'POST',
      body: JSON.stringify({ ...chargeForm.value, quantity: 1, apply_bali_tax: true }),
    });
    chargeForm.value.description = '';
    await loadAll();
    notify('Charge posted with Bali 10% Service + 11% PB1.', 'ok');
  } catch (e) {
    notify(e.message || 'Failed to post charge', 'err');
  }
}

async function recordCash() {
  const bal = Math.max(1, Number(selectedFolio.value.folio.balance || 0));
  await apiRequest(`/finance/folios/${selectedFolio.value.folio.id}/payments`, {
    method: 'POST',
    body: JSON.stringify({ provider: 'cash', amount: bal }),
  });
  await loadAll();
  notify('Cash payment captured.', 'ok');
}

async function createGateway(provider, payerCurrency) {
  const bal = Math.max(10000, Number(selectedFolio.value.folio.balance || 100000));
  const res = await apiRequest(`/finance/folios/${selectedFolio.value.folio.id}/gateway-link`, {
    method: 'POST',
    body: JSON.stringify({ provider, amount: bal, payer_currency: payerCurrency }),
  });
  lastGateway.value = res.data;
  await loadFolio(selectedFolio.value.folio.id);
}

async function simulateWebhook(payment) {
  const hdrs = payment.provider === 'xendit'
    ? { 'x-callback-token': 'xendit_dev_callback_token' }
    : { 'x-flywire-signature': 'flywire_dev_sig_valid' };
  await apiRequest(`/webhooks/${payment.provider}`, {
    method: 'POST',
    headers: hdrs,
    body: JSON.stringify({
      event_id: `sim_${payment.provider}_${Date.now()}`,
      provider_transaction_id: payment.provider_transaction_id,
      status: 'PAID',
    }),
  });
  lastGateway.value = null;
  await loadAll();
  notify(`Verified ${payment.provider} webhook processed.`, 'ok');
}

async function createRefundRequest() {
  await apiRequest('/finance/approvals', { method: 'POST', body: JSON.stringify({ ...refundForm.value, request_type: 'refund' }) });
  refundForm.value.reason = '';
  await loadAll();
  notify('Refund request submitted for SoD Manager approval.', 'ok');
}

async function decideApproval(id, decision) {
  try {
    await apiRequest(`/finance/approvals/${id}/decide`, { method: 'POST', body: JSON.stringify({ decision }) });
    await loadAll();
    notify(`Request ${decision}.`, 'ok');
  } catch (e) {
    notify(e.message || 'SoD Violation', 'err');
  }
}

async function openShift() {
  try {
    await apiRequest('/finance/shifts/open', { method: 'POST', body: JSON.stringify({ opening_float: shiftFloat.value }) });
    await loadAll();
    notify('Cashier shift opened.', 'ok');
  } catch (e) {
    notify(e.message || 'Cannot open shift', 'err');
  }
}

async function closeShift(s) {
  await apiRequest(`/finance/shifts/${s.id}/close`, { method: 'POST', body: JSON.stringify({ actual_cash: Number(s.expected_cash) }) });
  await loadAll();
  notify('Cashier shift closed.', 'ok');
}

onMounted(loadAll);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.page-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
.sub { color: var(--color-text-muted); font-size: 13px; margin: 4px 0 0; }
.tabs { display: flex; gap: 8px; flex-wrap: wrap; }
.tab-btn { padding: 8px 14px; border-radius: 6px; border: 1px solid var(--color-border); background: #fff; font-weight: 600; cursor: pointer; }
.tab-btn.active { background: var(--color-primary); color: #fff; border-color: var(--color-primary); }
.grid-2 { display: grid; grid-template-columns: 1fr 1.4fr; gap: 16px; }
@media (max-width: 900px) { .grid-2 { grid-template-columns: 1fr; } }
.card { background: var(--color-bg-surface); border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; }
.list-row { display: flex; justify-content: space-between; align-items: center; padding: 10px; border: 1px solid var(--color-border); border-radius: 8px; margin-top: 8px; cursor: pointer; gap: 10px; }
.list-row.selected { border-color: var(--color-primary); background: var(--color-primary-soft); }
.meta { font-size: 12px; color: var(--color-text-muted); }
.amt { font-weight: 700; }
.inline-form { display: flex; gap: 8px; flex-wrap: wrap; margin: 12px 0; }
.inline-form input, .inline-form select { padding: 8px; border: 1px solid var(--color-border); border-radius: 6px; }
.btn-primary { background: var(--color-primary); color: #fff; border: none; padding: 8px 14px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.btn-sec { background: #fff; color: var(--color-primary); border: 1px solid var(--color-border); padding: 8px 12px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.pay-actions, .btn-group { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.gw-box { background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px dashed var(--color-border); margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
.item-line { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px solid #f1f5f9; font-size: 13.5px; }
.item-line.voided { text-decoration: line-through; opacity: 0.5; }
.row-between { display: flex; justify-content: space-between; align-items: center; }
.banner { padding: 10px 14px; border-radius: 8px; font-weight: 600; font-size: 13.5px; }
.banner.ok { background: #dcfce7; color: #166534; }
.banner.err { background: #fee2e2; color: #991b1b; }
.banner.info { background: #e0f2fe; color: #075985; }
.modal-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,0.55); display: grid; place-items: center; z-index: 80; padding: 16px; }
.invoice-sheet { background: #fff; width: 100%; max-width: 640px; border-radius: 10px; padding: 24px; }
.invoice-totals { margin-top: 16px; text-align: right; display: flex; flex-direction: column; gap: 4px; }
@media print { .no-print { display: none !important; } }
</style>
