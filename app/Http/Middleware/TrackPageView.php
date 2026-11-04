<?php

namespace App\Http\Middleware;

use App\Services\Tracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackPageView
{
    public function __construct(private Tracker $tracker)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->tracker->shouldTrack($request, $response->getStatusCode())) {
            $this->tracker->recordPageView($request);
        }

        return $response;
    }
}
