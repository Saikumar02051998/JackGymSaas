<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->boolean('auto_checked_out')->default(false);
            $table->string('check_out_source', 20)->nullable();
        });

        Schema::table('staff_attendance', function (Blueprint $table) {
            $table->boolean('auto_checked_out')->default(false);
            $table->string('check_out_source', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->dropColumn(['auto_checked_out', 'check_out_source']);
        });

        Schema::table('staff_attendance', function (Blueprint $table) {
            $table->dropColumn(['auto_checked_out', 'check_out_source']);
        });
    }
};
