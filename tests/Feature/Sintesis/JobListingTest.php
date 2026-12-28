<?php

namespace Tests\Feature\Sintesis;

use App\Models\Applicant;
use App\Models\Job;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestDox;

class JobListingTest extends SintesisTestCase
{
    #[TestDox('LOW-01 Lowongan terbuka tampil di halaman utama')]
    public function test_open_job_is_listed(): void
    {
        $job = $this->jobListing();
        $this->jobListing(['status' => 'closed']);

        $this->get('/')->assertOk()->assertInertia(fn (Page $page) => $page
            ->component('LandingPage')->has('jobs', 1)->where('jobs.0.id', $job->id));
    }

    #[TestDox('LOW-02 Lowongan yang melewati batas daftar tidak tampil di halaman utama')]
    public function test_job_past_deadline_is_not_listed(): void
    {
        $this->jobListing(['deadline' => now()->subDay()->toDateString()]);

        $this->get('/')->assertInertia(fn (Page $page) => $page->has('jobs', 0));
    }

    #[TestDox('LOW-03 Lowongan masih terbuka pada hari batas daftar')]
    public function test_job_is_still_open_on_deadline_day(): void
    {
        $this->travelTo(now()->setTime(23, 0));
        $this->jobListing(['deadline' => now()->toDateString()]);

        $this->get('/')->assertInertia(fn (Page $page) => $page->has('jobs', 1));
    }

    #[TestDox('LOW-04 Detail lowongan yang melewati batas daftar berstatus Ditutup')]
    public function test_detail_shows_closed_after_deadline(): void
    {
        $job = $this->jobListing(['deadline' => now()->subDay()->toDateString()]);

        $this->get('/lowongan/'.$job->slug)->assertInertia(fn (Page $page) => $page
            ->where('job.status', 'closed')->where('job.statusLabel', 'Ditutup'));
    }

    #[TestDox('LOW-05 Jumlah lowongan terbuka dan ditutup di panel admin mengikuti batas daftar')]
    public function test_admin_statistics_follow_deadline(): void
    {
        $this->jobListing();
        $this->jobListing(['deadline' => null]);
        $this->jobListing(['deadline' => now()->subDay()->toDateString()]);

        $this->actingAs($this->user('admin'))->get('/admin/jobs')->assertInertia(fn (Page $page) => $page
            ->where('stats.total', 3)->where('stats.open', 2)->where('stats.closed', 1));
    }

    #[TestDox('LOW-06 Filter status Ditutup memuat lowongan yang melewati batas daftar')]
    public function test_admin_closed_filter_includes_expired(): void
    {
        $this->jobListing();
        $expired = $this->jobListing(['deadline' => now()->subDay()->toDateString()]);

        $this->actingAs($this->user('admin'))->get('/admin/jobs?status=closed')->assertInertia(fn (Page $page) => $page
            ->has('jobs.data', 1)->where('jobs.data.0.id', $expired->id)->where('jobs.data.0.effective_status', 'closed'));
    }

    #[TestDox('LOW-07 Membuka kembali lowongan yang melewati batas daftar ditolak dengan pesan')]
    public function test_reopening_expired_job_requires_new_deadline(): void
    {
        $job = $this->jobListing(['status' => 'closed', 'deadline' => now()->subDay()->toDateString()]);

        $this->actingAs($this->user('admin'))->patch("/admin/jobs/{$job->id}/status", ['status' => 'open'])
            ->assertSessionHasErrors('status');
        $this->assertSame('closed', $job->fresh()->status);
    }

