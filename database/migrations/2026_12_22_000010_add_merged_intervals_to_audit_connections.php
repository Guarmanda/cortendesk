<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_connections', function (Blueprint $table) {
            $table->json('merged_intervals')->nullable()->after('noted_at');
            $table->json('merged_log_ids')->nullable()->after('merged_intervals');
        });
    }

    public function down(): void
    {
        Schema::table('audit_connections', function (Blueprint $table) {
            $table->dropColumn(['merged_log_ids', 'merged_intervals']);
        });
    }
};
