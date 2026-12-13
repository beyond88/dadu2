<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AddUsernameToUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('username', 50)->nullable()->unique()->after('email');
            });
        }

        $this->backfillUsernames();
        $this->assignSuperAdminUsername('AR');
    }

    /**
     * Give every existing user a username so nobody loses access.
     * Derived from the email local part, suffixed when it collides.
     *
     * @return void
     */
    private function backfillUsernames()
    {
        $taken = DB::table('users')->whereNotNull('username')->pluck('username')
            ->map(function ($username) {
                return Str::lower($username);
            })->all();
        $taken = array_flip($taken);

        DB::table('users')->whereNull('username')->orderBy('id')->get(['id', 'email'])
            ->each(function ($user) use (&$taken) {
                $base = Str::slug(Str::before((string) $user->email, '@'), '_');
                $base = $base !== '' ? Str::limit($base, 40, '') : 'user_' . $user->id;

                $username = $base;
                $suffix = 1;
                while (isset($taken[Str::lower($username)])) {
                    $username = $base . $suffix++;
                }

                DB::table('users')->where('id', $user->id)->update(['username' => $username]);
                $taken[Str::lower($username)] = true;
            });
    }

    /**
     * Hand the requested username to the Super Admin, unless someone already holds it.
     *
     * @param  string $username
     * @return void
     */
    private function assignSuperAdminUsername($username)
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('model_has_roles')) {
            return;
        }

        $holderId = DB::table('users')->where('username', $username)->value('id');

        $superAdminId = DB::table('users')
            ->join('model_has_roles', function ($join) {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', '=', 'App\Models\User');
            })
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Super Admin')
            ->orderBy('users.id')
            ->value('users.id');

        if (!$superAdminId || $holderId == $superAdminId) {
            return;
        }

        // Someone else already owns it -- leave both rows alone rather than break a live login.
        if ($holderId) {
            return;
        }

        DB::table('users')->where('id', $superAdminId)->update(['username' => $username]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['username']);
                $table->dropColumn('username');
            });
        }
    }
}
