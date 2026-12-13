<?php

namespace App\Http\Middleware;

use App\Models\PageAccessSetting;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * PagePasswordProtection
 *
 * Second gate in front of individual admin pages. Runs on the whole admin
 * group and no-ops for anything that is not a protected page, so adding or
 * removing a protected page never touches the route file.
 */
class PagePasswordProtection
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        try {
            if (!auth()->check() || !pageAccessTablesReady()) {
                return $next($request);
            }

            $slug = PageAccessSetting::slugForRequest($request);

            if (!$slug) {
                return $next($request);
            }

            $manager = pageAccessSessionManager();

            if (!$manager->settingFor($slug)) {
                return $next($request);
            }

            if ($manager->validate(auth()->id(), $slug)) {
                $manager->refresh(auth()->id(), $slug);
                return $next($request);
            }

            return $this->challenge($request, $slug);
        } catch (\Throwable $th) {
            // A broken gate must never take the admin panel down; log and let
            // the request through, since the user is already authenticated.
            Log::error('PagePasswordProtection error: ' . $th->getMessage() . ' in ' . $th->getFile() . ':' . $th->getLine());

            return $next($request);
        }
    }

    /**
     * Ask for the page password: JSON for AJAX callers (DataTables, form posts),
     * a locked screen that auto-opens the modal for normal navigation.
     *
     * @param  \Illuminate\Http\Request $request
     * @param  string $slug
     * @return mixed
     */
    protected function challenge($request, $slug)
    {
        $label = PageAccessSetting::labelFor($slug);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'page_locked' => true,
                'page_slug'   => $slug,
                'page_label'  => $label,
            ], 423);
        }

        return response()->view('admin.page_access.locked', [
            'pageSlug'  => $slug,
            'pageLabel' => $label,
        ], 423);
    }
}
