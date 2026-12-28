<?php

namespace Tests\Feature\Sintesis;

use App\Models\Evaluation;
use App\Models\User;
use App\Models\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestDox;

class AccessTest extends SintesisTestCase
{
    #[TestDox('AUT-01 Admin masuk melalui portal internal dengan username')]
    public function test_admin_logs_in_with_username(): void
    {
        $this->user('admin', ['username' => 'adminuji']);

        $this->post('/internal/login', ['identity' => 'adminuji', 'password' => 'password'])->assertRedirect('/admin/dashboard');
        $this->assertAuthenticated();
    }

    #[TestDox('AUT-02 Kata sandi salah ditolak')]
    public function test_wrong_password(): void
    {
        $this->user('admin', ['username' => 'adminuji']);

        $this->post('/internal/login', ['identity' => 'adminuji', 'password' => 'salah'])->assertSessionHasErrors('identity');
        $this->assertGuest();
    }

    #[TestDox('AUT-03 Peserta magang tidak dapat masuk melalui portal internal')]
    public function test_intern_cannot_use_internal_portal(): void
    {
        $this->user('intern', ['username' => 'peserta']);

        $this->post('/internal/login', ['identity' => 'peserta', 'password' => 'password'])->assertSessionHasErrors('identity');
    }

    #[TestDox('AUT-04 Akun nonaktif tidak dapat masuk')]
    public function test_inactive_account(): void
    {
        $this->user('mentor', ['username' => 'mentorx', 'status' => 'inactive']);

        $this->post('/internal/login', ['identity' => 'mentorx', 'password' => 'password'])->assertSessionHasErrors('identity');
    }

    #[TestDox('AUT-05 Pengunjung yang belum masuk diarahkan ke halaman login')]
    public function test_guest_is_redirected(): void
    {
        $this->get('/admin/users')->assertRedirect('/login');
    }

    #[TestDox('AUT-06 Mentor dan peserta tidak dapat membuka halaman admin')]
    public function test_role_separation(): void
    {
        $internship = $this->internship();

        $this->actingAs($internship->mentor)->get('/admin/users')->assertRedirect('/mentor/dashboard');
        $this->actingAs($internship->intern)->get('/admin/users')->assertRedirect('/intern/dashboard');
    }

    #[TestDox('AUT-07 Sertifikat peserta lain tidak dapat dibuka oleh akun mana pun yang sudah masuk')]
    public function test_certificate_is_not_open_to_any_account(): void
    {
        $internship = $this->internship();
        Evaluation::create([
            'internship_id' => $internship->id, 'intern_id' => $internship->intern_id, 'mentor_id' => $internship->mentor_id,
            'technical_skill' => 90, 'communication' => 90, 'teamwork' => 90, 'initiative' => 90, 'punctuality' => 90,
            'overall_rating' => 90, 'status' => 'submitted',
        ]);

        $this->actingAs($this->user('intern'))->get("/debug/certificate/{$internship->id}")->assertNotFound();
    }

