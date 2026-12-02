<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>{{ filled($title ?? null) ? $title.' - '.config('app.name') : config('app.name') }}</title>
@if ($icon = \App\Support\Brand::faviconUrl())
    <link rel="icon" href="{{ $icon }}">
@endif

<link rel="manifest" href="{{ route('pwa.manifest') }}">
<meta name="theme-color" content="{{ \App\Http\Controllers\PwaController::themeColor() }}">
<link rel="apple-touch-icon" href="{{ route('pwa.icon', ['size' => 192]) }}">

@auth
    <meta name="theme-preference" content="{{ auth()->user()->theme }}" data-url="{{ route('theme') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endauth

@include('partials.theme-script')
@fonts
@vite(['resources/css/app.css', 'resources/js/app.js'])
@include('partials.theme-vars')
@livewireStyles
