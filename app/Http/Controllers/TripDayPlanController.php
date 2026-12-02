<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\TripDay;
use App\Services\DayPlanGuide;
use App\Support\WeatherFit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TripDayPlanController extends Controller
{
    public function show(Trip $trip, TripDay $day, DayPlanGuide $guide): View
    {
        $this->authorize('update', $trip);
        abort_unless($day->trip_id === $trip->id, 404);
        abort_unless($guide->enabled(), 503, 'The AI helper is not configured.');

        return view('trips.days.plan', [
            'trip' => $trip, 'day' => $day,
            'vibes' => DayPlanGuide::VIBES, 'slots' => DayPlanGuide::SLOTS,
            'hasStops' => $day->stops()->where('is_anchor', false)->exists(),
        ]);
    }

    /** Nothing is saved: returns candidate stops for the traveller to tick. */
    public function suggest(Request $request, Trip $trip, TripDay $day, DayPlanGuide $guide): JsonResponse
    {
        $this->authorize('update', $trip);
        abort_unless($day->trip_id === $trip->id, 404);
        abort_unless($guide->enabled(), 503, 'The AI helper is not configured.');

        $data = $request->validate([
            'ideas' => ['nullable', 'array', 'max:8'], 'ideas.*' => ['nullable', 'string', 'max:120'],
            'vibes' => ['nullable', 'array', 'max:9'], 'vibes.*' => ['string', 'max:40'],
            'avoid' => ['nullable', 'string', 'max:200'],
            'keep' => ['nullable', 'array', 'max:14'], 'keep.*' => ['nullable', 'string', 'max:120'],
            'skip' => ['nullable', 'array', 'max:30'], 'skip.*' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            return response()->json(['items' => $guide->suggest($day, $data)]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage() === 'quota'
                ? 'The AI is busy — try again in a few seconds.'
                : 'The AI couldn\'t come up with ideas just now — try again in a moment.'], 503);
        }
    }

    /** Saves only the ticked items. The browser's list is untrusted, so every item is cleaned again. */
    public function apply(Request $request, Trip $trip, TripDay $day): JsonResponse
    {
        $this->authorize('update', $trip);
        abort_unless($day->trip_id === $trip->id, 404);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'mode' => ['required', 'in:add,replace'],
        ]);

        if (in_array($day->ai_status, ['queued', 'running'], true)) {
            return response()->json(['message' => 'This day is still being drafted by AI. Wait for it to finish first.'], 409);
        }

        $items = collect($data['items'])->map(fn ($i) => DayPlanGuide::clean($i))->filter()->values();
        if ($items->isEmpty()) {
            return response()->json(['message' => 'Tick at least one idea to add.'], 422);
        }
        $slotOrder = array_flip(array_keys(DayPlanGuide::SLOTS));
        $items = $items->sortBy(fn ($i) => [$i['time'] ?? '99:99', $slotOrder[$i['slot']]])->values();

        $area = $day->area_label ?: $day->title ?: $trip->destination;

        DB::transaction(function () use ($day, $trip, $items, $area, $data) {
            if ($data['mode'] === 'replace') {
                $day->stops()->where('is_anchor', false)->delete();
            }
            $all = $day->stops()->orderBy('sort')->get();
            $anchors = $all->where('is_anchor', true)->values();
            $middle = $all->where('is_anchor', false)->values();
            $isFirst = $day->day_number === $trip->days()->min('day_number');
            $head = $isFirst ? $anchors : $anchors->take(1);
            $tail = $isFirst ? collect() : $anchors->slice(1)->values();

            $new = $items->map(function ($i) use ($day, $trip, $area) {
                $stop = $day->stops()->create([
                    'sort' => 9999,
                    'time' => $i['time'],
                    'title' => DayPlanGuide::SLOTS[$i['slot']] . ($i['from_you'] ? ' · your pick' : ''),
                    'description' => trim($i['why'] . ($i['tip'] ? ' Tip: ' . $i['tip'] : '')),
                    'option_label' => 'Your pick',
                    'has_options' => true,
                ]);
                $stop->options()->create([
                    'sort' => 0, 'name' => $i['name'], 'note' => $i['why'],
                    'cost_min' => $i['cost_min'], 'cost_max' => $i['cost_max'], 'currency' => $trip->currency,
                    'weather_tag' => WeatherFit::infer($i['name'], null, $i['why'], $i['slot']),
                    'map_url' => 'https://www.google.com/maps/search/?api=1&query=' . urlencode($i['name'] . ' ' . $area),
                    'is_default_pick' => true,
                ]);

                return $stop;
            });

            $n = 0;
            foreach ($head->concat($middle)->concat($new)->concat($tail) as $stop) {
                $stop->update(['sort' => $n++]);
            }

            // A hand-built day must never be overwritten by "Draft all days".
            if ($day->source === 'skeleton') {
                $day->update(['source' => 'manual']);
            }
        });

        // A picture per new option (gallery first, then Pexels). Best effort, with a time budget so saving stays quick.
        $finder = app(\App\Services\StopPhotoFinder::class);
        $started = microtime(true);
        foreach ($day->stops()->with('options')->whereDoesntHave('options', fn ($q) => $q->whereNotNull('thumb_url'))->get() as $stop) {
            foreach ($stop->options as $option) {
                if (microtime(true) - $started > 12) {
                    break 2;
                }
                $shot = rescue(fn () => $finder->findForOption($option->name, (string) $trip->destination), null);
                if ($shot) {
                    $option->update(['thumb_url' => $shot['url'], 'photo_source' => $shot['source'],
                        'photo_credit' => $shot['credit'], 'photo_credit_url' => $shot['credit_url']]);
                }
            }
        }

        return response()->json(['redirect' => route('trips.show', $trip) . '#' . $day->day_number, 'added' => $items->count()]);
    }
}
