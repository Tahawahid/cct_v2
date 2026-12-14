<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    private const SECTION_TO_MODULE = [
        'visit-in-person'      => 'visit_in_person',
        'wait-for-development' => 'wait_for_development',
        'future'               => 'future_clients',
        'trashed'              => 'trashed',
    ];

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // Dynamic section slug mapping (e.g. /sections/visit-in-person -> visit_in_person)
        if ($module === 'section') {
            $slug = (string) $request->route('section', '');
            $resolved = self::SECTION_TO_MODULE[$slug] ?? null;

            if ($resolved === null) {
                // Invalid section slug — let controller return 404
                return $next($request);
            }

            $module = $resolved;
        }

        if ($user->canAccessModule($module)) {
            return $next($request);
        }

        // If a non-admin without Dashboard access hits `/`, send them smoothly to their first allowed module
        if ($module === 'dashboard' && $request->routeIs('home')) {
            $fallback = $user->firstAccessibleUrl();
            if ($fallback !== route('login')) {
                return redirect()->to($fallback);
            }
        }

        abort(403, 'You do not have access to this module.');
    }
}
