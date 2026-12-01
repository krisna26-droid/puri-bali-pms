<template>
  <div class="login-wrap">
    <section class="login-card">
      <div class="brand-row">
        <div class="mark">PB</div>
        <div>
          <h1>Puri Bali PMS Lite</h1>
          <p class="sub">Complete Modular Hospitality Platform (M01–M18)</p>
        </div>
      </div>

      <ErrorBanner v-if="auth.error" title="Sign-In Failed" :message="auth.error" :retryable="false" />

      <form class="form" @submit.prevent="handleSubmit">
        <label>
          <span>Staff Email</span>
          <input v-model="email" type="email" required placeholder="admin@puribali.local" />
        </label>
        <label>
          <span>Password</span>
          <input v-model="password" type="password" required placeholder="••••••••••••" />
        </label>
        <button type="submit" class="btn-primary" :disabled="auth.loading">
          {{ auth.loading ? 'Signing in...' : 'Sign In' }}
        </button>
      </form>

      <div class="demo-box">
        <div class="demo-title">Demo Staff Accounts (Password: <code>PuriBali2026!</code>)</div>
        <div class="demo-grid">
          <button type="button" @click="fill('admin@puribali.local')">Super Admin (2 Props)</button>
          <button type="button" @click="fill('manager@puribali.local')">Manager (Sanur)</button>
          <button type="button" @click="fill('frontdesk@puribali.local')">Front Desk</button>
          <button type="button" @click="fill('housekeeping@puribali.local')">Housekeeping (BR-024)</button>
          <button type="button" @click="fill('maintenance@puribali.local')">Maintenance (ROL-08)</button>
          <button type="button" @click="fill('finance@puribali.local')">Finance &amp; Cashier</button>
        </div>
        <div class="public-link">
          <RouterLink to="/booking-engine">Open Public Direct Booking Engine &rarr;</RouterLink>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import ErrorBanner from '@/components/ErrorBanner.vue';

const router = useRouter();
const auth = useAuthStore();
const email = ref('admin@puribali.local');
const password = ref('PuriBali2026!');

function fill(e) {
  email.value = e;
  password.value = 'PuriBali2026!';
}

async function handleSubmit() {
  const ok = await auth.login(email.value, password.value);
  if (ok) router.push('/dashboard');
}
</script>

<style scoped>
.login-wrap { min-height: 100vh; display: grid; place-items: center; padding: 24px; background: linear-gradient(135deg, #0F4C5C 0%, #163A46 100%); }
.login-card { width: 100%; max-width: 480px; background: #FFFFFF; border-radius: 12px; padding: 28px; display: flex; flex-direction: column; gap: 18px; box-shadow: 0 20px 45px rgba(0,0,0,0.25); }
.brand-row { display: flex; align-items: center; gap: 14px; }
.mark { width: 44px; height: 44px; border-radius: 10px; background: var(--color-accent); color: #FFF; font-weight: 800; display: grid; place-items: center; font-size: 17px; }
h1 { margin: 0; font-size: 20px; color: var(--color-primary); }
.sub { margin: 2px 0 0; font-size: 13px; color: var(--color-text-muted); }
.form { display: flex; flex-direction: column; gap: 14px; }
label { display: flex; flex-direction: column; gap: 5px; font-size: 13.5px; font-weight: 600; color: var(--color-text-primary); }
input { padding: 10px 12px; border: 1px solid var(--color-border); border-radius: 6px; font-size: 14px; }
.btn-primary { padding: 11px; border: none; border-radius: 6px; background: var(--color-primary); color: #FFF; font-weight: 700; font-size: 14px; cursor: pointer; }
.demo-box { border-top: 1px solid var(--color-border); padding-top: 14px; }
.demo-title { font-size: 12.5px; color: var(--color-text-muted); margin-bottom: 8px; }
.demo-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.demo-grid button { padding: 7px 8px; font-size: 12px; border-radius: 6px; border: 1px solid var(--color-border); background: var(--color-primary-soft); color: var(--color-primary); font-weight: 600; cursor: pointer; }
.public-link { margin-top: 12px; text-align: center; font-size: 13px; font-weight: 600; }
.public-link a { color: var(--color-primary); }
</style>
