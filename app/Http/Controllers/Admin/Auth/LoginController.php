<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Models\Customer;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class LoginController extends Controller
{
    /**
     * login
     *
     * @return void
     */
    public function login()
    {
        return view('admin.auth.login');
    }

    /**
     * loginSubmit
     *
     * @param  mixed $request
     * @return void
     */
    public function loginSubmit(Request $request)
    {
        // The form posts `username` now, but older clients/bookmarks may still post `email`.
        $request->merge(['username' => $request->input('username', $request->input('email'))]);

        $this->validate($request, [
            'username' => 'required|string', 'password' => 'required',
        ]);

        $login = trim($request->username);
        $remember = $request->has('remember');
        $credentials = array('email' => $login, 'password' => $request->password);

        if ($this->attemptByUsername($login, $request->password, $remember)
            || auth()->attempt($credentials, $remember)) {
            // Admin user
            // if (auth()->user()->user_type == User::USER_TYPE_SYSTEM_ADMIN) {
            return  redirect()->route('admin.dashboard');
            // }

            return redirect('/');
        }
        elseif (auth()->guard('customer')->attempt($credentials, $remember)) {
            // Customer user
            if(auth()->guard('customer')->user()->is_verified == Customer::STATUS_VERIFIED && auth()->guard('customer')->user()->status == Customer::STATUS_ACTIVE) {
                return  redirect()->route('customer.dashboard');
            }else{
                flash(__('custom.your_account_is_not_verified'))->error();
                Auth::guard('customer')->logout();
                return redirect()->route('customer.auth.login');
            }
        }
        return redirect('/admin/login')
            ->withInput($request->only('username', 'remember'))
            ->withErrors([
                'username' => 'Incorrect username or password',
            ]);
    }

    /**
     * attemptByUsername
     *
     * Skipped when the username column is not migrated yet, so a deploy that
     * lands before the migration keeps email login working instead of erroring.
     *
     * @param  string $login
     * @param  string $password
     * @param  bool $remember
     * @return bool
     */
    private function attemptByUsername($login, $password, $remember)
    {
        static $hasUsernameColumn = null;

        if ($hasUsernameColumn === null) {
            $hasUsernameColumn = Schema::hasColumn('users', 'username');
        }

        if (!$hasUsernameColumn) {
            return false;
        }

        return auth()->attempt(array('username' => $login, 'password' => $password), $remember);
    }

    /**
     * logout
     *
     * @param  mixed $request
     * @return void
     */
    public function logout(Request $request)
    {
        // Page unlocks must not survive the session that earned them.
        if (auth()->check() && pageAccessTablesReady()) {
            pageAccessSessionManager()->clearForUser(auth()->id());
        }

        Auth::logout();

        return redirect('/admin/login');
    }
}
