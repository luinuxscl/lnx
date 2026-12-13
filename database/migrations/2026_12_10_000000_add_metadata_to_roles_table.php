<?php

use App\Enums\Role as RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = config('permission.table_names.roles', 'roles');

        Schema::table($tableName, function (Blueprint $table): void {
            $table->boolean('is_system')->default(false);
            $table->string('label')->nullable();
            $table->text('description')->nullable();
        });

        DB::table($tableName)
            ->whereIn('name', [RoleEnum::Root->value, RoleEnum::Admin->value])
            ->update(['is_system' => true]);
    }

    public function down(): void
    {
        $tableName = config('permission.table_names.roles', 'roles');

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropColumn(['is_system', 'label', 'description']);
        });
    }
};
