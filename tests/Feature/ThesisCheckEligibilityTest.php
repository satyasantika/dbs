<?php

namespace Tests\Feature;

use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Thesis\ThesisCheckEligibility;
use App\Support\StudentGeneration;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ThesisCheckEligibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function student(string $username = '202151001'): User
    {
        return User::factory()->create(['username' => $username])->assignRole('mahasiswa');
    }

    protected function register(User $student, string $code, ?string $date, bool $pass = false): ExamRegistration
    {
        return ExamRegistration::factory()
            ->forStudent($student)
            ->forExamType(ExamType::where('code', $code)->firstOrFail())
            ->withoutSync()
            ->create(['exam_date' => $date, 'pass_exam' => $pass]);
    }

    protected function eligible(User $student): bool
    {
        return app(ThesisCheckEligibility::class)->isEligible($student);
    }

    public function test_generation_parsing(): void
    {
        $this->assertSame(2021, StudentGeneration::fromUsername('202151001'));
        $this->assertSame(2022, StudentGeneration::fromUsername('227001'));
        $this->assertSame((int) date('Y'), StudentGeneration::fromUsername(null));
    }

    public function test_eligible_after_semhas_date_passed(): void
    {
        $student = $this->student();
        $this->register($student, 'semhas', '2026-12-18');

        $this->assertTrue($this->eligible($student));
    }

    public function test_not_eligible_when_semhas_is_today_or_future(): void
    {
        $student = $this->student();
        $this->register($student, 'semhas', '2026-12-19');
        $this->assertFalse($this->eligible($student));

        $other = $this->student('202151002');
        $this->register($other, 'semhas', '2026-12-25');
        $this->assertFalse($this->eligible($other));
    }

    public function test_not_eligible_without_semhas(): void
    {
        $this->assertFalse($this->eligible($this->student()));
    }

    public function test_sempro_does_not_count(): void
    {
        $student = $this->student();
        $this->register($student, 'sempro', '2026-12-01');
        $this->register($student, 'skripsi', '2026-12-02');

        $this->assertFalse($this->eligible($student));
    }

    public function test_generation_2019_excluded_2020_included(): void
    {
        $old = $this->student('192000001');
        $this->register($old, 'semhas', '2026-12-01');
        $this->assertFalse($this->eligible($old));

        $new = $this->student('202000001');
        $this->register($new, 'semhas', '2026-12-01');
        $this->assertTrue($this->eligible($new));
    }

    public function test_pass_exam_value_is_ignored(): void
    {
        $passed = $this->student('202151001');
        $this->register($passed, 'semhas', '2026-12-01', true);

        $failed = $this->student('202151002');
        $this->register($failed, 'semhas', '2026-12-01', false);

        $this->assertTrue($this->eligible($passed));
        $this->assertTrue($this->eligible($failed));
    }
}
