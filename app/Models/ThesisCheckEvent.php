<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ThesisCheckEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $event) {
            $event->created_at ??= now();
        });
    }

    /** @var array<string, string> */
    private const TYPE_LABELS = [
        'submitted' => 'Berkas diajukan',
        'assigned' => 'Ditugaskan',
        'reassigned' => 'Dipindahtugaskan',
        'met_declared' => 'Dinyatakan memenuhi',
        'revision_requested' => 'Revisi diminta',
        'returned' => 'Dikembalikan ke pemeriksaan',
        'letter_issued' => 'Surat diterbitkan',
        'letter_revoked' => 'Surat dicabut',
        'notified' => 'Pemberitahuan dikirim',
    ];

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? (string) $this->type;
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(ThesisCheck::class, 'thesis_check_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(ThesisCheckRound::class, 'round_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
