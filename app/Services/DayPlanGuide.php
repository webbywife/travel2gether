<?php

namespace App\Services;

use App\Models\TripDay;
use App\Support\TravelNeeds;

/**
 * "Plan this day, your way": the traveller says what they already want, what vibe they're after and what to skip,
 * and the AI answers with a checklist of candidate stops. Nothing is saved here; the traveller ticks what they
 * want (and can add their own) and the controller writes only the ticked items.
 */
class DayPlanGuide
{
    public const SLOTS = ['morning' => 'Morning', 'lunch' => 'Lunch', 'afternoon' => 'Afternoon', 'dinner' => 'Dinner', 'evening' => 'Evening'];

    public const VIBES = ['Relaxed pace', 'Food first', 'Hidden gems', 'Local culture', 'Outdoors', 'Rainy-day friendly', 'Kid-friendly', 'Budget-smart', 'Photo spots'];

    private const SCHEMA = [
        'type' => 'object',
        'required' => ['items'],
        'properties' => [
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['name', 'slot', 'why'],
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'slot' => ['type' => 'string', 'enum' => ['morning', 'lunch', 'afternoon', 'dinner', 'evening']],
                        'time' => ['type' => 'string'],
                        'why' => ['type' => 'string'],
                        'tip' => ['type' => 'string'],
                        'cost_min' => ['type' => 'integer'],
                        'cost_max' => ['type' => 'integer'],
                        'from_you' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ],
    ];

    public function __construct(private ClaudeClient $ai) {}

    public function enabled(): bool
    {
        return $this->ai->enabled();
    }

    /**
     * @param  array{ideas?: array<int,string>, vibes?: array<int,string>, avoid?: ?string, keep?: array<int,string>, skip?: array<int,string>}  $in
     * @return array<int, array{name:string, slot:string, time:?string, why:string, tip:?string, cost_min:?int, cost_max:?int, from_you:bool}>
     */
    public function suggest(TripDay $day, array $in): array
    {
        $data = $this->ai->json(
            system: 'You help travellers plan one day of a group trip on Travel2gether. The traveller\'s own ideas come first: '
                . 'you add to their plan, you never replace it. Use real, named places that fit the area and season. '
                . 'Be specific and honest; do not invent opening hours, prices or booking rules.',
            user: $this->prompt($day, $in),
            schema: self::SCHEMA,
            effort: 'low',
            maxTokens: 4000,
            timeout: 60,
        );

        $ideas = $this->lines($in['ideas'] ?? [], 120, 8);
        $out = [];
        $seen = [];
        foreach ((array) ($data['items'] ?? []) as $item) {
            $clean = self::clean($item);
            if (! $clean || isset($seen[mb_strtolower($clean['name'])])) {
                continue;
            }
            $seen[mb_strtolower($clean['name'])] = true;
            $out[] = $clean;
            if (count($out) >= 14) {
                break;
            }
        }

        // The traveller's own ideas must never be silently dropped by the model.
        foreach ($ideas as $idea) {
            $has = collect($out)->contains(fn ($o) => $o['from_you'] && (
                mb_stripos($o['name'], $idea) !== false || mb_stripos($idea, $o['name']) !== false));
            if (! $has && ! isset($seen[mb_strtolower($idea)])) {
                array_unshift($out, ['name' => $idea, 'slot' => 'afternoon', 'time' => null, 'why' => 'Your idea.',
                    'tip' => null, 'cost_min' => null, 'cost_max' => null, 'from_you' => true]);
            }
        }

        return $out;
    }

    /** One item, cleaned for display and for saving. Also used on what the browser sends back. */
    public static function clean(mixed $item): ?array
    {
        if (! is_array($item)) {
            return null;
        }
        $name = self::text($item['name'] ?? '', 120);
        if ($name === '') {
            return null;
        }
        $slot = array_key_exists($item['slot'] ?? '', self::SLOTS) ? $item['slot'] : 'afternoon';
        $time = is_string($item['time'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $item['time']) ? $item['time'] : null;
        $min = isset($item['cost_min']) && is_numeric($item['cost_min']) ? max(0, min(10_000_000, (int) $item['cost_min'])) : null;
        $max = isset($item['cost_max']) && is_numeric($item['cost_max']) ? max(0, min(10_000_000, (int) $item['cost_max'])) : null;
        if ($min !== null && $max !== null && $max < $min) {
            [$min, $max] = [$max, $min];
        }
        $why = self::text($item['why'] ?? '', 200);
        $tip = self::text($item['tip'] ?? '', 160);

        return [
            'name' => $name, 'slot' => $slot, 'time' => $time,
            'why' => $why, 'tip' => $tip !== '' ? $tip : null,
            'cost_min' => $min, 'cost_max' => $max, 'from_you' => (bool) ($item['from_you'] ?? false),
        ];
    }

    private static function text(mixed $v, int $max): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', strip_tags(is_string($v) ? $v : '')));

        return mb_substr($s, 0, $max);
    }

