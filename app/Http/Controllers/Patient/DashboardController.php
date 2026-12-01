<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    /**
     * Display the Patient Portal Dashboard.
     */
    public function index()
    {
        $user = Auth::user();

        // Ensure patient profile exists
        $patient = $user->patient;

        if (! $patient) {
            Auth::logout();

            return redirect()->route('login')->with('error', 'Profil pasien tidak ditemukan. Hubungi admin.');
        }

        // Get total visits of this patient
        $totalVisits = $patient->visits()->count();

        // Get 3 recent visits for this patient with doctor details
        $recentVisits = $patient->visits()
            ->with('doctor')
            ->orderBy('visit_date', 'desc')
            ->limit(3)
            ->get();

        return view('patient.dashboard', compact('patient', 'totalVisits', 'recentVisits'));
    }
}
