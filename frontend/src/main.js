import './style.css';
import {
  API_BASE_URL,
  BACKEND_URL,
  checkHealth,
  createBooking,
  fetchBookedSlots,
  fetchBookingHistory,
  fetchComplaints,
  fetchDoctors,
  fetchQueueMonitor,
  loginPatient,
} from './api.js';

// Security: keep short-lived bearer token in memory only (never localStorage)
let authToken = null;
let currentUser = null;

const apiStatusEl = document.getElementById('api-status');
const apiEndpointEl = document.getElementById('api-endpoint-label');
const backendPortalLink = document.getElementById('backend-portal-link');

const statTotal = document.getElementById('stat-total');
const statInService = document.getElementById('stat-in-service');
const statWaiting = document.getElementById('stat-waiting');
const statCompleted = document.getElementById('stat-completed');
const spotlightNumber = document.getElementById('spotlight-number');
const spotlightMeta = document.getElementById('spotlight-meta');
const waitingTableBody = document.getElementById('waiting-table-body');
const doctorsTableBody = document.getElementById('doctors-table-body');

const loginForm = document.getElementById('login-form');
const loginEmail = document.getElementById('login-email');
const loginPassword = document.getElementById('login-password');
const authFeedback = document.getElementById('auth-feedback');
const authPanel = document.getElementById('auth-panel');
const bookingPanel = document.getElementById('booking-panel');
const userGreeting = document.getElementById('user-greeting');
const logoutBtn = document.getElementById('logout-btn');

const bookingForm = document.getElementById('booking-form');
const complaintSelect = document.getElementById('complaint-select');
const doctorSelect = document.getElementById('doctor-select');
const bookingDateInput = document.getElementById('booking-date');
const bookingTimeInput = document.getElementById('booking-time');
const bookedSlotsNotice = document.getElementById('booked-slots-notice');
const bookingFeedback = document.getElementById('booking-feedback');
const historyTableBody = document.getElementById('history-table-body');

if (apiEndpointEl) {
  apiEndpointEl.textContent = API_BASE_URL;
}
if (backendPortalLink) {
  backendPortalLink.href = BACKEND_URL;
}
if (bookingDateInput) {
  bookingDateInput.min = new Date().toISOString().split('T')[0];
}

function showAlert(el, type, message) {
  el.className = `alert ${type}`;
  el.textContent = message;
  el.classList.remove('hidden');
}

function hideAlert(el) {
  el.classList.add('hidden');
}

function createCell(text, className = '') {
  const td = document.createElement('td');
  if (className) td.className = className;
  td.textContent = text;
  return td;
}

async function refreshHealth() {
  try {
    await checkHealth();
    apiStatusEl.textContent = 'API Connected';
    apiStatusEl.className = 'status-pill ok';
  } catch {
    apiStatusEl.textContent = 'API Offline';
    apiStatusEl.className = 'status-pill err';
  }
}

async function refreshQueue() {
  try {
    const data = await fetchQueueMonitor();
    statTotal.textContent = String(data.summary?.total ?? 0);
    statInService.textContent = String(data.summary?.in_service ?? 0);
    statWaiting.textContent = String(data.summary?.waiting ?? 0);
    statCompleted.textContent = String(data.summary?.completed ?? 0);

    if (data.current_calling) {
      spotlightNumber.textContent = data.current_calling.queue_number;
      spotlightMeta.textContent = `${data.current_calling.patient_masked} • ${data.current_calling.doctor_name} (${data.current_calling.booking_time} WIB)`;
    } else {
      spotlightNumber.textContent = '---';
      spotlightMeta.textContent = 'Belum ada antrean yang sedang dipanggil.';
    }

    waitingTableBody.replaceChildren();
    const list = Array.isArray(data.waiting_list) ? data.waiting_list : [];
    if (list.length === 0) {
      const tr = document.createElement('tr');
      const td = createCell('Belum ada antrean menunggu.', 'muted');
      td.colSpan = 4;
      tr.appendChild(td);
      waitingTableBody.appendChild(tr);
    } else {
      list.forEach((item) => {
        const tr = document.createElement('tr');
        tr.appendChild(createCell(item.queue_number, 'mono'));
        tr.appendChild(createCell(item.patient_masked));
        tr.appendChild(createCell(item.doctor_name));
        tr.appendChild(createCell(`${item.booking_time} WIB`, 'mono'));
        waitingTableBody.appendChild(tr);
      });
    }
  } catch {
    // Retry on next polling tick
  }
}

async function loadDoctorsDirectory() {
  try {
    const data = await fetchDoctors();
    doctorsTableBody.replaceChildren();
    (data.doctors || []).forEach((doc) => {
      const tr = document.createElement('tr');
      tr.appendChild(createCell(doc.name));
      tr.appendChild(createCell(doc.specialization));
      tr.appendChild(createCell(doc.schedule));
      tr.appendChild(createCell(doc.consultation_fee_formatted));
      doctorsTableBody.appendChild(tr);
    });
  } catch {
    // Handled by health badge
  }
}

