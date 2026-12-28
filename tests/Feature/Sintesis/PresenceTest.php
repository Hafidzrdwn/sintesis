<?php

namespace Tests\Feature\Sintesis;

use App\Models\Internship;
use App\Models\Presence;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestDox;

class PresenceTest extends SintesisTestCase
{
    private Internship $internship;

    protected function setUp(): void
    {
        parent::setUp();
        $this->internship = $this->internship();
        $this->travelTo(now()->setTime(8, 30));
        $this->actingAs($this->internship->intern);
    }

    private function checkIn(array $overrides = [])
    {
        return $this->postJson('/intern/presence/check-in', array_merge([
            'attendance_mode' => 'WFO',
            'latitude' => self::OFFICE[0],
            'longitude' => self::OFFICE[1],
            'distance_meters' => 0,
            'photo' => self::PHOTO,
        ], $overrides));
    }

    #[TestDox('PRE-01 Check-in WFO di dalam radius kantor diterima')]
    public function test_wfo_inside_radius(): void
    {
        $this->checkIn()->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('presences', ['user_id' => $this->internship->intern_id, 'attendance_mode' => 'WFO']);
    }

    #[TestDox('PRE-02 Check-in WFO di luar radius kantor ditolak')]
    public function test_wfo_outside_radius(): void
    {
        $this->checkIn(['latitude' => self::FAR_AWAY[0], 'longitude' => self::FAR_AWAY[1], 'distance_meters' => 1112])
            ->assertStatus(400);
        $this->assertSame(0, Presence::count());
    }

    #[TestDox('PRE-03 Check-in WFO dari luar radius dengan nilai jarak palsu 0 meter ditolak')]
    public function test_forged_distance_is_rejected(): void
    {
        $this->checkIn(['latitude' => self::FAR_AWAY[0], 'longitude' => self::FAR_AWAY[1], 'distance_meters' => 0])
            ->assertStatus(400);
        $this->assertSame(0, Presence::count());
    }

    #[TestDox('PRE-04 Jarak yang tersimpan adalah hasil hitung server')]
    public function test_distance_is_computed_by_server(): void
    {
        // 0,0005 derajat lintang = 55,6 meter pada R = 6.371.000 m.
        $this->checkIn(['latitude' => self::OFFICE[0] + 0.0005, 'distance_meters' => 3])->assertOk();

        $this->assertEqualsWithDelta(55.6, (float) Presence::first()->check_in_distance_meters, 0.1);
    }

    #[TestDox('PRE-05 Check-in WFH dari luar radius diterima')]
    public function test_wfh_skips_radius(): void
    {
        $this->checkIn(['attendance_mode' => 'WFH', 'latitude' => self::FAR_AWAY[0], 'longitude' => self::FAR_AWAY[1]])->assertOk();
    }

    #[TestDox('PRE-06 Check-in kedua pada hari yang sama ditolak')]
    public function test_only_one_check_in_per_day(): void
    {
        $this->checkIn()->assertOk();
        $this->checkIn()->assertStatus(400);
        $this->assertSame(1, Presence::count());
    }

    #[TestDox('PRE-07 Check-in pukul 08.30 berstatus hadir sesuai jam masuk perusahaan 09.00')]
    public function test_before_nine_is_present(): void
    {
        $this->checkIn()->assertJsonPath('presence.status', 'present');
    }

    #[TestDox('PRE-08 Check-in setelah pukul 09.00 berstatus terlambat')]
    public function test_after_nine_is_late(): void
    {
        $this->travelTo(now()->setTime(9, 5));
        $this->checkIn()->assertJsonPath('presence.status', 'late');
    }

    #[TestDox('PRE-09 Check-in tanpa swafoto ditolak')]
    public function test_photo_is_required(): void
    {
        $this->checkIn(['photo' => ''])->assertStatus(422)->assertJsonValidationErrors('photo');
    }

