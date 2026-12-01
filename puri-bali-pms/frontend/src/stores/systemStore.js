import { defineStore } from 'pinia';
import { healthService } from '@/services/healthService';

export const useSystemStore = defineStore('system', {
  state: () => ({
    loading: false,
    error: null,
    readiness: null,
    systemInfo: null,
    lastCheckedAt: null,
  }),
  actions: {
    async fetchDiagnostics() {
      this.loading = true;
      this.error = null;
      try {
        const [readyRes, infoRes] = await Promise.all([
          healthService.getReadiness(),
          healthService.getSystemInfo(),
        ]);
        this.readiness = readyRes.data;
        this.systemInfo = infoRes.data;
        this.lastCheckedAt = readyRes.meta?.timestamp || new Date().toISOString();
      } catch (err) {
        this.error = {
          message: err.message || 'Failed to load system diagnostics.',
          code: err.code || 'UNKNOWN_ERROR',
          correlationId: err.correlationId || null,
        };
      } finally {
        this.loading = false;
      }
    },
  },
});
