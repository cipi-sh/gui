<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'two_factor_last_step')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            // Time step (30 s counter) of the last authenticator code taken: the same code is not good twice.
            $table->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_confirmed_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_last_step')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('two_factor_last_step'));
        }
    }
};
