<?php

namespace App\Services\Thesis;

use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Mencatat bahwa petugas membagikan pemberitahuan lewat WhatsApp. Tidak mengubah status. */
class ThesisCheckNotifier
{
    public function record(ThesisCheck $check, User $by, string $what): void
    {
        if (! in_array($what, ['surat', 'revisi'], true)) {
            throw new InvalidArgumentException("Jenis pemberitahuan tidak dikenal: {$what}");
        }

        if ($what === 'revisi' && $by->id !== $check->assignee_id) {
            throw ValidationException::withMessages(['notif' => 'Hanya anggota yang ditugaskan yang dapat membagikan permintaan revisi.']);
        }
        if ($what === 'surat' && ! $by->can('issue thesis letters')) {
            throw ValidationException::withMessages(['notif' => 'Anda tidak berwenang membagikan surat.']);
        }

        $roundId = $what === 'surat'
            ? ($check->activeLetter()->first()?->round_id ?? $check->latestRound()->first()?->id)
            : $check->latestRound()->first()?->id;

        ThesisCheckEvent::create([
            'thesis_check_id' => $check->id,
            'round_id' => $roundId,
            'actor_id' => $by->id,
            'type' => 'notified',
            'from_status' => $check->status->value,
            'to_status' => $check->status->value,
            'note' => $what,
            'created_at' => now(),
        ]);
    }
}
