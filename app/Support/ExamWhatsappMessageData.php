<?php

namespace App\Support;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use Carbon\Carbon;

/**
 * Isi pesan WhatsApp undangan/ralat, lepas dari sumbernya: ujian resmi atau rencana jadwal.
 */
final class ExamWhatsappMessageData
{
    public function __construct(
        public readonly string $studentName,
        public readonly string $examTypeName,
        public readonly ?Carbon $date,
        public readonly string $timeLabel,
        public readonly bool $online,
        public readonly ?string $phone,
        public readonly ?string $scheduleLink,
        public readonly ?string $onlineLink,
        public readonly ?string $onlineUser,
        public readonly ?string $onlinePassword,
    ) {}

    public static function fromRegistration(ExamRegistration $record): self
    {
        $record->loadMissing(['student', 'examtype']);

        return new self(
            studentName: (string) ($record->student?->name ?? ''),
            examTypeName: $record->examtype?->name ?? 'Ujian',
            date: $record->exam_date,
            timeLabel: $record->exam_time ? Carbon::parse($record->exam_time)->format('H:i') : '—',
            online: filled($record->online_link),
            phone: self::phoneDigits($record->student?->phone),
            scheduleLink: $record->schedule_link,
            onlineLink: $record->online_link,
            onlineUser: $record->online_user,
            onlinePassword: $record->online_password,
        );
    }

    public static function fromPlan(ExamApplication $plan): self
    {
        $plan->loadMissing(['student', 'examType']);

        $slotLabel = $plan->plan_slot !== null ? ExamSlots::label((int) $plan->plan_slot) : '';

        return new self(
            studentName: (string) ($plan->student?->name ?? ''),
            examTypeName: $plan->examType?->name ?? 'Ujian',
            date: $plan->plan_date ? Carbon::parse($plan->plan_date) : null,
            timeLabel: $slotLabel !== '' ? $slotLabel : '—',
            online: filled($plan->plan_online_link),
            phone: self::phoneDigits($plan->student?->phone),
            scheduleLink: null,
            onlineLink: $plan->plan_online_link,
            onlineUser: $plan->plan_online_user,
            onlinePassword: $plan->plan_online_password,
        );
    }

    /**
     * Nomor tanpa karakter bukan angka dan tanpa 0 di depan; null bila kosong.
     */
    public static function phoneDigits(?string $phone): ?string
    {
        $digits = ltrim(preg_replace('/\D/', '', (string) $phone), '0');

        return $digits !== '' ? $digits : null;
    }
}
