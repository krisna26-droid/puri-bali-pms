export const env = {
  appName: import.meta.env.VITE_APP_NAME || 'Puri Bali PMS Lite',
  apiBaseUrl: (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/+$/, ''),
};
