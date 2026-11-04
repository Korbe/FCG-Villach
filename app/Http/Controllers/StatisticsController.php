<?php

namespace App\Http\Controllers;

use App\Services\StatisticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatisticsController extends Controller
{
    public function index(Request $request, StatisticsService $statistics): Response
    {
        $range = StatisticsService::normalizeRange($request->query('range'));

        return Inertia::render('Statistics/Index', [
            'stats' => $statistics->forRange($range),
        ]);
    }
}
