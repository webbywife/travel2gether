<?php

namespace App\Http\Controllers;

use App\Events\TripActivity;
use App\Models\PackingItem;
use App\Models\Trip;
use App\Services\PackingSuggester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The trip's packing checklist: one shared group list plus each member's private list.
 * Members only (any role); never on the public samples, and never shown to people who only
 * hold the public link. A member's own list is returned to that member alone.
 */
class PackingController extends Controller
{
    public function index(Request $request, Trip $trip): JsonResponse
    {
        $this->authorizeMember($request, $trip);

        return response()->json($this->lists($trip, $request->user()->id));
    }

    public function store(Request $request, Trip $trip): JsonResponse
    {
        $this->authorizeMember($request, $trip);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'category' => ['nullable', Rule::in(PackingItem::CATEGORIES)],
            'list' => ['required', Rule::in(['shared', 'mine'])],
        ]);
        $me = $request->user()->id;
        $owner = $data['list'] === 'mine' ? $me : null;

        $clean = \App\Services\PackingSuggester::clean(['label' => $data['label'], 'category' => $data['category'] ?? 'Other']);
        if (! $clean) {
            return response()->json(['message' => 'Type an item first.'], 422);
        }
        if ($this->listQuery($trip, $owner)->count() >= PackingItem::MAX_PER_LIST) {
            return response()->json(['message' => 'This list is full ('.PackingItem::MAX_PER_LIST.' items). Remove a few first.'], 422);
        }

        $item = PackingItem::create([
            'trip_id' => $trip->id, 'user_id' => $owner, 'label' => $clean['label'], 'category' => $clean['category'],
            'added_by' => $me, 'source' => 'user', 'sort' => (int) $this->listQuery($trip, $owner)->max('sort') + 1,
        ]);

        if ($owner === null) {
            $this->broadcast($trip, $request);
        }

        return response()->json(['item' => $item->toClient()], 201);
    }

    public function update(Request $request, Trip $trip, PackingItem $item): JsonResponse
    {
        $this->authorizeMember($request, $trip);
        $this->ensureVisible($request, $trip, $item);
        $data = $request->validate([
            'checked' => ['sometimes', 'boolean'],
            'claim' => ['sometimes', Rule::in(['me', 'none'])],
        ]);
        $me = $request->user()->id;

        if (array_key_exists('claim', $data)) {
            abort_unless($item->isShared(), 422);
            $editor = $trip->canEdit($request->user());
            if ($data['claim'] === 'me') {
                abort_unless($item->claimed_by === null || $item->claimed_by === $me || $editor, 403);
                $item->claimed_by = $me;
            } else {
                abort_unless($item->claimed_by === null || $item->claimed_by === $me || $editor, 403);
                $item->claimed_by = null;
            }
        }
        if (array_key_exists('checked', $data)) {
            $item->checked = (bool) $data['checked'];
        }
        $item->save();
        $item->load('claimer:id,name');

        if ($item->isShared()) {
            $this->broadcast($trip, $request);
        }

        return response()->json(['item' => $item->toClient()]);
    }

    public function destroy(Request $request, Trip $trip, PackingItem $item): JsonResponse
    {
        $this->authorizeMember($request, $trip);
        $this->ensureVisible($request, $trip, $item);

        if ($item->isShared()) {
            abort_unless($trip->canEdit($request->user()) || $item->added_by === $request->user()->id, 403);
        }
        $shared = $item->isShared();
        $item->delete();

        if ($shared) {
            $this->broadcast($trip, $request);
        }

        return response()->json(['deleted' => true]);
    }

    /** AI suggestions: fills the shared list (if it has no AI items yet) and the caller's own list, skipping items already there. */
    public function suggest(Request $request, Trip $trip, PackingSuggester $suggester): JsonResponse
    {
        $this->authorizeMember($request, $trip);
        abort_unless($suggester->enabled(), 503, 'Suggestions are off right now.');
        $me = $request->user()->id;

        @set_time_limit(90);
        try {
            $s = $suggester->suggest($trip);
        } catch (\RuntimeException $e) {
            $msg = $e->getMessage() === 'quota'
                ? 'Too many requests just now. Try again in a minute.'
                : "Couldn't get suggestions just now. Try again in a moment.";

            return response()->json(['message' => $msg], 503);
        }

        $added = 0;
        $doShared = ! $this->listQuery($trip, null)->where('source', 'ai')->exists();
        foreach ([['shared', null, $doShared], ['personal', $me, true]] as [$scope, $owner, $go]) {
            if (! $go) {
                continue;
            }
            $have = $this->listQuery($trip, $owner)->pluck('label')->map(fn ($l) => mb_strtolower($l))->flip();
            $sort = (int) $this->listQuery($trip, $owner)->max('sort');
            $room = PackingItem::MAX_PER_LIST - $have->count();
            foreach ($s[$scope] as $row) {
                if ($room <= 0) {
                    break;
                }
                if ($have->has(mb_strtolower($row['label']))) {
                    continue;
                }
                PackingItem::create($row + ['trip_id' => $trip->id, 'user_id' => $owner, 'added_by' => $me, 'source' => 'ai', 'sort' => ++$sort]);
                $have->put(mb_strtolower($row['label']), true);
                $room--;
                $added++;
            }
        }

        if ($doShared) {
            $this->broadcast($trip, $request);
        }

        return response()->json($this->lists($trip, $me) + ['added' => $added]);
    }

    /** @return array{shared: array<int, array<string, mixed>>, mine: array<int, array<string, mixed>>} */
    private function lists(Trip $trip, int $me): array
    {
        $map = fn ($q) => $q->with('claimer:id,name')->orderBy('sort')->orderBy('id')->get()->map->toClient()->values()->all();

        return ['shared' => $map($this->listQuery($trip, null)), 'mine' => $map($this->listQuery($trip, $me))];
    }

    private function listQuery(Trip $trip, ?int $owner)
    {
        $q = PackingItem::where('trip_id', $trip->id);

        return $owner === null ? $q->whereNull('user_id') : $q->where('user_id', $owner);
    }

    private function authorizeMember(Request $request, Trip $trip): void
    {
        abort_unless(! $trip->isSample() && $trip->isMember($request->user()), 404);
    }

    /** The item must be on this trip, and a personal item only ever belongs to the caller. */
    private function ensureVisible(Request $request, Trip $trip, PackingItem $item): void
    {
        abort_unless($item->trip_id === $trip->id && ($item->user_id === null || $item->user_id === $request->user()->id), 404);
    }

    /** Shared-list changes only. The payload carries no item text, so private items can never leak over the channel. */
    private function broadcast(Trip $trip, Request $request): void
    {
        if (config('broadcasting.default') === 'reverb') {
            rescue(fn () => TripActivity::dispatch($trip, 'packing', [], $request->user()->id, $request->user()->name), report: false);
        }
    }
}
