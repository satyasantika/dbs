<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rencana jadwal ujian milik pendaftaran. Kolom tetap ada setelah pendaftaran
        // dihubungkan ke exam_registrations (tidak pernah dihapus); rencana aktif = plan_date
        // terisi dan exam_registration_id masih kosong.
        Schema::table('exam_applications', function (Blueprint $table) {
            $table->date('plan_date')->nullable();
            $table->unsignedTinyInteger('plan_slot')->nullable();
            $table->string('plan_room')->nullable();
            $table->text('plan_online_link')->nullable();
            $table->string('plan_online_user')->nullable();
            $table->string('plan_online_password')->nullable();
            foreach (['plan_examiner1_id', 'plan_examiner2_id', 'plan_examiner3_id', 'plan_guide1_id', 'plan_guide2_id'] as $column) {
                $table->foreignId($column)->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('exam_applications', function (Blueprint $table) {
            foreach (['plan_examiner1_id', 'plan_examiner2_id', 'plan_examiner3_id', 'plan_guide1_id', 'plan_guide2_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn(['plan_date', 'plan_slot', 'plan_room', 'plan_online_link', 'plan_online_user', 'plan_online_password']);
        });
    }
};
