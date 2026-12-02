@extends('layouts.site')

@section('title', 'Plan Day ' . $day->day_number . ' your way · ' . $trip->title)

@push('styles')
<style>
  .plan{max-width:680px; margin:40px auto 0; padding:0 24px 60px;}
  .plan h1{font-family:'Inter Tight',sans-serif; font-size:28px; margin:0 0 6px; letter-spacing:-0.015em;}
  .plan .lede{color:var(--text-dim); margin:0 0 22px;}
  .plan .step{border:1px solid var(--line); border-radius:18px; background:rgba(255,255,255,0.94); box-shadow:var(--shadow-sm); padding:22px; margin-bottom:16px;}
  .plan h2{font-family:'Inter Tight',sans-serif; font-size:17px; margin:0 0 4px;}
  .plan .hint{color:var(--text-dim); font-size:13.5px; margin:0 0 12px;}
  .plan .in{width:100%; padding:10px 12px; border:1px solid var(--line); border-radius:10px; background:var(--panel); font:inherit; font-size:14.5px; color:var(--text);}
  .plan .in:focus{outline:2px solid var(--pink-light); border-color:var(--pink);}
  .plan textarea.in{resize:vertical; min-height:84px;}
  .plan label.f{display:block; font-size:12.5px; color:var(--text-dim); margin:14px 0 4px;}
  .vibes{display:flex; flex-wrap:wrap; gap:8px;}
  .vibes label{border:1px solid var(--line); border-radius:999px; padding:7px 13px; font-size:13.5px; cursor:pointer; background:#fff;}
  .vibes label:has(input:checked){border-color:var(--pink); background:var(--panel-2); box-shadow:0 0 0 1px var(--pink) inset;}
  .vibes label:has(input:focus-visible){outline:2px solid var(--pink); outline-offset:2px;}
  .vibes input{position:absolute; opacity:0; pointer-events:none;}
  .slot-h{font:600 12px 'IBM Plex Mono',monospace; letter-spacing:.06em; text-transform:uppercase; color:var(--text-dim); margin:16px 0 6px;}
  .ck{display:flex; gap:12px; align-items:flex-start; border:1px solid var(--line); border-radius:12px; padding:11px 13px; background:#fff; margin-bottom:8px; cursor:pointer;}
  .ck:has(input:checked){border-color:var(--pink); background:var(--panel-2);}
  .ck input{margin-top:4px; width:18px; height:18px; accent-color:#9E4A6E; flex:none;}
  .ck b{display:block; font-size:15px;}
  .ck .meta{font-size:13px; color:var(--text-dim); display:block; margin-top:2px;}
  .ck .badge{font-size:11px; font-weight:600; color:#9E4A6E; background:rgba(158,74,110,.1); border-radius:999px; padding:1px 8px; margin-left:6px;}
  .addrow{display:flex; gap:8px; margin-top:14px; flex-wrap:wrap;} .addrow .in{flex:1; min-width:180px;}
  .bar{display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:16px;}
  .pstatus{font-size:13.5px; color:var(--text-dim); min-height:1.2em; margin-top:10px;} .pstatus.err{color:var(--pink);}
  .plan .note{font-size:12.5px; color:var(--text-dim); margin-top:10px;}
</style>
@endpush

@section('content')
<div class="plan">
  <h1><span class="gtext">Plan Day {{ $day->day_number }}, your way</span></h1>
  <p class="lede">{{ $day->title }} · {{ $day->date->format('D, M j') }}. Tell us what you want first. The AI adds ideas around yours, and only what you tick goes into the day.</p>

  <div class="step" id="s1">
    <h2>1 · What do you already have in mind?</h2>
    <p class="hint">Places, foods or activities you want. One per line. These always make the list.</p>
    <textarea class="in" id="ideas" maxlength="900" placeholder="e.g. Fushimi Inari at sunrise&#10;Try the ramen near the hotel"></textarea>
    <label class="f">What's the vibe?</label>
    <div class="vibes">
      @foreach($vibes as $v)<label><input type="checkbox" name="vibe" value="{{ $v }}">{{ $v }}</label>@endforeach
    </div>
    <label class="f" for="avoid">Anything to skip?</label>
    <input class="in" id="avoid" maxlength="200" placeholder="e.g. crowded temples, long hikes, seafood">
    <div class="bar"><button type="button" class="btn btn-primary" id="go">✨ Suggest ideas around mine</button></div>
    <div class="pstatus" id="status" role="status" aria-live="polite"></div>
  </div>

  <div class="step" id="s2" hidden>
    <h2>2 · Tick what you want in your day</h2>
    <p class="hint">Untick anything that doesn't fit, add your own, or ask for more. Nothing is saved until step 3.</p>
    <div id="list"></div>
    <div class="addrow">
      <input class="in" id="own" maxlength="120" placeholder="Add your own stop…" aria-label="Add your own stop">
      <button type="button" class="btn btn-ghost" id="addOwn">Add</button>
    </div>
    <div class="bar">
      <button type="button" class="btn btn-ghost" id="more">↻ Replace unticked with new ideas</button>
    </div>
  </div>

  <div class="step" id="s3" hidden>
    <h2>3 · Add to Day {{ $day->day_number }}</h2>
    @if($hasStops)
      <div class="vibes" style="margin-bottom:12px;">
        <label><input type="radio" name="mode" value="add" checked>Add to what's already there</label>
        <label><input type="radio" name="mode" value="replace">Replace this day's stops</label>
      </div>
      <p class="note" style="margin:0 0 8px;">Fixed flight and hotel rows are always kept.</p>
    @else
      <input type="radio" name="mode" value="add" checked hidden>
    @endif
    <div class="bar"><button type="button" class="btn btn-primary" id="apply">Add <span id="n">0</span> to my day</button>
      <a href="{{ route('trips.show', $trip) }}#{{ $day->day_number }}" class="btn btn-ghost">Cancel</a></div>
    <div class="pstatus" id="status3" role="status" aria-live="polite"></div>
    <p class="note">AI suggestions can be wrong. Check opening hours and booking rules before you go.</p>
  </div>
</div>

<script>
(() => {
  const SLOTS = @json($slots);
  const urls = {suggest: @json(route('trips.days.plan.suggest', [$trip, $day])), apply: @json(route('trips.days.plan.apply', [$trip, $day]))};
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());
  const $ = id => document.getElementById(id);
  let items = [];          // {…item, checked}
  const rejected = new Set();

  async function post(url, body) {
    const r = await fetch(url, {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify(body)});
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(j.message || (r.status === 429 ? 'Slow down a little, then try again.' : 'Something went wrong. Try again.'));
    return j;
  }
  const ideas = () => $('ideas').value.split('\n').map(s => s.trim()).filter(Boolean).slice(0, 8);
  const vibes = () => [...document.querySelectorAll('input[name=vibe]:checked')].map(i => i.value);

  function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; }

  function render() {
    const list = $('list'); list.textContent = '';
    for (const slot of Object.keys(SLOTS)) {
      const rows = items.map((it, i) => [it, i]).filter(([it]) => it.slot === slot);
      if (!rows.length) continue;
      list.append(el('div', 'slot-h', SLOTS[slot]));
      for (const [it, i] of rows) {
        const lab = el('label', 'ck'), cb = document.createElement('input');
        cb.type = 'checkbox'; cb.checked = it.checked;
        cb.addEventListener('change', () => { it.checked = cb.checked; count(); });
        const body = el('span'), b = el('b', '', it.name);
        if (it.from_you) b.append(el('span', 'badge', 'Your idea'));
        body.append(b);
        const bits = [it.time, it.why, it.tip && ('Tip: ' + it.tip)].filter(Boolean).join(' · ');
        if (bits) body.append(el('span', 'meta', bits));
        lab.append(cb, body); list.append(lab);
      }
    }
    count();
  }
  const count = () => { $('n').textContent = items.filter(i => i.checked).length; $('apply').disabled = !items.some(i => i.checked); };

  async function suggest(isMore) {
    const status = $('status'); status.className = 'pstatus'; status.textContent = 'Thinking… this takes up to a minute.';
    $('go').disabled = $('more').disabled = true;
    const keep = items.filter(i => i.checked);
    if (isMore) items.filter(i => !i.checked).forEach(i => rejected.add(i.name));
    try {
      const j = await post(urls.suggest, {ideas: ideas(), vibes: vibes(), avoid: $('avoid').value,
        keep: keep.map(i => i.name), skip: [...rejected].slice(-30)});
      const fresh = j.items.filter(n => !keep.some(k => k.name.toLowerCase() === n.name.toLowerCase()));
      items = keep.concat(fresh.map(n => ({...n, checked: !!n.from_you})));
      status.textContent = '';
      $('s2').hidden = $('s3').hidden = false; render();
      if (!isMore) $('s2').scrollIntoView({behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth'});
    } catch (e) { status.className = 'pstatus err'; status.textContent = e.message; }
    $('go').disabled = $('more').disabled = false;
  }

  $('go').addEventListener('click', () => suggest(false));
  $('more').addEventListener('click', () => suggest(true));
  const addOwn = () => {
    const v = $('own').value.trim(); if (!v) return;
    items.push({name: v.slice(0, 120), slot: 'afternoon', time: null, why: 'Your idea.', tip: null, cost_min: null, cost_max: null, from_you: true, checked: true});
    $('own').value = ''; render();
  };
  $('addOwn').addEventListener('click', addOwn);
  $('own').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); addOwn(); } });

  $('apply').addEventListener('click', async () => {
    const st = $('status3'); st.className = 'pstatus'; st.textContent = 'Adding…'; $('apply').disabled = true;
    try {
      const j = await post(urls.apply, {mode: document.querySelector('input[name=mode]:checked').value,
        items: items.filter(i => i.checked).map(({checked, ...rest}) => rest)});
      location.href = j.redirect;
    } catch (e) { st.className = 'pstatus err'; st.textContent = e.message; $('apply').disabled = false; }
  });
})();
</script>
@endsection
