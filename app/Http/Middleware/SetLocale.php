<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->is('api/*')
            ? $request->getPreferredLanguage(['es', 'en'])
            : $request->cookie('planit_locale');
        app()->setLocale($locale === 'en' ? 'en' : 'es');

        return $next($request);
    }
}
