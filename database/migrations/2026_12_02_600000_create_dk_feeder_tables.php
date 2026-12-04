<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feeder IDs per local record (e.g. mahasiswa 12 → id_mahasiswa + id_registrasi_mahasiswa).
        Schema::create('dk_feeder_map', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 40);
            $table->string('local_id', 64);
            $table->json('ids')->nullable();
            $table->string('hash', 64)->nullable()->comment('Fingerprint of the data last sent; unchanged records are skipped');
            $table->string('status', 10)->default('ok')->comment('ok | error');
            $table->text('message')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['entity', 'local_id']);
        });

        Schema::create('dk_feeder_runs', function (Blueprint $table) {
            $table->id();
            $table->json('entities');
            $table->boolean('dry_run')->default(false);
            $table->string('status', 20)->default('antre')->index()->comment('antre | berjalan | selesai | gagal');
            $table->string('current', 40)->nullable();
            $table->unsignedInteger('ok')->default(0);
            $table->unsignedInteger('error')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->text('message')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('dk_feeder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('dk_feeder_runs')->cascadeOnDelete();
            $table->string('entity', 40);
            $table->string('local_id', 64)->nullable();
            $table->string('label')->nullable();
            $table->string('status', 10)->comment('ok | error | skip | dry');
            $table->text('message')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['run_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dk_feeder_logs');
        Schema::dropIfExists('dk_feeder_runs');
        Schema::dropIfExists('dk_feeder_map');
    }
};
