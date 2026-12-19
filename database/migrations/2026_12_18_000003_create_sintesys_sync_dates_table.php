<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan kesegaran: kapan jadwal Sintesys untuk suatu tanggal terakhir disinkronkan.
        Schema::create('sintesys_sync_dates', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->timestamp('synced_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sintesys_sync_dates');
    }
};
