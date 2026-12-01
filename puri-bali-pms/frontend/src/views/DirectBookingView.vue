<template>
  <div class="page">
    <div class="hero">
      <h1>Direct Booking Engine Lite (M17)</h1>
      <p>Book direct at Puri Bali Resort Sanur &mdash; transparent Bali 10% Service + 11% PB1 &amp; instant confirmation.</p>
    </div>

    <div class="card">
      <form class="search-bar" @submit.prevent="searchAvailability">
        <div>
          <label>Property Code</label>
          <input v-model="propertyCode" required />
        </div>
        <div>
          <label>Check-In</label>
          <input v-model="checkIn" type="date" required />
        </div>
        <div>
          <label>Check-Out</label>
          <input v-model="checkOut" type="date" required />
        </div>
        <div>
          <label>Promo Code (try BALI15)</label>
          <input v-model="promoCode" placeholder="BALI15" />
        </div>
        <button type="submit" class="btn-primary">Search Rooms</button>
      </form>
    </div>

    <div v-if="confirmation" class="banner ok">
      Booking Confirmed! Code: <strong>{{ confirmation.confirmation_code }}</strong> &middot;
      Total: Rp {{ Number(confirmation.final_total).toLocaleString('id-ID') }}
      <span v-if="confirmation.promo_applied">(Promo {{ confirmation.promo_applied }} applied)</span>
      <div v-if="confirmation.payment_session" style="margin-top:6px;font-weight:500;">
        Checkout ({{ confirmation.payment_session.payment.provider.toUpperCase() }}): <code>{{ confirmation.payment_session.checkout_url }}</code>
      </div>
    </div>
    <div v-if="errorMsg" class="banner err">{{ errorMsg }}</div>

    <div class="grid">
      <div v-for="o in offers" :key="o.room_type_id" class="card offer-card">
        <div class="row-between">
          <h3>{{ o.room_type_name }}</h3>
          <span class="pill">{{ o.sellable_rooms }} left</span>
        </div>
        <div class="meta">{{ o.rate_plan_name }} &middot; Base Rp {{ Number(o.subtotal).toLocaleString('id-ID') }} + Service Rp {{ Number(o.service_charge).toLocaleString('id-ID') }} + PB1 Rp {{ Number(o.tax_amount).toLocaleString('id-ID') }}</div>
        <div v-if="Number(o.discount_amount) > 0" class="promo-tag">Promo {{ o.promo_applied }}: -Rp {{ Number(o.discount_amount).toLocaleString('id-ID') }}</div>
        <div class="price">Rp {{ Number(o.final_total).toLocaleString('id-ID') }}</div>
        <button type="button" class="btn-primary" @click="selectedOffer = o">Select Room</button>
      </div>
    </div>

    <div v-if="selectedOffer" class="card">
      <h3>Complete Direct Reservation &mdash; {{ selectedOffer.room_type_name }}</h3>
      <form class="guest-form" @submit.prevent="submitReservation">
        <input v-model="guest.full_name" placeholder="Guest Full Name" required />
        <input v-model="guest.email" type="email" placeholder="Email Address" required />
        <input v-model="guest.phone" placeholder="WhatsApp / Phone" required />
        <select v-model="guest.payment_provider">
          <option value="xendit">Pay Now via Xendit (QRIS / VA IDR)</option>
          <option value="flywire">Pay Now via Flywire (USD Cross-Border)</option>
          <option value="none">Pay at Property</option>
        </select>
        <button type="submit" class="btn-primary">Confirm Instant Booking</button>
      </form>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { apiRequest } from '@/services/apiClient';

const propertyCode = ref('PBH-SANUR');
const checkIn = ref('2026-12-01');
const checkOut = ref('2026-12-03');
const promoCode = ref('BALI15');
const offers = ref([]);
const selectedOffer = ref(null);
const confirmation = ref(null);
const errorMsg = ref('');
const guest = ref({ full_name: '', email: '', phone: '', payment_provider: 'xendit' });

async function searchAvailability() {
  errorMsg.value = '';
  try {
    const q = new URLSearchParams({
      check_in: checkIn.value,
      check_out: checkOut.value,
      promo_code: promoCode.value,
    }).toString();
    const res = await apiRequest(`/public/booking/${propertyCode.value}/availability?${q}`);
    offers.value = res.data.offers || [];
    checkIn.value = res.data.check_in;
    checkOut.value = res.data.check_out;
  } catch (e) {
    errorMsg.value = e.message || 'Unable to load availability';
  }
}

async function submitReservation() {
  errorMsg.value = '';
  try {
    const res = await apiRequest(`/public/booking/${propertyCode.value}/reserve`, {
      method: 'POST',
      body: JSON.stringify({
        room_type_id: selectedOffer.value.room_type_id,
        rate_plan_id: selectedOffer.value.rate_plan_id,
        check_in_date: checkIn.value,
        check_out_date: checkOut.value,
        guest_full_name: guest.value.full_name,
        guest_email: guest.value.email,
        guest_phone: guest.value.phone,
        adults: 2,
        promo_code: promoCode.value || null,
        payment_provider: guest.value.payment_provider,
        payer_currency: guest.value.payment_provider === 'flywire' ? 'USD' : 'IDR',
      }),
    });
    confirmation.value = res.data;
    selectedOffer.value = null;
    await searchAvailability();
  } catch (e) {
    errorMsg.value = e.message || 'Booking failed';
  }
}

onMounted(searchAvailability);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.hero { background: var(--color-primary); color: #fff; padding: 18px 20px; border-radius: 10px; }
.hero h1 { margin: 0 0 6px; font-size: 20px; }
.hero p { margin: 0; color: #cbd5e1; font-size: 13.5px; }
.card { background: var(--color-bg-surface); border: 1px solid var(--color-border); border-radius: 10px; padding: 16px; }
.search-bar, .guest-form { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
.search-bar label { display: block; font-size: 12px; color: var(--color-text-muted); margin-bottom: 4px; }
.search-bar input, .guest-form input { padding: 8px 10px; border: 1px solid var(--color-border); border-radius: 6px; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 14px; }
.row-between { display: flex; justify-content: space-between; align-items: center; }
.pill { background: #dcfce7; color: #166534; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.meta { font-size: 12.5px; color: var(--color-text-muted); margin: 8px 0; }
.promo-tag { font-size: 12.5px; color: #0f766e; font-weight: 700; }
.price { font-size: 20px; font-weight: 800; margin: 8px 0 12px; color: var(--color-primary); }
.btn-primary { background: var(--color-primary); color: #fff; border: none; padding: 9px 14px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.banner { padding: 12px 14px; border-radius: 8px; font-weight: 600; }
.banner.ok { background: #dcfce7; color: #166534; }
.banner.err { background: #fee2e2; color: #991b1b; }
</style>
