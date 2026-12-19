<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengajuan berhalangan dosen. slot_from/slot_to kosong = sehari penuh.
        Schema::create('examiner_unavailabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('slot_from')->nullable();
            $table->unsignedTinyInteger('slot_to')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examiner_unavailabilities');
    }
};
