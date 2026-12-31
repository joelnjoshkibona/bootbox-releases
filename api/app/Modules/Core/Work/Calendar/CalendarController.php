<?php

namespace App\Modules\Core\Work\Calendar;

use App\Modules\Core\Work\Calendar\Services\CalendarSources;
use App\Platform\Support\Helpers;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /calendar?start&end: the sources the user may see and their records overlapping the range (at most 100 days). */
class CalendarController
{
    public const MAX_DAYS = 100;

    public function index(Request $request, CalendarSources $calendar): JsonResponse
    {
        $valid = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);
        $start = CarbonImmutable::parse($valid['start']);
        $end = CarbonImmutable::parse($valid['end']);
        if ($start->diffInDays($end) + 1 > self::MAX_DAYS) {
            return response()->json(Helpers::error(__('Ask for at most :days days at a time.', ['days' => self::MAX_DAYS]), 422, ['errors' => ['end' => [__('Ask for at most :days days at a time.', ['days' => self::MAX_DAYS])]]]), 422);
        }
        $sources = $calendar->sourcesFor($request->user());

        return response()->json(Helpers::success([
            'sources' => array_map(fn ($s) => ['module' => $s['module'], 'label' => $s['label'], 'color' => $s['color']], $sources),
            'items' => $calendar->items($sources, $start->toDateString(), $end->toDateString()),
        ]));
    }
}
