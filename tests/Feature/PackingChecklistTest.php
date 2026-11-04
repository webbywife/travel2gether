<?php

namespace Tests\Feature;

use App\Models\PackingItem;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PackingChecklistTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openrouter.api_key' => 'sk-or-test', 'services.openrouter.model' => 'vendor/model']);
        $this->owner = User::factory()->create(['name' => 'Lea']);
        $this->trip = Trip::create([
            'slug' => 'kyoto-test', 'title' => 'Kyoto', 'destination' => 'Kyoto, Japan',
            'start_date' => '2027-11-20', 'end_date' => '2027-11-23', 'is_public' => false, 'created_by' => $this->owner->id,
        ]);
        $this->trip->members()->attach($this->owner->id, ['role' => 'owner']);
    }

    private function member(string $role): User
    {
        $u = User::factory()->create();
        $this->trip->members()->attach($u->id, ['role' => $role]);

        return $u;
    }

    private function aiReply(array $items): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [[
            'message' => ['content' => json_encode(['items' => $items])], 'finish_reason' => 'stop',
        ]]])]);
    }

    public function test_members_share_one_list_but_personal_items_stay_private(): void
    {
        $viewer = $this->member('viewer');

        $this->actingAs($this->owner)->postJson(route('trips.packing.store', $this->trip), ['label' => 'First-aid kit', 'list' => 'shared'])->assertCreated();
        $this->actingAs($this->owner)->postJson(route('trips.packing.store', $this->trip), ['label' => 'My retainer', 'list' => 'mine'])->assertCreated();

        $this->actingAs($viewer)->getJson(route('trips.packing.index', $this->trip))
            ->assertOk()
            ->assertJsonPath('shared.0.label', 'First-aid kit')
            ->assertJsonCount(0, 'mine')
            ->assertDontSee('My retainer');
    }

    public function test_strangers_guests_and_samples_get_nothing(): void
    {
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->getJson(route('trips.packing.index', $this->trip))->assertNotFound();
        $this->actingAs($stranger)->postJson(route('trips.packing.store', $this->trip), ['label' => 'x', 'list' => 'shared'])->assertNotFound();

        auth()->logout();
        $this->getJson(route('trips.packing.index', $this->trip))->assertUnauthorized();

        // Even a public link doesn't open the checklist to non-members.
        $this->trip->update(['is_public' => true]);
        $this->actingAs($stranger)->getJson(route('trips.packing.index', $this->trip))->assertNotFound();

        $sample = Trip::create(['slug' => 'sample-x', 'title' => 'S', 'destination' => 'Seoul', 'start_date' => '2027-01-01', 'end_date' => '2027-01-02', 'is_public' => true]);
        $admin = User::factory()->create();
        $this->actingAs($admin)->getJson(route('trips.packing.index', $sample))->assertNotFound();
    }

    public function test_nobody_can_touch_someone_elses_personal_item(): void
    {
        $editor = $this->member('editor');
        $mine = PackingItem::create(['trip_id' => $this->trip->id, 'user_id' => $this->owner->id, 'label' => 'Glasses', 'added_by' => $this->owner->id]);

        $this->actingAs($editor)->patchJson(route('trips.packing.update', [$this->trip, $mine]), ['checked' => true])->assertNotFound();
        $this->actingAs($editor)->deleteJson(route('trips.packing.destroy', [$this->trip, $mine]))->assertNotFound();
        $this->assertFalse($mine->fresh()->checked);
    }

    public function test_items_from_another_trip_cannot_be_reached_through_this_one(): void
    {
        $other = Trip::create(['slug' => 'other', 'title' => 'O', 'destination' => 'Rome', 'start_date' => '2027-01-01', 'end_date' => '2027-01-02', 'is_public' => false, 'created_by' => $this->owner->id]);
        $item = PackingItem::create(['trip_id' => $other->id, 'label' => 'Umbrella']);

        $this->actingAs($this->owner)->patchJson(route('trips.packing.update', [$this->trip, $item]), ['checked' => true])->assertNotFound();
    }

    public function test_claiming_a_shared_item_and_who_may_release_it(): void
    {
        $a = $this->member('viewer');
        $b = $this->member('viewer');
        $item = PackingItem::create(['trip_id' => $this->trip->id, 'label' => 'Power strip', 'added_by' => $this->owner->id]);
        $url = route('trips.packing.update', [$this->trip, $item]);

        $this->actingAs($a)->patchJson($url, ['claim' => 'me'])->assertOk()->assertJsonPath('item.claimedById', $a->id);
        $this->actingAs($b)->patchJson($url, ['claim' => 'me'])->assertForbidden();
        $this->actingAs($b)->patchJson($url, ['claim' => 'none'])->assertForbidden();
        $this->actingAs($b)->patchJson($url, ['checked' => true])->assertOk();
        $this->actingAs($this->owner)->patchJson($url, ['claim' => 'none'])->assertOk()->assertJsonPath('item.claimedById', null);
    }

    public function test_viewers_cannot_delete_shared_items_others_added(): void
    {
        $viewer = $this->member('viewer');
        $item = PackingItem::create(['trip_id' => $this->trip->id, 'label' => 'Speaker', 'added_by' => $this->owner->id]);
        $own = PackingItem::create(['trip_id' => $this->trip->id, 'label' => 'Cards', 'added_by' => $viewer->id]);

        $this->actingAs($viewer)->deleteJson(route('trips.packing.destroy', [$this->trip, $item]))->assertForbidden();
        $this->actingAs($viewer)->deleteJson(route('trips.packing.destroy', [$this->trip, $own]))->assertOk();
    }

    public function test_labels_are_cleaned_and_lists_are_capped(): void
    {
        $this->actingAs($this->owner)->postJson(route('trips.packing.store', $this->trip), ['label' => '<b>Jacket</b>', 'list' => 'mine'])
            ->assertCreated()->assertJsonPath('item.label', 'Jacket');
        $this->actingAs($this->owner)->postJson(route('trips.packing.store', $this->trip), ['label' => 'X', 'list' => 'mine', 'category' => 'Weapons'])
            ->assertUnprocessable();

        for ($i = PackingItem::count(); $i < PackingItem::MAX_PER_LIST; $i++) {
            PackingItem::create(['trip_id' => $this->trip->id, 'user_id' => $this->owner->id, 'label' => "Item {$i}"]);
        }
        $this->actingAs($this->owner)->postJson(route('trips.packing.store', $this->trip), ['label' => 'One more', 'list' => 'mine'])->assertUnprocessable();
    }

    public function test_ai_suggestions_fill_both_lists_cleanly_and_skip_duplicates(): void
    {
        PackingItem::create(['trip_id' => $this->trip->id, 'user_id' => $this->owner->id, 'label' => 'Warm jacket']);
        $this->aiReply([
            ['label' => 'Small first-aid kit', 'category' => 'Health', 'scope' => 'shared', 'reason' => 'for the group'],
            ['label' => 'warm jacket', 'category' => 'Clothing', 'scope' => 'personal', 'reason' => 'lows about 6°C'],
            ['label' => '<script>x</script>Umbrella', 'category' => 'Nonsense', 'scope' => 'personal'],
            ['label' => '   ', 'category' => 'Other', 'scope' => 'personal'],
        ]);

        $res = $this->actingAs($this->owner)->postJson(route('trips.packing.suggest', $this->trip))->assertOk();

        $res->assertJsonPath('added', 2)
            ->assertJsonPath('shared.0.label', 'Small first-aid kit')
            ->assertJsonPath('shared.0.ai', true);
        $mine = collect($res->json('mine'))->pluck('label', 'category');
        $this->assertSame('xUmbrella', $mine['Other']);
        $this->assertSame(2, PackingItem::where('user_id', $this->owner->id)->count());

        Http::assertSent(fn (HttpRequest $r) => str_contains($r['messages'][1]['content'], 'Kyoto, Japan')
            && str_contains($r['messages'][1]['content'], 'Do NOT state any visa'));
    }

    public function test_second_member_gets_their_own_suggestions_without_duplicating_the_shared_list(): void
    {
        $editor = $this->member('editor');
        $this->aiReply([
            ['label' => 'Power strip', 'category' => 'Electronics', 'scope' => 'shared'],
            ['label' => 'Gloves', 'category' => 'Clothing', 'scope' => 'personal'],
        ]);

        $this->actingAs($this->owner)->postJson(route('trips.packing.suggest', $this->trip))->assertOk();
        $this->actingAs($editor)->postJson(route('trips.packing.suggest', $this->trip))->assertOk()
            ->assertJsonCount(1, 'shared')->assertJsonCount(1, 'mine');

        $this->assertSame(1, PackingItem::whereNull('user_id')->count());
        $this->assertSame(1, PackingItem::where('user_id', $editor->id)->count());
    }

    public function test_ai_failure_returns_a_friendly_message_and_saves_nothing(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response([], 500)]);

        $this->actingAs($this->owner)->postJson(route('trips.packing.suggest', $this->trip))
            ->assertStatus(503)->assertJsonPath('message', "Couldn't get suggestions just now. Try again in a moment.");
        $this->assertSame(0, PackingItem::count());
    }

    public function test_deleting_the_trip_removes_its_checklist(): void
    {
        PackingItem::create(['trip_id' => $this->trip->id, 'label' => 'Umbrella']);
        $this->trip->delete();
        $this->assertSame(0, PackingItem::count());
    }

    public function test_only_members_see_the_packing_tab(): void
    {
        $this->actingAs($this->owner)->get(route('trips.show', $this->trip))->assertOk()->assertSee('Packing checklist');

        $this->trip->update(['is_public' => true]);
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('trips.show', $this->trip))->assertOk()->assertDontSee('Packing checklist');
        auth()->logout();
        $this->get(route('trips.show', $this->trip))->assertOk()->assertDontSee('Packing checklist');
    }
}
