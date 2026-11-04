<?php

namespace App\Services;

use App\Models\PackingItem;
use App\Models\Trip;
use App\Support\TravelNeeds;

/**
 * Asks the AI (OpenRouter) for a packing list built from the trip's facts: destination, dates, length,
 * typical weather, who's going and the needs ticked in the planner. Items come back split into the group's
 * shared list and one person's own list. The prompt keeps the AI away from things it can get wrong in a
 * way that matters (entry rules, plug types, medicines), and every item is cleaned before it is saved.
 */
class PackingSuggester
{
    private const SCHEMA = [
        'type' => 'object',
        'required' => ['items'],
        'properties' => [
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['label', 'category', 'scope'],
                    'properties' => [
                        'label' => ['type' => 'string'],
                        'category' => ['type' => 'string', 'enum' => PackingItem::CATEGORIES],
                        'scope' => ['type' => 'string', 'enum' => ['shared', 'personal']],
                        'reason' => ['type' => 'string'],
                    ],
                ],
            ],
        ],
    ];

    public function __construct(private ClaudeClient $ai, private WeatherClimateService $weather) {}

    public function enabled(): bool
    {
        return $this->ai->enabled();
    }

    /**
     * @return array{shared: array<int, array{label:string, category:string, reason:?string}>, personal: array<int, array{label:string, category:string, reason:?string}>}
     */
    public function suggest(Trip $trip): array
    {
        $data = $this->ai->json(
            system: 'You write packing checklists for Travel2gether, a group-trip planning app. '
                . 'Be practical and specific to the trip facts you are given. Follow the rules exactly.',
            user: $this->prompt($trip),
            schema: self::SCHEMA,
            effort: 'low',
            maxTokens: 3000,
            timeout: 60,
        );

        $out = ['shared' => [], 'personal' => []];
        $seen = [];
        foreach ((array) ($data['items'] ?? []) as $item) {
            $clean = self::clean($item);
            if (! $clean) {
                continue;
            }
            $scope = ($item['scope'] ?? '') === 'shared' ? 'shared' : 'personal';
            $key = mb_strtolower($clean['label']);
            if (isset($seen[$key]) || count($out[$scope]) >= 40) {
                continue;
            }
            $seen[$key] = true;
            $out[$scope][] = $clean;
        }

        return $out;
    }

    /** @return array{label:string, category:string, reason:?string}|null */
    public static function clean(mixed $item): ?array
    {
        if (! is_array($item)) {
            return null;
        }
        $label = self::text($item['label'] ?? '', 80);
        if ($label === '') {
            return null;
        }
        $category = in_array($item['category'] ?? null, PackingItem::CATEGORIES, true) ? $item['category'] : 'Other';
        $reason = self::text($item['reason'] ?? '', 140);

        return ['label' => $label, 'category' => $category, 'reason' => $reason !== '' ? $reason : null];
    }

    private static function text(mixed $v, int $max): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', strip_tags(is_string($v) ? $v : '')));

        return mb_substr($s, 0, $max);
    }

    private function prompt(Trip $trip): string
    {
        $prefs = $trip->interests ?? [];
        $days = max(1, $trip->days()->count());
        $areas = $trip->days()->pluck('area_label')->filter()->unique()->take(8)->implode(', ');
        $facts = [
            "Destination: {$trip->destination}",
            'Dates: ' . $trip->start_date?->format('j M Y') . ' to ' . $trip->end_date?->format('j M Y') . " ({$days} days)",
            'Travellers: ' . ($trip->party_size ?: 1) . (! empty($prefs['who']) ? " ({$prefs['who']})" : ''),
        ];
        if ($areas) {
            $facts[] = "Areas visited: {$areas}";
        }
        if ($interests = implode(', ', (array) ($prefs['interests'] ?? []))) {
            $facts[] = "Interests: {$interests}";
        }
        if ($trip->lat && $trip->lon && $trip->start_date) {
            $c = rescue(fn () => $this->weather->normalsFor((float) $trip->lat, (float) $trip->lon, $trip->start_date), null, false);
            if ($c) {
                $facts[] = "Typical weather for these dates (last {$c['years_sampled']} years): highs about {$c['temp_high']}°C, lows about {$c['temp_low']}°C, rain on about {$c['rain_chance']}% of days";
            }
        }
        if ($needs = TravelNeeds::instructions((array) ($prefs['needs'] ?? []))) {
            $facts[] = 'Someone in the group needs the trip planned around this: ' . implode('; ', $needs);
        }
        $facts = implode("\n", array_map(fn ($f) => "- {$f}", $facts));

        return <<<TXT
        Trip facts:
        {$facts}

        Write a packing checklist for this trip.
        - "shared": things the group needs only one of, which one person brings for everyone (for example a small first-aid kit or a power strip). 3 to 8 items.
        - "personal": what each traveller packs for themselves. 15 to 30 items.
        - Fit the list to the weather, the length of the trip and the interests above. Leave out anything this trip clearly doesn't need.
        - "label": a short item name, at most 6 words. No brand names, no prices, no quantities over what is sensible.
        - "reason": optional, at most 12 words, tied to a trip fact (for example "lows about 6°C at dawn"). Leave it empty if there is no specific reason.
        - Documents: list only generic items such as "Passport", "Travel insurance details" and "Booking confirmations", plus one item "Check entry requirements on the official government site". Do NOT state any visa, entry, vaccination or customs rule.
        - Electronics: say "Travel plug adapter (check the plug type)". Do NOT name a plug type or voltage.
        - Health: say "Your usual medicines" and similar. Do NOT name any medicine or condition.
        - Use only these categories: Documents, Clothing, Toiletries, Health, Electronics, Money, Gear, Other.
        TXT;
    }
}
