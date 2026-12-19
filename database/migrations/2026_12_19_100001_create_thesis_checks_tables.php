<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MAHASISWA > DBS
        // Pemeriksaan similaritas dan publikasi: satu pemeriksaan per mahasiswa per jenis,
        // dengan ronde pengajuan, jejak peristiwa, dan surat keterangan.
        Schema::create('thesis_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('status', 30)->default('diajukan');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->json('base_path')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'kind']);
        });

        Schema::create('thesis_check_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thesis_check_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('round');
            $table->json('files')->nullable(); // {kode: {url, drive_file_id, uploaded_at}}
            $table->json('meta')->nullable();
            $table->json('results')->nullable(); // {bab_1: persen, ...}
            $table->string('decision', 20)->nullable(); // met | revision
            $table->text('note')->nullable();
            $table->json('revision_items')->nullable(); // kode => catatan
            $table->string('revision_token', 64)->nullable()->unique();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['thesis_check_id', 'round']);
        });

        Schema::create('thesis_check_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thesis_check_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('round_id')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('clearance_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thesis_check_id')->constrained()->cascadeOnDelete();
            $table->foreignId('round_id')->constrained('thesis_check_rounds')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('number');
            $table->string('full_number');
            $table->string('token', 64)->unique();
            $table->json('snapshot');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['kind', 'year', 'number']);
        });

        Schema::create('thesis_letter_counters', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['kind', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('thesis_letter_counters');
        Schema::dropIfExists('clearance_letters');
        Schema::dropIfExists('thesis_check_events');
        Schema::dropIfExists('thesis_check_rounds');
        Schema::dropIfExists('thesis_checks');
    }
};
