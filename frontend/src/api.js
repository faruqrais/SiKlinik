/**
 * SiKlinik Frontend API Client
 * Uses VITE_API_BASE_URL from environment variables when deployed separately.
 */

export const API_BASE_URL = (
  import.meta.env.VITE_API_BASE_URL || 'http://127.0.0.1:8000/api/v1'
).replace(/\/+$/, '');

export const BACKEND_URL = (
  import.meta.env.VITE_BACKEND_URL || 'http://127.0.0.1:8000'
).replace(/\/+$/, '');

async function requestJson(path, options = {}) {
  const headers = {
    Accept: 'application/json',
    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    ...(options.headers || {}),
  };

  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...options,
    headers,
  });

  const payload = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new Error(payload.message || `HTTP ${response.status}`);
  }

  return payload;
}

export function checkHealth() {
  return requestJson('/health');
}

export function fetchQueueMonitor() {
  return requestJson('/queue-monitor', { cache: 'no-store' });
}

export function fetchComplaints() {
  return requestJson('/complaints');
}

export function fetchDoctors(complaintId = '') {
  const query = complaintId ? `?complaint_id=${encodeURIComponent(complaintId)}` : '';
  return requestJson(`/doctors${query}`);
}

export function fetchBookedSlots(doctorId, bookingDate) {
  const params = new URLSearchParams({
    doctor_id: String(doctorId),
    booking_date: String(bookingDate),
  });
  return requestJson(`/booking/slots?${params.toString()}`);
}

export function loginPatient(email, password) {
  return requestJson('/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email, password }),
  });
}

export function createBooking(token, bookingPayload) {
  return requestJson('/bookings', {
    method: 'POST',
    headers: { Authorization: `Bearer ${token}` },
    body: JSON.stringify(bookingPayload),
  });
}

export function fetchBookingHistory(token) {
  return requestJson('/bookings/history', {
    headers: { Authorization: `Bearer ${token}` },
  });
}
