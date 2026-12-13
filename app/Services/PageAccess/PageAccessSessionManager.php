<?php

namespace App\Services\PageAccess;

use App\Models\PageAccessSession;
use App\Models\PageAccessSetting;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * PageAccessSessionManager
 *
 * Create / validate / refresh the per-user page unlock tokens. The token lives
 * in two places: the browser session (so a different browser stays locked) and
 * the database (so the idle clock survives and can be revoked centrally).
 */
class PageAccessSessionManager
{
    public const SESSION_KEY = 'page_access_tokens';
    public const TOKEN_LENGTH = 64;

    /**
     * Settings resolved during this request, keyed by slug.
     *
     * @var array
     */
    protected $settingCache = [];

    /**
     * The enforceable setting for a page, or null when the page is open.
     *
     * @param  string $pageSlug
     * @return \App\Models\PageAccessSetting|null
     */
    public function settingFor($pageSlug)
    {
        if (!array_key_exists($pageSlug, $this->settingCache)) {
            $setting = PageAccessSetting::where('page_slug', $pageSlug)->first();

            $this->settingCache[$pageSlug] = ($setting && $setting->isEnforceable()) ? $setting : null;
        }

        return $this->settingCache[$pageSlug];
    }

    /**
     * Does this user currently hold a live unlock for the page?
     *
     * Also performs the idle check, locking the row when the window has passed.
     *
     * @param  int $userId
     * @param  string $pageSlug
     * @return bool
     */
    public function validate($userId, $pageSlug)
    {
        $setting = $this->settingFor($pageSlug);

        if (!$setting) {
            return true;
        }

        $token = $this->sessionToken($pageSlug);

        if (!$token) {
            return false;
        }

        $record = PageAccessSession::forUserPage($userId, $pageSlug)
            ->where('session_token', $token)
            ->first();

        if (!$record || $record->is_locked) {
            $this->forgetSessionToken($pageSlug);
            return false;
        }

        if ($record->hasIdledOut($setting->timeout_seconds)) {
            $this->lock($record);
            return false;
        }

        return true;
    }

    /**
     * Verify the submitted password and hand out a fresh token.
     *
     * @param  int $userId
     * @param  string $pageSlug
     * @param  string $password
     * @return bool
     */
    public function unlock($userId, $pageSlug, $password)
    {
        $setting = $this->settingFor($pageSlug);

        if (!$setting) {
            return true;
        }

        if (!Hash::check($password, $setting->password_hash)) {
            return false;
        }

        $this->issue($userId, $pageSlug);

        return true;
    }

    /**
     * issue
     *
     * @param  int $userId
     * @param  string $pageSlug
     * @return string  the generated token
     */
    public function issue($userId, $pageSlug)
    {
        $token = Str::random(self::TOKEN_LENGTH);

        PageAccessSession::updateOrCreate(
            ['user_id' => $userId, 'page_slug' => $pageSlug],
            [
                'session_token'    => $token,
                'is_locked'        => false,
                'last_activity_at' => now(),
            ]
        );

        $this->putSessionToken($pageSlug, $token);

        return $token;
    }

    /**
     * Push the idle deadline forward. Throttled to one write per minute so a
     * busy page does not turn every request into an extra UPDATE.
     *
     * @param  int $userId
     * @param  string $pageSlug
     * @return void
     */
    public function refresh($userId, $pageSlug)
    {
        $token = $this->sessionToken($pageSlug);

        if (!$token) {
            return;
        }

        PageAccessSession::forUserPage($userId, $pageSlug)
            ->where('session_token', $token)
            ->where(function ($query) {
                $query->whereNull('last_activity_at')
                    ->orWhere('last_activity_at', '<=', now()->subMinute());
            })
            ->update(['last_activity_at' => now()]);
    }

    /**
     * lock
     *
     * @param  \App\Models\PageAccessSession $record
     * @return void
     */
    public function lock(PageAccessSession $record)
    {
        $record->forceFill(['is_locked' => true, 'session_token' => Str::random(self::TOKEN_LENGTH)])->save();

        $this->forgetSessionToken($record->page_slug);
    }

    /**
     * Drop every unlock a user holds -- used on logout.
     *
     * @param  int $userId
     * @return void
     */
    public function clearForUser($userId)
    {
        PageAccessSession::where('user_id', $userId)->delete();

        session()->forget(self::SESSION_KEY);
    }

    /**
     * Drop every unlock for a page across all users -- used whenever the
     * password or the protection state of that page changes.
     *
     * @param  string|array $pageSlug
     * @return void
     */
    public function clearForPage($pageSlug)
    {
        $slugs = (array) $pageSlug;

        if (empty($slugs)) {
            return;
        }

        PageAccessSession::whereIn('page_slug', $slugs)->delete();

        $tokens = (array) session(self::SESSION_KEY, []);
        foreach ($slugs as $slug) {
            unset($tokens[$slug]);
        }
        session([self::SESSION_KEY => $tokens]);
    }

    /**
     * sessionToken
     *
     * @param  string $pageSlug
     * @return string|null
     */
    protected function sessionToken($pageSlug)
    {
        $tokens = (array) session(self::SESSION_KEY, []);

        return isset($tokens[$pageSlug]) ? $tokens[$pageSlug] : null;
    }

    /**
     * putSessionToken
     *
     * @param  string $pageSlug
     * @param  string $token
     * @return void
     */
    protected function putSessionToken($pageSlug, $token)
    {
        $tokens = (array) session(self::SESSION_KEY, []);
        $tokens[$pageSlug] = $token;

        session([self::SESSION_KEY => $tokens]);
    }

    /**
     * forgetSessionToken
     *
     * @param  string $pageSlug
     * @return void
     */
    protected function forgetSessionToken($pageSlug)
    {
        $tokens = (array) session(self::SESSION_KEY, []);
        unset($tokens[$pageSlug]);

        session([self::SESSION_KEY => $tokens]);
    }
}
