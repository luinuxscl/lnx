@php
    $logoUrl = ($site ?? null)?->logoUrl() ?? \App\Models\Setting::defaultAssetUrl(\App\Models\Setting::DEFAULT_LOGO);
    $logoDarkUrl = ($site ?? null)?->logoDarkUrl() ?? \App\Models\Setting::defaultAssetUrl(\App\Models\Setting::DEFAULT_LOGO_DARK);
    $siteName = ($site ?? null)?->title() ?? config('app.name', 'LNX');
@endphp

@if ($logoDarkUrl !== $logoUrl)
    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" {{ $attributes->class(['object-contain dark:hidden']) }} />
    <img src="{{ $logoDarkUrl }}" alt="{{ $siteName }}" {{ $attributes->class(['hidden object-contain dark:block']) }} />
@else
    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" {{ $attributes->class(['object-contain']) }} />
@endif
