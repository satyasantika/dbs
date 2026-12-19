<?php

namespace App\Support;

class ExamSlots
{
    /**
     * @return array<int, array{start: string, end: string, label: string}>
     */
    public static function all(): array
    {
        $slots = [];

        foreach (array_values(config('exam_schedule.slots', [])) as $index => [$start, $end]) {
            $slots[$index + 1] = [
                'start' => $start,
                'end' => $end,
                'label' => str_replace(':', '.', $start).' - '.str_replace(':', '.', $end),
            ];
        }

        return $slots;
    }

    public static function label(int $slot): string
    {
        return self::all()[$slot]['label'] ?? '';
    }

    /**
     * Nomor slot yang memuat jam (start <= jam < end); null bila di luar semua slot.
     */
    public static function slotForTime(?string $time): ?int
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        $minute = self::toMinutes($time);

        if ($minute === null) {
            return null;
        }

        foreach (self::all() as $number => $slot) {
            if ($minute >= self::toMinutes($slot['start']) && $minute < self::toMinutes($slot['end'])) {
                return $number;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public static function rooms(): array
    {
        return array_map('strval', array_values(config('exam_schedule.rooms', [])));
    }

    public static function freshHours(): int
    {
        return (int) config('exam_schedule.fresh_hours', 24);
    }

    private static function toMinutes(string $time): ?int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})/', trim($time), $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }
}
