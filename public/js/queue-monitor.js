/**
 * SiKlinik - Live Queue Monitor Polling Script
 * Safely updates DOM using createElement / textContent / replaceChildren (no innerHTML).
 */
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('queue-monitor-root');
    if (!root) {
        return;
    }

    const endpoint = root.getAttribute('data-endpoint');
    const updatedAtEl = document.getElementById('queue-updated-at');
    const dateLabelEl = document.getElementById('queue-date-label');
    const statTotalEl = document.getElementById('stat-total');
    const statInServiceEl = document.getElementById('stat-in-service');
    const statWaitingEl = document.getElementById('stat-waiting');
    const statCompletedEl = document.getElementById('stat-completed');
    const nowCallingBox = document.getElementById('now-calling-box');
    const activeCallsList = document.getElementById('active-calls-list');
    const waitingListBody = document.getElementById('waiting-list-body');
    const refreshBtn = document.getElementById('manual-refresh-btn');

    function createEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) {
            el.className = className;
        }
        if (text !== undefined && text !== null) {
            el.textContent = String(text);
        }
        return el;
    }

    function renderNowCalling(item) {
        nowCallingBox.replaceChildren();

        if (!item) {
            nowCallingBox.appendChild(createEl('div', 'text-4xl font-extrabold font-mono text-blue-200/80', '---'));
            nowCallingBox.appendChild(createEl('p', 'mt-3 text-sm text-blue-100/80', 'Belum ada pasien yang sedang dipanggil saat ini.'));
            return;
        }

        nowCallingBox.appendChild(createEl('div', 'text-6xl sm:text-7xl font-black tracking-wider font-mono text-white', item.queue_number));
        nowCallingBox.appendChild(createEl('div', 'mt-4 text-lg font-bold text-blue-100', item.patient_masked));
        nowCallingBox.appendChild(
            createEl('div', 'mt-2 inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white/10 text-sm text-white font-semibold', item.doctor_name)
        );
        nowCallingBox.appendChild(
            createEl('div', 'mt-2 text-xs text-blue-200', `${item.specialization} \u00B7 Jam ${item.booking_time} WIB`)
        );
    }

    function renderActiveCalls(items) {
        activeCallsList.replaceChildren();

        if (!Array.isArray(items) || items.length === 0) {
            activeCallsList.appendChild(createEl('p', 'text-sm text-slate-400 text-center py-4', 'Belum ada antrean aktif.'));
            return;
        }

        items.forEach((item) => {
            const row = createEl('div', 'flex items-center justify-between p-3.5 rounded-xl bg-blue-50 border border-blue-100');
            const left = createEl('div', 'flex items-center gap-3');
            left.appendChild(createEl('span', 'px-3 py-1.5 rounded-lg bg-blue-600 text-white font-mono font-bold text-sm', item.queue_number));

            const info = createEl('div');
            info.appendChild(createEl('div', 'font-bold text-slate-900 text-sm', item.patient_masked));
            info.appendChild(createEl('div', 'text-xs text-slate-500', item.doctor_name));
            left.appendChild(info);

            row.appendChild(left);
            row.appendChild(createEl('span', 'text-xs font-semibold text-blue-700 font-mono', `${item.booking_time} WIB`));
            activeCallsList.appendChild(row);
        });
    }

    function renderWaitingList(items) {
        waitingListBody.replaceChildren();

        if (!Array.isArray(items) || items.length === 0) {
            const tr = createEl('tr');
            const td = createEl('td', 'px-6 py-10 text-center text-slate-400 text-sm', 'Tidak ada pasien dalam daftar tunggu hari ini.');
            td.setAttribute('colspan', '5');
            tr.appendChild(td);
            waitingListBody.appendChild(tr);
            return;
        }

        items.forEach((item) => {
            const tr = createEl('tr', 'hover:bg-slate-50');
            tr.appendChild(createEl('td', 'px-6 py-4 font-mono font-bold text-blue-700', item.queue_number));
            tr.appendChild(createEl('td', 'px-6 py-4 font-semibold text-slate-900', item.patient_masked));

            const doctorCell = createEl('td', 'px-6 py-4');
            doctorCell.appendChild(createEl('div', 'font-semibold text-slate-800', item.doctor_name));
            doctorCell.appendChild(createEl('div', 'text-xs text-slate-400', item.specialization));
            tr.appendChild(doctorCell);

            tr.appendChild(createEl('td', 'px-6 py-4 font-mono text-xs text-slate-600', `${item.booking_time} WIB`));

            const statusCell = createEl('td', 'px-6 py-4');
            statusCell.appendChild(createEl('span', 'px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-bold', 'Menunggu'));
            tr.appendChild(statusCell);

            waitingListBody.appendChild(tr);
        });
    }

    async function fetchQueueData() {
        if (!endpoint) {
            return;
        }
        try {
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) {
                return;
            }
            const data = await response.json();

            if (updatedAtEl && data.updated_at) {
                updatedAtEl.textContent = data.updated_at;
            }
            if (dateLabelEl && data.date_formatted) {
                dateLabelEl.textContent = data.date_formatted;
            }
            if (data.summary) {
                statTotalEl.textContent = String(data.summary.total ?? 0);
                statInServiceEl.textContent = String(data.summary.in_service ?? 0);
                statWaitingEl.textContent = String(data.summary.waiting ?? 0);
                statCompletedEl.textContent = String(data.summary.completed ?? 0);
            }

            renderNowCalling(data.current_calling || null);
            renderActiveCalls(data.active_calls || []);
            renderWaitingList(data.waiting_list || []);
        } catch (_err) {
            // Silently retry on next polling cycle
        }
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => {
            fetchQueueData();
        });
    }

    setInterval(fetchQueueData, 5000);
});
