/**
 * SiKlinik - Booking Portal Form Wizard and AJAX Filters
 * Controls step navigations, dynamically loads doctors, and populates booking summaries.
 */

document.addEventListener('DOMContentLoaded', () => {
    let currentStep = 1;
    const totalSteps = 4;

    // Elements
    const prevBtn = document.getElementById('prev-btn');
    const nextBtn = document.getElementById('next-btn');
    const submitBtn = document.getElementById('submit-btn');
    const complaintSelect = document.getElementById('complaint_id');
    const doctorIdInput = document.getElementById('doctor_id');
    const doctorContainer = document.getElementById('doctor-container');
    const doctorLoading = document.getElementById('doctor-loading');
    const doctorEmpty = document.getElementById('doctor-empty');

    const bookingDateInput = document.getElementById('booking_date');
    const bookingTimeInput = document.getElementById('booking_time');
    const bookedSlotsPanel = document.getElementById('booked-slots-panel');
    const bookedSlotsList = document.getElementById('booked-slots-list');
    const slotConflictAlert = document.getElementById('slot-conflict-alert');

    // In-app modal
    const bookingAlertModal = document.getElementById('booking-alert-modal');
    const bookingAlertMessage = document.getElementById('booking-alert-message');
    const bookingAlertScheduleBox = document.getElementById('booking-alert-schedule-box');
    const bookingAlertScheduleText = document.getElementById('booking-alert-schedule-text');
    const bookingAlertCloseBtn = document.getElementById('booking-alert-close-btn');

    let currentBookedSlots = [];
    let slotValidationState = { ok: false, message: '', field: null, schedule: '', key: '' };
    let slotValidationTimer = null;
    let slotValidationRequestId = 0;

    function showBookingAlert(message, schedule = '') {
        if (!bookingAlertModal || !bookingAlertMessage) {
            alert(message);
            return;
        }
        bookingAlertMessage.textContent = message;
        if (bookingAlertScheduleBox && bookingAlertScheduleText) {
            if (schedule) {
                bookingAlertScheduleText.textContent = schedule;
                bookingAlertScheduleBox.classList.remove('hidden');
            } else {
                bookingAlertScheduleText.textContent = '';
                bookingAlertScheduleBox.classList.add('hidden');
            }
        }
        bookingAlertModal.classList.remove('hidden');
        bookingAlertCloseBtn?.focus();
    }

    function hideBookingAlert() {
        bookingAlertModal?.classList.add('hidden');
    }

    bookingAlertCloseBtn?.addEventListener('click', hideBookingAlert);
    bookingAlertModal?.addEventListener('click', (e) => {
        if (e.target === bookingAlertModal) hideBookingAlert();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && bookingAlertModal && !bookingAlertModal.classList.contains('hidden')) {
            hideBookingAlert();
        }
    });

    function renderBookedSlots(slots) {
        if (!bookedSlotsPanel || !bookedSlotsList) return;
        bookedSlotsList.replaceChildren();

        if (!Array.isArray(slots) || slots.length === 0) {
            bookedSlotsPanel.classList.add('hidden');
            return;
        }

        slots.forEach((slot) => {
            const badge = document.createElement('span');
            badge.className = 'px-2 py-0.5 rounded bg-amber-100 text-amber-900 font-mono font-bold';
            badge.textContent = `${slot} WIB`;
            bookedSlotsList.appendChild(badge);
        });
        bookedSlotsPanel.classList.remove('hidden');
    }

    function setSlotConflictMessage(message, show) {
        if (!slotConflictAlert) return;
        slotConflictAlert.textContent = message || 'Jam yang Anda pilih tidak tersedia. Silakan pilih waktu lain.';
        slotConflictAlert.classList.toggle('hidden', !show);
    }

    function checkSelectedSlotConflict() {
        if (!bookingTimeInput) return false;
        const chosen = (bookingTimeInput.value || '').slice(0, 5);
        const hasConflict = chosen !== '' && currentBookedSlots.includes(chosen);
        if (hasConflict) {
            setSlotConflictMessage('Jam yang Anda pilih sudah terisi pasien lain. Silakan pilih jam kunjungan yang berbeda.', true);
        } else if (slotValidationState.ok || !slotValidationState.message) {
            setSlotConflictMessage('', false);
        }
        return hasConflict;
    }

    function getSlotSelectionKey() {
        return `${doctorIdInput?.value || ''}|${bookingDateInput?.value || ''}|${(bookingTimeInput?.value || '').slice(0, 5)}`;
    }

    function resetSlotValidation() {
        slotValidationState = { ok: false, message: '', field: null, schedule: '', key: '' };
        setSlotConflictMessage('', false);
    }

    async function loadBookedSlots() {
        if (!doctorIdInput || !bookingDateInput) return;
        const doctorId = doctorIdInput.value;
        const bookingDate = bookingDateInput.value;

        if (!doctorId || !bookingDate) {
            currentBookedSlots = [];
            renderBookedSlots([]);
            checkSelectedSlotConflict();
            return;
        }

        try {
            const params = new URLSearchParams({ doctor_id: doctorId, booking_date: bookingDate });
            const res = await fetch(`/patient/booking/slots?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json();
            currentBookedSlots = Array.isArray(data.booked_slots) ? data.booked_slots : [];
            renderBookedSlots(currentBookedSlots);
            checkSelectedSlotConflict();
        } catch (_err) {
            currentBookedSlots = [];
        }
    }

    async function validateSelectedSlot({ showAlert = false } = {}) {
        const doctorId = doctorIdInput?.value;
        const bookingDate = bookingDateInput?.value;
        const bookingTime = (bookingTimeInput?.value || '').slice(0, 5);

        if (!doctorId || !bookingDate || !bookingTime) {
            resetSlotValidation();
            return { ok: false, message: 'Lengkapi tanggal dan jam kunjungan.', field: !bookingDate ? 'booking_date' : 'booking_time' };
        }

        const selectedDate = new Date(bookingDate);
        selectedDate.setHours(0, 0, 0, 0);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        if (selectedDate < today) {
            const result = { ok: false, message: 'Tanggal kunjungan tidak boleh di masa lalu.', field: 'booking_date', schedule: selectedDoctorData.schedule };
            slotValidationState = { ...result, key: getSlotSelectionKey() };
            setSlotConflictMessage(result.message, true);
            if (showAlert) showBookingAlert(result.message, result.schedule);
            return result;
        }

        if (currentBookedSlots.includes(bookingTime)) {
            const result = { ok: false, message: 'Jam yang Anda pilih sudah terisi pasien lain. Silakan pilih jam kunjungan yang berbeda.', field: 'booking_time', schedule: selectedDoctorData.schedule };
            slotValidationState = { ...result, key: getSlotSelectionKey() };
            setSlotConflictMessage(result.message, true);
            if (showAlert) showBookingAlert(result.message, result.schedule);
            return result;
        }

        const requestId = ++slotValidationRequestId;
        const key = getSlotSelectionKey();
        try {
            const params = new URLSearchParams({ doctor_id: doctorId, booking_date: bookingDate, booking_time: bookingTime });
            const res = await fetch(`/patient/booking/validate-slot?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await res.json().catch(() => null);
            if (requestId !== slotValidationRequestId) return slotValidationState;

            if (!res.ok || !data) {
                const msg = data?.message || 'Gagal memvalidasi jadwal. Silakan coba lagi.';
                slotValidationState = { ok: false, message: msg, field: data?.field || 'booking_time', schedule: data?.schedule || selectedDoctorData.schedule, key };
                setSlotConflictMessage(msg, true);
                if (showAlert) showBookingAlert(msg, slotValidationState.schedule);
                return slotValidationState;
            }

            slotValidationState = {
                ok: !!data.ok,
                message: data.message || '',
                field: data.field || null,
                schedule: data.schedule || selectedDoctorData.schedule,
                key,
            };

            if (!slotValidationState.ok) {
                setSlotConflictMessage(slotValidationState.message, true);
                if (showAlert) showBookingAlert(slotValidationState.message, slotValidationState.schedule);
            } else {
                setSlotConflictMessage('', false);
            }
            return slotValidationState;
        } catch (_err) {
            if (requestId !== slotValidationRequestId) return slotValidationState;
            const result = { ok: false, message: 'Gagal memvalidasi jadwal. Periksa koneksi Anda.', field: 'booking_time', schedule: selectedDoctorData.schedule, key };
            slotValidationState = result;
            setSlotConflictMessage(result.message, true);
            if (showAlert) showBookingAlert(result.message, result.schedule);
            return result;
        }
    }

    function scheduleSlotValidation(showAlert = false) {
        clearTimeout(slotValidationTimer);
        slotValidationTimer = setTimeout(() => {
            validateSelectedSlot({ showAlert });
        }, showAlert ? 0 : 350);
    }

    function checkStep3Live(showAlert = false) {
        const doctorId = doctorIdInput?.value;
        const bookingDate = bookingDateInput?.value;
        const bookingTime = (bookingTimeInput?.value || '').slice(0, 5);
        if (!doctorId || !bookingDate || !bookingTime) {
            if (!bookingDate || !bookingTime) resetSlotValidation();
            return;
        }
        if (checkSelectedSlotConflict()) {
            if (showAlert) {
                showBookingAlert('Jam yang Anda pilih sudah terisi pasien lain. Silakan pilih jam kunjungan yang berbeda.', selectedDoctorData.schedule);
            }
            return;
        }
        scheduleSlotValidation(showAlert);
    }

    if (bookingDateInput) {
        bookingDateInput.addEventListener('change', async () => {
            resetSlotValidation();
            await loadBookedSlots();
            checkStep3Live(true);
        });
    }
    if (bookingTimeInput) {
        bookingTimeInput.addEventListener('change', () => {
            checkStep3Live(true);
        });
        bookingTimeInput.addEventListener('input', () => {
            if (checkSelectedSlotConflict()) return;
            clearTimeout(slotValidationTimer);
            slotValidationTimer = setTimeout(() => validateSelectedSlot({ showAlert: false }), 400);
        });
    }

    // Summary Elements
    const summaryComplaint = document.getElementById('summary-complaint');
    const summaryDoctorName = document.getElementById('summary-doctor-name');
    const summaryDoctorSpec = document.getElementById('summary-doctor-spec');
    const summaryDoctorSchedule = document.getElementById('summary-doctor-schedule');
    const summaryBookingDatetime = document.getElementById('summary-booking-datetime');

    // Object to hold active selections for the summary step
    let selectedDoctorData = {
        name: '',
        specialization: '',
        schedule: '',
        consultation_fee: 0,
        consultation_fee_formatted: 'Rp 0',
    };

    // 1. AJAX FETCH: Fetch doctors list when complaint is chosen
    if (complaintSelect) {
        complaintSelect.addEventListener('change', () => {
            const complaintId = complaintSelect.value;

            // Reset selected doctor & slot state
            doctorIdInput.value = '';
            currentBookedSlots = [];
            renderBookedSlots([]);
            resetSlotValidation();
            selectedDoctorData = { name: '', specialization: '', schedule: '', consultation_fee: 0, consultation_fee_formatted: 'Rp 0' };

            // Show Loader and Clear cards
            doctorContainer.innerHTML = '';
            doctorEmpty.classList.add('hidden');
            doctorLoading.classList.remove('hidden');

            // Execute fetch API
            fetch(`/patient/booking/doctors?complaint_id=${complaintId}`)
                .then(response => response.json())
                .then(data => {
                    doctorLoading.classList.add('hidden');

                    if (data.doctors.length === 0) {
                        doctorEmpty.classList.remove('hidden');
                        return;
                    }

                    // Render doctor cards
                    data.doctors.forEach(doctor => {
                        const card = document.createElement('div');
                        card.className = 'doctor-select-card bg-white rounded-xl p-4 flex flex-col justify-between gap-3 border shadow-sm relative overflow-hidden';
                        card.setAttribute('data-id', doctor.id);
                        card.setAttribute('data-name', doctor.name);
                        card.setAttribute('data-spec', doctor.specialization);
                        card.setAttribute('data-schedule', doctor.schedule);

                        card.innerHTML = `
                            <div class="flex items-start justify-between">
                                <div class="flex flex-col gap-0.5">
                                    <h4 class="font-bold text-slate-800 text-sm">${doctor.name}</h4>
                                    <span class="text-xs font-semibold px-2 py-0.5 self-start rounded bg-blue-50 text-blue-700 mt-1">${doctor.specialization}</span>
                                    <span class="text-sm font-semibold text-slate-700 mt-2">${doctor.consultation_fee_formatted}</span>
                                </div>
                                <div class="flex flex-col items-end gap-2">
                                    <span class="select-badge px-2.5 py-1 rounded-full text-xs font-bold border border-slate-200 text-slate-500 bg-slate-50 transition select-none">Pilih Dokter</span>
                                    <span class="check-badge opacity-0 scale-95 transition p-1 bg-blue-600 text-white rounded-full">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </span>
                                </div>
                            </div>
                            <div class="border-t border-slate-100 pt-2 flex flex-col gap-0.5 text-xs text-slate-500">
                                <span class="font-bold uppercase tracking-wider text-[9px] text-slate-400">Jadwal Praktek</span>
                                <span class="font-medium text-slate-700">${doctor.schedule}</span>
                            </div>
                        `;

                        // Add Select Click Handler
                        card.addEventListener('click', async () => {
                            // Remove selection class from others
                            document.querySelectorAll('.doctor-select-card').forEach(c => {
                                c.classList.remove('selected');
                                const badge = c.querySelector('.select-badge');
                                if (badge) {
                                    badge.textContent = 'Pilih Dokter';
                                    badge.className = 'select-badge px-2.5 py-1 rounded-full text-xs font-bold border border-slate-200 text-slate-500 bg-slate-50 transition select-none';
                                }
                                const check = c.querySelector('.check-badge');
                                if (check) check.classList.add('opacity-0');
                            });

                            // Select current card
                            card.classList.add('selected');
                            const badge = card.querySelector('.select-badge');
                            if (badge) {
                                badge.textContent = '✓ Terpilih';
                                badge.className = 'select-badge px-2.5 py-1 rounded-full text-xs font-bold border border-blue-600 text-white bg-blue-600 transition select-none';
                            }
                            const check = card.querySelector('.check-badge');
                            if (check) check.classList.remove('opacity-0');

                            // Bind value to input
                            doctorIdInput.value = doctor.id;

                            // Cache details for summary page
                            selectedDoctorData.name = doctor.name;
                            selectedDoctorData.specialization = doctor.specialization;
                            selectedDoctorData.schedule = doctor.schedule;
                            selectedDoctorData.consultation_fee = doctor.consultation_fee;
                            selectedDoctorData.consultation_fee_formatted = doctor.consultation_fee_formatted;

                            resetSlotValidation();
                            await loadBookedSlots();
                            if (bookingDateInput?.value && bookingTimeInput?.value) {
                                checkStep3Live(true);
                            } else {
                                checkStep3Live(false);
                            }
                        });

                        doctorContainer.appendChild(card);
                    });
                })
                .catch(error => {
                    console.error('Error fetching doctors:', error);
                    doctorLoading.classList.add('hidden');
                    doctorEmpty.classList.remove('hidden');
                });
        });
    }

    // 2. WIZARD NAVIGATION: Next/Back step triggers
    if (nextBtn && prevBtn && submitBtn) {

        nextBtn.addEventListener('click', async () => {
            const ok = await validateStep(currentStep);
            if (!ok) return;

            // If transitioning to Step 4, populate summary card
            if (currentStep === 3) {
                populateSummary();
            }

            // Update Step indicators
            document.getElementById(`ind-${currentStep}`).classList.remove('active');
            document.getElementById(`ind-${currentStep}`).classList.add('completed');

            // Hide current panel
            document.getElementById(`step-panel-${currentStep}`).classList.add('hidden');

            // Show next panel
            currentStep++;
            document.getElementById(`step-panel-${currentStep}`).classList.remove('hidden');
            document.getElementById(`ind-${currentStep}`).classList.add('active');

            updateWizardControls();
        });

        prevBtn.addEventListener('click', () => {
            // Update Step indicators
            document.getElementById(`ind-${currentStep}`).classList.remove('active');

            // Hide current panel
            document.getElementById(`step-panel-${currentStep}`).classList.add('hidden');

            // Show prev panel
            currentStep--;
            document.getElementById(`step-panel-${currentStep}`).classList.remove('hidden');
            document.getElementById(`ind-${currentStep}`).classList.remove('completed');
            document.getElementById(`ind-${currentStep}`).classList.add('active');

            updateWizardControls();
        });
    }

    // Helper to toggle visible buttons based on steps
    function updateWizardControls() {
        // Prev button visibility
        if (currentStep === 1) {
            prevBtn.classList.add('hidden');
        } else {
            prevBtn.classList.remove('hidden');
        }

        // Next / Submit button visibility
        if (currentStep === totalSteps) {
            nextBtn.classList.add('hidden');
            submitBtn.classList.remove('hidden');
        } else {
            nextBtn.classList.remove('hidden');
            submitBtn.classList.add('hidden');
        }
    }

    // Input Validations per step
    async function validateStep(step) {
        if (step === 1) {
            if (!complaintSelect.value) {
                showBookingAlert('Silakan pilih keluhan Anda terlebih dahulu.');
                return false;
            }
        } else if (step === 2) {
            if (!doctorIdInput.value) {
                showBookingAlert('Silakan pilih salah satu dokter spesialis yang tersedia.');
                return false;
            }
        } else if (step === 3) {
            if (!bookingDateInput.value) {
                showBookingAlert('Silakan tentukan tanggal kunjungan.');
                return false;
            }
            if (!bookingTimeInput.value) {
                showBookingAlert('Silakan tentukan jam kunjungan.');
                return false;
            }

            // Ensure date is not in the past
            const selectedDate = new Date(bookingDateInput.value);
            selectedDate.setHours(0, 0, 0, 0);
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            if (selectedDate < today) {
                showBookingAlert('Tanggal kunjungan tidak boleh di masa lalu.');
                return false;
            }

            nextBtn.disabled = true;
            nextBtn.classList.add('opacity-60', 'cursor-not-allowed');
            try {
                const result = await validateSelectedSlot({ showAlert: true });
                return !!result.ok;
            } finally {
                nextBtn.disabled = false;
                nextBtn.classList.remove('opacity-60', 'cursor-not-allowed');
            }
        }
        return true;
    }

    // Helper to format date as Indonesian weekday, day Month year (e.g. Senin, 2 Jun 2025)
    function formatIndonesianDate(dateString) {
        const parts = dateString.split('-'); // [YYYY, MM, DD]
        if (parts.length !== 3) return dateString;
        const year = parseInt(parts[0], 10);
        const month = parseInt(parts[1], 10) - 1; // 0-based index
        const day = parseInt(parts[2], 10);

        const date = new Date(year, month, day);

        const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        const dayName = days[date.getDay()];
        const monthName = months[date.getMonth()];

        return `${dayName}, ${day} ${monthName} ${year}`;
    }

    // Helper to format numbers as Rupiah currency
    function formatRupiah(amount) {
        return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0 }).format(amount);
    }

    // Bind values to final Confirmation step
    function populateSummary() {
        const selectedComplaintText = complaintSelect.options[complaintSelect.selectedIndex].text;
        summaryComplaint.textContent = selectedComplaintText;

        summaryDoctorName.textContent = selectedDoctorData.name;
        summaryDoctorSpec.textContent = selectedDoctorData.specialization;
        summaryDoctorSchedule.textContent = selectedDoctorData.schedule;

        // Formats date to Indonesian format (e.g. Senin, 2 Jun 2025)
        const formattedDate = formatIndonesianDate(bookingDateInput.value);
        const timeVal = bookingTimeInput.value;

        summaryBookingDatetime.textContent = `${formattedDate} pukul ${timeVal} WIB`;

        // Calculate and render price breakdown
        const consultationFee = parseFloat(selectedDoctorData.consultation_fee) || 0;
        const adminFee = 5000;
        const totalFee = consultationFee + adminFee;

        document.getElementById('summary-consultation-fee').textContent = 'Rp ' + formatRupiah(consultationFee);
        document.getElementById('summary-admin-fee').textContent = 'Rp ' + formatRupiah(adminFee);
        document.getElementById('summary-total-fee').textContent = 'Rp ' + formatRupiah(totalFee);
    }

    // Prevent submit if step 3 selection became invalid
    const bookingForm = document.getElementById('booking-form');
    bookingForm?.addEventListener('submit', async (e) => {
        if (currentStep !== totalSteps) return;
        e.preventDefault();
        submitBtn.disabled = true;
        submitBtn.classList.add('opacity-60', 'cursor-not-allowed');
        try {
            const result = await validateSelectedSlot({ showAlert: true });
            if (result.ok) bookingForm.submit();
        } finally {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-60', 'cursor-not-allowed');
        }
    });
});