async function loadComplaintsDropdown() {
  const data = await fetchComplaints();
  complaintSelect.replaceChildren();
  const placeholder = document.createElement('option');
  placeholder.value = '';
  placeholder.textContent = '-- Pilih Keluhan --';
  complaintSelect.appendChild(placeholder);

  (data.complaints || []).forEach((c) => {
    const opt = document.createElement('option');
    opt.value = String(c.id);
    opt.textContent = c.name;
    complaintSelect.appendChild(opt);
  });
}

async function loadDoctorsForComplaint(complaintId) {
  doctorSelect.replaceChildren();
  const placeholder = document.createElement('option');
  placeholder.value = '';
  placeholder.textContent = '-- Pilih Dokter --';
  doctorSelect.appendChild(placeholder);

  if (!complaintId) return;

  const data = await fetchDoctors(complaintId);
  (data.doctors || []).forEach((doc) => {
    const opt = document.createElement('option');
    opt.value = String(doc.id);
    opt.textContent = `${doc.name} (${doc.schedule}) - ${doc.consultation_fee_formatted}`;
    doctorSelect.appendChild(opt);
  });
}

async function checkSlots() {
  const doctorId = doctorSelect.value;
  const bookingDate = bookingDateInput.value;
  if (!doctorId || !bookingDate) {
    bookedSlotsNotice.classList.add('hidden');
    return;
  }

  try {
    const data = await fetchBookedSlots(doctorId, bookingDate);
    const slots = data.booked_slots || [];
    if (slots.length > 0) {
      showAlert(bookedSlotsNotice, 'warn', `Slot terisi: ${slots.join(', ')} WIB`);
    } else {
      bookedSlotsNotice.classList.add('hidden');
    }
  } catch {
    bookedSlotsNotice.classList.add('hidden');
  }
}

async function refreshBookingHistory() {
  if (!authToken) return;
  try {
    const data = await fetchBookingHistory(authToken);
    historyTableBody.replaceChildren();
    const rows = data.bookings || [];
    if (rows.length === 0) {
      const tr = document.createElement('tr');
      const td = createCell('Belum ada riwayat booking.', 'muted');
      td.colSpan = 5;
      tr.appendChild(td);
      historyTableBody.appendChild(tr);
      return;
    }
    rows.forEach((b) => {
      const tr = document.createElement('tr');
      tr.appendChild(createCell(b.queue_number || '-', 'mono'));
      tr.appendChild(createCell(b.booking_code || '-', 'mono'));
      tr.appendChild(createCell(b.doctor_name));
      tr.appendChild(createCell(`${b.booking_date} ${b.booking_time} WIB`));
      tr.appendChild(createCell(b.status));
      historyTableBody.appendChild(tr);
    });
  } catch {
    // Ignore transient failure
  }
}

loginForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  hideAlert(authFeedback);
  try {
    const res = await loginPatient(loginEmail.value, loginPassword.value);
    authToken = res.token;
    currentUser = res.user;
    loginPassword.value = '';

    userGreeting.textContent = `Halo, ${currentUser.name} (${currentUser.role})`;
    authPanel.classList.add('hidden');
    bookingPanel.classList.remove('hidden');

    await loadComplaintsDropdown();
    await refreshBookingHistory();
  } catch (err) {
    showAlert(authFeedback, 'error', err.message);
  }
});

logoutBtn.addEventListener('click', () => {
  authToken = null;
  currentUser = null;
  bookingPanel.classList.add('hidden');
  authPanel.classList.remove('hidden');
  hideAlert(bookingFeedback);
});

complaintSelect.addEventListener('change', () => {
  loadDoctorsForComplaint(complaintSelect.value);
});

doctorSelect.addEventListener('change', checkSlots);
bookingDateInput.addEventListener('change', checkSlots);

bookingForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  hideAlert(bookingFeedback);
  if (!authToken) {
    showAlert(bookingFeedback, 'error', 'Silakan login terlebih dahulu.');
    return;
  }

  try {
    const res = await createBooking(authToken, {
      complaint_id: Number(complaintSelect.value),
      doctor_id: Number(doctorSelect.value),
      booking_date: bookingDateInput.value,
      booking_time: bookingTimeInput.value,
    });
    showAlert(
      bookingFeedback,
      'success',
      `Booking berhasil! Nomor Antrean: ${res.booking.queue_number} (Kode: ${res.booking.booking_code})`
    );
    await refreshQueue();
    await refreshBookingHistory();
    await checkSlots();
  } catch (err) {
    showAlert(bookingFeedback, 'error', err.message);
  }
});

// Initial bootstrap
refreshHealth();
refreshQueue();
loadDoctorsDirectory();
setInterval(refreshQueue, 5000);
