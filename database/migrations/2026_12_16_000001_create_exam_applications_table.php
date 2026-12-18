<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MAHASISWA > DBS
        // Pendaftaran ujian (berkas persyaratan) sebelum ujian dijadwalkan. Sengaja terpisah
        // dari exam_registrations, yang hanya berisi ujian nyata (terjadwal, dinilai, dan
        // disinkronkan dari Sintesys). exam_registration_id diisi saat keduanya dihubungkan.
        Schema::create('exam_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(); // mahasiswa
            $table->foreignId('exam_type_id')->constrained();
            $table->unsignedTinyInteger('application_order'); // pendaftaran ke-...
            $table->text('title')->nullable();
            $table->double('ipk')->nullable();
            $table->json('files')->nullable(); // {kode: {url, drive_file_id, uploaded_at}}
            $table->string('status', 20)->default('submitted');
            $table->foreignId('exam_registration_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'exam_type_id', 'application_order'], 'exam_applications_unique_user_type_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_applications');
    }
};
