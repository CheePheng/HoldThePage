{{-- A page of the client's website. The prices, hours and address come straight from the database: the AI only writes the text around them. --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $copy->title }}</title>
<meta name="description" content="{{ $copy->description }}">
<link rel="canonical" href="{{ $address }}">
@if ($photo)
<meta property="og:image" content="{{ $photo }}">
@endif
<script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
<style>
@font-face { font-family: "Lilita One"; src: url("/fonts/lilita-one.woff2") format("woff2"); font-display: swap; }
:root { --wall: {{ $wall }}; --ink: #17253d; }
* { box-sizing: border-box; }
body { margin: 0; color: var(--ink); background: #fff; font: 400 18px/1.55 "Segoe UI", system-ui, -apple-system, "Helvetica Neue", Arial, sans-serif; }
h1, h2, h3, p, dl, dd, ul { margin: 0; padding: 0; }
h1, h2, .brand, .price { font-family: "Lilita One", "Arial Black", sans-serif; font-weight: 400; line-height: 1.04; }
.wide { max-width: 1120px; margin: 0 auto; padding: 0 28px; }
.brand { display: flex; justify-content: space-between; align-items: baseline; gap: 20px; max-width: 1120px; margin: 0 auto; padding: 18px 28px; font-size: 24px; }
.brand span:last-child { font: 600 17px/1.7 "Segoe UI", system-ui, sans-serif; }
.first { background: var(--wall); }
.hello { display: grid; grid-template-columns: 1.1fr 1fr; }
.hello > div { align-self: center; padding: 48px 48px 56px 0; }
h1 { font-size: clamp(38px, 5.500vw, 68px); text-wrap: balance; }
.hello p { max-width: 34em; margin-top: 20px; font-size: 20px; }
.hello img, .hello svg { display: block; width: 100%; height: 100%; min-height: 380px; max-height: 560px; object-fit: cover; object-position: 50% 30%; }
.facts { display: grid; grid-template-columns: 1.500fr 1fr; gap: 40px 72px; padding-block: 60px 20px; }
h2 { font-size: 32px; margin-bottom: 16px; }
.prices li { display: flex; align-items: baseline; justify-content: space-between; gap: 20px; padding: 9px 0; border-top: 2px solid var(--ink); list-style: none; }
.price { font-size: 27px; white-space: nowrap; }
dt { font-weight: 700; }
dd { margin-bottom: 14px; }
.story { display: grid; grid-template-columns: repeat(3, 1fr); gap: 40px; padding-block: 40px 56px; }
.story h2, .asked h2 { font-size: 26px; }
.asked { background: #eef3f8; }
.asked .wide { padding-block: 48px 56px; }
.asked h3 { margin-top: 20px; font-size: 19px; }
footer { padding: 26px 0 34px; background: var(--ink); color: #fff; font-size: 15px; }
@media (max-width: 760px) {
  .hello, .facts, .story { grid-template-columns: 1fr; }
  .wide { padding-inline: 24px; }
  .hello.wide { padding: 0; }
  .hello > div { padding: 22px 24px 30px; }
  .hello img, .hello svg { min-height: 0; aspect-ratio: 1; }
  .story { gap: 28px; }
}
</style>
</head>
<body>
<header class="first">
<p class="brand"><span>Wet Cat Laundry</span><span>{{ $sheet->phone }}</span></p>
<div class="hello wide">
<div>
<h1>{{ $copy->headline }}</h1>
<p>{{ $copy->intro }}</p>
</div>
@if ($photo)
<img src="{{ $photo }}" width="480" height="480" alt="{{ $sheet->catName }}, {{ $sheet->catCoat }}, the shop cat of {{ $sheet->name }}">
@else
<svg viewBox="0 0 400 400" role="img" aria-label="A drawn cat"><path fill="#17253d" d="M120 330c-14-60-6-104 14-136-8-34-8-66-2-94l42 32a104 104 0 0 1 52 0l42-32c6 28 6 60-2 94 20 32 28 76 14 136z"/><circle cx="172" cy="196" r="11" fill="#fff"/><circle cx="228" cy="196" r="11" fill="#fff"/><path d="M190 224h20l-10 11z" fill="#f59a8c"/></svg>
@endif
</div>
</header>
<main>
<div class="wide facts">
<section class="prices">
<h2>Prices</h2>
<ul>
@foreach ($prices as [$what, $price])
<li><span>{{ $what }}</span><span class="price">{{ $price }}</span></li>
@endforeach
</ul>
</section>
<section>
<h2>Come by</h2>
<dl>
@foreach ($visit as $label => $value)
<dt>{{ $label }}</dt><dd>{{ $value }}</dd>
@endforeach
</dl>
</section>
</div>
<div class="wide story">
@foreach ($copy->sections as $section)
<section><h2>{{ $section['heading'] }}</h2><p>{{ $section['body'] }}</p></section>
@endforeach
</div>
<section class="asked"><div class="wide">
<h2>People ask</h2>
@foreach ($copy->questions as $question)
<h3>{{ $question['question'] }}</h3><p>{{ $question['answer'] }}</p>
@endforeach
</div></section>
</main>
<footer><p class="wide">Wet Cat Laundry doesn’t exist. This page is part of a software demo. The cat is computer-made, too.</p></footer>
</body>
</html>