    #[TestDox('LOW-08 Admin menambah lowongan dengan data lengkap')]
    public function test_admin_creates_job(): void
    {
        $this->actingAs($this->user('admin'))->post('/admin/jobs', [
            'title' => 'Mobile Developer', 'type' => 'Remote', 'status' => 'open',
            'location' => 'Surabaya', 'description' => 'Aplikasi Android.',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('job_listings', ['title' => 'Mobile Developer', 'slug' => 'mobile-developer']);
    }

    #[TestDox('LOW-09 Admin menambah lowongan tanpa judul ditolak')]
    public function test_job_requires_title(): void
    {
        $this->actingAs($this->user('admin'))->post('/admin/jobs', [
            'title' => '', 'type' => 'Remote', 'status' => 'open', 'location' => 'Surabaya', 'description' => 'x',
        ])->assertSessionHasErrors('title');

        $this->assertSame(0, Job::count());
    }

    #[TestDox('REK-01 Kandidat mengirim lamaran lengkap ke lowongan terbuka')]
    public function test_candidate_applies(): void
    {
        $candidate = $this->user('intern');

        $this->actingAs($candidate)->post('/internship/apply', $this->applicationForm($this->jobListing()))
            ->assertSessionHasNoErrors()->assertRedirect('/dashboard');

        $this->assertDatabaseHas('applicants', ['user_id' => $candidate->id, 'status' => 'pending']);
    }

    #[TestDox('REK-02 Lamaran ke lowongan berstatus tutup ditolak')]
    public function test_applying_to_closed_job_is_rejected(): void
    {
        $this->actingAs($this->user('intern'))
            ->post('/internship/apply', $this->applicationForm($this->jobListing(['status' => 'closed'])))
            ->assertSessionHasErrors('job_id');

        $this->assertSame(0, Applicant::count());
    }

    #[TestDox('REK-03 Lamaran ke lowongan yang melewati batas daftar ditolak')]
    public function test_applying_to_expired_job_is_rejected(): void
    {
        $job = $this->jobListing(['deadline' => now()->subDay()->toDateString()]);

        $this->actingAs($this->user('intern'))->post('/internship/apply', $this->applicationForm($job))
            ->assertSessionHasErrors('job_id');

        $this->assertSame(0, Applicant::count());
    }

    #[TestDox('REK-04 Berkas CV selain PDF ditolak')]
    public function test_cv_must_be_pdf(): void
    {
        $form = $this->applicationForm($this->jobListing(), [
            'cv_file' => \Illuminate\Http\UploadedFile::fake()->create('cv.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ]);

        $this->actingAs($this->user('intern'))->post('/internship/apply', $form)->assertSessionHasErrors('cv_file');
    }

    #[TestDox('REK-05 Berkas CV lebih dari 2 MB ditolak')]
    public function test_cv_size_limit(): void
    {
        $form = $this->applicationForm($this->jobListing(), [
            'cv_file' => \Illuminate\Http\UploadedFile::fake()->create('cv.pdf', 2049, 'application/pdf'),
        ]);

        $this->actingAs($this->user('intern'))->post('/internship/apply', $form)->assertSessionHasErrors('cv_file');
    }

    #[TestDox('REK-06 Kandidat dengan lamaran yang masih diproses tidak dapat melamar lagi')]
    public function test_candidate_cannot_apply_twice(): void
    {
        $candidate = $this->user('intern');
        $this->applicant(['user_id' => $candidate->id]);

        $this->actingAs($candidate)->post('/internship/apply', $this->applicationForm($this->jobListing()))
            ->assertRedirect('/dashboard');

        $this->assertSame(1, Applicant::count());
    }

    #[TestDox('REK-14 Berkas lamaran tersimpan di penyimpanan privat, bukan di folder publik')]
    public function test_applicant_documents_are_private(): void
    {
        $this->actingAs($this->user('intern'))->post('/internship/apply', $this->applicationForm($this->jobListing()));

        $applicant = Applicant::firstOrFail();
        foreach (['cv_path', 'letter_path', 'id_card_path'] as $column) {
            Storage::disk('local')->assertExists($applicant->$column);
        }
        $this->assertSame([], Storage::disk('public')->allFiles('applicants'));
    }

    #[TestDox('REK-15 Berkas pelamar hanya dapat dibuka oleh admin')]
    public function test_only_admin_opens_applicant_documents(): void
    {
        $candidate = $this->user('intern');
        $this->actingAs($candidate)->post('/internship/apply', $this->applicationForm($this->jobListing()));
        $url = '/admin/recruitment/'.Applicant::firstOrFail()->id.'/documents/cv';

        $this->get($url)->assertRedirect();
        $this->actingAs($this->user('mentor'))->get($url)->assertRedirect('/mentor/dashboard');
        $this->actingAs($this->user('admin'))->get($url)->assertOk();
        $this->get(str_replace('/cv', '/lainnya', $url))->assertNotFound();
    }

    #[TestDox('REK-16 Berkas berupa tautan luar pada data contoh tetap dapat dibuka admin')]
    public function test_external_document_link_is_followed(): void
    {
        $applicant = $this->applicant(['cv_path' => 'https://example.com/cv.pdf']);

        $this->actingAs($this->user('admin'))->get("/admin/recruitment/{$applicant->id}/documents/cv")
            ->assertRedirect('https://example.com/cv.pdf');
    }
}
