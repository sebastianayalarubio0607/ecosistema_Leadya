<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Track which user grants came from a role so future role edits can be propagated safely.
        Schema::table('permission_user', function (Blueprint $table): void {
            $table->boolean('is_role_default')->default(false)->after('permission_id');
        });

        Schema::create('permission_user_denials', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'permission_id']);
        });

        // Existing grants that also belong to the user's current role are treated as inherited.
        DB::table('role_user as ru')
            ->join('permission_role as pr', 'pr.role_id', '=', 'ru.role_id')
            ->select(['ru.user_id', 'pr.permission_id'])
            ->orderBy('ru.user_id')
            ->chunk(500, function ($assignments): void {
                foreach ($assignments as $assignment) {
                    DB::table('permission_user')
                        ->where('user_id', $assignment->user_id)
                        ->where('permission_id', $assignment->permission_id)
                        ->update(['is_role_default' => true]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_user_denials');

        Schema::table('permission_user', function (Blueprint $table): void {
            $table->dropColumn('is_role_default');
        });
    }
};
