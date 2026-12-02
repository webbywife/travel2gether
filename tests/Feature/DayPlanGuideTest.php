<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DayPlanGuideTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openrouter.api_key' => 'sk-or-test', 'services.openrouter.model' => 'vendor/model']);
        $this->owner = User::factory()->create();
        $this->trip = Trip::create([
            'slug' => 'kyoto-plan', 'title' => 'Kyoto', 'destination' => 'Kyoto, Japan', 'currency' => 'PHP',
            'start_date' => '2027-11-20', 'end_date' => '2027-11-22', 'is_public' => false, 'created_by' => $this->owner->id,
        ]);
        $this->trip->members()->attach($this->owner->id, ['role' => 'owner']);
        foreach ([1, 2, 3] as $n) {
            $this->trip->days()->create(['day_number' => $n, 'date' => "2027-11-" . (19 + $n), 'title' => "Day $n", 'source' => 'skeleton', 'sort' => $n, 'hiccups' => []]);
        }
    }

    private function day() { return $this->trip->days()->where('day_number', 2)->first(); }

    private function fake(array $items): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => $items])], 'finish_reason' => 'stop']]])]);
    }

    public function test_users_own_ideas_are_kept_even_if_the_ai_drops_them(): void
    {
        $this->fake([['name' => 'Nishiki Market', 'slot' => 'lunch', 'why' => 'Food stalls', 'from_you' => false]]);
        $res = $this->actingAs($this->owner)->postJson(route('trips.days.plan.suggest', [$this->trip, $this->day()]),
            ['ideas' => ['Fushimi Inari at sunrise'], 'vibes' => ['Food first']])->assertOk();
        $this->assertSame('Fushimi Inari at sunrise', $res->json('items.0.name'));
        $this->assertTrue($res->json('items.0.from_you'));
        $this->assertSame(0, $this->day()->stops()->count(), 'suggest must not save anything');
    }

    public function test_apply_saves_only_ticked_items_cleaned_and_protects_day_from_draft_all(): void
    {
        $this->actingAs($this->owner)->postJson(route('trips.days.plan.apply', [$this->trip, $this->day()]), [
            'mode' => 'add',
            'items' => [
                ['name' => '<script>x</script>Kinkaku-ji', 'slot' => 'morning', 'time' => '09:00', 'why' => 'Golden pavilion', 'cost_min' => 500, 'cost_max' => 400],
                ['name' => 'Ramen', 'slot' => 'bogus', 'time' => 'nope', 'why' => 'Lunch'],
            ],
        ])->assertOk()->assertJsonPath('added', 2);

        $day = $this->day()->fresh();
        $this->assertSame('manual', $day->source);
        $stops = $day->stops()->with('options')->orderBy('sort')->get();
        $this->assertCount(2, $stops);
        $this->assertSame('xKinkaku-ji', $stops[0]->options[0]->name);
        $this->assertSame(400, $stops[0]->options[0]->cost_min);
        $this->assertSame('afternoon', strtolower($stops[1]->title));
        $this->assertNull($stops[1]->time);
    }

    public function test_replace_keeps_anchors_and_viewers_cannot_use_it(): void
    {
        $day = $this->day();
        $day->stops()->create(['sort' => 0, 'title' => 'Hotel check-out', 'is_anchor' => true]);
        $day->stops()->create(['sort' => 1, 'title' => 'Old stop']);

        $viewer = User::factory()->create();
        $this->trip->members()->attach($viewer->id, ['role' => 'viewer']);
        $this->actingAs($viewer)->postJson(route('trips.days.plan.apply', [$this->trip, $day]),
            ['mode' => 'add', 'items' => [['name' => 'X', 'slot' => 'lunch']]])->assertForbidden();

        $this->actingAs($this->owner)->postJson(route('trips.days.plan.apply', [$this->trip, $day]),
            ['mode' => 'replace', 'items' => [['name' => 'New place', 'slot' => 'lunch']]])->assertOk();
        $titles = $day->stops()->orderBy('sort')->pluck('title')->all();
        $this->assertSame(['Hotel check-out', 'Lunch'], $titles);
    }

    public function test_cannot_touch_another_trips_day_and_page_renders(): void
    {
        $other = Trip::create(['slug' => 'other', 'title' => 'O', 'destination' => 'Paris', 'start_date' => '2027-01-01', 'end_date' => '2027-01-02', 'is_public' => false, 'created_by' => $this->owner->id]);
        $otherDay = $other->days()->create(['day_number' => 1, 'date' => '2027-01-01', 'title' => 'D', 'source' => 'skeleton', 'sort' => 1, 'hiccups' => []]);
        $other->members()->attach($this->owner->id, ['role' => 'owner']);

        $this->actingAs($this->owner)->postJson(route('trips.days.plan.apply', [$this->trip, $otherDay]),
            ['mode' => 'add', 'items' => [['name' => 'X', 'slot' => 'lunch']]])->assertNotFound();
        $this->actingAs($this->owner)->get(route('trips.days.plan', [$this->trip, $this->day()]))
            ->assertOk()->assertSee('Plan Day 2, your way');
    }

    public function test_applied_options_get_a_credited_pexels_photo(): void
    {
        config(['services.pexels.api_key' => 'test-key']);
        Http::fake(['api.pexels.com/*' => Http::response(['photos' => [[
            'src' => ['medium' => 'https://images.pexels.com/photos/9/k.jpeg'], 'photographer' => 'Ana', 'url' => 'https://www.pexels.com/photo/9/',
        ]]])]);

        $this->actingAs($this->owner)->postJson(route('trips.days.plan.apply', [$this->trip, $this->day()]),
            ['mode' => 'add', 'items' => [['name' => 'Kinkaku-ji Temple', 'slot' => 'morning']]])->assertOk();

        $opt = $this->day()->stops()->first()->options()->first();
        $this->assertSame('https://images.pexels.com/photos/9/k.jpeg', $opt->thumb_url);
        $this->assertSame('Photo: Ana / Pexels', $opt->photo_credit);
    }
}
