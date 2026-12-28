<?php

namespace Tests\Feature\Sintesis;

use App\Models\Internship;
use PHPUnit\Framework\Attributes\TestDox;

class RecruitmentTest extends SintesisTestCase
{
    #[TestDox('REK-07 Admin menerima pelamar beserta mentor sehingga data magang terbentuk')]
    public function test_accepting_creates_internship(): void
    {
        $applicant = $this->applicant();
        $mentor = $this->user('mentor');

        $this->actingAs($this->user('admin'))->patch("/admin/recruitment/{$applicant->id}/status", [
            'status' => 'accepted', 'mentor_id' => $mentor->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('accepted', $applicant->fresh()->status);
        $this->assertDatabaseHas('internships', [
            'intern_id' => $applicant->user_id, 'mentor_id' => $mentor->id, 'status' => 'active',
        ]);
    }

    #[TestDox('REK-08 Penerimaan tanpa mentor ditolak dan status lamaran tidak berubah')]
    public function test_accepting_without_mentor_is_rejected(): void
    {
        $applicant = $this->applicant(['status' => 'interview']);

        $this->actingAs($this->user('admin'))->patch("/admin/recruitment/{$applicant->id}/status", ['status' => 'accepted'])
            ->assertSessionHasErrors('mentor_id');

        $this->assertSame('interview', $applicant->fresh()->status);
    }

    #[TestDox('REK-09 Menerima pelamar yang sama dua kali tidak menggandakan data magang')]
    public function test_accepting_twice_keeps_one_internship(): void
    {
        $applicant = $this->applicant();
        $payload = ['status' => 'accepted', 'mentor_id' => $this->user('mentor')->id];
        $admin = $this->user('admin');

        $this->actingAs($admin)->patch("/admin/recruitment/{$applicant->id}/status", $payload);
        $this->actingAs($admin)->patch("/admin/recruitment/{$applicant->id}/status", $payload);

        $this->assertSame(1, Internship::where('applicant_id', $applicant->id)->count());
    }

    #[TestDox('REK-10 Admin menolak pelamar sehingga tidak ada data magang')]
    public function test_rejecting_does_not_create_internship(): void
    {
        $applicant = $this->applicant();

        $this->actingAs($this->user('admin'))->patch("/admin/recruitment/{$applicant->id}/status", [
            'status' => 'rejected', 'notes' => 'Kuota penuh.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('rejected', $applicant->fresh()->status);
        $this->assertSame(0, Internship::count());
    }

    #[TestDox('MAG-01 Admin memperpanjang masa magang')]
    public function test_admin_extends_internship(): void
    {
        $internship = $this->internship();
        $newEnd = now()->addMonths(4)->toDateString();

        $this->actingAs($this->user('admin'))->patch("/admin/internships/{$internship->id}/status", [
            'status' => 'extended', 'end_date' => $newEnd,
        ])->assertSessionHasNoErrors();

        $this->assertSame('extended', $internship->fresh()->status);
        $this->assertSame($newEnd, $internship->fresh()->end_date->toDateString());
    }

    #[TestDox('MAG-02 Perpanjangan dengan tanggal sebelum tanggal selesai ditolak')]
    public function test_extension_must_be_later(): void
    {
        $internship = $this->internship();

        $this->actingAs($this->user('admin'))->patch("/admin/internships/{$internship->id}/status", [
            'status' => 'extended', 'end_date' => now()->addWeek()->toDateString(),
        ])->assertSessionHasErrors('end_date');
    }

    #[TestDox('MAG-03 Admin mengganti mentor peserta magang')]
    public function test_admin_changes_mentor(): void
    {
        $internship = $this->internship();
        $mentor = $this->user('mentor');

        $this->actingAs($this->user('admin'))->patch("/admin/internships/{$internship->id}/mentor", ['mentor_id' => $mentor->id]);

        $this->assertSame($mentor->id, $internship->fresh()->mentor_id);
    }
}
