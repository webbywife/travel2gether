@php
    /** @var \App\Models\Trip $trip */
    $currency = $trip->currency ?? 'USD';
    $sym = ['USD' => '$', 'PHP' => '₱', 'KRW' => '₩', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥', 'HKD' => 'HK$', 'SGD' => 'S$',
        'AUD' => 'A$', 'CAD' => 'C$', 'TWD' => 'NT$', 'THB' => '฿', 'VND' => '₫', 'TRY' => '₺'][$currency] ?? ($currency . ' ');
    // Live rate for the budget's "total in …" (PHP by default, USD for a peso trip; the viewer can pick another).
    // null when no rate source answered — then we show "—", never a guess.
    $fxTo = $fxTo ?? 'PHP';
    $fxRate = ($phpRate ?? null)['rate'] ?? null;

    $budgetByCat = $trip->budgetLines->groupBy('category');

    // Budget category -> slug + colour for the worksheet + doughnut. Known
    // categories keep a fixed colour; anything else (AI-generated trips) gets
    // the next colour from the palette so it still charts.
    $known = [
        'Registration'  => ['slug' => 'reg',     'color' => '#B48FD9'],
        'Rail & entry'  => ['slug' => 'reg',     'color' => '#B48FD9'],
        'Shopping'      => ['slug' => 'shop',    'color' => '#D98FC2'],
        'Meals'         => ['slug' => 'meals',   'color' => '#C77DA2'],
        'Accommodation' => ['slug' => 'accom',   'color' => '#E88FAE'],
        'Insurance'     => ['slug' => 'ins',     'color' => '#C22A66'],
        'Transpo'       => ['slug' => 'transpo', 'color' => '#5B8C7B'],
        'Transport'     => ['slug' => 'transpo', 'color' => '#5B8C7B'],
        'Communication' => ['slug' => 'comm',    'color' => '#8E7986'],
    ];
    $palette = ['#B48FD9', '#D98FC2', '#C77DA2', '#E88FAE', '#5B8C7B', '#8E7986', '#7156A8', '#C2843A'];
    $catMeta = [];
    $i = 0;
    foreach ($budgetByCat->keys() as $cat) {
        $catMeta[$cat] = $known[$cat] ?? ['slug' => \Illuminate\Support\Str::slug($cat) ?: 'cat'.$i, 'color' => $palette[$i % count($palette)]];
        $i++;
    }
    // Packing checklist: trip members only, never on the public samples.
    $showPacking = ($role ?? null) !== null && ! ($trip->is_public && $trip->created_by === null);
    $sequence = $trip->days->pluck('day_number')->map(fn ($n) => (string) $n)->push('map')
        ->when($showPacking, fn ($c) => $c->push('packing'))->push('budget')->all();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
