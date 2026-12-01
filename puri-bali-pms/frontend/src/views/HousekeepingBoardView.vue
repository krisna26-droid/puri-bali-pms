<template>
  <section class="page">
    <div class="head">
      <div>
        <h1>Housekeeping Board (Mobile-First · M09)</h1>
        <p class="sub">Online-first 6-state server confirmation (BR-022) · Zero financial/rate/PII data (BR-024)</p>
      </div>
      <button type="button" class="btn-sec" @click="load">Refresh Board</button>
    </div>

    <ErrorBanner v-if="error" :message="error" @retry="load" />
    <LoadingState v-if="loading && !board" message="Loading prioritized room board..." />

    <div v-if="board" class="room-cards">
      <article v-for="rm in board.rooms" :key="rm.id" class="rm-card" :class="{ rush: rm.is_rush }">
        <div class="rm-top">
          <div>
            <span class="rm-num">Room {{ rm.room_number }}</span>
            <span class="rm-type">{{ rm.room_type_name }}</span>
          </div>
          <div class="badges">
            <span v-if="rm.is_rush" class="rush-pill">RUSH</span>
            <StatusBadge :label="rm.occupancy_status" tone="info" />
            <StatusBadge :label="rm.hk_status" :tone="hkTone(rm.hk_status)" />
          </div>
        </div>

        <div v-if="confirmState[rm.id]" class="state-strip" :class="`st-${confirmState[rm.id].kind}`">
          {{ confirmState[rm.id].label }}
        </div>

        <div class="touch-actions">
          <button v-if="rm.hk_status === 'dirty'" type="button" class="touch-btn pri" @click="transition(rm, 'cleaning')">Start Cleaning</button>
          <button v-if="rm.hk_status === 'cleaning'" type="button" class="touch-btn ok" @click="transition(rm, 'clean')">Mark Clean</button>
          <button v-if="rm.hk_status === 'clean' && auth.can('housekeeping.inspect')" type="button" class="touch-btn ok" @click="transition(rm, 'inspected')">Mark Inspected</button>
          <button type="button" class="touch-btn warn" @click="escalate(rm, 'dnd')">Flag DND</button>
          <button type="button" class="touch-btn danger" @click="escalate(rm, 'sleeper')">Sleeper/Skipper</button>
        </div>
      </article>
    </div>
  </section>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { pmsService } from '@/services/pmsService';
import StatusBadge from '@/components/StatusBadge.vue';
import LoadingState from '@/components/LoadingState.vue';
import ErrorBanner from '@/components/ErrorBanner.vue';

const auth = useAuthStore();
const loading = ref(false);
const error = ref(null);
const board = ref(null);
const confirmState = reactive({});

function hkTone(st) {
  if (st === 'inspected') return 'success';
  if (st === 'clean') return 'info';
  if (st === 'cleaning') return 'warning';
  return 'danger';
}

async function load() {
  loading.value = true;
  error.value = null;
  try {
    const res = await pmsService.getHousekeepingBoard();
    board.value = res.data;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function transition(rm, nextStatus) {
  // 6-State Confirmation Protocol (never fake optimistic green!)
  confirmState[rm.id] = { kind: 'submitted', label: 'Action Submitted — awaiting server confirmation...' };
  try {
    await pmsService.updateRoomHkStatus(rm.id, nextStatus, rm.version);
    confirmState[rm.id] = { kind: 'confirmed', label: `Server Confirmed: Room ${rm.room_number} is now ${nextStatus}.` };
    await load();
  } catch (err) {
    if (err.status === 409) {
      confirmState[rm.id] = { kind: 'conflict', label: 'Conflict Detected (409) — room updated elsewhere. Tap Refresh.' };
    } else if (err.status === 0) {
      confirmState[rm.id] = { kind: 'unknown', label: 'Action Outcome Unknown — network timeout. Tap Refresh to sync.' };
    } else {
      confirmState[rm.id] = { kind: 'failed', label: `Failed: ${err.message}` };
    }
  }
}

async function escalate(rm, type) {
  confirmState[rm.id] = { kind: 'submitted', label: 'Submitting escalation...' };
  try {
    await pmsService.reportHkDiscrepancy({ room_id: rm.id, discrepancy_type: type, notes: `Flagged ${type} via mobile HK board` });
    confirmState[rm.id] = { kind: 'confirmed', label: `Server Confirmed: ${type.toUpperCase()} escalated to Front Desk.` };
  } catch (err) {
    confirmState[rm.id] = { kind: 'failed', label: `Failed: ${err.message}` };
  }
}

onMounted(load);
</script>

<style scoped>
.page { display: flex; flex-direction: column; gap: 16px; }
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
h1 { margin: 0; font-size: 21px; color: var(--color-primary); }
.sub { margin: 4px 0 0; font-size: 13px; color: var(--color-text-muted); }
.btn-sec { padding: 8px 14px; border: 1px solid var(--color-primary); border-radius: 6px; background: #FFF; color: var(--color-primary); font-weight: 600; }
.room-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; }
.rm-card { background: #FFF; border: 1px solid var(--color-border); border-radius: 10px; padding: 14px; display: flex; flex-direction: column; gap: 10px; }
.rm-card.rush { border-left: 5px solid var(--color-accent); }
.rm-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
.rm-num { font-size: 16px; font-weight: 800; color: var(--color-primary); display: block; }
.rm-type { font-size: 12.5px; color: var(--color-text-muted); }
.badges { display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
.rush-pill { background: var(--color-accent); color: #FFF; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 999px; }
.state-strip { padding: 8px 10px; border-radius: 6px; font-size: 12.5px; font-weight: 600; }
.st-submitted { background: #DBEAFE; color: #1D4ED8; }
.st-confirmed { background: #DCFCE7; color: #15803D; }
.st-conflict, .st-unknown { background: #FEF3C7; color: #B45309; }
.st-failed { background: #FEE2E2; color: #B91C1C; }
.touch-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.touch-btn { min-height: 44px; padding: 0 14px; border-radius: 8px; border: none; font-weight: 700; font-size: 13px; }
.touch-btn.pri { background: var(--color-primary); color: #FFF; }
.touch-btn.ok { background: var(--color-status-success); color: #FFF; }
.touch-btn.warn { background: var(--color-accent-soft); color: var(--color-accent); border: 1px solid var(--color-accent); }
.touch-btn.danger { background: var(--color-status-danger-bg); color: var(--color-status-danger); border: 1px solid #FCA5A5; }
</style>
