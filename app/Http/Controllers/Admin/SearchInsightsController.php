<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SearchInsights;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchInsightsController extends Controller
{
    public const RANGES = [1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days'];

    public function __invoke(Request $request, SearchInsights $insights): View
    {
        $days = array_key_exists((int) $request->query('days'), self::RANGES) ? (int) $request->query('days') : 7;
        $since = now()->subDays($days);

        return view('admin.insights', [
            'days' => $days,
            'ranges' => self::RANGES,
            'summary' => $insights->summary($since),
            'top' => $insights->topQueries($since),
            'zero' => $insights->zeroResultQueries($since),
        ]);
    }
}