@php $isSample = $trip->is_public && $trip->created_by === null; @endphp
<title>@if($isSample){{ $trip->days->count() }}-day {{ \Illuminate\Support\Str::before($trip->destination, ',') }} itinerary — {{ $trip->title }}@if($trip->tagline): {{ $trip->tagline }}@endif · Travel2gether @else{{ $trip->title }}@if($trip->tagline) — {{ $trip->tagline }}@endif @endif</title>
<link rel="canonical" href="{{ route('trips.show', $trip) }}">
@unless($isSample)<meta name="robots" content="noindex">@endunless
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
@include('partials.favicon')
{{-- Inside the homepage's live preview: no site header or ribbon (set before first paint). --}}
<script>if (window.self !== window.top) document.documentElement.classList.add('in-frame');</script>
<style>.in-frame body > .navbar, .in-frame .sample-ribbon{display:none !important;}</style>
<meta name="description" content="@if($isSample){{ $trip->days->count() }}-day {{ \Illuminate\Support\Str::before($trip->destination, ',') }} itinerary you can copy: {{ $trip->subhead ?? $trip->title }}@else{{ $trip->subhead ?? $trip->title }}@endif">
@if($isSample)
@php
    $ld = ["\x40context" => 'https://schema.org', '@type' => 'TouristTrip',
        'name' => $trip->days->count() . '-day ' . \Illuminate\Support\Str::before($trip->destination, ',') . ' itinerary',
        'description' => $trip->subhead ?? $trip->title, 'url' => route('trips.show', $trip),
        'provider' => ['@type' => 'Organization', 'name' => 'Travel2gether', 'url' => url('/')],
        'itinerary' => ['@type' => 'ItemList', 'numberOfItems' => $trip->days->count(),
            'itemListElement' => $trip->days->values()->map(fn ($d, $i) => ['@type' => 'ListItem', 'position' => $i + 1,
                'name' => 'Day ' . $d->day_number . ': ' . $d->title])->all()]];
@endphp
<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
<meta property="og:title" content="{{ $trip->title }}{{ $trip->tagline ? ' — '.$trip->tagline : '' }}">
<meta property="og:description" content="{{ $trip->subhead ?? $trip->title }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ asset('img/share/og-home.jpg') }}">
<meta name="twitter:card" content="summary_large_image">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:ital,wght@0,400;0,500;0,600;1,400&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"
        integrity="sha384-DhxhYObIMeMNGyAG7iK11OHzBIKyEIeRL0ad1iFPAOwZB8iirUlTT0O/WJJUk8+o"
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<style>
  :root{
    --bg:#FFFFFF;
    --panel:#FFF8FA;
    --panel-2:#FDEAF1;
    --pink:#C22A66;
    --pink-light:#F6A9C6;
    --accent:#9E4A6E;      /* warm plum — replaces the prototype's gold accent */
    --lavender:#7156A8;
    --text:#3A2E38;
    --text-dim:#6B5860;
    --line: rgba(58,46,56,0.12);
  }
  *{box-sizing:border-box;}
  body{
    margin:0;
    color:var(--text);
    font-family:'Inter Tight', sans-serif;
    font-size:17px;
    line-height:1.6;
    padding:56px 20px 80px;
    background: linear-gradient(rgba(255, 255, 255, 0.62), rgba(255, 255, 255, 0.62)), radial-gradient(circle at 12% 8%, rgba(225, 74, 128, 0.05), transparent 40%), radial-gradient(circle at 88% 18%, rgba(180, 143, 217, 0.05), transparent 40%), url(/img/bg-pattern.webp), var(--bg);
    background-repeat: repeat-x;
    background-size: 1200px;
    background-position: center, center, center, center top, center;
    background-attachment: fixed, fixed, fixed, fixed, fixed;
    border-top: 5px solid #bf2a64;
  }
  @media (prefers-reduced-motion: reduce){ body{background-attachment:scroll;} }
  .wrap{max-width:860px; margin:0 auto; padding:25px; background:rgb(255 255 255 / 92%); border-radius:10px; border:2px solid var(--pink);}
  /* The shared site header spans the full width: cancel the body's padding around it. */
  body > .navbar{margin:-56px -20px 22px;}
  .sample-ribbon{
    position:relative; z-index:5; display:flex; align-items:center; justify-content:space-between; gap:12px;
    max-width:860px; margin:0 auto 14px; padding:9px 16px; border-radius:12px;
    background:var(--pink); color:#fff; text-decoration:none; font-size:13px;
    font-family:'IBM Plex Mono',monospace; letter-spacing:0.02em;
  }
  .sample-ribbon a{color:#fff; text-decoration:none;}
  .sample-ribbon b{font-weight:700; border-bottom:1px solid rgba(255,255,255,0.6);}
  .sample-ribbon .home{opacity:0.85;}
  @media (max-width:560px){ .sample-ribbon{flex-direction:column; gap:3px; text-align:center;} }

  /* live viewers (Reverb presence) */
  .viewers{display:none; align-items:center; gap:8px; max-width:860px; margin:0 auto 12px; padding:8px 14px;
    background:var(--panel); border:1px solid var(--line); border-radius:999px; font-size:12.5px; color:var(--text-dim);}
  .viewers.on{display:flex;}
  .viewers .dot{width:7px; height:7px; border-radius:50%; background:#3BA776; box-shadow:0 0 0 3px rgba(59,167,118,0.18);}
  .viewers .who{font-family:'IBM Plex Mono',monospace; color:var(--text);}
  .viewers .av{display:inline-flex; align-items:center; justify-content:center; width:22px; height:22px; border-radius:50%;
    background:var(--grad, linear-gradient(102deg,#C22A66,#6E54A6)); color:#fff; font-size:10px; font-weight:700; margin-left:-6px; border:2px solid #fff;}
  .viewers .av:first-of-type{margin-left:4px;}

  /* collaboration bar */
  .collab{max-width:860px; margin:0 auto 14px; display:flex; flex-wrap:wrap; align-items:center; gap:10px 14px;
    padding:10px 16px; background:var(--panel); border:1px solid var(--line); border-radius:12px; font-size:13px;}
  .essentials{margin-top:12px; border:1px solid var(--line); border-radius:12px; background:#fff; padding:10px 14px; font-size:13.5px;}
  .essentials summary{cursor:pointer; font-weight:600; list-style:none;}
  .essentials summary::-webkit-details-marker{display:none;}
  .ess-body{margin-top:10px; color:var(--text-dim);}
  .ess-body h4{margin:12px 0 4px; font-size:12.5px; letter-spacing:.04em; text-transform:uppercase; color:var(--text);}
  .ess-body ul{margin:0; padding:0; list-style:none;}
  .ess-body li{display:flex; justify-content:space-between; gap:12px; padding:3px 0;}
  .ess-body a{color:var(--pink); text-decoration:none; font-weight:600; white-space:nowrap;}
  .ess-note{font-size:12px; margin-top:12px;}
  .book-card{display:flex; flex-wrap:wrap; gap:8px 10px; align-items:center; margin:0 0 16px; padding:12px 14px; border:1px solid var(--line); border-radius:12px; background:#fff; font-size:14px;}
  .trip-map{height:min(70vh,520px); min-height:340px; border:1px solid var(--line); border-radius:14px; overflow:hidden; background:var(--panel-2);}
  .map-controls{display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:0 0 10px;}
  .chip-btn{border:1px solid var(--line); background:#fff; border-radius:999px; padding:7px 13px; font:inherit; font-size:13px; cursor:pointer; color:var(--text);}
  .chip-btn[aria-pressed=true]{border-color:var(--pink); background:var(--panel-2);}
  .chip-btn:disabled{opacity:.5; cursor:not-allowed;}
  .map-legend{display:flex; flex-wrap:wrap; gap:6px 16px; list-style:none; padding:0; margin:12px 0 0; font-size:12.5px; color:var(--text-dim);}
  .map-legend i{display:inline-block; width:12px; height:12px; border-radius:50%; margin-right:6px; vertical-align:-1px;}
  .map-legend i.sq{border-radius:3px;}
  .pin{width:26px; height:26px; border-radius:50%; color:#fff; font:600 12px 'IBM Plex Mono',monospace; display:flex; align-items:center; justify-content:center; border:2px solid #fff; box-shadow:0 1px 4px rgba(0,0,0,.35); cursor:pointer;}
  .pin.sq{border-radius:6px; width:24px; height:24px; font-size:11px;}
  .collab input[type=date]{padding:7px 10px; border:1px solid var(--line); border-radius:10px; background:#fff; font:inherit; font-size:13.5px; color:var(--text);}
  .collab input[type=date]:focus{outline:2px solid var(--pink-light); border-color:var(--pink);}
  .collab .roster{display:flex; align-items:center;}
  .collab .av{display:inline-flex; align-items:center; justify-content:center; width:24px; height:24px; border-radius:50%;
    background:linear-gradient(102deg,#C22A66,#6E54A6); color:#fff; font-size:10.5px; font-weight:700; border:2px solid #fff; margin-left:-7px;}
  .collab .av:first-child{margin-left:0;}
  .collab .role-tag{font-family:'IBM Plex Mono',monospace; font-size:10px; letter-spacing:0.06em; text-transform:uppercase;
    color:var(--text-dim); border:1px solid var(--line); border-radius:999px; padding:2px 8px;}
  .collab .btn-sm{font-family:'Inter Tight',sans-serif; font-size:12.5px; font-weight:600; padding:6px 12px; border-radius:999px;
    border:1px solid var(--pink); color:var(--pink); background:#fff; cursor:pointer; text-decoration:none;}
  .collab .btn-sm.solid{background:linear-gradient(135deg,#C22A66,#8E3A73); color:#fff; border-color:transparent;}
  .collab form{display:inline;}
  .share-panel{max-width:860px; margin:0 auto 14px; border:1px solid var(--line); border-radius:12px; background:#fff; overflow:hidden;}
  .share-panel > summary{list-style:none; cursor:pointer; padding:12px 16px; font-weight:600; font-size:13.5px; color:var(--text);
    background:var(--panel); display:flex; justify-content:space-between; align-items:center;}
  .share-panel > summary::-webkit-details-marker{display:none;}
  .share-panel .body{padding:16px; display:flex; flex-direction:column; gap:16px;}
  .share-panel h4{margin:0 0 8px; font-size:12px; letter-spacing:0.08em; text-transform:uppercase; color:var(--text-dim); font-family:'IBM Plex Mono',monospace;}
  .share-row{display:flex; flex-wrap:wrap; align-items:center; gap:8px; font-size:13px;}
  .share-row select, .share-row input{font-family:'Inter Tight',sans-serif; font-size:13px; padding:7px 10px; border:1px solid var(--line); border-radius:8px; background:var(--panel);}
  .share-row input.link{flex:1; min-width:200px; font-family:'IBM Plex Mono',monospace; font-size:11.5px; color:var(--text-dim);}
  .share-list{display:flex; flex-direction:column; gap:6px;}
  .share-list .item{display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:8px 10px; border:1px solid var(--line); border-radius:8px; font-size:13px;}
  .share-list .item .grow{flex:1; min-width:120px;}
  .share-list .muted{color:var(--text-dim); font-size:12px;}
  .link-btn{background:none; border:none; color:var(--pink); font:inherit; font-size:12.5px; cursor:pointer; padding:0; text-decoration:underline;}
  .mono{font-family:'IBM Plex Mono', monospace;}

  .gt{
    background:linear-gradient(102deg, #C22A66 0%, #A5357A 46%, #6E54A6 100%);
    -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent; color:transparent;
  }
  .eyebrow{font-family:'IBM Plex Mono', monospace; font-size:13px; letter-spacing:0.18em; color:var(--pink); text-transform:uppercase; margin-bottom:14px; font-weight:500;}
  h1{font-family:'Inter Tight', sans-serif; font-weight:700; font-size:56px; line-height:1.05; margin:0 0 12px; letter-spacing:-0.01em;}
  h1 span{background:linear-gradient(102deg,#C22A66,#A5357A 46%,#6E54A6); -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent; color:transparent;}
  .title-row{display:flex; align-items:flex-start; justify-content:space-between; gap:16px; flex-wrap:wrap;}
  .title-row h1{flex:1; min-width:260px;}
  .print-link{
    display:inline-flex; align-items:center; gap:6px; margin-top:10px; font-size:13.5px; font-weight:500;
    color:var(--text-dim); background:var(--panel); border:1px solid var(--line); border-radius:999px;
    padding:8px 16px; text-decoration:none; white-space:nowrap;
  }
  .print-link:hover{color:var(--pink); border-color:var(--pink-light);}
  @media print{.print-link{display:none;}}
  .subhead{color:var(--text-dim); font-size:18px; max-width:560px; margin:0 0 34px; line-height:1.65;}
  .visa-badge{display:inline-block; font-size:13px; padding:8px 14px; border-radius:999px; margin:0 0 18px; max-width:560px; line-height:1.5;}
  .visa-badge.visa-visa_free{background:rgba(59,167,118,0.12); color:#2f6d54;}
  .visa-badge.visa-evisa{background:rgba(113,86,168,0.12); color:#5a4488;}
  .visa-badge.visa-required{background:rgba(194,42,102,0.08); color:var(--accent);}

  .pass-row{display:flex; gap:10px; margin-bottom:18px;}
  .pass{position:relative; background:var(--panel); border:1px solid var(--line); border-radius:12px; display:flex; overflow:hidden; flex:1; box-shadow:0 2px 10px rgba(58,46,56,0.05);}
  .pass-seg{flex:1; padding:12px 16px;}
  .pass-seg + .pass-seg{border-left:1px dashed rgba(58,46,56,0.18);}
  .pass-route{font-family:'Inter Tight', sans-serif; font-weight:700; font-size:15px; margin:0 0 3px;}
  .pass-route .arrow{color:var(--pink); padding:0 4px;}
  .pass-date{font-family:'IBM Plex Mono', monospace; font-size:10.5px; color:var(--accent); margin-bottom:8px;}
  .pass-grid{display:grid; grid-template-columns:1fr 1fr 1fr; gap:6px 10px;}
  .pass-item .k{font-size:9px; letter-spacing:0.06em; text-transform:uppercase; color:var(--text-dim); margin-bottom:1px;}
  .pass-item .v{font-family:'IBM Plex Mono', monospace; font-size:11.5px; color:var(--text);}
  .pass-stub{width:74px; background:var(--panel-2); display:flex; flex-direction:column; align-items:center; justify-content:center; gap:3px; padding:10px 6px; text-align:center;}
  .pass-stub .tag{font-family:'IBM Plex Mono',monospace; font-size:8.5px; color:var(--text-dim); line-height:1.3;}
  .pass-stub .flight{font-family:'Inter Tight', sans-serif; font-weight:700; font-size:13px; color:var(--pink);}

  .stats{display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin:26px 0 18px;}
  .stat{background:var(--panel); border:1px solid var(--line); border-radius:12px; padding:16px 14px; text-align:center; box-shadow:0 2px 10px rgba(58,46,56,0.05);}
  .stat .num{font-family:'Inter Tight',sans-serif; font-weight:700; font-size:28px; background:linear-gradient(102deg,#C22A66,#A5357A 46%,#6E54A6); -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent; color:transparent;}
  .stat .lbl{font-size:12.5px; color:var(--text-dim); margin-top:5px;}

  .meaning{margin-top:12px; border-left:2px solid var(--pink); padding:12px 18px; font-size:15px; color:var(--text-dim); background:rgba(225,74,128,0.05); border-radius:0 10px 10px 0;}
  .meaning b{color:var(--text);}
  .hiccup{margin-top:12px; border-left:2px solid var(--accent); padding:12px 18px; font-size:14.5px; color:var(--text-dim); background:rgba(158,74,110,0.06); border-radius:0 10px 10px 0;}
  .hiccup b{color:var(--text);}
  .hiccup ul{margin:8px 0 0; padding-left:18px;}
  .hiccup li{margin-bottom:6px; line-height:1.5;}
  .hiccup li:last-child{margin-bottom:0;}

  .tabbar{display:flex; flex-direction:column; gap:14px; margin:36px 0 0; padding-bottom:4px;}
  .tab-days{display:flex; flex-wrap:wrap; gap:8px;}
  .tab-tools{display:flex; flex-wrap:wrap; align-items:center; gap:8px;}
  .tools-label{font-size:11px; letter-spacing:0.08em; text-transform:uppercase; color:var(--text-dim); margin-right:4px;}
  .tab.tool{flex:0 0 auto; min-width:0; display:inline-flex; align-items:center; gap:8px; border-radius:999px; padding:9px 18px; background:#fff;}
  .tab.tool .t-title{font-size:14.5px;}
  @media (max-width:480px){ .tools-label{display:none;} .tab.tool{padding:8px 14px; gap:6px;} }
  .tab{flex:1 1 132px; min-width:120px; background:var(--panel); border:1px solid var(--line); border-radius:12px 12px 0 0; padding:12px 14px; text-align:left; cursor:pointer; font-family:'Inter Tight', sans-serif; color:var(--text-dim); transition:background 0.15s ease, color 0.15s ease;}
  .tab:hover{background:var(--panel-2);}
  .tab .t-num{font-family:'IBM Plex Mono', monospace; font-size:11px; letter-spacing:0.05em; text-transform:uppercase; display:block; margin-bottom:3px;}
  .tab .t-title{font-family:'Inter Tight', sans-serif; font-weight:700; font-size:14.5px; color:var(--text); line-height:1.3;}
  .tab.active{background:var(--pink); border-color:var(--pink);}
  .tab.active .t-num, .tab.active .t-title{color:#FFFFFF;}

  .panels{background:var(--panel); border:1px solid var(--line); border-radius:0 14px 14px 14px; padding:26px 26px 30px; box-shadow:0 2px 10px rgba(58,46,56,0.05);}
  .day-panel{display:none;}
  .day-panel.active{display:block;}

  .day-head{margin-bottom:14px;}
  .ai-day{margin:10px 0 4px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;}
  .ai-btn{font-family:'Inter Tight',sans-serif; font-size:13px; font-weight:600; padding:8px 14px; border-radius:999px;
    border:1px solid var(--pink); background:linear-gradient(135deg,#C22A66,#7156A8); color:#fff; cursor:pointer;}
  .ai-btn:hover{opacity:0.92;}
  .ai-btn:disabled{opacity:0.55; cursor:default;}
  .tl{display:flex; align-items:center; gap:14px; padding:12px 16px; margin-top:10px; background:var(--panel-2); border:1px solid var(--line); border-radius:14px; max-width:520px;}
  .tl-mascot{width:64px; height:64px; object-fit:contain; flex:none; animation:tl-bob 1.8s ease-in-out infinite;}
  .tl-body{flex:1; min-width:0;}
  .tl-msg{font-weight:600; font-size:14px; margin-bottom:8px; min-height:1.3em;}
  .tl-track{position:relative; height:18px; margin-bottom:6px; border-bottom:2px dotted var(--pink-light, var(--line));}
  .tl-plane{position:absolute; left:0; bottom:-9px; font-size:16px; color:var(--pink); animation:tl-fly 3.2s linear infinite;}
  @keyframes tl-bob{0%,100%{transform:translateY(0) rotate(-2deg);} 50%{transform:translateY(-6px) rotate(2deg);}}
  @keyframes tl-fly{0%{left:0; opacity:0;} 10%{opacity:1;} 90%{opacity:1;} 100%{left:calc(100% - 16px); opacity:0;}}
  @media (prefers-reduced-motion:reduce){ .tl-mascot,.tl-plane{animation:none;} .tl-plane{left:calc(50% - 8px);} }
  .ai-hint{font-size:11.5px; color:var(--text-dim); font-family:'IBM Plex Mono',monospace;}
  .day-date{font-family:'IBM Plex Mono', monospace; font-size:13.5px; color:var(--text-dim); letter-spacing:0.06em; text-transform:uppercase;}
  .day-title{font-family:'Inter Tight', sans-serif; font-weight:700; font-size:30px; margin:4px 0 0;}
  .day-title .kr{color:var(--text-dim); font-size:16px; font-weight:500; margin-left:8px;}
  .hotel-note{font-size:13px; color:var(--text-dim); margin:6px 0 0;}
  .hotel-note b{color:var(--text);}

  .weather{display:flex; align-items:center; gap:14px; margin-top:16px; background:var(--panel-2); border:1px solid var(--line); border-radius:12px; padding:14px 18px;}
  .weather .temp{font-family:'Inter Tight', sans-serif; font-weight:700; font-size:22px; color:var(--accent); white-space:nowrap;}
  .weather .temp span{color:var(--pink); font-size:14px; font-weight:500;}
  .weather .wdesc{font-size:14.5px; color:var(--text-dim); line-height:1.55;}
  .weather .wdesc b{color:var(--text); font-weight:600;}
  .weather .wsource{display:block; margin-top:6px; font-family:'IBM Plex Mono', monospace; font-size:11.5px; letter-spacing:0.02em; color:var(--text-dim); opacity:0.75;}
  .wtag{display:inline-block; font-family:'IBM Plex Mono', monospace; font-size:9px; letter-spacing:0.06em; text-transform:uppercase; color:var(--lavender); border:1px solid var(--lavender); border-radius:999px; padding:2px 8px; margin-left:6px; vertical-align:2px;}

  .outfit-photos{display:flex; gap:10px; margin-top:10px; flex-wrap:wrap;}
  .outfit-photo-item{display:flex; flex-direction:column; align-items:center; gap:5px;}
  .outfit-photo{width:118px; height:118px; border-radius:12px; object-fit:cover; object-position:center; flex-shrink:0; border:1px solid var(--line); cursor:zoom-in; transition:opacity 0.15s ease;}
  .outfit-photo:hover{opacity:0.85;}
  .outfit-photo-label{font-family:'IBM Plex Mono', monospace; font-size:10.5px; letter-spacing:0.04em; color:var(--text-dim);}

  .lightbox{display:none; position:fixed; inset:0; background:rgba(20,10,15,0.82); z-index:1000; align-items:center; justify-content:center; padding:24px; cursor:zoom-out;}
  .lightbox.open{display:flex;}
  .lightbox img{max-width:min(600px, 92vw); max-height:88vh; border-radius:14px; box-shadow:0 20px 60px rgba(0,0,0,0.4);}
  .lightbox-close{position:absolute; top:18px; right:22px; width:38px; height:38px; border-radius:50%; border:none; background:rgba(255,255,255,0.15); color:#fff; font-size:20px; line-height:1; cursor:pointer;}
  .lightbox-close:hover{background:rgba(255,255,255,0.28);}

  .outfit{display:flex; gap:8px; flex-wrap:wrap; align-content:flex-start; margin-top:10px;}
  .outfit .chip{font-family:'IBM Plex Mono', monospace; font-size:12.5px; color:var(--lavender); border:1px solid var(--lavender); border-radius:999px; padding:5px 12px; white-space:nowrap;}
  @media (max-width:480px){ .outfit-photo{width:88px; height:88px;} }

  .day-media{display:grid; grid-template-columns:1fr; gap:10px; margin-top:16px;}
  .day-media iframe{width:100%; height:220px; border:1px solid var(--line); border-radius:12px;}
  .day-media .cap{display:flex; justify-content:space-between; font-size:12px; color:var(--text-dim); margin-top:-4px;}

  .stops{margin-top:20px; background:var(--bg); border:1px solid var(--line); border-radius:14px; padding:6px 18px;}
  .stop{display:grid; grid-template-columns:76px 1fr; gap:14px; padding:14px 0; border-bottom:1px solid var(--line);}
  .stop:last-child{border-bottom:none;}
  .stop .time{font-family:'IBM Plex Mono', monospace; font-size:13.5px; color:var(--accent); padding-top:2px; font-weight:500;}
  .stop .what{font-weight:500; font-size:16.5px; line-height:1.5;}
  .stop .what b{font-weight:600;}
  .stop .note{color:var(--text-dim); font-size:14.5px; margin-top:4px; line-height:1.55;}
  .pin{margin-left:8px; font-size:12px; font-weight:500; color:var(--pink); text-decoration:none; border-bottom:1px dotted var(--pink); white-space:nowrap;}
  .pin:hover{opacity:0.7;}
  .stop .cost{display:inline-block; font-family:'IBM Plex Mono', monospace; font-size:12px; font-weight:500; color:var(--pink); background:var(--panel-2); border-radius:999px; padding:2px 9px; margin-left:8px; vertical-align:1px;}
  .stop-hiccup{margin-top:6px; font-size:13px; color:var(--accent);}

  .opt-label{font-family:'IBM Plex Mono', monospace; font-size:11px; letter-spacing:0.06em; text-transform:uppercase; color:var(--text-dim); margin:10px 0 6px;}
  .opt-grid{display:flex; flex-direction:column; gap:8px;}
  .opt-card{background:var(--bg); border:1px solid var(--line); border-radius:10px; padding:10px 14px 12px; cursor:pointer; transition:border-color 0.15s ease, background 0.15s ease;}
  .opt-card:hover{border-color:var(--pink-light);}
  .opt-card.pick{border-color:var(--pink); background:var(--panel-2);}
  .stop-photo{margin:8px 0 10px; max-width:440px;}
  .stop-photo img{display:block; width:100%; aspect-ratio:16/9; object-fit:cover; border-radius:12px; background:var(--panel-2); border:1px solid var(--line);}
  .stop-photo figcaption{font-size:11.5px; color:var(--text-dim); margin-top:4px;}
  .stop-photo figcaption a{color:inherit;}
  /* Phase 3 — weather swap prompt */
  .wx-alert{margin:2px 0 10px; padding:10px 12px; border-radius:10px; font-size:13.5px; line-height:1.5;
    background:rgba(113,86,168,0.08); border:1px solid rgba(113,86,168,0.25); color:var(--text);}
  .wx-alert b{font-weight:600;}
  .wx-alert .wx-swap{margin-top:8px; display:inline-flex; align-items:center; gap:6px; border:0; cursor:pointer;
    background:var(--grad-soft, #8E3A73); color:#fff; font:600 12.5px/1 Inter,sans-serif; padding:8px 12px; border-radius:999px;}
  .wx-alert .wx-delta{font-family:'IBM Plex Mono',monospace; font-weight:500; opacity:0.9;}
  .opt-card .wx-badge{font-family:'IBM Plex Mono',monospace; font-size:10px; letter-spacing:0.04em; color:var(--text-dim); margin-left:6px;}
  #pickDelta{color:var(--text-dim);}
  .opt-hint{font-family:'IBM Plex Mono', monospace; font-size:12px; color:var(--text-dim); margin:-18px 0 26px;}
  .opt-num{font-family:'IBM Plex Mono', monospace; font-size:10px; letter-spacing:0.08em; text-transform:uppercase; color:var(--text-dim); margin-bottom:3px;}
  .opt-top{display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;}
  .opt-name{font-weight:600; font-size:15px;}
  .opt-tag{font-family:'IBM Plex Mono', monospace; font-size:9px; letter-spacing:0.06em; text-transform:uppercase; color:#fff; background:var(--pink); border-radius:999px; padding:2px 8px; white-space:nowrap;}
  .opt-tag.sponsored{background:var(--lavender);}
  .opt-meta{display:flex; gap:14px; flex-wrap:wrap; font-family:'IBM Plex Mono', monospace; font-size:11.5px; color:var(--accent); margin:5px 0 6px;}
  .opt-photo{margin:0 0 8px; border-radius:8px; overflow:hidden; background:var(--panel-2);}
  .opt-photo img{display:block; width:100%; height:120px; object-fit:cover;}
  .opt-photo figcaption{font-size:10.5px; color:var(--text-dim); padding:3px 8px; background:rgba(255,255,255,.85);}
  .opt-photo figcaption a{color:inherit;}
  .opt-note{font-size:13.5px; color:var(--text-dim); line-height:1.5;}
  .opt-card .pin{margin-left:0; display:inline-block; margin-top:6px;}

  .rec-row{display:flex; align-items:center; gap:6px; margin-top:8px;}
  .rec-btn{
    display:inline-flex; align-items:center; gap:5px; font-size:12.5px; font-weight:500;
    color:var(--text-dim); background:var(--bg); border:1px solid var(--line); border-radius:999px;
    padding:4px 10px; cursor:pointer; font-family:'Inter Tight', sans-serif; line-height:1.4;
  }
  .rec-btn:hover{border-color:var(--pink-light); color:var(--text);}
  .rec-btn.on{border-color:var(--pink); background:var(--panel-2); color:var(--accent);}
  .rec-btn.down.on{border-color:var(--lavender); background:rgba(113,86,168,0.1); color:var(--lavender);}
  .rec-hint{font-size:11.5px; color:var(--text-dim); font-style:italic;}

  .nav-btns{display:flex; justify-content:space-between; margin-top:22px;}
  .nav-btn{font-family:'Inter Tight', sans-serif; font-size:14px; font-weight:500; color:var(--pink); background:none; border:1px solid var(--pink); border-radius:999px; padding:9px 18px; cursor:pointer;}
  .nav-btn:hover{background:rgba(225,74,128,0.08);}
  .nav-btn:disabled{opacity:0.3; cursor:default;}

  .footer{margin-top:40px; border-top:1px solid var(--line); padding-top:26px; display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:16px;}
  .stamp{font-family:'IBM Plex Mono', monospace; font-size:12px; color:var(--pink); border:1px solid var(--pink); border-radius:999px; padding:8px 16px; letter-spacing:0.06em;}
  .tag-line{font-size:14.5px; color:var(--text-dim); max-width:380px; line-height:1.65;}

  .ctrl-row{display:flex; gap:12px; flex-wrap:wrap; margin-bottom:20px;}
  .ctrl{background:var(--bg); border:1px solid var(--line); border-radius:12px; padding:10px 16px; display:flex; align-items:center; gap:10px;}
  .ctrl label{font-size:13.5px; color:var(--text-dim); white-space:nowrap;}
  .ctrl input[type=number]{width:68px; background:var(--panel-2); border:1px solid var(--line); border-radius:8px; color:var(--text); font-family:'IBM Plex Mono', monospace; font-size:14.5px; padding:7px 9px; text-align:right;}
  .ctrl input[type=number]:focus{outline:1px solid var(--pink);}
  .ctrl-fx{flex-wrap:wrap;}
  .ctrl-fx #fxrate{width:104px;}
  .ctrl select{background:var(--panel-2); border:1px solid var(--line); border-radius:8px; color:var(--text); font-family:'IBM Plex Mono', monospace; font-size:14px; padding:7px 6px;}

  .fx-note{display:block; font-size:11px; color:var(--text-dim); margin-top:4px; font-family:'IBM Plex Mono',monospace;}
  .budget-stats{display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:24px;}
  .bstat{background:var(--bg); border:1px solid var(--line); border-radius:12px; padding:14px; text-align:center;}
  .bstat .num{font-family:'Inter Tight',sans-serif; font-weight:700; font-size:22px; color:var(--accent);}
  .bstat .lbl{font-size:12px; color:var(--text-dim); margin-top:4px;}

  .budget-grid{display:grid; grid-template-columns:1.3fr 1fr; gap:20px; align-items:start;}
  .bcard{background:var(--bg); border:1px solid var(--line); border-radius:14px; padding:20px;}
  .bcard h3{font-family:'Inter Tight', sans-serif; font-size:17px; margin:0 0 16px; font-weight:700;}
  .pack-intro{color:var(--text-dim); font-size:15px; margin:10px 0 14px; line-height:1.6; max-width:70ch;}
  .pack-actions{display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin:0 0 18px;}
  .pack-msg{font-size:13.5px; color:var(--text-dim);}
  .pack-grid{grid-template-columns:1fr 1fr;}
  .pack-grid .bcard h3{margin-bottom:4px; display:flex; justify-content:space-between; align-items:baseline; gap:8px;}
  .pack-count{font-size:12.5px; font-weight:500; color:var(--text-dim);}
  .pack-sub{font-size:13px; color:var(--text-dim); margin:0 0 12px;}
  .pack-list{list-style:none; margin:0 0 12px; padding:0;}
  .pack-cat{font-family:'IBM Plex Mono', monospace; font-size:11px; letter-spacing:0.08em; text-transform:uppercase; color:var(--text-dim); margin:14px 0 4px;}
  .pack-cat:first-child{margin-top:0;}
  .pack-row{display:flex; align-items:flex-start; gap:10px; padding:8px 0; border-bottom:1px solid var(--line);}
  .pack-row input[type=checkbox]{width:18px; height:18px; margin-top:2px; accent-color:var(--pink); flex:none;}
  .pack-row label{flex:1; min-width:0; cursor:pointer; font-size:14.5px; line-height:1.4;}
  .pack-row.done label .pk-name{text-decoration:line-through; color:var(--text-dim);}
  .pack-row small{display:block; color:var(--text-dim); font-size:12.5px;}
  .pk-claim{border:1px solid var(--line); background:#fff; border-radius:999px; padding:3px 10px; font:inherit; font-size:12px; cursor:pointer; color:var(--text); white-space:nowrap;}
  .pk-claim.mine{border-color:var(--pink); color:var(--pink);}
  .pk-claim:disabled{cursor:default; opacity:0.8;}
  .pk-del{border:0; background:none; color:var(--text-dim); font-size:18px; line-height:1; cursor:pointer; padding:2px 4px;}
  .pk-del:hover{color:var(--pink);}
  .pack-add{display:flex; gap:8px;}
  .pack-in{flex:1; min-width:0; padding:8px 12px; border:1px solid var(--line); border-radius:10px; font:inherit; font-size:14px; background:#fff; color:var(--text);}
  .pack-empty{font-size:13.5px; color:var(--text-dim); padding:6px 0;}
  .sr-only{position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0;}
  @media (max-width:680px){ .pack-grid{grid-template-columns:1fr;} }
  .cat{margin-bottom:16px;}
  .cat:last-child{margin-bottom:0;}
  .cat-head{display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;}
  .cat-head .name{font-size:12.5px; letter-spacing:0.04em; text-transform:uppercase; color:var(--pink); font-weight:600;}
  .cat-head .sub{font-family:'IBM Plex Mono', monospace; font-size:13.5px; color:var(--text-dim); font-weight:500;}
  .brow{display:flex; justify-content:space-between; align-items:center; padding:7px 0; border-bottom:1px solid var(--line); gap:10px;}
  .brow:last-child{border-bottom:none;}
  .brow .label{font-size:15px; color:var(--text);}
  .brow .label small{display:block; color:var(--text-dim); font-size:12.5px; margin-top:2px;}
  .brow .amount{display:flex; align-items:center; gap:4px; font-family:'IBM Plex Mono', monospace; font-size:15px;}
  .brow .amount span.cur{color:var(--text-dim);}
  .brow input[type=number]{width:84px; background:var(--panel-2); border:1px solid var(--line); border-radius:8px; color:var(--text); font-family:'IBM Plex Mono', monospace; font-size:15px; padding:6px 8px; text-align:right;}
  .brow input[type=number]:focus{outline:1px solid var(--pink);}
  .brow .mcalc{display:flex !important; align-items:center; gap:4px; flex-wrap:wrap; font-family:'IBM Plex Mono', monospace;}
  .brow .mcalc input[type=number]{width:64px; font-size:13px; padding:3px 6px;}
  .brow .mcalc .mc-n{width:44px;}
  .brow-calc .amount input[readonly]{background:transparent; border-color:transparent;}
  .btotal-line{display:flex; justify-content:space-between; align-items:center; margin-top:18px; padding-top:14px; border-top:1px solid var(--line);}
  .btotal-line .t-label{font-family:'Inter Tight', sans-serif; font-weight:700; font-size:16px;}
  .btotal-line .t-amount{font-family:'IBM Plex Mono', monospace; font-weight:700; font-size:23px; color:var(--pink);}
  .chart-wrap{position:relative; height:210px; margin-bottom:14px;}
  .legend{display:flex; flex-direction:column; gap:8px;}
  .legend-item{display:flex; align-items:center; justify-content:space-between; font-size:13.5px;}
  .legend-item .left{display:flex; align-items:center; gap:8px;}
  .dot{width:9px; height:9px; border-radius:50%; flex-shrink:0;}
  .legend-item .pct{font-family:'IBM Plex Mono', monospace; color:var(--text-dim);}

  @media (max-width:680px){ .budget-grid{grid-template-columns:1fr;} .budget-stats{grid-template-columns:repeat(2,1fr);} }
  @media (max-width:600px){
    h1{font-size:36px;}
    .pass-row, .pass{flex-direction:column;}
    .pass-seg + .pass-seg{border-left:none; border-top:1px dashed rgba(58,46,56,0.18);}
    .pass-stub{width:100%; flex-direction:row; justify-content:space-between;}
    .stats{grid-template-columns:repeat(2,1fr);}
    .stop{grid-template-columns:1fr; gap:2px;}            /* time sits above the stop: full width for options */
    .stop .time{font-size:12.5px; padding-top:0;}
    .opt-card{padding:10px 12px 11px;}
    .tab{min-width:96px;}
    .weather{flex-direction:column; align-items:flex-start; gap:6px;}
    .wrap{padding:16px;}
  }
  body > .site-foot{margin:96px -20px -80px !important;}
  .in-frame .site-foot{display:none !important;}
  body > .navbar{margin-bottom:28px;}
  body{background:var(--paper, #FAF3F1) !important;}
  .wrap{border:0.5px solid rgba(36,30,35,0.16) !important; border-radius:4px !important; background:#fff !important; box-shadow:0 24px 60px -36px rgba(120,40,80,.35);}
</style>
<link rel="stylesheet" href="{{ asset('css/t2g.css') }}?v={{ filemtime(public_path('css/t2g.css')) }}">
</head>
<body data-lat="{{ $trip->lat }}" data-lon="{{ $trip->lon }}">
@include('partials.site-header')
@guest
<div class="sample-ribbon">
  <a href="{{ route('trips.start') }}">{{ $trip->isSample() ? 'Sample itinerary' : 'Shared itinerary' }} — <b>plan your own, free →</b></a>
  @if ($trip->isSample())<a class="home" href="{{ route('samples') }}">See all sample trips</a>@endif
</div>
@endguest

@auth
@if(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
<div class="viewers" id="viewers">
  <span class="dot"></span><span id="viewersText">Connecting…</span>
  <span id="viewersAvatars"></span>
</div>
@endif
@endauth
@php $role = $role ?? null; @endphp

@if (session('status'))
  <div class="collab" style="max-width:860px;background:rgba(59,167,118,0.1);border-color:#8fd3b4;color:#2f6d54;">{{ session('status') }}</div>
@endif
@if (session('error'))
  <div class="collab" style="max-width:860px;background:rgba(225,74,128,0.08);border-color:var(--pink-light);color:var(--accent);">{{ session('error') }}</div>
@endif

@auth
  @if ($role)
    {{-- Members: roster + leave --}}
    <div class="collab">
      <span class="roster">
        @foreach ($trip->members->take(6) as $m)
          <span class="av" title="{{ $m->name }} · {{ $m->pivot->role }}">{{ \Illuminate\Support\Str::of($m->name)->trim()->substr(0,1)->upper() }}</span>
        @endforeach
      </span>
      <span>{{ $trip->members->count() }} {{ \Illuminate\Support\Str::plural('collaborator', $trip->members->count()) }}</span>
      <span class="role-tag">you: {{ $role }}</span>
      <span style="flex:1"></span>
      @can('update', $trip)
        <a class="btn-sm" href="{{ route('trips.edit', $trip) }}">Edit trip details</a>
      @endcan
      @if ($role !== 'owner')
        <form method="POST" action="{{ route('trips.leave', $trip) }}" onsubmit="return confirm('Leave this trip?')">@csrf
          <button type="submit" class="btn-sm">Leave trip</button>
        </form>
      @endif
    </div>

    @can('manageMembers', $trip)
      <details class="share-panel">
        <summary>Share &amp; collaborators <span aria-hidden="true">▾</span></summary>
        <div class="body">
          <div>
            <h4>Create an invite link</h4>
            <form method="POST" action="{{ route('trips.invites.store', $trip) }}" class="share-row">
              @csrf
              <label>Role
                <select name="role">
                  <option value="editor">Editor — vote &amp; edit</option>
                  <option value="viewer">Viewer — read only</option>
                </select>
              </label>
              <label>Expires
                <select name="expires_in_days">
                  <option value="">never</option>
                  <option value="7">in 7 days</option>
                  <option value="30">in 30 days</option>
                </select>
              </label>
              <button type="submit" class="btn-sm solid">Create link</button>
            </form>
          </div>

          @if ($trip->invites->whereNull('revoked_at')->isNotEmpty())
            <div>
              <h4>Active links</h4>
              <div class="share-list">
                @foreach ($trip->invites->whereNull('revoked_at') as $invite)
                  @continue(! $invite->isUsable())
                  <div class="item">
                    <input class="link grow" type="text" readonly value="{{ $invite->url() }}" onclick="this.select()">
                    <span class="role-tag">{{ $invite->role }}</span>
                    <button type="button" class="link-btn" data-copy="{{ $invite->url() }}">copy</button>
                    <span class="muted">{{ $invite->expires_at ? 'expires '.$invite->expires_at->diffForHumans() : 'no expiry' }}</span>
                    <form method="POST" action="{{ route('trips.invites.revoke', [$trip, $invite->token]) }}">
                      @csrf @method('DELETE')
                      <button type="submit" class="link-btn">revoke</button>
                    </form>
                  </div>
                @endforeach
              </div>
            </div>
          @endif

          <div>
            <h4>People on this trip</h4>
            <div class="share-list">
              @foreach ($trip->members as $m)
                <div class="item">
                  <span class="grow">{{ $m->name }} <span class="muted">{{ $m->email }}</span></span>
                  @if ($m->id === $trip->created_by)
                    <span class="role-tag">owner</span>
                  @else
                    <form method="POST" action="{{ route('trips.members.update', [$trip, $m]) }}" class="share-row" style="gap:6px">
                      @csrf @method('PATCH')
                      <select name="role" onchange="this.form.submit()">
                        <option value="editor" @selected($m->pivot->role === 'editor')>editor</option>
                        <option value="viewer" @selected($m->pivot->role === 'viewer')>viewer</option>
                      </select>
                    </form>
                    <form method="POST" action="{{ route('trips.members.destroy', [$trip, $m]) }}" onsubmit="return confirm('Remove {{ $m->name }}?')">
                      @csrf @method('DELETE')
                      <button type="submit" class="link-btn">remove</button>
                    </form>
                  @endif
                </div>
              @endforeach
            </div>
          </div>
        </div>
      </details>
    @endcan
  @elseif ($trip->canView(auth()->user()))
    {{-- Signed in, viewing the public sample — offer a personal copy --}}
    <div class="collab">
      <span>Viewing the sample.</span>
      <span style="flex:1"></span>
      <form method="POST" action="{{ route('trips.use', $trip) }}" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">@csrf
        <label for="useDate" style="font-size:13px;">Arriving</label>
        <input id="useDate" type="date" name="arrival_date" required min="{{ now()->toDateString() }}" value="{{ old('arrival_date') }}">
        <button type="submit" class="btn-sm solid">Use this itinerary</button>
      </form>
    </div>
  @endif
@endauth
@guest
  @if ($trip->isSample())
    <div class="collab">
      <span>Like this plan? Pick your arrival date and it becomes yours.</span>
      <span style="flex:1"></span>
      <form method="POST" action="{{ route('trips.use', $trip) }}" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">@csrf
        <label for="useDate" style="font-size:13px;">Arriving</label>
        <input id="useDate" type="date" name="arrival_date" required min="{{ now()->toDateString() }}" value="{{ old('arrival_date') }}">
        <button type="submit" class="btn-sm solid">Use this itinerary</button>
      </form>
      @error('arrival_date')<span style="color:var(--pink); font-size:13px; width:100%;">{{ $message }}</span>@enderror
    </div>
  @endif
@endguest

<div class="wrap">

  @if($trip->origin_label)<div class="eyebrow">{{ $trip->isSample() ? ($trip->tagline === 'Trip log' ? 'Trip log' : 'Sample itinerary') : 'Trip plan' }} · {{ $trip->origin_label }}</div>@endif
  <div class="title-row">
    @php
      // Split the title into "everything but the last word" / "last word" so
      // the last word gets the gradient treatment — but a one-word title (no
      // space to split on) must render once, not duplicated by beforeLast/
      // afterLast both falling back to the whole string.
      $titleHasSpace = str_contains($trip->title, ' ');
    @endphp
    <h1>
      @if($titleHasSpace)
        {{ \Illuminate\Support\Str::beforeLast($trip->title, ' ') }} <span>{{ \Illuminate\Support\Str::afterLast($trip->title, ' ') }}</span>
      @else
        <span>{{ $trip->title }}</span>
      @endif
    </h1>
    <a class="print-link" href="{{ route('trips.print', $trip) }}" target="_blank" rel="noopener">🖨 Print scrapbook</a>
    <a class="print-link cal-link" href="{{ route('trips.calendar', $trip) }}" data-cal="{{ route('trips.calendar', $trip) }}">📅 Add to calendar</a>
  </div>
  @php $visa = \App\Support\Destinations::match($trip->destination); @endphp
  @if($visa)
    <div class="visa-badge visa-{{ $visa['visa_status'] }}">🛂 {{ \App\Support\Destinations::visaLabel($visa['visa_status']) }} for a PH passport — {{ $visa['visa_note'] }}</div>
  @endif
  @if($trip->subhead)<p class="subhead">{{ $trip->subhead }}</p>@endif
  <p class="opt-hint">Every time slot has 3+ options — tap a card to make it your pick. Choices save automatically.</p>

  @if(is_array($trip->segments) && count($trip->segments))
  <div class="pass-row">
    @foreach($trip->segments as $seg)
    <div class="pass">
      <div class="pass-seg">
        <p class="pass-route">{{ $seg['from'] ?? '' }} <span class="arrow">→</span> {{ $seg['to'] ?? '' }}</p>
        <p class="pass-date">{{ $seg['date'] ?? '' }}</p>
        <div class="pass-grid">
          <div class="pass-item"><div class="k">Depart</div><div class="v">{{ $seg['depart'] ?? '—' }}</div></div>
          <div class="pass-item"><div class="k">Arrive</div><div class="v">{{ $seg['arrive'] ?? '—' }}</div></div>
          <div class="pass-item"><div class="k">Terminal</div><div class="v">{{ $seg['terminal'] ?? '—' }}</div></div>
        </div>
      </div>
      <div class="pass-stub">
        <div class="tag">{{ $seg['airline'] ?? '' }}</div>
        <div class="flight">{{ $seg['flight_no'] ?? '' }}</div>
      </div>
    </div>
    @endforeach
  </div>
  @endif

  @if(is_array($trip->stats) && count($trip->stats))
  <div class="stats">
    @foreach($trip->stats as $stat)
    <div class="stat"><div class="num">{{ $stat['value'] ?? '' }}</div><div class="lbl">{{ $stat['label'] ?? '' }}</div></div>
    @endforeach
  </div>
  @endif

  @if($trip->forecast_note)
  <div class="meaning"><b>On the forecast:</b> <span id="forecastNoteStatic">{{ $trip->forecast_note }}</span> <span id="forecastNoteLive"></span></div>
  @endif
  @can('update', $trip)
    @if (($aiEnabled ?? false) && $trip->days->where('source', 'skeleton')->whereNotIn('ai_status', ['queued', 'running'])->count() > 1)
      <form method="POST" action="{{ route('trips.days.generate-all', $trip) }}" class="ai-day" style="margin:0 0 16px;"
            onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').textContent='Starting…';">
        @csrf
        <button type="submit" class="ai-btn">✨ Draft all days with AI</button>
        <span class="ai-hint">Runs every day at once, usually about a minute in total.</span>
      </form>
    @endif
  @endcan
  @can('clearDays', $trip)
    @if ($trip->days->count() > 2)
      <form method="POST" action="{{ route('trips.days.clear-all', $trip) }}" style="margin:0 0 16px;"
            onsubmit="return confirm('Reset the whole itinerary? Every day between arrival and departure goes back to blank slots, and all stops, options and picks on them are removed. This can\'t be undone.')">
        @csrf
        <button type="submit" class="print-link" style="cursor:pointer;">🧹 Reset itinerary</button>
        <span class="ai-hint">Keeps your dates, areas, hotels and the arrival and departure days.</span>
      </form>
    @endif
  @endcan

  @php $bookLinks = \App\Support\Affiliates::forTrip($trip); @endphp
  @if ($bookLinks)
    <div class="book-card">
      <b>Book your trip</b>
      @foreach ($bookLinks as $l)
        <a class="chip-btn" href="{{ $l['url'] }}" target="_blank" rel="sponsored nofollow noopener noreferrer">{{ $l['label'] }} ↗</a>
      @endforeach
      <span class="ess-note">Partner links: we may earn a small commission at no extra cost to you.</span>
    </div>
  @endif

  <div class="tabbar" id="tabbar">
    <div class="tab-tools" role="group" aria-label="Trip tools">
      <span class="tools-label mono">Trip tools</span>
      <button class="tab tool" data-day="map"><span aria-hidden="true">🗺️</span><span class="t-title">Map</span></button>
      @if($showPacking)
      <button class="tab tool" data-day="packing"><span aria-hidden="true">🎒</span><span class="t-title">Packing</span></button>
      @endif
      <button class="tab tool" data-day="budget"><span aria-hidden="true">💸</span><span class="t-title">Budget</span></button>
    </div>
    <div class="tab-days">
    @foreach($trip->days as $day)
    <button class="tab {{ $loop->first ? 'active' : '' }}" data-day="{{ $day->day_number }}">
      <span class="t-num mono">Day {{ $day->day_number }} · {{ $day->date->format('D j') }}</span>
      <span class="t-title">{{ $day->title }}</span>
    </button>
    @endforeach
    </div>
  </div>

  <div class="panels">

    @foreach($trip->days as $day)
    <div class="day-panel {{ $loop->first ? 'active' : '' }}" data-day="{{ $day->day_number }}">
      <div class="day-head">
        <div class="day-date">{{ $day->date->format('D · M j') }}</div>
        <h1 class="day-title">{{ $day->title }}@if($day->title_secondary)<span class="kr">{{ $day->title_secondary }}</span>@endif</h1>
        @if($day->hotel_name && $day->hotel_name !== $trip->hotel_name)
          <div class="hotel-note">🏨 Staying at <b>{{ $day->hotel_name }}</b> for this leg</div>
        @endif
        @can('update', $trip)
          <a class="print-link" href="{{ route('trips.days.edit', [$trip, $day]) }}" style="margin-top:8px;">✏️ Edit day details</a>
          @if(($aiEnabled ?? false) && ! in_array($day->ai_status, ['queued', 'running'], true))
            <a class="print-link" href="{{ route('trips.days.plan', [$trip, $day]) }}" style="margin-top:8px;">✅ Plan this day your way</a>
          @endif
        @endcan
        @can('clearDays', $trip)
          @if(! $loop->first && ! $loop->last && ! in_array($day->ai_status, ['queued', 'running'], true))
            <form method="POST" action="{{ route('trips.days.clear', [$trip, $day->id]) }}" style="display:inline-block; margin:8px 0 0 6px;"
                  onsubmit="return confirm('Clear this day? Its stops, options and everyone\'s picks are removed, leaving blank slots. This can\'t be undone.')">
              @csrf
              <button type="submit" class="print-link" style="cursor:pointer;">🧹 Clear day</button>
            </form>
          @endif
        @endcan

        @if(in_array($day->ai_status, ['queued', 'running'], true))
          <div class="ai-day ai-drafting" data-ai-status-url="{{ route('trips.days.ai-status', [$trip, $day->id]) }}">
            <div class="tl" role="status">
              <img class="tl-mascot" src="{{ asset('img/trippie/thinking.png') }}" alt="" width="64" height="64">
              <div class="tl-body">
                <div class="tl-msg" data-tl-msg>Trippie is planning this day…</div>
                <div class="tl-track" aria-hidden="true"><span class="tl-plane">✈</span></div>
                <span class="ai-hint">About a minute — this page updates by itself.</span>
              </div>
            </div>
            @can('update', $trip)
              @if($day->updated_at && $day->updated_at->lt(now()->subMinutes(3)))
                <form method="POST" action="{{ route('trips.days.ai-cancel', [$trip, $day->id]) }}" style="display:inline-block; margin-left:8px;">
                  @csrf
                  <span class="ai-hint">Taking longer than usual.</span>
                  <button type="submit" class="print-link" style="cursor:pointer; background:none;">Cancel and try again</button>
                </form>
              @endif
            @endcan
          </div>
        @else
          @if($day->ai_status === 'failed' && $day->ai_error)
            @can('update', $trip)<div class="ai-hint" style="color:var(--pink); margin-top:8px;">⚠ {{ $day->ai_error }}</div>@endcan
          @endif
        @can('update', $trip)
            @php $canRegen = $day->source !== 'ai' || $trip->canRegenerate(auth()->user()); @endphp
            @if(($aiEnabled ?? false) && $canRegen)
              <form method="POST" action="{{ route('trips.days.generate', [$trip, $day->id]) }}" class="ai-day"
                    onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').textContent='Starting…';">
                @csrf
                <button type="submit" class="ai-btn"
                        @if($day->source === 'ai') onclick="return confirm('Re-draft this day? It replaces the current stops.')"
                        @elseif($day->source !== 'skeleton') onclick="return confirm('Draft this day with AI? It replaces the current stops.')" @endif>
                  ✨ {{ $day->source === 'ai' ? 'Re-draft' : 'Draft this day' }} with AI
                </button>
                <span class="ai-hint">stops, options, weather &amp; hiccups for {{ $day->area_label ?: $day->title }} on {{ $day->date->format('M j') }}</span>
              </form>
            @elseif($aiEnabled ?? false)
              <div class="ai-day ai-paywall">
                <button type="button" class="ai-btn" disabled>🔒 Re-draft with AI</button>
                <span class="ai-hint">You've used this trip's free re-draft. <a href="{{ route('upgrade') }}">Upgrade to regenerate again →</a></span>
              </div>
            @endif
          @endcan
        @endif

        <a class="print-link cal-link" style="margin-top:8px;" href="{{ route('trips.calendar', [$trip, 'day' => $day->day_number]) }}"
           data-cal="{{ route('trips.calendar', [$trip, 'day' => $day->day_number]) }}">📅 Add Day {{ $day->day_number }} to calendar</a>

        <div class="weather" data-forecast-date="{{ $day->forecast_date?->format('Y-m-d') }}"
             data-lat="{{ $day->lat ?? $trip->lat }}" data-lon="{{ $day->lon ?? $trip->lon }}">
          <div class="temp" data-day-idx="{{ $day->day_number }}">{{ $day->temp_high ? $day->temp_high.'°' : '—' }} <span>@if($day->temp_low)/ {{ $day->temp_low }}°C @endif</span></div>
          <div class="wdesc">
            <b class="wcond">{{ $day->weather_note }}</b>
            @if($day->weather_tag)<span class="wtag">{{ $day->weather_tag }}</span>@endif
            <span class="wsource"></span>
          </div>
        </div>

        @if(is_array($day->outfit_photos) && count($day->outfit_photos))
        <div class="outfit-photos">
          @foreach($day->outfit_photos as $photo)
          <div class="outfit-photo-item">
            <img class="outfit-photo" src="{{ $photo['url'] }}" alt="{{ $photo['alt'] ?? 'Outfit idea' }}" loading="lazy">
            <span class="outfit-photo-label">{{ $photo['label'] ?? '' }}</span>
          </div>
          @endforeach
        </div>
        @endif

        @if(is_array($day->outfit_chips) && count($day->outfit_chips))
        <div class="outfit">
          @foreach($day->outfit_chips as $chip)<span class="chip">{{ $chip }}</span>@endforeach
        </div>
        @endif

        @if($day->map_embed_url)
        <div class="day-media">
          <iframe src="{{ $day->map_embed_url }}" loading="lazy" title="Map of today's stops"></iframe>
          <div class="cap"><span>{{ $day->area_label }}</span><span>Today's area</span></div>
        </div>
        @endif
        <details class="essentials" data-url="{{ route('trips.days.essentials', [$trip, $day->id]) }}">
          <summary>🛟 Hospital, police, pharmacy &amp; groceries nearby</summary>
          <div class="ess-body" aria-live="polite"></div>
        </details>
      </div>

      <div class="stops">
        @foreach($day->stops as $stop)
        <div class="stop" data-time="{{ $stop->time }}">
          <div class="time">{{ $stop->time }}</div>
          <div>
            <div class="what">
              <b>{{ $stop->title }}</b>
              @if($stop->cost_label)<span class="cost">{{ $stop->cost_label }}</span>@endif
              @if($stop->map_url)<a class="pin" href="{{ $stop->map_url }}" target="_blank" rel="noopener">Map ↗</a>@endif
            </div>
            @if($stop->thumb_url)
            <figure class="stop-photo">
              <img src="{{ $stop->thumb_url }}" alt="{{ $stop->title }}" loading="lazy" decoding="async">
              @if($stop->photo_credit)
              <figcaption>@if($stop->photo_credit_url)<a href="{{ $stop->photo_credit_url }}" target="_blank" rel="noopener noreferrer">{{ $stop->photo_credit }}</a>@else{{ $stop->photo_credit }}@endif</figcaption>
              @endif
            </figure>
            @endif
            @if($stop->description)<div class="note">{{ $stop->description }}</div>@endif
            @if($stop->hiccup)<div class="stop-hiccup">⚠ {{ $stop->hiccup }}</div>@endif

            @if($stop->has_options && $stop->options->count())
            <div class="opt-label">{{ $stop->option_label ?? 'Options' }}</div>
            @php
              $groupPick = $picks[$stop->id] ?? null;
              $pickedId = $groupPick?->stop_option_id ?? $stop->options->firstWhere('is_default_pick', true)?->id;
            @endphp
            <div class="wx-alert" hidden></div>
            <div class="opt-grid" data-stop-id="{{ $stop->id }}">
              @foreach($stop->options as $opt)
              <div class="opt-card {{ $opt->id === $pickedId ? 'pick' : '' }}" data-option-id="{{ $opt->id }}" data-original="{{ $opt->is_default_pick ? 'true' : 'false' }}"
                   data-cost="{{ $opt->costMidpoint() ?? '' }}" data-weather="{{ $opt->weatherFit($stop) }}" data-name="{{ $opt->name }}">
                @if($opt->thumb_url)
                <figure class="opt-photo">
                  <img src="{{ $opt->thumb_url }}" alt="{{ $opt->name }}" loading="lazy" decoding="async">
                  @if($opt->photo_credit)<figcaption>@if($opt->photo_credit_url)<a href="{{ $opt->photo_credit_url }}" target="_blank" rel="noopener noreferrer">{{ $opt->photo_credit }}</a>@else{{ $opt->photo_credit }}@endif</figcaption>@endif
                </figure>
                @endif
                <div class="opt-num">Option {{ $loop->iteration }}</div>
                <div class="opt-top">
                  <span class="opt-name">{{ $opt->name }}</span>
                  @if($opt->is_sponsored)<span class="opt-tag sponsored">Sponsored</span>
                  @elseif($groupPick && $opt->id === $pickedId)<span class="opt-tag">{{ $groupPick->picked_by === auth()->id() ? 'Your pick' : 'Picked by ' . ($groupPick->picker?->name ?? 'the group') }}</span>
                  @elseif(! $groupPick && $opt->is_default_pick)<span class="opt-tag">Pick</span>@endif
                </div>
                <div class="opt-meta">
                  @if($opt->tier)<span>{{ $opt->tier }}</span>@endif
                  @if($opt->costRangeLabel())<span>{{ $opt->costRangeLabel() }}</span>@endif
                </div>
                @if($opt->note)<div class="opt-note">{{ $opt->note }}</div>@endif
                @if($opt->map_url)<a class="pin" href="{{ $opt->map_url }}" target="_blank" rel="noopener">Map ↗</a>@endif
                @if($opt->place)
                  @php $myVote = $opt->place->voteFor(auth()->user()); @endphp
                  <div class="rec-row" data-place-id="{{ $opt->place_id }}">
                    @auth
                    <button type="button" class="rec-btn up {{ $myVote === 1 ? 'on' : '' }}" data-vote="up">
                      👍 <span class="up-count">{{ $opt->place->upCount() }}</span>
                    </button>
                    <button type="button" class="rec-btn down {{ $myVote === -1 ? 'on' : '' }}" data-vote="down">
                      👎 <span class="down-count">{{ $opt->place->downCount() }}</span>
                    </button>
                    @else
                    <span class="rec-hint">👍 {{ $opt->place->upCount() }} · <a href="{{ route('login') }}">sign in to recommend</a></span>
                    @endauth
                  </div>
                @endif
              </div>
              @endforeach
            </div>
            @endif
          </div>
        </div>
        @endforeach
      </div>

      @if($day->summary)
      <div class="meaning"><b>Why it's worth it:</b> {{ $day->summary }}</div>
      @endif

      @if(is_array($day->hiccups) && count($day->hiccups))
      <div class="hiccup"><b>Possible hiccups:</b>
        <ul>@foreach($day->hiccups as $h)<li>{{ $h }}</li>@endforeach</ul>
      </div>
      @endif

      <div class="nav-btns">
        <button class="nav-btn nav-prev" {{ $loop->first ? 'disabled' : '' }}>← Previous day</button>
        <button class="nav-btn nav-next">Next day →</button>
      </div>
    </div>
    @endforeach

    {{-- ===== Map ===== --}}
    <div class="day-panel" data-day="map">
      <div class="day-head">
        <div class="day-date">Whole trip</div>
        <h1 class="day-title">Trip map</h1>
      </div>
      <div class="map-controls" id="mapDays" role="group" aria-label="Show days on the map"></div>
      <div class="trip-map" id="tripMap" role="region" aria-label="Map of this trip's stops"></div>
      <div class="map-controls" style="margin-top:10px;">
        <button type="button" class="chip-btn" id="mapEss" disabled>🛟 Show hospitals, police, pharmacies &amp; groceries near this day</button>
        <span class="ess-note" id="mapNote" aria-live="polite">Pick a single day to show nearby essentials.</span>
      </div>
      <ul class="map-legend" aria-label="Legend">
        <li><i style="background:#B5385F"></i>Stops, numbered in order</li><li><i class="sq" style="background:#1f2937"></i>Hotel</li>
        <li><i class="sq" style="background:#c53030"></i>Hospital</li><li><i class="sq" style="background:#2b6cb0"></i>Police</li>
        <li><i class="sq" style="background:#2f6d54"></i>Pharmacy</li><li><i class="sq" style="background:#7b5e3b"></i>Groceries</li>
      </ul>
    </div>

    @if($showPacking)
    {{-- ===== Packing checklist (members only) ===== --}}
    <div class="day-panel" data-day="packing">
      <div class="day-head">
        <div class="day-date">Before you go</div>
        <h1 class="day-title">Packing checklist</h1>
      </div>
      <p class="pack-intro">One list for the group, so you don't bring three hair dryers, and your own list that only you can see. Suggestions are made by AI from your destination, dates and typical weather, so check them before you pack.</p>
      <div class="pack-actions">
        @if(app(\App\Services\PackingSuggester::class)->enabled())<button type="button" class="chip-btn pack-suggest" id="packSuggest">✨ Suggest items</button>@endif
        <span class="pack-msg" id="packMsg" role="status" aria-live="polite"></span>
      </div>
      <div class="budget-grid pack-grid">
        <section class="bcard" aria-labelledby="packSharedH">
          <h3 id="packSharedH">Group list <span class="pack-count mono" id="packSharedCount"></span></h3>
          <p class="pack-sub">One person brings it for everyone. Tap “I'll bring it”.</p>
          <ul class="pack-list" id="packShared"></ul>
          <form class="pack-add" data-list="shared">
            <label class="sr-only" for="packAddShared">Add to the group list</label>
            <input id="packAddShared" class="pack-in" type="text" maxlength="80" placeholder="Add for the group, e.g. power strip" autocomplete="off">
            <button type="submit" class="chip-btn">Add</button>
          </form>
        </section>
        <section class="bcard" aria-labelledby="packMineH">
          <h3 id="packMineH">My list <span class="pack-count mono" id="packMineCount"></span></h3>
          <p class="pack-sub">🔒 Only you can see this list.</p>
          <ul class="pack-list" id="packMine"></ul>
          <form class="pack-add" data-list="mine">
            <label class="sr-only" for="packAddMine">Add to my list</label>
            <input id="packAddMine" class="pack-in" type="text" maxlength="80" placeholder="Add for yourself, e.g. phone charger" autocomplete="off">
            <button type="submit" class="chip-btn">Add</button>
          </form>
        </section>
      </div>
      <div class="nav-btns"><button class="nav-btn nav-prev">← Previous</button><button class="nav-btn nav-next">Budget →</button></div>
    </div>
    @endif

    {{-- ===== Budget ===== --}}
    <div class="day-panel" data-day="budget">
      <div class="day-head">
        <div class="day-date">Trip cost</div>
        <h1 class="day-title">Budget worksheet</h1>
      </div>
      <p style="color:var(--text-dim); font-size:15px; margin:10px 0 20px; line-height:1.6;">Every figure is editable — change any amount and the totals, chart, and per-day numbers update instantly. Your edits stay on this device.</p>

      <div class="ctrl-row">
        <div class="ctrl"><label for="travelers">Travelers</label><input type="number" id="travelers" value="{{ $trip->party_size ?? 1 }}" min="1" step="1"></div>
        <div class="ctrl"><label for="days">Trip length (days)</label><input type="number" id="days" value="{{ $trip->days->count() }}" min="1" step="1"></div>
        <div class="ctrl ctrl-fx"><label for="fxrate">1 {{ $currency }} in</label>
          <select id="fxTo" aria-label="Show totals in">
            @foreach (\App\Services\ExchangeRates::CURRENCIES as $c)
              @continue($c === $currency)
              <option value="{{ $c }}" @selected($c === $fxTo)>{{ $c }}</option>
            @endforeach
          </select>
          <input type="number" id="fxrate" value="{{ $fxRate ? round($fxRate, $fxRate < 1 ? 4 : 2) : '' }}" min="0" step="any" placeholder="today's rate">
          <small class="fx-note" id="fxNote">@if($fxRate)Live rate · {{ $phpRate['date'] }} · @if($phpRate['source'] === 'ExchangeRate-API')<a href="https://www.exchangerate-api.com" rel="noopener" target="_blank">Rates by Exchange Rate API</a>@else{{ $phpRate['source'] }}@endif @else{{ "Couldn't load today's rate — type it in" }}@endif</small></div>
      </div>
      @can('update', $trip)
        <p class="fx-note" style="margin:-10px 0 18px;">Amounts are in {{ $currency }}. <a href="{{ route('trips.edit', $trip) }}">Change the trip's currency →</a> (converts every amount at today's rate)</p>
      @endcan

      <div class="budget-stats">
        <div class="bstat"><div class="num mono" id="statTotal">{{ $sym }}0</div><div class="lbl">total (per person)</div></div>
        <div class="bstat"><div class="num mono" id="statTotalPhp">—</div><div class="lbl">total in <span id="fxToLbl">{{ $fxTo }}</span> (per person)</div></div>
        <div class="bstat"><div class="num mono" id="statGroup">{{ $sym }}0</div><div class="lbl">total, all travelers</div></div>
        <div class="bstat"><div class="num mono" id="statPerDay">{{ $sym }}0</div><div class="lbl">avg. per day</div></div>
      </div>

      <div class="budget-grid">
        <div class="bcard">
          <h3>Line items — per person</h3>
          @foreach($budgetByCat as $category => $lines)
            @php $meta = $catMeta[$category] ?? ['slug' => \Illuminate\Support\Str::slug($category), 'color' => '#8E7986']; @endphp
            <div class="cat">
              <div class="cat-head"><span class="name">{{ $category }}</span><span class="sub" data-sub="{{ $meta['slug'] }}">{{ $sym }}0</span></div>
              @foreach($lines as $line)
              @if($line->category === 'Meals' && $line->note === 'per meal x days')
              {{-- the planner's per diem: a per-meal price × meals a day × trip days, worked out here instead of typed as a total --}}
              <div class="brow brow-calc">
                <div class="label">{{ $line->label }}<small class="mcalc">
                  <span class="cur">{{ $sym }}</span><input type="number" class="mc-meal" value="0" min="0" step="any" aria-label="Cost per meal"> a meal ×
                  <input type="number" class="mc-n" value="3" min="1" max="6" step="1" aria-label="Meals a day"> a day ×
                  <span class="mc-days mono">{{ $trip->days->count() }}</span> days</small></div>
                <div class="amount"><span class="cur">{{ $sym }}</span><input type="number" class="item" data-cat="{{ $meta['slug'] }}" data-key="{{ $line->id }}" value="{{ $line->amount }}" step="1" readonly tabindex="-1" aria-label="Meals total per person"></div>
              </div>
              @else
              <div class="brow">
                <div class="label">{{ $line->label }}@if($line->note)<small>{{ $line->note }}</small>@endif</div>
                <div class="amount"><span class="cur">{{ $sym }}</span><input type="number" class="item" data-cat="{{ $meta['slug'] }}" data-key="{{ $line->id }}" value="{{ $line->amount }}" step="1"></div>
              </div>
              @endif
              @endforeach
            </div>
          @endforeach
          <div class="cat" id="pickDeltaRow" hidden>
            <div class="brow">
              <div class="label">Changes from your picks &amp; weather swaps<small>vs. the original plan, updates as the group picks</small></div>
              <div class="amount"><span class="cur">{{ $sym }}</span><input type="number" class="item" data-cat="picks" id="pickDelta" value="0" readonly tabindex="-1"></div>
            </div>
          </div>
          <div class="btotal-line"><span class="t-label">Total per person</span><span class="t-amount mono" id="grandTotal">{{ $sym }}0</span></div>
        </div>

        <div class="bcard">
          <h3>Where it goes</h3>
          <div class="chart-wrap"><canvas id="budgetChart"></canvas></div>
          <div class="legend" id="legend"></div>
        </div>
      </div>

      <div class="nav-btns"><button class="nav-btn nav-prev">← Previous day</button><button class="nav-btn" disabled></button></div>
    </div>

  </div>

  <div class="footer">
    <div class="tag-line">{{ $trip->subhead }}</div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
      <button class="nav-btn" id="resetChoices">Reset my choices</button>
      <div class="stamp">{{ \Illuminate\Support\Str::upper($trip->destination) }} · {{ $trip->start_date->format('Y') }}</div>
    </div>
  </div>
</div>

<div class="lightbox" id="lightbox">
  <button class="lightbox-close" id="lightboxClose" aria-label="Close">&times;</button>
  <img id="lightboxImg" src="" alt="">
</div>

<script>
  // Counts (anonymously, once a day) that a visitor reached the hiccups — see Analytics.
  (function () {
    var box = document.querySelector('.hiccup, .stop-hiccup');
    if (!box || !('IntersectionObserver' in window)) return;
    var io = new IntersectionObserver(function (es) {
      if (!es.some(function (e) { return e.isIntersecting; })) return;
      io.disconnect();
      var f = new FormData(); f.append('_token', @json(csrf_token()));
      navigator.sendBeacon(@json(route('trips.seen-hiccups', $trip)), f);
    }, { threshold: 0.6 });
    io.observe(box);
  })();
  window.T2G = {
    slug: @json($trip->slug),
    partySize: @json((int) ($trip->party_size ?? 1)),
    canPick: @json($canPick),
    shared: @json($role !== null && ! $trip->isSample()),
    me: @json(auth()->id()),
    csrf: @json(csrf_token()),
    currencySymbol: @json($sym),
    sequence: @json($sequence),
    mapUrl: @json(route('trips.map', $trip)),
    catMeta: @json(collect($catMeta)->mapWithKeys(fn ($m, $k) => [$m['slug'] => ['label' => $k, 'color' => $m['color']]])),
  };
</script>
<script>
(function () {
  const T = window.T2G;

  /* ===== Day tabs + nav ===== */
  const tabs = Array.from(document.querySelectorAll('.tab'));
  const panels = Array.from(document.querySelectorAll('.day-panel'));

  function showDay(id, opts = {}) {
    id = String(id);
    if (!T.sequence.includes(id)) return;
    tabs.forEach(t => t.classList.toggle('active', t.dataset.day === id));
    panels.forEach(p => p.classList.toggle('active', p.dataset.day === id));
    if (history.replaceState) history.replaceState(null, '', '#' + (id === T.sequence[0] ? '' : id));
    if (id === 'map' && window.T2G_openMap) window.T2G_openMap();
    if (opts.scroll === false) return;
    document.querySelector('.tabbar .tab.active')?.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
    const bar = document.querySelector('.tabbar');
    if (bar) window.scrollTo({ top: bar.offsetTop - 20, behavior: 'smooth' });
  }

  tabs.forEach(t => t.addEventListener('click', () => showDay(t.dataset.day)));
  window.addEventListener('hashchange', () => showDay(location.hash.replace('#', '') || T.sequence[0], { scroll: false }));
  if (location.hash) showDay(location.hash.replace('#', ''), { scroll: false });

  panels.forEach(panel => {
    const cur = panel.dataset.day;
    const idx = T.sequence.indexOf(cur);
    panel.querySelector('.nav-prev')?.addEventListener('click', () => { if (idx > 0) showDay(T.sequence[idx - 1]); });
    panel.querySelector('.nav-next')?.addEventListener('click', () => { if (idx < T.sequence.length - 1) showDay(T.sequence[idx + 1]); });
  });

  /* ===== Picks =====
     Members of a real trip share one pick per stop, stored on the server
     (owners/editors choose, viewers watch). Everyone else — e.g. guests on
     the public samples — keeps the old per-device picks in localStorage. */
  (function () {
    const grids = Array.from(document.querySelectorAll('.opt-grid'));
    const byStop = Object.fromEntries(grids.map(g => [g.dataset.stopId, g]));

    function tagFor(card, label) {
      let tag = card.querySelector('.opt-tag:not(.sponsored)');
      if (!tag && !card.querySelector('.opt-tag.sponsored')) {
        tag = document.createElement('span');
        tag.className = 'opt-tag';
        card.querySelector('.opt-top').appendChild(tag);
      }
      if (tag) tag.textContent = label;
    }

    function show(grid, optionId, label) {
      grid.querySelectorAll('.opt-card').forEach(c => {
        c.classList.remove('pick');
        const t = c.querySelector('.opt-tag:not(.sponsored)');
        if (t) t.remove();
      });
      let card = optionId ? grid.querySelector('.opt-card[data-option-id="' + optionId + '"]') : null;
      if (!card) card = grid.querySelector('.opt-card[data-original="true"]');
      if (!card) return;
      card.classList.add('pick');
      tagFor(card, label || 'Pick');
    }

    function labelFor(p) {
      if (!p || !p.optionId) return 'Pick';
      return p.byId === T.me ? 'Your pick' : 'Picked by ' + (p.by || 'the group');
    }

    if (!T.shared) {
      // Per-device mode (public samples, guests).
      const KEY = 't2g:' + T.slug + ':choices:v1';
      let saved = {};
      try { saved = JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { saved = {}; }
      grids.forEach((grid, gi) => {
        Array.from(grid.children).forEach(card => card.addEventListener('click', () => {
          show(grid, card.dataset.optionId, card.dataset.original === 'true' ? 'Pick' : 'Your pick');
          saved[gi] = Array.from(grid.children).indexOf(card);
          try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) {}
        }));
        const c = saved[gi] !== undefined ? grid.children[saved[gi]] : null;
        if (c) show(grid, c.dataset.optionId, c.dataset.original === 'true' ? 'Pick' : 'Your pick');
      });
      document.getElementById('resetChoices')?.addEventListener('click', () => {
        try { localStorage.removeItem(KEY); } catch (e) {}
        location.reload();
      });
      return;
    }

    // Shared mode.
    document.getElementById('resetChoices')?.remove();
    let current = {};

    function apply(picks) {
      current = picks || {};
      grids.forEach(grid => show(grid, (current[grid.dataset.stopId] || {}).optionId, labelFor(current[grid.dataset.stopId])));
    }

    if (T.canPick) {
      grids.forEach(grid => {
        grid.querySelectorAll('.opt-card').forEach(card => card.addEventListener('click', async (e) => {
          if (e.target.closest('a, button')) return;
          const stopId = grid.dataset.stopId;
          const prev = current[stopId];
          const mine = { optionId: Number(card.dataset.optionId), byId: T.me, by: null };
          current[stopId] = mine;
          show(grid, mine.optionId, 'Your pick');
          try {
            const res = await fetch('/t/' + encodeURIComponent(T.slug) + '/stops/' + stopId + '/pick', {
              method: 'PUT',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': T.csrf },
              body: JSON.stringify({ option_id: mine.optionId }),
            });
            if (!res.ok) throw new Error(res.status);
            current[stopId] = await res.json();
            document.dispatchEvent(new CustomEvent('trip:picks', { detail: current }));
          } catch (err) {
            if (prev) current[stopId] = prev; else delete current[stopId];
            show(grid, (current[stopId] || {}).optionId, labelFor(current[stopId]));
          }
        }));
      });
    } else {
      grids.forEach(g => g.querySelectorAll('.opt-card').forEach(c => { c.style.cursor = 'default'; }));
    }

    // Live: Reverb pushes (when on) + a light poll so it works without it.
    document.addEventListener('trip:activity', e => {
      const d = e.detail || {};
      if (d.type !== 'pick' || !d.payload) return;
      const p = d.payload;
      if (p.optionId) current[p.stopId] = p; else delete current[p.stopId];
      const g = byStop[p.stopId];
      if (g) show(g, (current[p.stopId] || {}).optionId, labelFor(current[p.stopId]));
      document.dispatchEvent(new CustomEvent('trip:picks', { detail: current }));
    });

    async function poll() {
      if (document.hidden) return;
      try {
        const res = await fetch('/t/' + encodeURIComponent(T.slug) + '/picks', { headers: { 'Accept': 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        if (JSON.stringify(data.picks) !== JSON.stringify(current)) {
          apply(data.picks);
          document.dispatchEvent(new CustomEvent('trip:picks', { detail: current }));
        }
      } catch (e) {}
    }
    poll();
    setInterval(poll, 15000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
  })();

  /* ===== Thumbs up/down on places (signed-in users) ===== */
  (function () {
    const csrf = @json(csrf_token());
    document.querySelectorAll('.rec-row').forEach(row => {
      row.querySelectorAll('.rec-btn').forEach(btn => {
        btn.addEventListener('click', async (e) => {
          e.preventDefault();
          e.stopPropagation();
          if (btn.disabled) return;
          btn.disabled = true;
          try {
            const res = await fetch(`/places/${row.dataset.placeId}/recommend`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
              body: JSON.stringify({ vote: btn.dataset.vote }),
            });
            if (!res.ok) throw new Error('vote failed');
            const data = await res.json();
            row.querySelector('.up .up-count').textContent = data.up;
            row.querySelector('.down .down-count').textContent = data.down;
            row.querySelector('.up').classList.toggle('on', data.my_vote === 1);
            row.querySelector('.down').classList.toggle('on', data.my_vote === -1);
          } catch (e) { /* silent — thumbs are a nice-to-have, not critical path */ }
          btn.disabled = false;
        });
      });
    });
  })();

  /* ===== Budget worksheet ===== */
  const fmt = n => T.currencySymbol + Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 });
  // the "total in …" figure, in whichever currency the viewer picked
  const fmtPhp = n => {
    const code = document.getElementById('fxTo')?.value || 'PHP';
    try { return Number(n).toLocaleString('en-US', { style: 'currency', currency: code, maximumFractionDigits: 0 }); }
    catch (e) { return code + ' ' + Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 }); }
  };
  const catKeys = Object.keys(T.catMeta);

  let chart = null;
  const canvas = document.getElementById('budgetChart');
  try {
    if (typeof Chart === 'undefined') throw new Error('Chart.js unavailable');
    chart = new Chart(canvas.getContext('2d'), {
      type: 'doughnut',
      data: {
        labels: catKeys.map(k => T.catMeta[k].label),
        datasets: [{
          data: catKeys.map(() => 0),
          backgroundColor: catKeys.map(k => T.catMeta[k].color),
          borderColor: '#FFF8FA', borderWidth: 3,
        }],
      },
      options: { cutout: '68%', plugins: { legend: { display: false }, tooltip: { enabled: true } } },
    });
  } catch (e) {
    if (canvas) canvas.style.display = 'none';
    const p = document.createElement('p');
    p.style.cssText = 'font-size:13.5px; color:var(--text-dim);';
    p.textContent = 'Chart could not load — figures below are still accurate.';
    canvas?.parentElement.insertBefore(p, canvas);
  }

  // Per diem calculator: per-meal price × meals a day × trip days → the Meals line (a total, like every other line).
  function mealCalc() {
    const days = parseFloat(document.getElementById('days').value) || 1;
    document.querySelectorAll('.brow-calc').forEach(row => {
      const meal = parseFloat(row.querySelector('.mc-meal').value) || 0, n = parseFloat(row.querySelector('.mc-n').value) || 0;
      row.querySelector('.mc-days').textContent = days;
      if (meal > 0) row.querySelector('.item').value = Math.round(meal * n * days);
    });
  }

  function recalc() {
    mealCalc();
    const travelers = parseFloat(document.getElementById('travelers').value) || 1;
    const days = parseFloat(document.getElementById('days').value) || 1;
    const fxEl = document.getElementById('fxrate'), fx = fxEl ? parseFloat(fxEl.value) : NaN;

    const totals = {};
    catKeys.forEach(k => totals[k] = 0);
    document.querySelectorAll('.item').forEach(inp => {
      const c = inp.dataset.cat;
      if (!(c in totals)) totals[c] = 0;
      totals[c] += parseFloat(inp.value) || 0;
    });

    document.querySelectorAll('[data-sub]').forEach(el => {
      el.textContent = fmt(totals[el.dataset.sub] || 0);
    });

    const grand = Object.values(totals).reduce((a, b) => a + b, 0);
    document.getElementById('grandTotal').textContent = fmt(grand);
    document.getElementById('statTotal').textContent = fmt(grand);
    const phpStat = document.getElementById('statTotalPhp');
    if (phpStat) phpStat.textContent = fx > 0 ? fmtPhp(grand * fx) : '—';   // never guess a rate
    document.getElementById('statGroup').textContent = fmt(grand * travelers);
    document.getElementById('statPerDay').textContent = fmt(grand / days);

    if (chart) {
      chart.data.datasets[0].data = catKeys.map(k => totals[k] || 0);
      chart.update();
    }

    const legend = document.getElementById('legend');
    legend.innerHTML = '';
    catKeys.forEach(k => {
      const pct = grand > 0 ? Math.round((totals[k] / grand) * 100) : 0;
      const item = document.createElement('div');
      item.className = 'legend-item';
      item.innerHTML = `<div class="left"><span class="dot" style="background:${T.catMeta[k].color}"></span>${T.catMeta[k].label}</div><span class="pct mono">${fmt(totals[k] || 0)} · ${pct}%</span>`;
      legend.appendChild(item);
    });
  }

  // "Your edits stay on this device": line amounts and the per-meal calculator are saved per trip in this browser.
  const BKEY = 't2g-budget-' + @json($trip->id);
  let bsaved = {}; try { bsaved = JSON.parse(localStorage.getItem(BKEY)) || {}; } catch (e) { bsaved = {}; }
  document.querySelectorAll('.item[data-key]:not([readonly])').forEach(el => { if (bsaved['i' + el.dataset.key] != null) el.value = bsaved['i' + el.dataset.key]; });
  document.querySelectorAll('.brow-calc').forEach((row, k) => {
    ['mc-meal', 'mc-n'].forEach(c => { const v = bsaved[c + k]; if (v != null) row.querySelector('.' + c).value = v; });
  });
  function bsave() {
    const out = {};
    document.querySelectorAll('.item[data-key]:not([readonly])').forEach(el => out['i' + el.dataset.key] = el.value);
    document.querySelectorAll('.brow-calc').forEach((row, k) => ['mc-meal', 'mc-n'].forEach(c => out[c + k] = row.querySelector('.' + c).value));
    try { localStorage.setItem(BKEY, JSON.stringify(out)); } catch (e) {}
  }

  document.querySelectorAll('.item, #travelers, #days, #fxrate, .mc-meal, .mc-n').forEach(el => el && el.addEventListener('input', () => { recalc(); bsave(); }));
  recalc();

  /* "Show totals in": pick another currency; today's rate comes from our cached /fx endpoint. Remembered on this device. */
  (function () {
    const sel = document.getElementById('fxTo'), rate = document.getElementById('fxrate'), note = document.getElementById('fxNote');
    if (!sel || !rate) return;
    const FROM = @json($currency), KEY = 't2g-fx-to';
    function load(to) {
      document.getElementById('fxToLbl').textContent = to;
      rate.value = ''; note.textContent = 'Loading today\'s rate…'; recalc();
      fetch('/fx/' + FROM + '/' + to, { headers: { 'Accept': 'application/json' } })
        .then(r => r.ok ? r.json() : { rate: null })
        .then(d => {
          if (sel.value !== to) return; // picked another meanwhile
          note.textContent = '';
          if (!(d.rate > 0)) { note.textContent = 'Couldn\'t load today\'s rate — type it in'; recalc(); return; }
          rate.value = d.rate < 1 ? d.rate.toFixed(4) : d.rate.toFixed(2);
          note.append('Live rate · ' + d.date + ' · ');
          if (d.source === 'ExchangeRate-API') {
            const a = document.createElement('a'); a.href = 'https://www.exchangerate-api.com'; a.rel = 'noopener'; a.target = '_blank';
            a.textContent = 'Rates by Exchange Rate API'; note.append(a);
          } else note.append(d.source);
          recalc();
        })
        .catch(() => { note.textContent = 'Couldn\'t load today\'s rate — type it in'; });
    }
    sel.addEventListener('change', () => { try { localStorage.setItem(KEY, sel.value); } catch (e) {} load(sel.value); });
    let saved = null; try { saved = localStorage.getItem(KEY); } catch (e) {}
    if (saved && saved !== sel.value && sel.querySelector('option[value="' + saved + '"]')) { sel.value = saved; load(saved); }
  })();

  /* ===== Live weather (Open-Meteo, no key) — per day's own area ===== */
  (function () {
    const noteEl = document.getElementById('forecastNoteLive');
    const panels = Array.from(document.querySelectorAll('.weather[data-forecast-date]'))
      .filter(p => p.dataset.forecastDate && p.dataset.lat && p.dataset.lon);
    if (!panels.length) return;

    const WMO = {0:'clear skies',1:'mostly clear',2:'partly cloudy',3:'overcast',45:'foggy',48:'foggy',51:'light drizzle',53:'drizzle',55:'heavy drizzle',61:'light rain',63:'rain',65:'heavy rain',71:'light snow',73:'snow',75:'heavy snow',80:'rain showers',81:'rain showers',82:'heavy rain showers',95:'thunderstorms',96:'thunderstorms with hail',99:'thunderstorms with hail'};
    const adj = c => c >= 31 ? 'Hot' : c >= 27 ? 'Warm' : c >= 22 ? 'Mild' : 'Cool';

    // group panels by rounded lat/lon so we make one call per distinct area
    const groups = {};
    panels.forEach(p => {
      const key = (+p.dataset.lat).toFixed(2) + ',' + (+p.dataset.lon).toFixed(2);
      (groups[key] = groups[key] || { lat: +p.dataset.lat, lon: +p.dataset.lon, panels: [] }).panels.push(p);
    });

    let anyLive = false;
    Promise.all(Object.values(groups).map(g => {
      const dates = g.panels.map(p => p.dataset.forecastDate).sort();
      const url = `https://api.open-meteo.com/v1/forecast?latitude=${g.lat}&longitude=${g.lon}` +
        `&daily=weathercode,temperature_2m_max,temperature_2m_min,precipitation_probability_max` +
        `&timezone=auto&start_date=${dates[0]}&end_date=${dates[dates.length - 1]}`;
      return fetch(url).then(r => r.ok ? r.json() : null).then(data => {
        if (!data || !data.daily || !Array.isArray(data.daily.time)) return;
        const by = {};
        data.daily.time.forEach((d, i) => by[d] = {
          max: data.daily.temperature_2m_max[i], min: data.daily.temperature_2m_min[i],
          code: data.daily.weathercode[i], rain: data.daily.precipitation_probability_max[i],
        });
        g.panels.forEach(panel => {
          const d = by[panel.dataset.forecastDate];
          if (!d || d.max == null) return;
          anyLive = true;
          panel.querySelector('.temp').innerHTML = `${Math.round(d.max)}° <span>/ ${Math.round(d.min)}°C</span>`;
          const rain = d.rain != null ? `, ~${Math.round(d.rain)}% rain chance` : '';
          panel.querySelector('.wcond').textContent = `${adj(d.max)}, ${WMO[d.code] || 'mixed conditions'}${rain}.`;
          panel.querySelector('.wsource').textContent = 'Live forecast · this day\'s area';
        });
      }).catch(() => {});
    })).then(() => {
      const staticNote = document.getElementById('forecastNoteStatic');
      if (staticNote && noteEl) staticNote.hidden = true; // the live line replaces the generic note, not repeats it
      if (noteEl) noteEl.textContent = anyLive
        ? 'Days inside the ~16-day window show a live forecast for that day\'s actual area.'
        : 'These dates are outside the live ~16-day window — showing the planned notes instead.';
    });
  })();

  /* ===== Essentials nearby (hospital, police, pharmacy, groceries) — fetched when a day's box is opened ===== */
  document.querySelectorAll('details.essentials').forEach((box) => {
    let loaded = false;
    box.addEventListener('toggle', () => {
      if (!box.open || loaded) return;
      loaded = true;
      const body = box.querySelector('.ess-body');
      body.textContent = 'Looking up the nearest places…';
      fetch(box.dataset.url, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => {
        body.textContent = '';
        if (!d.groups) { body.textContent = 'Not available for this day.'; return; }
        const titles = { hospital: 'Hospital / clinic', police: 'Police station', pharmacy: 'Pharmacy', grocery: 'Groceries' };
        const lead = document.createElement('div'); lead.textContent = 'Nearest to ' + d.near; body.appendChild(lead);
        Object.keys(titles).forEach((k) => {
          const h = document.createElement('h4'); h.textContent = titles[k]; body.appendChild(h);
          const ul = document.createElement('ul');
          const rows = d.groups[k] || [];
          if (d.groups[k] === null) { const li = document.createElement('li'); li.textContent = 'Not available right now. Try again later.'; ul.appendChild(li); }
          else if (!rows.length) { const li = document.createElement('li'); li.textContent = d.partial ? 'None found nearby (backup source, may be incomplete).' : 'None found within 6 km.'; ul.appendChild(li); }
          rows.forEach((p) => {
            const li = document.createElement('li'); const n = document.createElement('span'); n.textContent = p.name + ' · ' + p.km + ' km';
            const a = document.createElement('a'); a.href = p.map_url; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.textContent = 'Map ↗';
            li.appendChild(n); li.appendChild(a); ul.appendChild(li);
          });
          body.appendChild(ul);
        });
        const note = document.createElement('p'); note.className = 'ess-note';
        note.textContent = (d.partial ? 'The main map service is busy, so only hospitals and police are shown for now. ' : '') + 'From OpenStreetMap. Hours and details can be out of date, so confirm locally.'; body.appendChild(note);
      }).catch(() => { body.textContent = 'Not available right now. Try again in a minute.'; loaded = false; });
    });
  });

  /* ===== Trip map (MapLibre + OpenFreeMap, loaded only when the Map tab is opened) ===== */
  (function () {
    const COLORS = ['#B5385F', '#2f6d54', '#5a4488', '#2b6cb0', '#c05621', '#0f766e', '#9E4A6E', '#4a5568'];
    const ESS = { hospital: ['H', '#c53030', 'Hospital / clinic'], police: ['P', '#2b6cb0', 'Police station'], pharmacy: ['Rx', '#2f6d54', 'Pharmacy'], grocery: ['G', '#7b5e3b', 'Groceries'] };
    let started = false, map, data, markers = [], essMarkers = [], current = 'all';
    const $ = (id) => document.getElementById(id);

    function pin(label, color, square) {
      const el = document.createElement('div'); el.className = 'pin' + (square ? ' sq' : ''); el.style.background = color; el.textContent = label; return el;
    }
    function add(list, el, lon, lat, text) {
      const m = new maplibregl.Marker({ element: el }).setLngLat([lon, lat]).setPopup(new maplibregl.Popup({ offset: 16 }).setText(text)).addTo(map); list.push(m);
    }
    function clear(list) { list.forEach((m) => m.remove()); list.length = 0; }

    let drawId = 0;
    function draw() {
      const id = ++drawId;
      clear(markers); clear(essMarkers);
      const bounds = new maplibregl.LngLatBounds(); let any = false; const todo = [];
      const fit = () => { if (any) map.fitBounds(bounds, { padding: 60, maxZoom: 15, duration: 400 }); };
      const put = (s, color, d) => { add(markers, pin(String(s.n), color), s.lon, s.lat, 'Day ' + d.day + ' · ' + (s.time ? s.time + ' · ' : '') + s.name); bounds.extend([s.lon, s.lat]); any = true; };
      data.days.forEach((d, i) => {
        if (current !== 'all' && String(d.day) !== current) return;
        const color = COLORS[i % COLORS.length];
        if (d.hotel) { add(markers, pin('🏨', '#1f2937', true), d.hotel.lon, d.hotel.lat, (d.hotel.name || 'Hotel')); bounds.extend([d.hotel.lon, d.hotel.lat]); any = true; }
        d.stops.forEach((s) => { if (s.lat != null) put(s, color, d); else if (s.locate_url) todo.push([s, color, d]); });
      });
      fit();
      if (!any && data.center) map.jumpTo({ center: [data.center[1], data.center[0]], zoom: 11 });
      $('mapEss').disabled = current === 'all';
      $('mapEss').setAttribute('aria-pressed', 'false');
      const idle = current === 'all' ? 'Pick a single day to show nearby essentials.' : '';
      if (!todo.length) { $('mapNote').textContent = idle; return; }
      // Look the rest up by name, two at a time, adding each pin as it is found.
      let done = 0, missed = 0, next = 0;
      const status = () => { $('mapNote').textContent = done < todo.length ? 'Locating stops… ' + done + ' of ' + todo.length : (missed ? missed + ' stop' + (missed === 1 ? '' : 's') + ' could not be located. ' : '') + idle; };
      status();
      const worker = () => {
        if (id !== drawId || next >= todo.length) return Promise.resolve();
        const [s, color, d] = todo[next++];
        return fetch(s.locate_url, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((r) => {
          if (id !== drawId) return;
          if (r.found) { s.lat = r.lat; s.lon = r.lon; put(s, color, d); } else missed++;
        }).catch(() => { missed++; }).then(() => { if (id !== drawId) return; done++; status(); if (done === todo.length) fit(); return worker(); });
      };
      worker(); worker();
    }

    function chips() {
      const box = $('mapDays'); box.textContent = '';
      [['all', 'All days']].concat(data.days.map((d) => [String(d.day), 'Day ' + d.day])).forEach(([k, label]) => {
        const b = document.createElement('button'); b.type = 'button'; b.className = 'chip-btn'; b.textContent = label;
        b.setAttribute('aria-pressed', String(k === current));
        b.addEventListener('click', () => { current = k; box.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', String(x === b))); draw(); });
        box.appendChild(b);
      });
    }

    $('mapEss').addEventListener('click', () => {
      const btn = $('mapEss'), day = data.days.find((d) => String(d.day) === current);
      if (!day) return;
      if (btn.getAttribute('aria-pressed') === 'true') { clear(essMarkers); btn.setAttribute('aria-pressed', 'false'); return; }
      btn.disabled = true; $('mapNote').textContent = 'Looking up the nearest places…';
      fetch(day.essentials_url, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => {
        btn.disabled = false; clear(essMarkers);
        if (!d.groups) { $('mapNote').textContent = 'Not available for this day.'; return; }
        let n = 0;
        Object.keys(ESS).forEach((k) => {
          if (d.groups[k] === null) return;
          (d.groups[k] || []).forEach((p) => { if (p.lat == null) return; add(essMarkers, pin(ESS[k][0], ESS[k][1], true), p.lon, p.lat, ESS[k][2] + ': ' + p.name + ' (' + p.km + ' km)'); n++; });
        });
        btn.setAttribute('aria-pressed', 'true');
        $('mapNote').textContent = (d.partial ? 'The main map service is busy, so only hospitals and police are shown. ' : '') + n + ' places shown. From OpenStreetMap, confirm locally.';
      }).catch(() => { btn.disabled = false; $('mapNote').textContent = 'Not available right now. Try again in a minute.'; });
    });

    function start() {
      fetch(T.mapUrl, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((d) => {
        data = d; chips();
        map = new maplibregl.Map({ container: 'tripMap', style: 'https://tiles.openfreemap.org/styles/liberty', center: d.center ? [d.center[1], d.center[0]] : [0, 20], zoom: d.center ? 10 : 1.5, attributionControl: { compact: true } });
        map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');
        map.on('load', draw);
      }).catch(() => { $('tripMap').textContent = 'The map could not load. Try again in a minute.'; });
    }

    window.T2G_openMap = function () {
      if (started) { if (map) setTimeout(() => map.resize(), 50); return; }
      started = true;
      const css = document.createElement('link'); css.rel = 'stylesheet'; css.href = 'https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/4.7.1/maplibre-gl.css'; document.head.appendChild(css);
      const js = document.createElement('script'); js.src = 'https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/4.7.1/maplibre-gl.js'; js.onload = start;
      js.onerror = () => { $('tripMap').textContent = 'The map could not load. Try again in a minute.'; };
      document.head.appendChild(js);
    };
    if (location.hash === '#map') window.T2G_openMap();
  })();

  /* ===== Phase 3 — weather swaps + cost delta =====
     Checks the hourly forecast at each stop's time; if the current pick is
     outdoors and rain/storms/extreme heat are likely, offers the closest-priced
     indoor/covered option in one tap and shows what it does to the budget. */
  (function () {
    const grids = Array.from(document.querySelectorAll('.opt-grid'));
    if (!grids.length) return;
    const sym = T.currencySymbol || '';
    const money = n => (n > 0 ? '+' : n < 0 ? '−' : '±') + sym + Math.abs(Math.round(n)).toLocaleString();
    const cost = c => (c && c.dataset.cost !== '' && c.dataset.cost != null) ? Number(c.dataset.cost) : null;
    const original = g => g.querySelector('.opt-card[data-original="true"]') || g.querySelector('.opt-card');
    const picked = g => g.querySelector('.opt-card.pick') || original(g);
    const readOnly = T.shared && !T.canPick;

    // Small "indoor / covered" badge on each sheltered option.
    grids.forEach(g => g.querySelectorAll('.opt-card').forEach(c => {
      const w = c.dataset.weather;
      if (w !== 'indoor' && w !== 'covered') return;
      const b = document.createElement('span');
      b.className = 'wx-badge';
      b.textContent = w === 'indoor' ? '☂ indoor' : '⛱ covered';
      (c.querySelector('.opt-meta') || c.querySelector('.opt-top')).appendChild(b);
    }));

    function updateBudget() {
      let delta = 0;
      grids.forEach(g => {
        const p = cost(picked(g)), o = cost(original(g));
        if (p !== null && o !== null) delta += p - o;
      });
      const inp = document.getElementById('pickDelta');
      if (!inp) return;
      inp.value = Math.round(delta);
      document.getElementById('pickDeltaRow').hidden = Math.round(delta) === 0;
      inp.dispatchEvent(new Event('input'));
    }

    // Hourly forecast per day (Open-Meteo, keyless), keyed "YYYY-MM-DDTHH:00".
    const days = Array.from(document.querySelectorAll('.day-panel')).map(panel => {
      const w = panel.querySelector('.weather[data-forecast-date]');
      if (!w || !w.dataset.forecastDate || !w.dataset.lat || !w.dataset.lon) return null;
      return { panel, date: w.dataset.forecastDate, lat: +w.dataset.lat, lon: +w.dataset.lon };
    }).filter(Boolean);
    const hourly = {};

    function risk(h) {
      if (!h) return null;
      if (h.code >= 95) return { icon: '⛈', text: 'thunderstorms likely' };
      if ((h.rain != null && h.rain >= 50) || (h.code >= 61 && h.code <= 82)) {
        return { icon: '🌧', text: (h.rain != null ? '~' + Math.round(h.rain) + '% chance of rain' : 'rain likely') };
      }
      if (h.temp != null && h.temp >= 35) return { icon: '🥵', text: 'feels like ' + Math.round(h.temp) + '°C' };
      return null;
    }

    function bestAlternative(grid, current) {
      const cands = Array.from(grid.querySelectorAll('.opt-card'))
        .filter(c => c !== current && (c.dataset.weather === 'indoor' || c.dataset.weather === 'covered'));
      if (!cands.length) return null;
      const base = cost(current);
      return cands.sort((a, b) => {
        const rank = c => c.dataset.weather === 'indoor' ? 0 : 1;
        const gap = c => (base === null || cost(c) === null) ? 1e9 : Math.abs(cost(c) - base);
        return rank(a) - rank(b) || gap(a) - gap(b);
      })[0];
    }

    function evaluate() {
      days.forEach(d => {
        d.panel.querySelectorAll('.stop').forEach(stop => {
          const grid = stop.querySelector('.opt-grid');
          const box = stop.querySelector('.wx-alert');
          if (!grid || !box) return;
          const m = /^(\d{1,2}):/.exec(stop.dataset.time || '');
          const r = m ? risk(hourly[d.date + 'T' + m[1].padStart(2, '0') + ':00']) : null;
          const cur = picked(grid);
          if (!r || !cur || cur.dataset.weather !== 'outdoor') { box.hidden = true; box.textContent = ''; return; }

          box.textContent = '';
          const line = document.createElement('div');
          line.append(r.icon + ' At ' + m[1].padStart(2, '0') + ':00 — ' + r.text + '. ');
          const nm = document.createElement('b'); nm.textContent = cur.dataset.name || 'This pick';
          line.append(nm, ' is outdoors.');
          box.appendChild(line);

          const alt = bestAlternative(grid, cur);
          if (!alt) {
            const p = document.createElement('div');
            p.textContent = 'No indoor option for this stop — pack an umbrella or keep a plan B.';
            box.appendChild(p);
          } else {
            const delta = (cost(alt) !== null && cost(cur) !== null) ? cost(alt) - cost(cur) : null;
            const deltaTxt = delta === null ? '' : money(delta) + ' per person';
            if (readOnly) {
              const p = document.createElement('div');
              p.textContent = 'Indoor option: ' + alt.dataset.name + (deltaTxt ? ' (' + deltaTxt + ')' : '') + ' — ask an editor to swap.';
              box.appendChild(p);
            } else {
              const btn = document.createElement('button');
              btn.type = 'button';
              btn.className = 'wx-swap';
              btn.append('Swap to ' + alt.dataset.name);
              if (deltaTxt) { const s2 = document.createElement('span'); s2.className = 'wx-delta'; s2.textContent = '· ' + deltaTxt; btn.append(s2); }
              btn.addEventListener('click', () => { alt.click(); setTimeout(refresh, 0); });
              box.appendChild(btn);
            }
          }
          box.hidden = false;
        });
      });
    }

    function refresh() { evaluate(); updateBudget(); }

    grids.forEach(g => g.addEventListener('click', () => setTimeout(refresh, 0)));
    document.addEventListener('trip:picks', refresh);
    updateBudget();

    const groups = {};
    days.forEach(d => {
      const key = d.lat.toFixed(2) + ',' + d.lon.toFixed(2);
      (groups[key] = groups[key] || { lat: d.lat, lon: d.lon, dates: [] }).dates.push(d.date);
    });
    Promise.all(Object.values(groups).map(g => {
      const dates = g.dates.sort();
      const url = 'https://api.open-meteo.com/v1/forecast?latitude=' + g.lat + '&longitude=' + g.lon +
        '&hourly=precipitation_probability,apparent_temperature,weathercode&timezone=auto' +
        '&start_date=' + dates[0] + '&end_date=' + dates[dates.length - 1];
      return fetch(url).then(r => r.ok ? r.json() : null).then(data => {
        const h = data && data.hourly;
        if (!h || !Array.isArray(h.time)) return;
        h.time.forEach((t, i) => {
          hourly[t] = { rain: h.precipitation_probability[i], temp: h.apparent_temperature[i], code: h.weathercode[i] };
        });
      }).catch(() => {});
    })).then(refresh);
  })();

  /* ===== Background AI drafts: poll until done, then reload ===== */
  (function () {
    const msgs = ['Checking the forecast for your dates…', 'Finding places near your hotel…', 'Fitting stops around your flights…',
      'Adding tips and possible hiccups…', 'Almost there — polishing the day…'];
    document.querySelectorAll('[data-tl-msg]').forEach(function (el) {
      var i = 0;
      el.textContent = msgs[0];
      if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      setInterval(function () { i = Math.min(i + 1, msgs.length - 1); el.textContent = msgs[i]; }, 9000);
    });
    const boxes = Array.from(document.querySelectorAll('.ai-drafting[data-ai-status-url]'));
    if (!boxes.length) return;
    let tries = 0;
    const tick = async () => {
      tries++;
      for (const box of boxes) {
        try {
          const res = await fetch(box.dataset.aiStatusUrl, { headers: { 'Accept': 'application/json' } });
          if (!res.ok) continue;
          const d = await res.json();
          if (d.status === 'done' || d.status === 'failed') { location.reload(); return; }
        } catch (e) {}
      }
      if (tries < 90) setTimeout(tick, tries < 6 ? 4000 : 8000);
    };
    setTimeout(tick, 4000);
  })();

  /* ===== 📅 Calendar export: send the picks shown on the page ===== */
  document.querySelectorAll('a.cal-link[data-cal]').forEach(function (a) {
    a.addEventListener('click', function () {
      var picks = Array.from(document.querySelectorAll('.opt-grid')).map(function (g) {
        var c = g.querySelector('.opt-card.pick');
        return c && g.dataset.stopId && c.dataset.optionId ? g.dataset.stopId + ':' + c.dataset.optionId : null;
      }).filter(Boolean).join(',');
      var base = a.dataset.cal;
      a.href = picks ? base + (base.indexOf('?') === -1 ? '?' : '&') + 'picks=' + encodeURIComponent(picks) : base;
    });
  });

  /* ===== Outfit photo lightbox ===== */
  (function () {
    const lb = document.getElementById('lightbox');
    const img = document.getElementById('lightboxImg');
    const close = () => { lb.classList.remove('open'); img.src = ''; };
    document.querySelectorAll('.outfit-photo').forEach(el => el.addEventListener('click', () => {
      img.src = el.src.replace(/([?&])w=\d+/, '$1w=1200');
      img.alt = el.alt;
      lb.classList.add('open');
    }));
    lb.addEventListener('click', close);
    document.getElementById('lightboxClose').addEventListener('click', e => { e.stopPropagation(); close(); });
    img.addEventListener('click', e => e.stopPropagation());
    document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
  })();

  /* ===== Copy invite link ===== */
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy');
      (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject())
        .then(function () { var o = btn.textContent; btn.textContent = 'copied ✓'; setTimeout(function () { btn.textContent = o; }, 1500); })
        .catch(function () { var i = btn.closest('.item')?.querySelector('input.link'); if (i) { i.select(); document.execCommand('copy'); } });
    });
  });
})();
</script>
@if($showPacking)
<script>
(function () {
  /* Packing checklist. All text goes in with textContent, never innerHTML. */
  var urls = {
    index: @json(route('trips.packing.index', $trip)),
    store: @json(route('trips.packing.store', $trip)),
    suggest: @json(route('trips.packing.suggest', $trip)),
    item: @json(route('trips.packing.update', [$trip, '__ID__'])),
  };
  var me = @json(auth()->id());
  var csrf = @json(csrf_token());
  var ORDER = ['Documents', 'Money', 'Clothing', 'Toiletries', 'Health', 'Electronics', 'Gear', 'Other'];
  var state = { shared: [], mine: [] }, loaded = false;
  var msg = document.getElementById('packMsg');

  function api(method, url, body) {
    return fetch(url, {
      method: method,
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: body ? JSON.stringify(body) : undefined,
      credentials: 'same-origin',
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) throw new Error(j.message || 'Something went wrong. Try again.');
        return j;
      });
    });
  }
  function say(t) { if (msg) msg.textContent = t || ''; }
  function itemUrl(id) { return urls.item.replace('__ID__', id); }

  function row(it, list) {
    var li = document.createElement('li');
    li.className = 'pack-row' + (it.checked ? ' done' : '');
    var id = 'pk-' + it.id;
    var cb = document.createElement('input');
    cb.type = 'checkbox'; cb.id = id; cb.checked = it.checked;
    cb.addEventListener('change', function () {
      api('PATCH', itemUrl(it.id), { checked: cb.checked }).then(function (j) { replace(list, j.item); }).catch(function (e) { cb.checked = !cb.checked; say(e.message); });
    });
    var lab = document.createElement('label');
    lab.htmlFor = id;
    var name = document.createElement('span'); name.className = 'pk-name'; name.textContent = it.label;
    lab.appendChild(name);
    if (it.reason) { var sm = document.createElement('small'); sm.textContent = it.reason; lab.appendChild(sm); }
    li.appendChild(cb); li.appendChild(lab);

    if (list === 'shared') {
      var c = document.createElement('button');
      c.type = 'button'; c.className = 'pk-claim';
      if (!it.claimedById) { c.textContent = "I'll bring it"; }
      else if (it.claimedById === me) { c.textContent = 'You bring it ✕'; c.classList.add('mine'); c.title = 'Tap to let someone else bring it'; }
      else { c.textContent = (it.claimedBy || 'Someone') + ' brings it'; c.disabled = !@json($trip->canEdit(auth()->user())); if (!c.disabled) c.title = 'Tap to clear, so someone else can bring it'; }
      c.addEventListener('click', function () {
        var claim = it.claimedById === me || (it.claimedById && !c.disabled) ? 'none' : 'me';
        api('PATCH', itemUrl(it.id), { claim: claim }).then(function (j) { replace(list, j.item); }).catch(function (e) { say(e.message); });
      });
      li.appendChild(c);
    }
    var canDel = list === 'mine' || it.addedById === me || @json($trip->canEdit(auth()->user()));
    if (canDel) {
      var d = document.createElement('button');
      d.type = 'button'; d.className = 'pk-del'; d.textContent = '×';
      d.setAttribute('aria-label', 'Remove ' + it.label);
      d.addEventListener('click', function () {
        api('DELETE', itemUrl(it.id)).then(function () {
          state[list] = state[list].filter(function (x) { return x.id !== it.id; }); render();
        }).catch(function (e) { say(e.message); });
      });
      li.appendChild(d);
    }
    return li;
  }

  function replace(list, item) {
    state[list] = state[list].map(function (x) { return x.id === item.id ? item : x; }); render();
  }

  function renderList(list, el, countEl, empty) {
    el.textContent = '';
    var items = state[list];
    if (!items.length) {
      var e = document.createElement('li'); e.className = 'pack-empty'; e.textContent = empty; el.appendChild(e);
    }
    ORDER.forEach(function (cat) {
      var inCat = items.filter(function (x) { return (ORDER.indexOf(x.category) < 0 ? 'Other' : x.category) === cat; });
      if (!inCat.length) return;
      var h = document.createElement('li'); h.className = 'pack-cat'; h.textContent = cat; el.appendChild(h);
      inCat.forEach(function (it) { el.appendChild(row(it, list)); });
    });
    var done = items.filter(function (x) { return x.checked; }).length;
    countEl.textContent = items.length ? done + ' of ' + items.length + ' packed' : '';
  }

  function render() {
    renderList('shared', document.getElementById('packShared'), document.getElementById('packSharedCount'), 'Nothing yet. Add things the group only needs one of.');
    renderList('mine', document.getElementById('packMine'), document.getElementById('packMineCount'), 'Nothing yet. Add your own items, or tap “Suggest items”.');
  }

  function load() {
    return api('GET', urls.index).then(function (j) { state.shared = j.shared || []; state.mine = j.mine || []; loaded = true; render(); })
      .catch(function (e) { say(e.message); });
  }

  document.querySelectorAll('.pack-add').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var input = f.querySelector('input'), label = input.value.trim(), list = f.dataset.list;
      if (!label) return;
      api('POST', urls.store, { label: label, list: list }).then(function (j) {
        state[list].push(j.item); input.value = ''; render(); input.focus();
      }).catch(function (e) { say(e.message); });
    });
  });

  var sug = document.getElementById('packSuggest');
  if (sug) sug.addEventListener('click', function () {
    sug.disabled = true; say('Trippie is putting your list together…');
    api('POST', urls.suggest).then(function (j) {
      state.shared = j.shared || []; state.mine = j.mine || []; render();
      say(j.added ? 'Added ' + j.added + ' suggestions. Check them, and remove what you don’t need.' : 'Nothing new to add: your lists already have these.');
    }).catch(function (e) { say(e.message); }).finally(function () { sug.disabled = false; });
  });

  // Load when the tab is first opened; refresh when someone changes the group list.
  function maybeLoad() { if (!loaded && document.querySelector('.day-panel[data-day="packing"].active')) load(); }
  document.querySelectorAll('.tab[data-day="packing"]').forEach(function (t) { t.addEventListener('click', function () { setTimeout(maybeLoad, 0); }); });
  window.addEventListener('hashchange', function () { setTimeout(maybeLoad, 0); });
  maybeLoad();
  document.addEventListener('trip:activity', function (e) { if (loaded && e.detail && e.detail.type === 'packing' && e.detail.actorId !== me) load(); });
})();
</script>
@endif
@auth
@if(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
@php $rev = config('broadcasting.connections.reverb'); @endphp
<script src="https://cdnjs.cloudflare.com/ajax/libs/pusher/8.4.0/pusher.min.js"
        integrity="sha384-F0kpynobTwTZnUdhUu3W6P6QcdLW2hKKDTh6ECx+p/osH1JYIKlYqUjNc4ObdiTj"
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/laravel-echo/1.16.1/echo.iife.js"
        integrity="sha384-kXMb9TeRl71+fbBi+MgXNRaz6hQlxkKuTq+ZQ3V2KGShvN07Ge/fsCNce1mb/pCB"
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
(function () {
  if (typeof Echo === 'undefined' || typeof Pusher === 'undefined') return;
  window.Pusher = Pusher;

  var echo = new Echo({
    broadcaster: 'reverb',
    key: @json($rev['key']),
    wsHost: @json($rev['options']['host']),
    wsPort: {{ (int) ($rev['options']['port'] ?? 8080) }},
    wssPort: {{ (int) ($rev['options']['port'] ?? 8080) }},
    forceTLS: @json(($rev['options']['scheme'] ?? 'http') === 'https'),
    enabledTransports: ['ws', 'wss'],
  });

  var box = document.getElementById('viewers');
  var txt = document.getElementById('viewersText');
  var avs = document.getElementById('viewersAvatars');
  var me = @json(auth()->id());

  function render(users) {
    var others = users.filter(function (u) { return u.id !== me; });
    if (!others.length) { box.classList.remove('on'); return; }
    box.classList.add('on');
    txt.textContent = others.length === 1
      ? others[0].name + ' is also here'
      : others.length + ' others are here';
    avs.textContent = '';
    others.slice(0, 5).forEach(function (u) {
      var s = document.createElement('span');
      s.className = 'av';
      s.title = u.name || '';
      s.textContent = (u.name || '?').trim().charAt(0).toUpperCase();
      avs.appendChild(s);
    });
  }

  var present = [];
  echo.join('trip.' + @json($trip->slug))
    .here(function (users) { present = users; render(present); })
    .joining(function (user) { present.push(user); render(present); })
    .leaving(function (user) { present = present.filter(function (u) { return u.id !== user.id; }); render(present); })
    .listen('.trip.activity', function (e) {
      // Phase 2b: reconcile live picks / budget / stop edits here.
      document.dispatchEvent(new CustomEvent('trip:activity', { detail: e }));
    })
    .error(function () { box.classList.remove('on'); });
})();
</script>
@endif
@endauth
{{-- Skip Trippie on the public samples — this page also renders inside the
     landing page's live-preview iframe, where a floating chat widget has
     nowhere sensible to sit. Real (owned/shared) trips still get Trippie. --}}
@unless($trip->is_public && $trip->created_by === null)
  @include('partials.trippie')
  @include('partials.cookie-notice')
@endunless
@include('partials.site-footer')
<script src="{{ asset('js/t2g.js') }}?v={{ filemtime(public_path('js/t2g.js')) }}" defer></script>
</body>
</html>
