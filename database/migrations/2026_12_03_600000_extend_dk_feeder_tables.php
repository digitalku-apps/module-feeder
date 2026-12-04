<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dk_feeder_map', function (Blueprint $table) {
            $table->string('scope', 40)->nullable()->after('local_id')->comment('E.g. the term a class belongs to; rows gone from their scope are removed from Feeder');
            $table->index(['entity', 'scope']);
        });
        Schema::table('dk_feeder_runs', function (Blueprint $table) {
            $table->string('mode', 10)->default('sync')->after('id')->comment('sync | check');
            $table->json('options')->nullable()->after('entities')->comment('period, only (retry of failed rows)');
        });
        // Feeder reference tables (agama, wilayah, jenis keluar, …) pulled on demand.
        Schema::create('dk_feeder_refs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->string('ref_id', 40);
            $table->string('name');
            $table->string('parent_id', 40)->nullable();
            $table->unsignedTinyInteger('level')->nullable();
            $table->unique(['kind', 'ref_id']);
            $table->index(['kind', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dk_feeder_refs');
        Schema::table('dk_feeder_runs', function (Blueprint $table) {
            $table->dropColumn(['mode', 'options']);
        });
        Schema::table('dk_feeder_map', function (Blueprint $table) {
            $table->dropIndex(['entity', 'scope']);
            $table->dropColumn('scope');
        });
    }
};
