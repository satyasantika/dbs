<?php

namespace Tests\Unit;

use App\Support\ExamSlots;
use Tests\TestCase;

class ExamSlotsTest extends TestCase
{
    public function test_all_returns_eight_slots_with_labels(): void
    {
        $slots = ExamSlots::all();

        $this->assertCount(8, $slots);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_keys($slots));
        $this->assertSame('07.00 - 08.00', $slots[1]['label']);
        $this->assertSame('15.00 - 16.00', $slots[8]['label']);
        $this->assertSame('07:00', $slots[1]['start']);
        $this->assertSame('16:00', $slots[8]['end']);
    }

    public function test_label_returns_label_of_slot(): void
    {
        $this->assertSame('08.05 - 09.05', ExamSlots::label(2));
    }

    public function test_slot_for_time_matches_start_inclusive_end_exclusive(): void
    {
        $this->assertSame(2, ExamSlots::slotForTime('08:05:00'));
        $this->assertSame(2, ExamSlots::slotForTime('09:04:59'));
        $this->assertSame(1, ExamSlots::slotForTime('07:00:00'));
        $this->assertSame(8, ExamSlots::slotForTime('15:30'));
    }

    public function test_slot_for_time_is_null_outside_slots(): void
    {
        $this->assertNull(ExamSlots::slotForTime('08:00:00'));
        $this->assertNull(ExamSlots::slotForTime('12:20:00'));
        $this->assertNull(ExamSlots::slotForTime('16:00:00'));
        $this->assertNull(ExamSlots::slotForTime(null));
        $this->assertNull(ExamSlots::slotForTime(''));
    }

    public function test_rooms_and_fresh_hours(): void
    {
        $this->assertSame(['1', '2', '3', '4'], ExamSlots::rooms());
        $this->assertSame(24, ExamSlots::freshHours());
    }
}
