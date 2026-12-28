<?php

namespace Tests\Feature\Sintesis;

use App\Models\Logbook;
use App\Models\Presence;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

class MentoringTest extends SintesisTestCase
{
    private function taskForm(string $internId, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Membuat API', 'due_date' => now()->addWeek()->toDateString(),
            'priority' => 'high', 'intern_id' => $internId,
        ], $overrides);
    }

    #[TestDox('TUG-01 Mentor membuat tugas untuk peserta bimbingannya')]
    public function test_mentor_creates_task(): void
    {
        $internship = $this->internship();

        $this->actingAs($internship->mentor)->postJson('/mentor/tasks', $this->taskForm($internship->intern_id))->assertOk();

        $this->assertDatabaseHas('tasks', ['title' => 'Membuat API', 'status' => 'pending', 'intern_id' => $internship->intern_id]);
    }

    #[TestDox('TUG-02 Mentor membuat tugas untuk peserta yang masa magangnya diperpanjang')]
    public function test_mentor_creates_task_for_extended_intern(): void
    {
        $internship = $this->internship(['status' => 'extended']);

        $this->actingAs($internship->mentor)->postJson('/mentor/tasks', $this->taskForm($internship->intern_id))->assertOk();
    }

    #[TestDox('TUG-03 Peserta yang diperpanjang tampil pada pilihan peserta di halaman tugas mentor')]
    public function test_extended_intern_is_selectable(): void
    {
        $internship = $this->internship(['status' => 'extended']);

        $this->actingAs($internship->mentor)->get('/mentor/tasks')->assertInertia(fn (Page $page) => $page
            ->has('mentees', 1)->where('mentees.0.id', $internship->intern_id));
    }

    #[TestDox('TUG-04 Mentor membuat tugas untuk peserta mentor lain ditolak')]
    public function test_mentor_cannot_assign_other_mentees(): void
    {
        $this->actingAs($this->user('mentor'))
            ->postJson('/mentor/tasks', $this->taskForm($this->internship()->intern_id))->assertStatus(400);
    }

    #[TestDox('TUG-05 Peserta mulai mengerjakan lalu mengirim tugas untuk ditinjau')]
    public function test_intern_starts_and_submits(): void
    {
        $internship = $this->internship();
        $task = $this->task($internship);

        $this->actingAs($internship->intern)->postJson("/intern/tasks/{$task->id}/start")->assertOk();
        $this->assertSame('in_progress', $task->fresh()->status);

        $this->postJson("/intern/tasks/{$task->id}/submit", ['notes' => 'Selesai.'])->assertOk();
        $this->assertSame('review', $task->fresh()->status);
    }

    #[TestDox('TUG-06 Mentor menyetujui tugas dengan nilai 1 sampai 5')]
    public function test_mentor_approves(): void
    {
        $internship = $this->internship();
        $task = $this->task($internship, ['status' => 'review']);

        $this->actingAs($internship->mentor)->postJson("/mentor/tasks/{$task->id}/approve", ['rating' => 6])->assertStatus(422);
        $this->postJson("/mentor/tasks/{$task->id}/approve", ['rating' => 5])->assertOk();
        $this->assertSame('completed', $task->fresh()->status);
    }

    #[TestDox('TUG-07 Mentor mengembalikan tugas wajib mengisi umpan balik')]
    public function test_reject_requires_feedback(): void
    {
        $internship = $this->internship();
        $task = $this->task($internship, ['status' => 'review']);

        $this->actingAs($internship->mentor)->postJson("/mentor/tasks/{$task->id}/reject", [])->assertStatus(422);
        $this->postJson("/mentor/tasks/{$task->id}/reject", ['feedback' => 'Perbaiki validasi.'])->assertOk();
        $this->assertSame('in_progress', $task->fresh()->status);
    }

    #[TestDox('TUG-08 Peserta tidak dapat mengubah tugas milik peserta lain')]
    public function test_intern_cannot_touch_other_tasks(): void
    {
        $task = $this->task($this->internship());

        $this->actingAs($this->internship()->intern)->postJson("/intern/tasks/{$task->id}/start")->assertForbidden();
    }

    #[TestDox('LOG-01 Peserta membuat logbook lalu mengirimnya dan mentor menyetujui')]
    public function test_logbook_flow(): void
    {
        $internship = $this->internship();

        $this->actingAs($internship->intern)->postJson('/intern/logbook', [
            'date' => now()->toDateString(), 'activity' => 'Membuat ERD', 'duration_hours' => 4,
        ])->assertOk();
        $logbook = Logbook::first();
        $this->assertSame('draft', $logbook->status);

        $this->postJson("/intern/logbook/{$logbook->id}/submit")->assertOk();
        $this->actingAs($internship->mentor)->postJson("/mentor/logbook/{$logbook->id}/approve")->assertOk();
        $this->assertSame('approved', $logbook->fresh()->status);
    }

    #[TestDox('LOG-02 Logbook kedua pada tanggal yang sama ditolak')]
    public function test_one_logbook_per_day(): void
    {
        $form = ['date' => now()->toDateString(), 'activity' => 'Membuat ERD', 'duration_hours' => 4];

        $this->actingAs($this->internship()->intern)->postJson('/intern/logbook', $form)->assertOk();
        $this->postJson('/intern/logbook', $form)->assertStatus(400);
    }

    #[TestDox('LOG-03 Mentor menolak logbook wajib mengisi alasan')]
    public function test_logbook_rejection_requires_notes(): void
    {
        $internship = $this->internship();
        $logbook = Logbook::create([
            'user_id' => $internship->intern_id, 'internship_id' => $internship->id, 'date' => now()->toDateString(),
            'activity' => 'Rapat', 'duration_hours' => 1, 'status' => 'submitted',
        ]);

        $this->actingAs($internship->mentor)->postJson("/mentor/logbook/{$logbook->id}/reject", [])->assertStatus(422);
        $this->postJson("/mentor/logbook/{$logbook->id}/reject", ['notes' => 'Lengkapi uraian.'])->assertOk();
        $this->assertSame('rejected', $logbook->fresh()->status);
    }

    #[TestDox('LOG-04 Logbook yang sudah disetujui tidak dapat diubah')]
    public function test_approved_logbook_is_locked(): void
    {
        $internship = $this->internship();
        $logbook = Logbook::create([
            'user_id' => $internship->intern_id, 'internship_id' => $internship->id, 'date' => now()->toDateString(),
            'activity' => 'Rapat', 'duration_hours' => 1, 'status' => 'approved',
        ]);

        $this->actingAs($internship->intern)->putJson("/intern/logbook/{$logbook->id}", ['activity' => 'Ubah', 'duration_hours' => 2])
            ->assertStatus(400);
    }

    public static function monitoringPages(): array
    {
        return [
            'mentor' => ['mentor', '/mentor/attendance', 'attendances.data'],
            'admin' => ['admin', '/admin/attendance', 'attendances.data'],
        ];
    }

    #[DataProvider('monitoringPages')]
    #[TestDox('PRE-16 Presensi peserta yang diperpanjang tampil di halaman pemantauan $role')]
    public function test_extended_intern_attendance_is_monitored(string $role, string $url, string $prop): void
    {
        $internship = $this->internship(['status' => 'extended']);
        Presence::create([
            'user_id' => $internship->intern_id, 'date' => now()->toDateString(),
            'check_in_time' => '08:30:00', 'attendance_mode' => 'WFO', 'status' => 'present',
        ]);
        $user = $role === 'mentor' ? $internship->mentor : $this->user('admin');
        \Spatie\Permission\Models\Role::findOrCreate('mentor');

        $this->actingAs($user)->get($url)->assertInertia(fn (Page $page) => $page->has($prop, 1));
    }

    private function scores(array $overrides = []): array
    {
        return array_merge([
            'technical_skill' => 90, 'communication' => 80, 'teamwork' => 85, 'initiative' => 88, 'punctuality' => 92,
        ], $overrides);
    }

    #[TestDox('EVA-01 Evaluasi sebelum progres magang 90% ditolak')]
    public function test_evaluation_before_ninety_percent(): void
    {
        $internship = $this->internship();

        $this->actingAs($internship->mentor)->postJson("/mentor/evaluation/{$internship->id}", $this->scores())->assertStatus(400);
    }

    #[TestDox('EVA-02 Nilai akhir adalah rata-rata seluruh kriteria dan sertifikat terbentuk')]
    public function test_final_score_and_certificate(): void
    {
        $internship = $this->internship(['start_date' => now()->subDays(95)->toDateString(), 'end_date' => now()->addDays(5)->toDateString()]);

        $this->actingAs($internship->mentor)->postJson("/mentor/evaluation/{$internship->id}", $this->scores(['submit' => true]))
            ->assertOk()->assertJsonPath('evaluation.overall_rating', 87);

        $this->assertSame('completed', $internship->fresh()->status);
        $this->assertStringEndsWith('.pdf', $internship->fresh()->certificate_url);
    }

    #[TestDox('EVA-03 Nilai di luar rentang 0 sampai 100 ditolak')]
    public function test_score_range(): void
    {
        $internship = $this->internship(['start_date' => now()->subDays(95)->toDateString(), 'end_date' => now()->addDays(5)->toDateString()]);

        $this->actingAs($internship->mentor)->postJson("/mentor/evaluation/{$internship->id}", $this->scores(['teamwork' => 101]))
            ->assertStatus(422);
    }

    #[TestDox('PRE-25 Riwayat presensi mentor dibagi 20 baris per halaman tanpa mengubah rekap')]
    public function test_mentor_history_is_paginated(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(27));
        $mentor = $this->user('mentor');
        foreach (range(1, 2) as $i) {
            $internship = $this->internship(['mentor_id' => $mentor->id]);
            foreach (range(1, 15) as $day) {
                Presence::create([
                    'user_id' => $internship->intern_id, 'date' => now()->startOfMonth()->addDays($day - 1),
                    'check_in_time' => '08:30:00', 'attendance_mode' => 'WFO', 'status' => 'present',
                ]);
            }
        }

        $this->actingAs($mentor)->get('/mentor/attendance')->assertInertia(fn (Page $page) => $page
            ->has('attendances.data', 20)->where('attendances.total', 30)->where('overallStats.total_present', 30));
    }

    #[DataProvider('monitoringPages')]
    #[TestDox('PRE-24 Jumlah kueri halaman pemantauan $role tidak bertambah mengikuti jumlah peserta')]
    public function test_monitoring_query_count_is_constant(string $role, string $url, string $prop): void
    {
        \Spatie\Permission\Models\Role::findOrCreate('mentor');
        $mentor = $this->user('mentor');
        $this->internship(['mentor_id' => $mentor->id]);
        $this->actingAs($role === 'mentor' ? $mentor : $this->user('admin'))->get($url)->assertOk();
        $count = function () use ($url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };

        $one = $count();
        foreach (range(1, 5) as $i) {
            $this->internship(['mentor_id' => $mentor->id]);
        }

        $this->assertSame($one, $count());
    }
}