    /** @return array<int,string> */
    private function lines(mixed $v, int $max, int $count): array
    {
        return collect((array) $v)->map(fn ($s) => self::text($s, $max))->filter()->unique()->take($count)->values()->all();
    }

    private function prompt(TripDay $day, array $in): string
    {
        $trip = $day->trip()->first();
        $prefs = $trip->interests ?? [];
        $area = $day->area_label ?: $day->title ?: $trip->destination;
        $ideas = $this->lines($in['ideas'] ?? [], 120, 8);
        $vibes = array_values(array_intersect((array) ($in['vibes'] ?? []), self::VIBES));
        $avoid = self::text($in['avoid'] ?? '', 200);
        $keep = $this->lines($in['keep'] ?? [], 120, 14);
        $skip = $this->lines($in['skip'] ?? [], 120, 30);
        $fixed = $day->stops()->where('is_anchor', true)->orderBy('sort')->get()
            ->map(fn ($s) => trim(($s->time ? "{$s->time} " : '') . $s->title))->implode('; ');
        $weather = $day->weather_note ? self::text($day->weather_note, 200) : '';

        $facts = array_filter([
            "Destination: {$trip->destination}",
            "This day's area: {$area}",
            'Date: ' . $day->date?->format('l, j M Y'),
            'Group size: ' . ($trip->party_size ?: 1) . (! empty($prefs['who']) ? " ({$prefs['who']})" : ''),
            ! empty($prefs['pace']) ? "Pace: {$prefs['pace']}" : null,
            ($i = implode(', ', (array) ($prefs['interests'] ?? []))) ? "Trip interests: {$i}" : null,
            $trip->hotel_name ? "Hotel: {$trip->hotel_name}" : null,
            $weather ? "Weather note: {$weather}" : null,
            $fixed ? "Already fixed that day (don't repeat): {$fixed}" : null,
            "Costs in {$trip->currency}, per person.",
        ]);
        if ($needs = TravelNeeds::instructions((array) ($prefs['needs'] ?? []))) {
            $facts[] = 'Someone in the group needs the day planned around this: ' . implode('; ', $needs);
        }
        $facts = implode("\n", array_map(fn ($f) => "- {$f}", $facts));

        $block = '';
        $block .= $ideas ? "\nThe traveller already wants to do (include EVERY one of these as an item with from_you=true, give it a sensible slot and time, and keep their wording as the name unless it is clearly a place you can name more precisely):\n- " . implode("\n- ", $ideas) : '';
        $block .= $vibes ? "\nThe vibe they want: " . implode(', ', $vibes) : '';
        $block .= $avoid !== '' ? "\nThey want to avoid: {$avoid}" : '';
        $block .= $keep ? "\nThey already ticked these, so keep them out of your new suggestions and build around them:\n- " . implode("\n- ", $keep) : '';
        $block .= $skip ? "\nThey rejected these, never suggest them or anything similar:\n- " . implode("\n- ", $skip) : '';

        return <<<TXT
        Trip facts:
        {$facts}
        {$block}

        Give a checklist of candidate stops for this one day.
        - Their own ideas first (from_you=true), then 6 to 9 of your own suggestions (from_you=false) that fit around them.
        - Cover the day in order: morning, lunch, afternoon, dinner, and an evening option if it fits the pace.
        - "name": a real, specific place or activity, at most 8 words.
        - "time": 24-hour HH:MM, a realistic start time. Leave it empty if unsure.
        - "why": one sentence tying it to what they asked for or to the area. At most 20 words.
        - "tip": optional, one short practical tip (best time, what to book ahead). Do NOT state opening hours, prices or booking rules as fact.
        - "cost_min"/"cost_max": rough per-person cost range as integers, 0 if free. Leave out if you don't know.
        - Keep travel between stops sensible: stay inside or next to the area above.
        TXT;
    }
}
