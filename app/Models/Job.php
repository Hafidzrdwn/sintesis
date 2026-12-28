<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Job extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    /**
     * The table associated with the model.
     */
    protected $table = 'job_listings';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'title',
        'slug',
        'type',
        'status',
        'location',
        'description',
        'responsibilities',
        'requirements',
        'benefits',
        'duration',
        'deadline',
        'image',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'responsibilities' => 'array',
            'requirements' => 'array',
            'benefits' => 'array',
            'deadline' => 'date',
        ];
    }

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($job) {
            if (empty($job->slug)) {
                $job->slug = Str::slug($job->title);
            }
        });
    }

    /**
     * Type options for dropdown
     */
    public static function typeOptions(): array
    {
        return [
            'Remote' => 'Remote',
            'Hybrid' => 'Hybrid',
            'On-site' => 'On-site',
        ];
    }

    /**
     * Status options for dropdown
     */
    public static function statusOptions(): array
    {
        return [
            'open' => 'Terbuka',
            'closed' => 'Ditutup',
        ];
    }

    /**
     * Check if job is open
     */
    public function isOpen(): bool
    {
        return $this->status === 'open' && ! $this->isPastDeadline();
    }

    /**
     * Batas daftar bersifat inklusif: lowongan masih dibuka pada hari batas daftar.
     */
    public function isPastDeadline(): bool
    {
        return $this->deadline !== null && $this->deadline->lt(today());
    }

    /**
     * Check if job is closed
     */
    public function isClosed(): bool
    {
        return ! $this->isOpen();
    }

    /**
     * Scope for open jobs
     */
    public function scopeOpen($query)
    {
        return $query->where('status', 'open')
            ->where(fn ($q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', today()));
    }

    /**
     * Scope for closed jobs
     */
    public function scopeClosed($query)
    {
        return $query->where(fn ($q) => $q->where('status', 'closed')
            ->orWhereDate('deadline', '<', today()));
    }

    /**
     * Status yang berlaku bagi pelamar: gabungan status dari admin dan batas daftar.
     */
    public function getEffectiveStatusAttribute(): string
    {
        return $this->isOpen() ? 'open' : 'closed';
    }

    /**
     * Get status label in Indonesian
     */
    public function getStatusLabelAttribute(): string
    {
        return self::statusOptions()[$this->effective_status];
    }

    /**
     * Applicants for this job
     */
    public function applicants(): HasMany
    {
        return $this->hasMany(Applicant::class);
    }
}
