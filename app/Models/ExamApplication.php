<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamApplication extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'files' => 'array',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function examType(): BelongsTo
    {
        return $this->belongsTo(ExamType::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(ExamRegistration::class, 'exam_registration_id');
    }

    /**
     * Sudah menjadi ujian: dihubungkan oleh ExamApplicationLinker saat ujian dibuat.
     */
    public function isScheduled(): bool
    {
        return $this->exam_registration_id !== null;
    }

    /**
     * Rencana jadwal yang belum menjadi ujian nyata.
     */
    public function scopeWithActivePlan(Builder $query): Builder
    {
        return $query->whereNotNull('plan_date')->whereNull('exam_registration_id');
    }
}
