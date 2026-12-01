import { apiRequest } from './apiClient';

export const pmsService = {
  // Identity & Auth
  login: (email, password) => apiRequest('/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) }),
  logout: () => apiRequest('/auth/logout', { method: 'POST' }),
  me: () => apiRequest('/auth/me'),
  getStaff: () => apiRequest('/staff'),
  createStaff: (payload) => apiRequest('/staff', { method: 'POST', body: JSON.stringify(payload) }),
  deactivateStaff: (id, reason) => apiRequest(`/staff/${id}/deactivate`, { method: 'POST', body: JSON.stringify({ reason }) }),
  getRoles: () => apiRequest('/roles'),

  // Property & Versioned Tax Rules
  getSettings: () => apiRequest('/property/settings'),
  updateSettings: (payload) => apiRequest('/property/settings', { method: 'PATCH', body: JSON.stringify(payload) }),
  getTaxRules: () => apiRequest('/property/tax-rules'),
  createTaxRule: (payload) => apiRequest('/property/tax-rules', { method: 'POST', body: JSON.stringify(payload) }),

  // Inventory & Rates
  getRoomTypes: () => apiRequest('/room-types'),
  getRooms: () => apiRequest('/rooms'),
  getAvailability: (startDate, endDate) => apiRequest(`/inventory/availability?start_date=${startDate}&end_date=${endDate}`),
  getRatePlans: () => apiRequest('/rate-plans'),
  calculateQuote: (payload) => apiRequest('/rates/quote', { method: 'POST', body: JSON.stringify(payload) }),
  auditDrift: () => apiRequest('/inventory/drift-audit'),

  // Guests
  getGuests: (q = '') => apiRequest(`/guests${q ? `?q=${encodeURIComponent(q)}` : ''}`),
  createGuest: (payload) => apiRequest('/guests', { method: 'POST', body: JSON.stringify(payload) }),
  revealGuestPii: (id, reason) => apiRequest(`/guests/${id}/reveal-pii`, { method: 'POST', body: JSON.stringify({ reason }) }),
  getDuplicateGuests: () => apiRequest('/guests/duplicates'),
  mergeGuests: (payload) => apiRequest('/guests/merge', { method: 'POST', body: JSON.stringify(payload) }),
};
