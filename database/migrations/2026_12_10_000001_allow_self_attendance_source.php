<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Members can now check themselves in from the client portal,
     * so the source column must accept the "self" value.
     */
    public function up(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->string('source', 20)->default('reception')->change();
        });
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->enum('source', ['manual', 'reception', 'member_id', 'qr', 'biometric', 'api'])
                ->default('reception')
                ->change();
        });
    }
};
