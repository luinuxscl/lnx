<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->string('sam_max_mode')->nullable();
            $table->unsignedSmallInteger('sam_max_proposals_per_turn')->nullable();
            $table->unsignedSmallInteger('sam_max_writes_per_hour')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->dropColumn(['sam_max_mode', 'sam_max_proposals_per_turn', 'sam_max_writes_per_hour']);
        });
    }
};
