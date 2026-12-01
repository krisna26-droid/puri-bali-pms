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

  // Wave 2: Dashboard, Reservations, Tape Chart & Front Desk
  getDashboardSummary: () => apiRequest('/dashboard/summary'),
  getNotifications: () => apiRequest('/notifications'),
  getTapeChart: (startDate = '', days = 14) =>
    apiRequest(`/reservations/tape-chart?days=${days}${startDate ? `&start_date=${startDate}` : ''}`),
  getReservations: (status = '') => apiRequest(`/reservations${status ? `?status=${status}` : ''}`),
  createReservation: (payload) => apiRequest('/reservations', { method: 'POST', body: JSON.stringify(payload) }),
  cancelReservation: (id, reason) => apiRequest(`/reservations/${id}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) }),
  markNoShow: (id, reason) => apiRequest(`/reservations/${id}/no-show`, { method: 'POST', body: JSON.stringify({ reason }) }),
  getFrontDeskQueue: () => apiRequest('/front-desk/queue'),
  checkInReservation: (id, payload = {}) => apiRequest(`/reservations/${id}/check-in`, { method: 'POST', body: JSON.stringify(payload) }),
  roomMoveReservation: (id, payload) => apiRequest(`/reservations/${id}/room-move`, { method: 'POST', body: JSON.stringify(payload) }),
  checkOutReservation: (id) => apiRequest(`/reservations/${id}/check-out`, { method: 'POST' }),
  walkIn: (payload) => apiRequest('/front-desk/walk-in', { method: 'POST', body: JSON.stringify(payload) }),
  pinRushRoom: (roomId) => apiRequest(`/rooms/${roomId}/rush`, { method: 'POST' }),

  // Wave 3: Mobile Housekeeping & Maintenance / OOS / OOO
  getHousekeepingBoard: () => apiRequest('/housekeeping/board'),
  updateRoomHkStatus: (roomId, hkStatus, expectedVersion) =>
    apiRequest(`/housekeeping/rooms/${roomId}/status`, { method: 'PATCH', body: JSON.stringify({ hk_status: hkStatus, expected_version: expectedVersion }) }),
  reportHkDiscrepancy: (payload) =>
    apiRequest('/housekeeping/discrepancies', { method: 'POST', body: JSON.stringify(payload) }),
  getMaintenanceTickets: () => apiRequest('/maintenance/tickets'),
  createMaintenanceTicket: (payload) =>
    apiRequest('/maintenance/tickets', { method: 'POST', body: JSON.stringify(payload) }),
  getRoomRestrictions: () => apiRequest('/maintenance/restrictions'),
  createRoomRestriction: (payload) =>
    apiRequest('/maintenance/restrictions', { method: 'POST', body: JSON.stringify(payload) }),
  releaseRoomRestriction: (id) =>
    apiRequest(`/maintenance/restrictions/${id}/release`, { method: 'POST' }),
};
