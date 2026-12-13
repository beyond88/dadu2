<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * PageAccessSetting
 *
 * Per-page access control: which admin pages sit behind the page password and
 * how long a unlocked session may idle before it re-locks.
 */
class PageAccessSetting extends Model
{
    use HasFactory;

    /** Timeouts are held in seconds so the lock can be set as tight as half a minute. */
    public const MIN_TIMEOUT_SECONDS = 30;
    public const MAX_TIMEOUT_SECONDS = 3600;
    public const DEFAULT_TIMEOUT_SECONDS = 900;

    /** Slider granularity — 30s steps keep the whole range reachable by dragging. */
    public const TIMEOUT_STEP_SECONDS = 30;

    /**
     * Pages that must never be protectable, otherwise an admin can lock
     * themselves out of the screens needed to undo the protection.
     *
     * @var array
     */
    public const EXCLUDED_SLUGS = [
        'dashboard',
        'system-settings',
        'page-password-settings',
        'page-access',
        'api',
        'set-lang',
        'login',
        'logout',
        'users',
        'roles',
    ];

    /**
     * @var array
     */
    protected $fillable = [
        'page_slug',
        'is_protected',
        'password_hash',
        'session_timeout_seconds',
    ];

    /**
     * @var array
     */
    protected $hidden = [
        'password_hash',
    ];

    /**
     * @var array
     */
    protected $casts = [
        'is_protected'            => 'boolean',
        'session_timeout_seconds' => 'integer',
    ];

    /**
     * sessions
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function sessions()
    {
        return $this->hasMany(PageAccessSession::class, 'page_slug', 'page_slug');
    }

    /**
     * Protection only bites once a password exists -- a protected row without a
     * password is an intent, not a gate.
     *
     * @return bool
     */
    public function isEnforceable()
    {
        return $this->is_protected && !empty($this->password_hash);
    }

    /**
     * getTimeoutSecondsAttribute
     *
     * @return int
     */
    public function getTimeoutSecondsAttribute()
    {
        return $this->clampTimeout($this->session_timeout_seconds);
    }

    /**
     * clampTimeout
     *
     * @param  mixed $seconds
     * @return int
     */
    public static function clampTimeout($seconds)
    {
        $seconds = (int) $seconds;

        if ($seconds < self::MIN_TIMEOUT_SECONDS) {
            return self::MIN_TIMEOUT_SECONDS;
        }

        return $seconds > self::MAX_TIMEOUT_SECONDS ? self::MAX_TIMEOUT_SECONDS : $seconds;
    }

    /**
     * Human reading of a timeout, e.g. "30 seconds", "1 minute", "15 minutes".
     * Mirrored by the slider's JS so the label reads the same before and after
     * a save.
     *
     * @param  mixed $seconds
     * @return string
     */
    public static function timeoutLabel($seconds)
    {
        $seconds = (int) $seconds;

        if ($seconds < 60) {
            return $seconds . ' ' . __('custom.seconds');
        }

        $minutes = $seconds / 60;
        $minutes = floor($minutes) == $minutes ? (int) $minutes : round($minutes, 1);

        return $minutes . ' ' . ($minutes == 1 ? __('custom.minute') : __('custom.minutes'));
    }

    /**
     * The single page password is shared across every protected page, so any
     * row that carries a hash is the source of truth.
     *
     * @return string|null
     */
    public static function currentPasswordHash()
    {
        return static::query()->whereNotNull('password_hash')->value('password_hash');
    }

    /**
     * hasPasswordSet
     *
     * @return bool
     */
    public static function hasPasswordSet()
    {
        return static::currentPasswordHash() !== null;
    }

    /**
     * Every admin page that can be put behind the password, discovered from the
     * registered `admin.{slug}.index` routes so new modules show up on their own.
     *
     * @return array  slug => label
     */
    public static function availablePages()
    {
        $pages = [];

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();

            if (!$name || !Str::startsWith($name, 'admin.') || !Str::endsWith($name, '.index')) {
                continue;
            }

            if (!in_array('GET', $route->methods(), true)) {
                continue;
            }

            $slug = Str::before(Str::after($name, 'admin.'), '.index');

            // Nested resources (admin.a.b.index) are reached through their
            // parent's URL prefix, so only top level modules are listed.
            if ($slug === '' || Str::contains($slug, '.') || in_array($slug, self::EXCLUDED_SLUGS, true)) {
                continue;
            }

            $pages[$slug] = self::labelFor($slug);
        }

        // Keep the spec defaults present even if their routes get renamed.
        foreach (['accounts', 'transactions'] as $slug) {
            if (!isset($pages[$slug])) {
                $pages[$slug] = self::labelFor($slug);
            }
        }

        asort($pages);

        return $pages;
    }

    /**
     * labelFor
     *
     * @param  string $slug
     * @return string
     */
    public static function labelFor($slug)
    {
        $key = 'custom.' . str_replace('-', '_', $slug);
        $label = __($key);

        return $label === $key ? Str::title(str_replace(['-', '_'], ' ', $slug)) : $label;
    }

    /**
     * Resolve the protectable page slug for a request, or null when the request
     * is not an admin module page.
     *
     * @param  \Illuminate\Http\Request $request
     * @return string|null
     */
    public static function slugForRequest($request)
    {
        $segments = $request->segments();

        // Everything guarded lives under /admin/{slug}...
        if (count($segments) < 2 || $segments[0] !== 'admin') {
            return null;
        }

        $slug = $segments[1];

        return in_array($slug, self::EXCLUDED_SLUGS, true) ? null : $slug;
    }
}
