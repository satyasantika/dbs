<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExaminerUnavailability extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Berhalangan pada slot ini? slot_from kosong berarti sehari penuh.
     */
    public function covers(int $slot): bool
    {
        if ($this->slot_from === null) {
            return true;
        }

        return $this->slot_from <= $slot && $slot <= ($this->slot_to ?? $this->slot_from);
    }
}
