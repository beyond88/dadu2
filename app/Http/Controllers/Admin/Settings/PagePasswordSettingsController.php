<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Models\PageAccessSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * PagePasswordSettingsController
 *
 * Admin-only management of page level password protection: which pages are
 * gated, the shared page password, and the idle timeout.
 */
class PagePasswordSettingsController extends Controller
{
    /**
     * __construct
     *
     * @return void
     */
    public function __construct()
    {
        // Admin-only, matching the Super Admin gate used by the database module.
        $this->middleware(function ($request, $next) {
            $user = auth()->user();

            if (!$user || !$user->hasRole('Super Admin')) {
                abort(403, __('custom.page_password_access_denied'));
            }

            return $next($request);
        });
    }

    /**
     * pagePasswordSettings
     *
     * @return \Illuminate\View\View
     */
    public function pagePasswordSettings()
    {
        $availablePages = PageAccessSetting::availablePages();
        $settings = PageAccessSetting::all()->keyBy('page_slug');

        $protectedPages = $settings->filter(function ($setting) {
            return $setting->is_protected;
        })->keys()->all();

        $timeout = optional($settings->first())->session_timeout_seconds;
        $timeout = PageAccessSetting::clampTimeout($timeout ?: PageAccessSetting::DEFAULT_TIMEOUT_SECONDS);

        set_page_meta(__('custom.page_password_settings'));

        return view('admin.system_settings.page_password', [
            'availablePages' => $availablePages,
            'protectedPages' => $protectedPages,
            'timeout'        => $timeout,
            'hasPassword'    => PageAccessSetting::hasPasswordSet(),
        ]);
    }

    /**
     * Store the selected pages and idle timeout.
     *
     * @param  \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateProtectedPages(Request $request)
    {
        $available = PageAccessSetting::availablePages();

        $request->validate([
            'pages'                   => 'nullable|array',
            'pages.*'                 => 'string|in:' . implode(',', array_keys($available)),
            'session_timeout_seconds' => 'required|integer|min:' . PageAccessSetting::MIN_TIMEOUT_SECONDS
                . '|max:' . PageAccessSetting::MAX_TIMEOUT_SECONDS,
        ]);

        $selected = (array) $request->input('pages', []);
        $timeout = PageAccessSetting::clampTimeout($request->input('session_timeout_seconds'));
        $passwordHash = PageAccessSetting::currentPasswordHash();

        DB::transaction(function () use ($available, $selected, $timeout, $passwordHash) {
            foreach (array_keys($available) as $slug) {
                PageAccessSetting::updateOrCreate(
                    ['page_slug' => $slug],
                    [
                        'is_protected'            => in_array($slug, $selected, true),
                        'password_hash'           => $passwordHash,
                        'session_timeout_seconds' => $timeout,
                    ]
                );
            }
        });

        // Any change to the gate invalidates the unlocks that were granted
        // under the old rules.
        pageAccessSessionManager()->clearForPage(array_keys($available));

        flash(__('custom.page_password_settings_updated'))->success();

        return redirect()->back();
    }

    /**
     * Set the page password for the first time, or change an existing one.
     *
     * @param  \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updatePagePassword(Request $request)
    {
        $hasPassword = PageAccessSetting::hasPasswordSet();

        $request->validate([
            'current_password' => ($hasPassword ? 'required' : 'nullable') . '|string',
            'password'         => 'required|string|min:6|confirmed',
        ]);

        if ($hasPassword && !Hash::check($request->current_password, PageAccessSetting::currentPasswordHash())) {
            throw ValidationException::withMessages([
                'current_password' => __('custom.current_page_password_incorrect'),
            ]);
        }

        $hash = Hash::make($request->password);

        DB::transaction(function () use ($hash) {
            // Keep every row in step: the page password is shared across pages.
            foreach (PageAccessSetting::all() as $setting) {
                $setting->forceFill(['password_hash' => $hash])->save();
            }
        });

        pageAccessSessionManager()->clearForPage(
            PageAccessSetting::query()->pluck('page_slug')->all()
        );

        flash(__('custom.page_password_updated'))->success();

        return redirect()->back();
    }
}
