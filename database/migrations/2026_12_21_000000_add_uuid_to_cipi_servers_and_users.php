<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A server and an account are named by a UUID wherever the panel shows them
 * — the address of a server's page, the calls of a page (5.2.0) — and no
 * longer by the number they have in the database: /server/1, /server/2 told
 * how many there are, and which came first. The number stays the key every
 * table joins on; nothing that points at a server or an account changes.
 * Every row there is gets its UUID here; a new one gets it as it is made.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['cipi_servers', 'users'] as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'uuid')) {
                continue;
            }
            Schema::table($table, fn (Blueprint $t) => $t->uuid('uuid')->nullable()->unique());
            DB::table($table)->whereNull('uuid')->orderBy('id')->select('id')->chunkById(500, function ($rows) use ($table) {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update(['uuid' => (string) Str::uuid()]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['cipi_servers', 'users'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'uuid')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropUnique(['uuid']);
                    $t->dropColumn('uuid');
                });
            }
        }
    }
};
