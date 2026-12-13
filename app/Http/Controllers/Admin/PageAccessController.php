<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageAccessSetting;
use Illuminate\Http\Request;

/**
 * PageAccessController
 *
 * AJAX endpoint behind the page password modal.
 */
class PageAccessController extends Controller
{
    /**
     * unlock
     *
     * @param  \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function unlock(Request $request)
    {
        $request->validate([
            'page_slug' => 'required|string|max:100',
            'password'  => 'required|string',
        ]);

        $slug = $request->input('page_slug');

        if (!pageAccessTablesReady() || in_array($slug, PageAccessSetting::EXCLUDED_SLUGS, true)) {
            return response()->json(['success' => false, 'message' => __('custom.page_password_incorrect')], 422);
        }

        $unlocked = pageAccessSessionManager()->unlock(auth()->id(), $slug, $request->input('password'));

        if (!$unlocked) {
            return response()->json([
                'success' => false,
                'message' => __('custom.page_password_incorrect'),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => __('custom.page_unlocked'),
        ]);
    }
}