    private function userForm(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Pengguna Baru', 'username' => 'penggunabaru', 'email' => 'baru@example.com', 'phone' => null,
            'password' => 'rahasia123', 'role' => 'mentor', 'status' => 'active',
        ], $overrides);
    }

    #[TestDox('PGU-01 Admin menambah akun mentor')]
    public function test_admin_creates_mentor(): void
    {
        $this->actingAs($this->user('admin'))->post('/admin/users', $this->userForm())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'baru@example.com', 'role' => 'mentor']);
    }

    #[TestDox('PGU-02 Admin menambah peserta magang aktif dengan posisi dari daftar lowongan')]
    public function test_admin_creates_active_intern_with_job(): void
    {
        $job = $this->jobListing();

        $this->actingAs($this->user('admin'))->post('/admin/users', $this->userForm([
            'role' => 'active_intern', 'use_custom_position' => false, 'job_id' => $job->id,
            'mentor_id' => $this->user('mentor')->id,
            'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString(),
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('internships', ['job_id' => $job->id, 'status' => 'active']);
    }

    #[TestDox('PGU-03 Peserta magang aktif tanpa posisi ditolak')]
    public function test_active_intern_requires_position(): void
    {
        $this->actingAs($this->user('admin'))->post('/admin/users', $this->userForm([
            'role' => 'active_intern', 'use_custom_position' => false, 'job_id' => null,
            'mentor_id' => $this->user('mentor')->id,
            'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString(),
        ]))->assertSessionHasErrors('job_id');
    }

    #[TestDox('PGU-04 Email yang sudah terdaftar ditolak')]
    public function test_duplicate_email(): void
    {
        $this->user('mentor', ['email' => 'baru@example.com']);

        $this->actingAs($this->user('admin'))->post('/admin/users', $this->userForm())->assertSessionHasErrors('email');
    }

    #[TestDox('PGU-05 Admin tidak dapat menghapus akunnya sendiri')]
    public function test_admin_cannot_delete_self(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->delete("/admin/users/{$admin->id}");
        $this->assertNotNull(User::find($admin->id));
    }

    #[TestDox('AUD-01 Perubahan data tercatat dan dapat dilihat admin')]
    public function test_changes_are_audited(): void
    {
        $admin = $this->user('admin');
        $job = $this->jobListing();
        $this->actingAs($admin)->patch("/admin/jobs/{$job->id}/status", ['status' => 'closed']);

        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'updated', 'auditable_id' => $job->id]);
        $this->get('/admin/audit')->assertOk();
    }

    #[TestDox('AUD-02 Perubahan tetap tercatat ketika alamat URL lebih dari 255 karakter')]
    public function test_long_url_is_audited(): void
    {
        $job = $this->jobListing();
        AuditLog::query()->delete();

        $this->actingAs($this->user('admin'))
            ->patch("/admin/jobs/{$job->id}/status?ref=".str_repeat('a', 400), ['status' => 'closed']);

        $this->assertDatabaseHas('audit_logs', ['action' => 'updated', 'auditable_id' => $job->id]);
    }

    #[TestDox('PEM-01 Admin membuka halaman Pemantauan Global beserta data What-If')]
    public function test_global_monitoring(): void
    {
        $this->internship();

        $this->actingAs($this->user('admin'))->get('/admin/monitoring')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('Admin/GlobalMonitoring')->where('mentorData.activeInterns', 1)->where('mentorData.mentorCount', 1)->where('mentorData.maxRatio', 5));
    }

    #[TestDox('TES-01 Alumni magang mengirim testimoni dan tampil setelah disetujui admin')]
    public function test_testimonial_flow(): void
    {
        $internship = $this->internship(['status' => 'completed']);

        $this->actingAs($internship->intern)->postJson('/testimonial', ['content' => 'Pengalaman magang yang sangat membantu.', 'rating' => 5])->assertOk();
        $this->getJson('/api/testimonials')->assertJsonCount(0);

        $id = \App\Models\Testimonial::first()->id;
        $this->actingAs($this->user('admin'))->post("/admin/testimonials/{$id}/approve");
        $this->getJson('/api/testimonials')->assertJsonCount(1);
    }

    #[TestDox('AUT-08 Pesan galat sama untuk username yang terdaftar dan tidak terdaftar')]
    public function test_login_does_not_reveal_registered_username(): void
    {
        $this->user('admin', ['username' => 'adminuji']);
        $message = fn (string $identity) => $this->postJson('/internal/login', ['identity' => $identity, 'password' => 'salah'])
            ->assertStatus(422)->json('errors');

        $this->assertSame($message('tidakada'), $message('adminuji'));
    }

    #[TestDox('AUT-09 Portal internal terkunci sementara setelah lima percobaan gagal')]
    public function test_internal_login_is_throttled(): void
    {
        $this->user('admin', ['username' => 'adminuji']);

        foreach (range(1, 5) as $attempt) {
            $this->post('/internal/login', ['identity' => 'adminuji', 'password' => 'salah']);
        }

        $this->post('/internal/login', ['identity' => 'adminuji', 'password' => 'password'])->assertSessionHasErrors('identity');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/internal/login', ['identity' => 'adminuji', 'password' => 'password'])->assertRedirect('/admin/dashboard');
    }

    #[TestDox('AUT-10 Foto profil lama dihapus saat foto diganti')]
    public function test_old_avatar_is_removed(): void
    {
        $user = $this->user('mentor');
        $upload = fn (string $name) => $this->actingAs($user)->put('/profile', [
            'name' => $user->name, 'avatar' => UploadedFile::fake()->create($name, 100, 'image/png'),
        ])->assertSessionHasNoErrors();

        $upload('lama.png');
        $old = str_replace('/storage/', '', $user->refresh()->avatar);
        Storage::disk('public')->assertExists($old);

        $upload('baru.png');
        Storage::disk('public')->assertMissing($old);
    }
}
