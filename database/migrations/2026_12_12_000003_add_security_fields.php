<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('gym_id')->nullable()->after('user_id');
            $table->index(['gym_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email_otp_hash', 64)->nullable()->after('email_otp');
            $table->unsignedTinyInteger('email_otp_attempts')->default(0)->after('email_otp_hash');
        });

        // Old codes were stored as plain text. Drop them instead of keeping them.
        DB::table('users')->whereNotNull('email_otp')->update(['email_otp' => null]);

        DB::table('audit_logs')->whereNull('gym_id')->orderBy('id')->chunkById(500, function ($logs) {
            foreach ($logs as $log) {
                $gymId = DB::table('users')->where('id', $log->user_id)->value('gym_id');

                if ($gymId) {
                    DB::table('audit_logs')->where('id', $log->id)->update(['gym_id' => $gymId]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_otp_hash', 'email_otp_attempts']);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['gym_id', 'created_at']);
            $table->dropColumn('gym_id');
        });
    }
};
