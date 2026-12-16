<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

class ThrottleApiByIp
{
    public function __construct(private ThrottleRequests $throttle)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Laravel sorts ordinary throttle middleware after authentication.
        // Run this IP limit first so missing and invalid tokens count too.
        return $this->throttle->handle($request, $next, 'api-ip');
    }
}