    #[TestDox('PRE-10 Check-in dengan koordinat di luar rentang bumi ditolak')]
    public function test_coordinates_must_be_valid(): void
    {
        $this->checkIn(['attendance_mode' => 'WFH', 'latitude' => 200, 'longitude' => 500])
            ->assertStatus(422)->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    #[TestDox('PRE-11 Check-out setelah check-in menyimpan jam kerja')]
    public function test_check_out(): void
    {
        $this->checkIn()->assertOk();
        $this->travelTo(now()->setTime(16, 30));

        $this->postJson('/intern/presence/check-out', [
            'latitude' => self::OFFICE[0], 'longitude' => self::OFFICE[1], 'photo' => self::PHOTO,
        ])->assertOk()->assertJsonPath('presence.working_hours', 8);
    }

    #[TestDox('PRE-12 Check-out tanpa check-in ditolak')]
    public function test_check_out_requires_check_in(): void
    {
        $this->postJson('/intern/presence/check-out', ['photo' => self::PHOTO])->assertStatus(400);
    }

    #[TestDox('PRE-13 Pengajuan izin untuk tanggal mendatang tersimpan dengan status menunggu')]
    public function test_leave_request(): void
    {
        $this->postJson('/intern/presence/leave', [
            'date' => now()->addDay()->toDateString(), 'type' => 'sick', 'notes' => 'Demam.',
        ])->assertOk();
        $this->assertDatabaseHas('presences', ['status' => 'sick', 'notes' => 'Demam.', 'leave_status' => 'pending']);
    }

    #[TestDox('PRE-14 Pengajuan izin untuk tanggal lampau ditolak')]
    public function test_leave_in_the_past(): void
    {
        $this->postJson('/intern/presence/leave', [
            'date' => now()->subDay()->toDateString(), 'type' => 'sick', 'notes' => 'Demam.',
        ])->assertStatus(422);
    }

    #[TestDox('PRE-15 Dasbor peserta menerima titik kantor, radius, dan jam masuk dari konfigurasi server')]
    public function test_dashboard_receives_attendance_settings(): void
    {
        $this->get('/intern/dashboard')->assertInertia(fn (Page $page) => $page
            ->component('InternDashboard')
            ->where('attendance.office_coordinates', self::OFFICE)
            ->where('attendance.max_radius_meters', 100)
            ->where('attendance.work_start_time', '09:00'));
    }

    private function leave(array $attributes = []): Presence
    {
        return Presence::create(array_merge([
            'user_id' => $this->internship->intern_id, 'date' => now()->toDateString(),
            'status' => 'permit', 'leave_status' => 'pending', 'notes' => 'Bimbingan skripsi.', 'attendance_mode' => 'WFH',
        ], $attributes));
    }

    #[TestDox('PRE-17 Mentor menyetujui pengajuan izin peserta bimbingannya')]
    public function test_mentor_approves_leave(): void
    {
        $leave = $this->leave();

        $this->actingAs($this->internship->mentor)->postJson("/mentor/attendance/{$leave->id}/approve")->assertOk();

        $leave->refresh();
        $this->assertSame('approved', $leave->leave_status);
        $this->assertSame($this->internship->mentor_id, $leave->validated_by);
        $this->assertNotNull($leave->validated_at);
    }

    #[TestDox('PRE-18 Penolakan izin tanpa alasan ditolak, dengan alasan tersimpan')]
    public function test_leave_rejection_requires_reason(): void
    {
        $leave = $this->leave();
        $this->actingAs($this->internship->mentor);

        $this->postJson("/mentor/attendance/{$leave->id}/reject")->assertStatus(422);
        $this->assertSame('pending', $leave->refresh()->leave_status);

        $this->postJson("/mentor/attendance/{$leave->id}/reject", ['reason' => 'Bertepatan dengan presentasi.'])->assertOk();
        $this->assertSame('rejected', $leave->refresh()->leave_status);
        $this->assertSame('Bertepatan dengan presentasi.', $leave->leave_response);
    }

    #[TestDox('PRE-19 Mentor lain tidak dapat memutuskan pengajuan izin')]
    public function test_other_mentor_cannot_decide_leave(): void
    {
        $leave = $this->leave();

        $this->actingAs($this->user('mentor'))->postJson("/mentor/attendance/{$leave->id}/approve")->assertStatus(403);
        $this->assertSame('pending', $leave->refresh()->leave_status);
    }

    #[TestDox('PRE-20 Izin yang sudah diputuskan tidak dapat diputuskan ulang')]
    public function test_decided_leave_is_final(): void
    {
        $leave = $this->leave(['leave_status' => 'approved']);

        $this->actingAs($this->internship->mentor)
            ->postJson("/mentor/attendance/{$leave->id}/reject", ['reason' => 'Berubah pikiran.'])->assertStatus(400);
    }

    #[TestDox('PRE-21 Izin baru dihitung dalam rekap setelah disetujui mentor')]
    public function test_only_approved_leave_is_counted(): void
    {
        $leave = $this->leave();
        $count = fn (int $total) => fn (Page $page) => $page->where('menteeStats.0.leave', $total)->where('overallStats.total_leave', $total);
        $this->actingAs($this->internship->mentor);

        $this->get('/mentor/attendance')->assertInertia($count(0));
        $this->postJson("/mentor/attendance/{$leave->id}/approve")->assertOk();
        $this->get('/mentor/attendance')->assertInertia($count(1));
    }

    #[TestDox('PRE-22 Mentor melihat pengajuan yang menunggu pada bulan mana pun')]
    public function test_pending_leaves_are_listed(): void
    {
        $this->leave(['date' => now()->addMonthNoOverflow()->toDateString()]);

        $this->actingAs($this->internship->mentor)->get('/mentor/attendance')
            ->assertInertia(fn (Page $page) => $page->has('pendingLeaves', 1)->where('pendingLeaves.0.notes', 'Bimbingan skripsi.'));
    }

    #[TestDox('PRE-23 Peserta dapat mengajukan ulang izin yang ditolak')]
    public function test_rejected_leave_can_be_resubmitted(): void
    {
        $leave = $this->leave(['date' => now()->addDay()->toDateString(), 'leave_status' => 'rejected', 'leave_response' => 'Lampirkan alasan.']);

        $this->postJson('/intern/presence/leave', [
            'date' => now()->addDay()->toDateString(), 'type' => 'permit', 'notes' => 'Sidang proposal pukul 10.00.',
        ])->assertOk();

        $leave->refresh();
        $this->assertSame(1, Presence::count());
        $this->assertSame('pending', $leave->leave_status);
        $this->assertNull($leave->leave_response);
    }
}
