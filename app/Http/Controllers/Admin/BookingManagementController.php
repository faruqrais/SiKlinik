<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class BookingManagementController extends Controller
{
    /**
     * Display a listing of all bookings with filters.
     */
    public function index(Request $request)
    {
        $query = Visit::with(['patient', 'doctor', 'complaint'])
            ->whereNotNull('booking_date');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date')) {
            $query->whereDate('booking_date', $request->date);
        }

        $bookings = $query->orderBy('booking_date', 'desc')
            ->orderBy('queue_sequence', 'asc')
            ->orderBy('booking_time', 'desc')
            ->paginate(15);

        $bookings->appends($request->all());

        return view('admin.bookings.index', compact('bookings'));
    }

    /**
     * Call a queued patient into the Live Queue Monitor spotlight.
     * Route: PATCH /admin/bookings/{id}/call
     */
    public function callQueue($id)
    {
        $booking = Visit::findOrFail($id);

        if (! in_array($booking->status, ['menunggu', 'dikonfirmasi'], true)) {
            return back()->with('error', 'Hanya antrean berstatus menunggu atau dikonfirmasi yang dapat dipanggil.');
        }

        $booking->update([
            'status' => 'dikonfirmasi',
            'called_at' => now(),
        ]);

        Log::channel('redis')->info('queue.called', [
            'admin_id' => Auth::id(),
            'visit_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'queue_number' => $booking->queue_number,
            'doctor_id' => $booking->doctor_id,
        ]);

        $label = $booking->queue_number ?: ($booking->booking_code ?? '#'.$booking->id);

        return back()->with('success', "Antrean {$label} berhasil dipanggil ke Live Queue Monitor.");
    }

    /**
     * Update the status of a visit booking.
     * Route: PATCH /admin/bookings/{id}/status
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => ['required', 'in:menunggu,dikonfirmasi,selesai,dibatalkan'],
        ], [
            'status.in' => 'Status yang dipilih tidak valid.',
        ]);

        $booking = Visit::findOrFail($id);

        $oldStatus = $booking->status;
        $newStatus = $request->status;

        $updatePayload = ['status' => $newStatus];

        if ($newStatus === 'dikonfirmasi' && ! $booking->called_at) {
            $updatePayload['called_at'] = now();
        }

        if ($newStatus === 'selesai') {
            $updatePayload['completed_at'] = now();
            if ($booking->diagnosis === 'Menunggu diagnosa dokter.') {
                $updatePayload['diagnosis'] = 'Pemeriksaan selesai. (Silakan perbarui diagnosis detail di Rekam Medis Kunjungan)';
            }
        }

        $booking->update($updatePayload);

        Log::channel('redis')->info('queue.status_updated', [
            'admin_id' => Auth::id(),
            'visit_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'queue_number' => $booking->queue_number,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ]);

        return back()->with('success', 'Status booking #'.$id.' berhasil diubah dari "'.$oldStatus.'" menjadi "'.$newStatus.'".');
    }

    /**
     * Update the payment status of a visit booking to 'sudah_bayar'.
     * Route: PATCH /admin/bookings/{id}/payment
     */
    public function updatePaymentStatus($id)
    {
        $booking = Visit::findOrFail($id);

        $booking->update([
            'payment_status' => 'sudah_bayar',
        ]);

        Log::channel('redis')->info('payment.confirmed', [
            'admin_id' => Auth::id(),
            'visit_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'queue_number' => $booking->queue_number,
            'total_fee' => $booking->total_fee,
        ]);

        return back()->with('success', 'Pembayaran untuk booking '.($booking->booking_code ?? '#'.$booking->id).' berhasil dikonfirmasi (Sudah Bayar).');
    }
}
