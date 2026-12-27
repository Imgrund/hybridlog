<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ledger counts sessions as well as days: the briefing goes out once a
 * day, word of a session once per session, however many a day holds. The
 * schema builder has no partial index, hence the SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_sends', function (Blueprint $table) {
            $table->unsignedBigInteger('activity_id')->nullable();
            $table->dropUnique(['user_id', 'kind', 'date']);
        });

        DB::statement('create unique index push_sends_once_a_day on push_sends (user_id, kind, date) where activity_id is null');
        DB::statement('create unique index push_sends_once_a_session on push_sends (user_id, activity_id) where activity_id is not null');
    }

    public function down(): void
    {
        DB::table('push_sends')->whereNotNull('activity_id')->delete();
        DB::statement('drop index push_sends_once_a_day');
        DB::statement('drop index push_sends_once_a_session');

        Schema::table('push_sends', function (Blueprint $table) {
            $table->dropColumn('activity_id');
            $table->unique(['user_id', 'kind', 'date']);
        });
    }
};
