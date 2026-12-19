<?php

namespace App\Models;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ThesisCheck extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'kind' => ThesisCheckKind::class,
        'status' => ThesisCheckStatus::class,
        'base_path' => 'array',
        'assignee_id' => 'integer',
        'assigned_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(ThesisCheckRound::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ThesisCheckEvent::class);
    }

    public function latestRound(): HasOne
    {
        return $this->hasOne(ThesisCheckRound::class)->ofMany('round', 'max');
    }

    public function letters(): HasMany
    {
        return $this->hasMany(ClearanceLetter::class);
    }

    public function activeLetter(): HasOne
    {
        return $this->hasOne(ClearanceLetter::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereNull('revoked_at'));
    }

    /** Berkas terbaru dengan kode itu dari ronde mana pun: {url, drive_file_id, uploaded_at}. */
    public function effectiveFile(string $code): ?array
    {
        foreach ($this->rounds()->orderByDesc('round')->get() as $round) {
            $entry = ($round->files ?? [])[$code] ?? null;
            if ($entry !== null) {
                return $entry;
            }
        }

        return null;
    }

    /** @return array<int, float> persentase bab terbaru dari ronde mana pun, kunci 1..5 */
    public function effectivePercentages(): array
    {
        $out = [];
        foreach ($this->rounds()->orderByDesc('round')->get() as $round) {
            foreach (range(1, 5) as $k) {
                $value = ($round->results ?? [])["bab_$k"] ?? null;
                if (! isset($out[$k]) && $value !== null) {
                    $out[$k] = (float) $value;
                }
            }
        }
        ksort($out);

        return $out;
    }
}
