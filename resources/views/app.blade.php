<!DOCTYPE html>
<html lang="en">
<head>
 <meta charset="utf-8">
 <meta name="viewport" content="width=device-width, initial-scale=1">
 <meta name="theme-color" content="#101011">
 <link rel="icon" href="{{ $page['props']['brand']['icon'] ?? '/mark.svg' }}">
 @php($meta = $page['props']['meta'] ?? null)
 <title inertia>{{ $meta['title'] ?? $page['props']['brand']['name'] ?? config('app.name') }}</title>
 @if ($meta && !$meta['private'])
 <link inertia="canonical" rel="canonical" href="{{ $meta['url'] }}">
 <meta inertia="description" name="description" content="{{ $meta['description'] }}">
 <meta inertia="ogtitle" property="og:title" content="{{ $meta['title'] }}">
 <meta inertia="ogimage" property="og:image" content="{{ $meta['image'] }}">
 <meta inertia="ogdesc" property="og:description" content="{{ $meta['description'] }}">
 <script inertia="structured" type="application/ld+json">{!! json_encode($meta['schema'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
 @else
 <meta inertia="robots" name="robots" content="noindex, nofollow">
 @endif
 @viteReactRefresh
 @vite('resources/js/app.tsx')
 @inertiaHead
</head>
<body @if(app()->environment('demo', 'local', 'testing')) data-demo @endif>
@inertia
@if($meta && !$meta['private'])
<noscript><h1>{{ $meta['title'] }}</h1><p>{{ $meta['description'] }}</p>
@if (isset($meta['schema']['offers']))
@foreach ($meta['schema']['offers'] as $offer)
<p>{{ $offer['name'] }} · {{ $offer['price'] }} {{ $offer['priceCurrency'] }}</p>
@endforeach
@endif
<p>Enable JavaScript to choose options and place an order.</p>
@foreach ($page['props']['products'] as $item)
<a href="{{ url('/product/'.data_get($item, 'slug')) }}">{{ data_get($item, 'name') }}</a>
@endforeach
</noscript>
@endif
</body>
</html>
