<?php

namespace App\Models;

use App\Enums\ThesisCheckKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClearanceLetter extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'kind' => ThesisCheckKind::class,
        'snapshot' => 'array',
        'issued_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function check(): BelongsTo
    {
        return $this->belongsTo(ThesisCheck::class, 'thesis_check_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(ThesisCheckRound::class, 'round_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
