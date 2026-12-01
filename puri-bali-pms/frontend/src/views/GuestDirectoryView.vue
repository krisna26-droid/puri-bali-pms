<template>
  <section class="page">
    <h1>Guest Directory, Masked PII &amp; Duplicate Merge (M08)</h1>
    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <div v-if="revealed" class="info-bar">Audited PII Reveal ({{ revealed.id_type }}): <code>{{ revealed.id_number }}</code></div>
    <LoadingState v-if="loading" message="Loading guest directory..." />

    <div class="card">
      <table>
        <thead><tr><th>Guest Name</th><th>Email</th><th>Phone</th><th>VIP</th><th>ID (Masked)</th><th>Actions</th></tr></thead>
        <tbody>
          <tr v-for="g in guests" :key="g.id">
            <td><strong>{{ g.first_name }} {{ g.last_name }}</strong></td>
            <td>{{ g.email }}</td>
            <td>{{ g.phone }}</td>
            <td><StatusBadge :label="g.vip_tier" tone="info" /></td>
            <td><code>{{ g.id_number_masked || '—' }}</code></td>
            <td>
              <button v-if="auth.can('guests.view_pii') && g.id_number_masked" type="button" class="btn-sec" @click="reveal(g.id)">Reveal ID</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="duplicates.length > 0" class="card">
      <h2>Detected Duplicate Guest Profiles (BR-031)</h2>
      <div v-for="grp in duplicates" :key="grp.match_key" class="dup-row">
        <div>Match on <strong>{{ grp.match_key }}</strong> ({{ grp.profiles.length }} active profiles)</div>
        <button type="button" class="btn-pri" @click="mergeGroup(grp)">Merge into Oldest Survivor</button>
      </div>
    </div>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { pmsService } from '@/services/pmsService';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const auth = useAuthStore();
const loading = ref(false);
const error = ref(null);
const guests = ref([]);
const duplicates = ref([]);
const revealed = ref(null);

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const gRes = await pmsService.getGuests();
    guests.value = gRes.data;
    if (auth.can('guests.merge')) {
      const dRes = await pmsService.getDuplicateGuests();
      duplicates.value = dRes.data;
    }
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function reveal(id) {
  try {
    const res = await pmsService.revealGuestPii(id, 'Front desk verification');
    revealed.value = res.data;
  } catch (err) {
    error.value = err.message;
  }
}

async function mergeGroup(grp) {
  try {
    await pmsService.mergeGuests({
      survivor_guest_id: grp.profiles[0].id,
      merged_guest_id: grp.profiles[1].id,
      reason: 'Duplicate profile merge',
    });
    await load();
  } catch (err) {
    error.value = err.message;
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 18px; }
h1 { margin: 0; font-size: 21px; color: var(--color-primary); }
h2 { margin: 0 0 12px; font-size: 16px; }
.card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 18px 20px; overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--color-border); }
th { background: var(--color-primary-soft); color: var(--color-primary); }
.dup-row { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--color-border); }
.btn-pri { padding: 7px 14px; border: none; border-radius: 6px; background: var(--color-primary); color: #FFF; font-weight: 600; }
.btn-sec { padding: 5px 10px; border: 1px solid var(--color-primary); border-radius: 5px; background: #FFF; color: var(--color-primary); font-size: 12px; font-weight: 600; }
.info-bar { padding: 10px 14px; background: var(--color-accent-soft); color: var(--color-accent); border: 1px solid var(--color-accent); border-radius: 6px; font-weight: 600; }
</style>
