<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = config('permission.table_names.roles', 'roles');

        Schema::table($tableName, function (Blueprint $table): void {
            $table->string('template')->nullable();
            $table->string('template_state')->nullable();
        });

        Schema::create('retired_role_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retired_role_templates');

        $tableName = config('permission.table_names.roles', 'roles');

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropColumn(['template', 'template_state']);
        });
    }
};
