<?php

namespace CipiGui\Http\Middleware;

use CipiGui\Support\Lang;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The language of the request: the account's own (Settings), else the first
 * of the browser's that the panel has, else English. Validation messages and
 * what the pages show follow it.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(Lang::resolve($request->user(), $request->header('Accept-Language')));

        return $next($request);
    }
}
