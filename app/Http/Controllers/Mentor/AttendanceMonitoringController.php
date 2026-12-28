<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\Internship;
use App\Models\Presence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class AttendanceMonitoringController extends Controller
{
  public function index(Request $request)
  {
    $mentor = $request->user();

    $month = $request->get('month', Carbon::now()->month);
    $year = $request->get('year', Carbon::now()->year);
    $search = $request->get('search', '');
    $status = $request->get('status', 'all');

    $menteeIds = Internship::where('mentor_id', $mentor->id)
      ->ongoing()
      ->pluck('intern_id');

    $mentees = User::whereIn('id', $menteeIds)
      ->when($search, fn($q) => $q->where('name', 'like', "%{$search}%"))
      ->get(['id', 'name', 'email', 'avatar']);

    $startDate = Carbon::create($year, $month, 1)->startOfMonth();
    $endDate = Carbon::create($year, $month, 1)->endOfMonth();

    $attendances = Presence::whereIn('user_id', $menteeIds)
      ->whereBetween('date', [$startDate, $endDate])
      ->when($status !== 'all', fn($q) => $q->where('status', $status))
      ->with('user:id,name,avatar')
      ->when($search, fn($q) => $q->whereIn('user_id', $mentees->pluck('id')))
      ->orderBy('date', 'desc')
      ->paginate(20)
      ->withQueryString()
      ->through(fn($p) => [
        'id' => $p->id,
        'user_id' => $p->user_id,
        'user_name' => $p->user->name,
        'user_avatar' => $p->user->avatar,
        'date' => Carbon::parse($p->date)->format('Y-m-d'),
        'date_formatted' => Carbon::parse($p->date)->translatedFormat('l, d M'),
        'check_in_time' => $p->check_in_time ? Carbon::parse($p->check_in_time)->format('H:i') : null,
        'check_out_time' => $p->check_out_time ? Carbon::parse($p->check_out_time)->format('H:i') : null,
        'status' => $p->status,
        'attendance_mode' => $p->attendance_mode,
        'notes' => $p->notes,
        'leave_status' => $p->leave_status,
        'leave_response' => $p->leave_response,
        'working_hours' => $p->getWorkingHours(),
        'check_in_photo' => $p->check_in_photo ? '/storage/' . $p->check_in_photo : null,
        'check_out_photo' => $p->check_out_photo ? '/storage/' . $p->check_out_photo : null,
        'check_in_latitude' => $p->check_in_latitude,
        'check_in_longitude' => $p->check_in_longitude,
        'check_in_distance' => $p->check_in_distance_meters,
      ]);

    // Presensi seluruh peserta dimuat satu kali, lalu dikelompokkan per peserta
    $allPresences = Presence::whereIn('user_id', $mentees->pluck('id'))
      ->whereBetween('date', [$startDate, $endDate])
      ->get();
    $presencesByUser = $allPresences->groupBy('user_id');
    $workDays = $this->countWorkDays($startDate, Carbon::now()->min($endDate));

    $menteeStats = [];
    foreach ($mentees as $mentee) {
      $userPresences = $presencesByUser->get($mentee->id, collect())->filter->countsAsRecorded();

      $menteeStats[$mentee->id] = [
        'id' => $mentee->id,
        'name' => $mentee->name,
        'email' => $mentee->email,
        'avatar' => $mentee->avatar,
        'present' => $userPresences->whereIn('status', ['present', 'late'])->count(),
        'late' => $userPresences->where('status', 'late')->count(),
        'leave' => $userPresences->filter->isApprovedLeave()->count(),
        'absent' => max(0, $workDays - $userPresences->count()),
        'total_hours' => round($userPresences->sum(fn($p) => $p->getWorkingHours()), 1),
      ];
    }

    // Overall stats
    $overallStats = [
      'total_mentees' => $mentees->count(),
      'total_present' => $allPresences->whereIn('status', ['present', 'late'])->count(),
      'total_late' => $allPresences->where('status', 'late')->count(),
      'total_leave' => $allPresences->filter->isApprovedLeave()->count(),
    ];

    $pendingLeaves = Presence::whereIn('user_id', $menteeIds)
      ->where('leave_status', 'pending')
      ->with('user:id,name')
      ->orderBy('date')
      ->get()
      ->map(fn($p) => [
        'id' => $p->id,
        'user_name' => $p->user->name,
        'date_formatted' => $p->date->translatedFormat('l, d M Y'),
        'status' => $p->status,
        'notes' => $p->notes,
      ]);

    return Inertia::render('Mentor/AttendanceMonitoring', [
      'pendingLeaves' => $pendingLeaves,
      'attendances' => $attendances,
      'menteeStats' => array_values($menteeStats),
      'overallStats' => $overallStats,
      'filters' => [
        'month' => (int) $month,
        'year' => (int) $year,
        'search' => $search,
        'status' => $status,
      ],
    ]);
  }

  public function approveLeave(Request $request, Presence $presence)
  {
    return $this->decideLeave($request, $presence, 'approved');
  }

  public function rejectLeave(Request $request, Presence $presence)
  {
    return $this->decideLeave($request, $presence, 'rejected');
  }

  private function decideLeave(Request $request, Presence $presence, string $decision)
  {
    $mentor = $request->user();

    if (!$mentor->mentees()->where('intern_id', $presence->user_id)->exists()) {
      return response()->json(['success' => false, 'message' => 'Peserta ini bukan bimbingan Anda.'], 403);
    }

    if ($presence->leave_status !== 'pending') {
      return response()->json(['success' => false, 'message' => 'Pengajuan ini sudah diputuskan.'], 400);
    }

    $validated = $request->validate([
      'reason' => [$decision === 'rejected' ? 'required' : 'nullable', 'string', 'max:500'],
    ], [
      'reason.required' => 'Alasan penolakan wajib diisi.',
    ]);

    $presence->decideLeave($decision, $mentor->id, $validated['reason'] ?? null);

    return response()->json([
      'success' => true,
      'message' => $decision === 'approved' ? 'Pengajuan izin disetujui.' : 'Pengajuan izin ditolak.',
    ]);
  }

  private function countWorkDays(Carbon $start, Carbon $end): int
  {
    $count = 0;
    $current = $start->copy();
    while ($current <= $end) {
      if ($current->isWeekday()) $count++;
      $current->addDay();
    }
    return $count;
  }
}
