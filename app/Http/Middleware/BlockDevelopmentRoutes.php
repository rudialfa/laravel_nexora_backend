<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rute uji (api/v1/uji-*) hanya ada di lingkungan pengembangan dan pengujian. */
class BlockDevelopmentRoutes
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction() && $request->is('api/v1/uji-*')) {
            abort(404);
        }

        return $next($request);
    }
}