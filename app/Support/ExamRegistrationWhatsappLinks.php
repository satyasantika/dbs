<?php

namespace App\Support;

use App\Models\ExamRegistration;
use Illuminate\Support\Str;

class ExamRegistrationWhatsappLinks
{
    public static function phoneDigits(ExamRegistration $record): ?string
    {
        return ExamWhatsappMessageData::phoneDigits($record->student?->phone);
    }

    public static function simpleChatUrl(ExamRegistration $record): ?string
    {
        $phone = static::phoneDigits($record);

        return $phone ? 'https://wa.me/62' . $phone : null;
    }

    public static function inviteUrl(ExamRegistration $record): ?string
    {
        return static::inviteUrlFor(ExamWhatsappMessageData::fromRegistration($record));
    }

    public static function ralatUrl(ExamRegistration $record): ?string
    {
        return static::ralatUrlFor(ExamWhatsappMessageData::fromRegistration($record));
    }

    public static function inviteMessage(ExamRegistration $record): string
    {
        return static::inviteMessageFor(ExamWhatsappMessageData::fromRegistration($record));
    }

    public static function ralatMessage(ExamRegistration $record): string
    {
        return static::ralatMessageFor(ExamWhatsappMessageData::fromRegistration($record));
    }

    public static function inviteUrlFor(ExamWhatsappMessageData $data): ?string
    {
        return $data->phone
            ? 'https://api.whatsapp.com/send/?phone=62' . $data->phone . '&text=' . rawurlencode(static::inviteMessageFor($data))
            : null;
    }

    public static function ralatUrlFor(ExamWhatsappMessageData $data): ?string
    {
        return $data->phone
            ? 'https://api.whatsapp.com/send/?phone=62' . $data->phone . '&text=' . rawurlencode(static::ralatMessageFor($data))
            : null;
    }

    public static function inviteMessageFor(ExamWhatsappMessageData $data): string
    {
        $examType   = $data->examTypeName;
        $name       = static::properName($data->studentName);
        $examLower  = mb_strtolower($examType);
        $mode       = static::examModeLabel($data);
        $date       = static::formatDateInvite($data);
        $time       = $data->timeLabel;

        $text = "*INFORMASI Pelaksanaan Ujian {$examType}*\n\n"
            . "Saudara *{$name}*,\n"
            . "Kami telah menjadwalkan Anda untuk melaksanakan *ujian {$examLower}* secara *{$mode}* "
            . "pada hari *{$date}* pukul *{$time} WIB*.\n"
            . "Detail jadwal ujian selengkapnya tautan berikut.\n"
            . static::defaultScheduleLink() . "\n\n"
            . "Sebelum mengumpulkan berkas ujian di meja penguji, kami sarankan Saudara melakukan konfirmasi "
            . "ke dosen penguji terlebih dahulu, apakah penguji memerlukan hasil cetakannya atau cukup dengan "
            . "file ujian yang sudah diupload saat registrasi sebelumnya.\n\n"
            . "Anda *wajib hadir* di kampus dari pukul 07.00 hingga waktu akhir sesuai jadwal. "
            . "Daftar hadir ujian (di jurusan) *WAJIB* ditandatangani sebelum memasuki ruang ujian.\n\n"
            . "Demikian informasi ini Kami sampaikan. Atas perhatian Anda, Kami ucapkan terima kasih.\n"
            . "(ttd.) *Kajur Pendidikan Matematika*";

        return $text . static::onlineAppendix($data);
    }

    public static function ralatMessageFor(ExamWhatsappMessageData $data): string
    {
        $examType = $data->examTypeName;
        $name     = static::properName($data->studentName);
        $mode     = static::examModeLabel($data);
        $date     = static::formatDateRalat($data);
        $time     = $data->timeLabel;
        $schedule = static::scheduleLinkForRalat($data);

        $text = "*RALAT Jadwal Ujian {$examType}*\n\n"
            . "Saudara *{$name}*,\n"
            . "Kami informasikan bahwa jadwal ujian Anda telah diubah ke hari *{$date} pukul {$time} WIB* "
            . "dilaksanakan *secara {$mode}*, karena harus menyesuaikan kembali dengan jadwal para penguji.\n"
            . "Kepastian jadwal ujian selengkapnya dilampirkan pada tautan berikut.\n"
            . $schedule . "\n\n"
            . "Mohon segera menyesuaikan dengan perubahan jadwal ini.\n\n"
            . "Demikian informasi ini Kami sampaikan. Atas perhatian Anda, Kami ucapkan terima kasih.\n"
            . "(ttd.) *Kajur Pendidikan Matematika*";

        return $text . static::onlineAppendix($data);
    }

    protected static function properName(?string $name): string
    {
        return Str::title(mb_strtolower(trim($name ?? '')));
    }

    protected static function examModeLabel(ExamWhatsappMessageData $data): string
    {
        return $data->online
            ? 'DARING (link ujian di bawah pesan ini)'
            : 'LURING';
    }

    protected static function formatDateInvite(ExamWhatsappMessageData $data): string
    {
        if (!$data->date) {
            return '—';
        }

        return $data->date->locale('id')->isoFormat('dddd (D MMMM YYYY)');
    }

    protected static function formatDateRalat(ExamWhatsappMessageData $data): string
    {
        if (!$data->date) {
            return '—';
        }

        return $data->date->locale('id')->isoFormat('dddd, D MMMM YYYY');
    }

    protected static function defaultScheduleLink(): string
    {
        return config('app.exam_schedule_link_default', 'https://supportfkip.unsil.ac.id/dbsmatematika');
    }

    protected static function scheduleLinkForRalat(ExamWhatsappMessageData $data): string
    {
        if (filled($data->scheduleLink)) {
            return trim((string) $data->scheduleLink);
        }

        return static::defaultScheduleLink();
    }

    protected static function onlineAppendix(ExamWhatsappMessageData $data): string
    {
        if (!$data->online) {
            return '';
        }

        $parts = array_filter([
            filled($data->onlineUser) ? 'meeting id: ' . $data->onlineUser : null,
            filled($data->onlinePassword) ? 'passcode: ' . $data->onlinePassword : null,
            'link_zoom: ' . $data->onlineLink,
        ]);

        return $parts !== [] ? "\n" . implode("\n", $parts) : '';
    }
}
