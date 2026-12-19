<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ThesisCheckRound extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'files' => 'array',
        'meta' => 'array',
        'results' => 'array',
        'revision_items' => 'array',
        'decided_at' => 'datetime',
    ];

    public function check(): BelongsTo
    {
        return $this->belongsTo(ThesisCheck::class, 'thesis_check_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
