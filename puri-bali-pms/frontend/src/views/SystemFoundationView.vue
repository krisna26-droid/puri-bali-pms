<template>
  <section class="page">
    <div class="page-header">
      <div>
        <h1>Wave 0 — System Foundation &amp; Infrastructure Health</h1>
        <p class="subtitle">
          Live runtime verification for Laravel 12 API, MySQL 8.4 (InnoDB), and Redis 7 cache/queue infrastructure.
        </p>
      </div>
      <button type="button" class="primary-btn" :disabled="store.loading" @click="store.fetchDiagnostics()">
        {{ store.loading ? 'Checking...' : 'Refresh Diagnostics' }}
      </button>
    </div>

    <LoadingState v-if="store.loading && !store.readiness" message="Checking Laravel API, MySQL 8.4, and Redis connectivity..." />

    <ErrorBanner
      v-if="store.error"
      title="Backend Diagnostics Unreachable"
      :message="store.error.message"
      :correlation-id="store.error.correlationId"
      @retry="store.fetchDiagnostics()"
    />

    <div v-if="store.readiness" class="grid">
      <article class="card">
        <div class="card-head">
          <h2>Application Runtime</h2>
          <StatusBadge
            :label="store.readiness.application.status === 'up' ? 'Live' : 'Down'"
            :tone="store.readiness.application.status === 'up' ? 'success' : 'danger'"
          />
        </div>
        <dl class="kv">
          <dt>Framework</dt><dd>Laravel {{ store.readiness.application.laravel_version }}</dd>
          <dt>PHP Runtime</dt><dd>{{ store.readiness.application.php_version }}</dd>
          <dt>Environment</dt><dd>{{ store.readiness.application.environment }}</dd>
          <dt>Blueprint</dt><dd>v{{ store.readiness.application.blueprint_version }}</dd>
        </dl>
      </article>

      <article class="card">
        <div class="card-head">
          <h2>MySQL 8.4 Database</h2>
          <StatusBadge
            :label="store.readiness.dependencies.database.status === 'up' ? 'Connected' : 'Down'"
            :tone="store.readiness.dependencies.database.status === 'up' ? 'success' : 'danger'"
          />
        </div>
        <dl class="kv">
          <dt>Version</dt><dd>{{ store.readiness.dependencies.database.version || 'N/A' }}</dd>
          <dt>Storage Engine</dt><dd>{{ store.readiness.dependencies.database.engine || 'InnoDB' }}</dd>
          <dt>Charset</dt><dd>{{ store.readiness.dependencies.database.charset || 'utf8mb4' }}</dd>
          <dt>Latency</dt><dd>{{ store.readiness.dependencies.database.latency_ms }} ms</dd>
        </dl>
      </article>

      <article class="card">
        <div class="card-head">
          <h2>Redis 7 Cache &amp; Queue</h2>
          <StatusBadge
            :label="store.readiness.dependencies.redis.status === 'up' ? 'Connected' : 'Down'"
            :tone="store.readiness.dependencies.redis.status === 'up' ? 'success' : 'danger'"
          />
        </div>
        <dl class="kv">
          <dt>Ping</dt><dd>{{ store.readiness.dependencies.redis.ping || 'N/A' }}</dd>
          <dt>Cache Store</dt><dd>{{ store.readiness.dependencies.redis.cache_store }}</dd>
          <dt>Queue Driver</dt><dd>{{ store.readiness.dependencies.redis.queue_connection }}</dd>
          <dt>Latency</dt><dd>{{ store.readiness.dependencies.redis.latency_ms }} ms</dd>
        </dl>
      </article>
    </div>

    <div v-if="store.systemInfo?.modules" class="card modules-card">
      <div class="card-head">
        <h2>Modular Monolith Expansion Map (10 Prepared Domains)</h2>
        <StatusBadge label="Wave 0 Skeleton" tone="info" />
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Module</th>
              <th>Planned Wave</th>
              <th>Status</th>
              <th>Scope Summary</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in store.systemInfo.modules" :key="m.code">
              <td><strong>{{ m.code }}</strong></td>
              <td>{{ m.wave }}</td>
              <td><StatusBadge :label="m.status" tone="warning" /></td>
              <td>{{ m.description }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</template>

<script setup>
import { onMounted } from 'vue';
import { useSystemStore } from '@/stores/systemStore';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const store = useSystemStore();

onMounted(() => {
  store.fetchDiagnostics();
});
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 20px; }
.page-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
h1 { margin: 0; font-size: 22px; color: var(--color-primary); }
.subtitle { margin: 4px 0 0; font-size: 14px; color: var(--color-text-muted); }
.primary-btn {
  padding: 9px 16px; border-radius: var(--radius-sm); border: none;
  background: var(--color-primary); color: #FFFFFF; font-weight: 600; font-size: 13.5px;
}
.primary-btn:hover:not(:disabled) { background: var(--color-primary-hover); }
.primary-btn:disabled { opacity: 0.6; cursor: not-allowed; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
.card {
  background: var(--color-bg-surface); border: 1px solid var(--color-border);
  border-radius: var(--radius-md); padding: 18px 20px; box-shadow: var(--shadow-sm);
}
.card-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
.card-head h2 { margin: 0; font-size: 15.5px; color: var(--color-text-primary); }
.kv { display: grid; grid-template-columns: 120px 1fr; row-gap: 8px; margin: 0; font-size: 13.5px; }
.kv dt { color: var(--color-text-muted); font-weight: 500; }
.kv dd { margin: 0; font-family: var(--font-mono); font-size: 13px; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--color-border); }
th { background: var(--color-primary-soft); color: var(--color-primary); font-weight: 700; }
</style>
