<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The idle timeout was stored in whole minutes, which cannot express the 30
 * second minimum the page lock now allows. Switches the column to seconds and
 * carries the existing values over.
 */
class ChangePageAccessTimeoutToSeconds extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('page_access_settings')) {
            return;
        }

        if (!Schema::hasColumn('page_access_settings', 'session_timeout_seconds')) {
            Schema::table('page_access_settings', function (Blueprint $table) {
                $table->unsignedInteger('session_timeout_seconds')->default(900)->after('password_hash');
            });
        }

        if (Schema::hasColumn('page_access_settings', 'session_timeout_minutes')) {
            DB::table('page_access_settings')->update([
                'session_timeout_seconds' => DB::raw('session_timeout_minutes * 60'),
            ]);

            Schema::table('page_access_settings', function (Blueprint $table) {
                $table->dropColumn('session_timeout_minutes');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('page_access_settings')) {
            return;
        }

        if (!Schema::hasColumn('page_access_settings', 'session_timeout_minutes')) {
            Schema::table('page_access_settings', function (Blueprint $table) {
                $table->unsignedSmallInteger('session_timeout_minutes')->default(15)->after('password_hash');
            });
        }

        // Sub-minute timeouts cannot survive the round trip, so they floor at 1.
        DB::table('page_access_settings')->update([
            'session_timeout_minutes' => DB::raw('greatest(1, floor(session_timeout_seconds / 60))'),
        ]);

        Schema::table('page_access_settings', function (Blueprint $table) {
            $table->dropColumn('session_timeout_seconds');
        });
    }
}
