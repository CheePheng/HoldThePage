<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $copy->title }}</title>
<meta name="description" content="{{ $copy->description }}">
<link rel="canonical" href="{{ $address }}">
<script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
</head>
<body>
<main>
<h1>{{ $copy->headline }}</h1>
<p>{{ $copy->intro }}</p>
<dl>
@foreach ($lines as $label => $value)
<dt>{{ $label }}</dt><dd>{{ $value }}</dd>
@endforeach
</dl>
@foreach ($copy->sections as $section)
<h2>{{ $section['heading'] }}</h2>
<p>{{ $section['body'] }}</p>
@endforeach
@foreach ($copy->questions as $question)
<h3>{{ $question['question'] }}</h3>
<p>{{ $question['answer'] }}</p>
@endforeach
</main>
</body>
</html>
