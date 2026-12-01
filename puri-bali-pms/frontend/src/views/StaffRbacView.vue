<template>
  <section class="page">
    <h1>Staff Directory &amp; Instant Session Revocation (M02 / BR-058)</h1>
    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <LoadingState v-if="loading" message="Loading property staff..." />

    <div class="card">
      <table>
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          <tr v-for="u in staff" :key="u.id">
            <td><strong>{{ u.full_name }}</strong></td>
            <td>{{ u.email }}</td>
            <td>{{ u.role_code }} — {{ u.role_name }}</td>
            <td><StatusBadge :label="u.status" :tone="u.status === 'active' ? 'success' : 'danger'" /></td>
            <td>
              <button v-if="u.status === 'active'" type="button" class="danger-btn" @click="deactivate(u.id)">Deactivate</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { pmsService } from '@/services/pmsService';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const loading = ref(false);
const error = ref(null);
const staff = ref([]);

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const res = await pmsService.getStaff();
    staff.value = res.data;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function deactivate(id) {
  try {
    await pmsService.deactivateStaff(id, 'Deactivated from Staff Directory');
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
.card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 18px 20px; overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--color-border); }
th { background: var(--color-primary-soft); color: var(--color-primary); }
.danger-btn { padding: 5px 10px; border-radius: 5px; border: 1px solid var(--color-status-danger); background: #FFF; color: var(--color-status-danger); font-size: 12px; font-weight: 600; }
</style>
