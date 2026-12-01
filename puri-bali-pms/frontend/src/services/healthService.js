import { apiRequest } from './apiClient';

export const healthService = {
  getLiveness() {
    return apiRequest('/health/live');
  },
  getReadiness() {
    return apiRequest('/health/ready');
  },
  getSystemInfo() {
    return apiRequest('/system/info');
  },
};
