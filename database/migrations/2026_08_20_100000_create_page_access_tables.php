<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreatePageAccessTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('page_access_settings')) {
            Schema::create('page_access_settings', function (Blueprint $table) {
                $table->id();
                $table->string('page_slug', 100)->unique();
                $table->boolean('is_protected')->default(false);
                $table->string('password_hash')->nullable();
                $table->unsignedSmallInteger('session_timeout_minutes')->default(15);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('page_access_sessions')) {
            Schema::create('page_access_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('page_slug', 100);
                $table->string('session_token', 64)->unique();
                $table->boolean('is_locked')->default(false);
                $table->timestamp('last_activity_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'page_slug']);
                $table->index('page_slug');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }

        // Ship the defaults from the spec. Protection stays dormant until an
        // admin sets a password, so this cannot lock anyone out of a live site.
        foreach (['accounts', 'transactions'] as $slug) {
            $exists = DB::table('page_access_settings')->where('page_slug', $slug)->exists();

            if (!$exists) {
                DB::table('page_access_settings')->insert([
                    'page_slug'               => $slug,
                    'is_protected'            => 1,
                    'password_hash'           => null,
                    'session_timeout_minutes' => 15,
                    'created_at'              => now(),
                    'updated_at'              => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('page_access_sessions');
        Schema::dropIfExists('page_access_settings');
    }
}
