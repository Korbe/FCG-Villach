<?php

namespace App\Http\Controllers;

use App\Support\LlmsTxt;
use Illuminate\Http\Response;

class LlmsController extends Controller
{
    public function __invoke(): Response
    {
        return response(LlmsTxt::build(), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
