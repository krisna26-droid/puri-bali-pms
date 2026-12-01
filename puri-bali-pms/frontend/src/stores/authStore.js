import { defineStore } from 'pinia';
import { pmsService } from '@/services/pmsService';

export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: typeof localStorage !== 'undefined' ? localStorage.getItem('pms_token') : null,
    activePropertyId: typeof localStorage !== 'undefined' ? localStorage.getItem('pms_active_property_id') : null,
    user: null,
    activeProperty: null,
    activeRole: null,
    permissions: [],
    properties: [],
    loading: false,
    error: null,
  }),
  getters: {
    isAuthenticated: (state) => Boolean(state.token),
    can: (state) => (perm) => state.permissions.includes('*') || state.permissions.includes(perm),
  },
  actions: {
    async login(email, password) {
      this.loading = true;
      this.error = null;
      try {
        const res = await pmsService.login(email, password);
        this.token = res.data.token;
        this.user = res.data.user;
        this.properties = res.data.properties || [];
        this.activePropertyId = res.data.active_property_id;
        localStorage.setItem('pms_token', this.token);
        if (this.activePropertyId) {
          localStorage.setItem('pms_active_property_id', this.activePropertyId);
        }
        await this.fetchSession();
        return true;
      } catch (err) {
        this.error = err.message || 'Sign-in failed.';
        return false;
      } finally {
        this.loading = false;
      }
    },
    async fetchSession() {
      if (!this.token) return;
      try {
        const res = await pmsService.me();
        this.user = res.data.user;
        this.activeProperty = res.data.active_property;
        this.activeRole = res.data.active_role;
        this.permissions = res.data.permissions || [];
        this.properties = res.data.properties || [];
        if (this.activeProperty?.id) {
          this.activePropertyId = this.activeProperty.id;
          localStorage.setItem('pms_active_property_id', this.activeProperty.id);
        }
      } catch {
        this.clearSession();
      }
    },
    async switchProperty(propertyId) {
      this.activePropertyId = propertyId;
      localStorage.setItem('pms_active_property_id', propertyId);
      await this.fetchSession();
    },
    async logout() {
      try {
        if (this.token) await pmsService.logout();
      } catch {
        // Ignore network errors during logout
      }
      this.clearSession();
    },
    clearSession() {
      this.token = null;
      this.activePropertyId = null;
      this.user = null;
      this.activeProperty = null;
      this.activeRole = null;
      this.permissions = [];
      this.properties = [];
      localStorage.removeItem('pms_token');
      localStorage.removeItem('pms_active_property_id');
    },
  },
});
