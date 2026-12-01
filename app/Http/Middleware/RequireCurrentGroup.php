<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireCurrentGroup
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()->currentGroup()) {
            return redirect()->route('groups.index');
        }

        return $next($request);
    }
}
