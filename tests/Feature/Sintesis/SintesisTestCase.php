<?php

namespace Tests\Feature\Sintesis;

use App\Models\Applicant;
use App\Models\Institution;
use App\Models\Internship;
use App\Models\Job;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class SintesisTestCase extends TestCase
{
    use RefreshDatabase;

    /** Titik kantor PT Inosoft Trans Sistem, sama dengan yang tampil di peta presensi. */
    protected const OFFICE = [-7.3172337, 112.7888917];

    /** Sekitar 1,1 km di utara kantor (0,01 derajat lintang). */
    protected const FAR_AWAY = [-7.3072337, 112.7888917];

    protected const PHOTO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        Storage::fake('local');
    }

    protected function user(string $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => $role, 'status' => 'active'], $attributes));
    }

    protected function jobListing(array $attributes = []): Job
    {
        return Job::create(array_merge([
            'title' => 'Web Developer '.fake()->unique()->numberBetween(1, 99999),
            'type' => 'Hybrid',
            'status' => 'open',
            'location' => 'Surabaya',
            'description' => 'Membangun aplikasi web internal.',
            'deadline' => now()->addMonth()->toDateString(),
        ], $attributes));
    }

    protected function internship(array $attributes = []): Internship
    {
        return Internship::create(array_merge([
            'intern_id' => $attributes['intern_id'] ?? $this->user('intern')->id,
            'mentor_id' => $attributes['mentor_id'] ?? $this->user('mentor')->id,
            'job_id' => $attributes['job_id'] ?? $this->jobListing()->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
            'status' => 'active',
        ], $attributes));
    }

    protected function applicant(array $attributes = []): Applicant
    {
        return Applicant::create(array_merge([
            'user_id' => $attributes['user_id'] ?? $this->user('intern')->id,
            'job_id' => $attributes['job_id'] ?? $this->jobListing()->id,
            'institution_id' => $attributes['institution_id'] ?? $this->institution()->id,
            'full_name' => 'Pelamar Uji',
            'phone' => '081200000000',
            'self_description' => 'Mahasiswa yang tertarik pada pengembangan web.',
            'start_date' => now()->addWeek()->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
            'status' => 'pending',
        ], $attributes));
    }

    protected function institution(): Institution
    {
        return Institution::create(['name' => 'Kampus Uji '.fake()->unique()->numberBetween(1, 99999)]);
    }

    protected function task(Internship $internship, array $attributes = []): Task
    {
        return Task::create(array_merge([
            'title' => 'Membuat halaman laporan',
            'due_date' => now()->addWeek()->toDateString(),
            'priority' => 'medium',
            'status' => 'pending',
            'mentor_id' => $internship->mentor_id,
            'intern_id' => $internship->intern_id,
            'internship_id' => $internship->id,
        ], $attributes));
    }

    protected function applicationForm(Job $job, array $overrides = []): array
    {
        return array_merge([
            'job_id' => $job->id,
            'full_name' => 'Pelamar Uji',
            'email' => 'pelamar@example.com',
            'phone' => '081200000000',
            'institution_id' => $this->institution()->id,
            'self_description' => 'Mahasiswa yang tertarik pada pengembangan web.',
            'start_date' => now()->addWeek()->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
            'letter_file' => UploadedFile::fake()->create('surat.pdf', 500, 'application/pdf'),
            'id_card_file' => UploadedFile::fake()->create('ktm.pdf', 500, 'application/pdf'),
            'cv_file' => UploadedFile::fake()->create('cv.pdf', 500, 'application/pdf'),
        ], $overrides);
    }
}
