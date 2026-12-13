<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * PageAccessSession
 *
 * One unlocked page per user: holds the token handed to the browser session and
 * the activity stamp the idle timeout is measured from.
 */
class PageAccessSession extends Model
{
    use HasFactory;

    /**
     * @var array
     */
    protected $fillable = [
        'user_id',
        'page_slug',
        'session_token',
        'is_locked',
        'last_activity_at',
    ];

    /**
     * @var array
     */
    protected $hidden = [
        'session_token',
    ];

    /**
     * @var array
     */
    protected $casts = [
        'is_locked'        => 'boolean',
        'last_activity_at' => 'datetime',
    ];

    /**
     * user
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * setting
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function setting()
    {
        return $this->belongsTo(PageAccessSetting::class, 'page_slug', 'page_slug');
    }

    /**
     * scopeForUserPage
     *
     * @param  mixed $query
     * @param  int $userId
     * @param  string $pageSlug
     * @return mixed
     */
    public function scopeForUserPage($query, $userId, $pageSlug)
    {
        return $query->where('user_id', $userId)->where('page_slug', $pageSlug);
    }

    /**
     * hasIdledOut
     *
     * @param  int $timeoutSeconds
     * @return bool
     */
    public function hasIdledOut($timeoutSeconds)
    {
        if (!$this->last_activity_at) {
            return true;
        }

        return $this->last_activity_at->diffInSeconds(now()) > (int) $timeoutSeconds;
    }
}
