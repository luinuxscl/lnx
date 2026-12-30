@props([
    'sidebar' => false,
])

@php
    $siteName = ($site ?? null)?->title() ?? config('app.name', 'LNX');
    $siteTagline = ($site ?? null)?->tagline();
    $logoUrl = ($site ?? null)?->logoUrl() ?? \App\Models\Setting::defaultAssetUrl(\App\Models\Setting::DEFAULT_LOGO);
    $logoDarkUrl = ($site ?? null)?->logoDarkUrl() ?? \App\Models\Setting::defaultAssetUrl(\App\Models\Setting::DEFAULT_LOGO_DARK);
@endphp

@if($sidebar)
    <a {{ $attributes->class('flex h-10 min-w-0 items-center gap-2 px-2 in-data-flux-sidebar-collapsed-desktop:w-10 in-data-flux-sidebar-collapsed-desktop:justify-center in-data-flux-sidebar-collapsed-desktop:px-0 in-data-flux-sidebar-collapsed-desktop:in-data-flux-sidebar-active:absolute in-data-flux-sidebar-collapsed-desktop:in-data-flux-sidebar-active:opacity-0') }} aria-label="{{ $siteName }}" data-flux-sidebar-brand>
        <div class="flex aspect-square size-8 shrink-0 items-center justify-center overflow-hidden rounded-md bg-transparent text-accent-foreground">
            @if ($logoDarkUrl !== $logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="size-8 rounded-md object-contain dark:hidden" />
                <img src="{{ $logoDarkUrl }}" alt="{{ $siteName }}" class="hidden size-8 rounded-md object-contain dark:block" />
            @else
                <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="size-8 rounded-md object-contain" />
            @endif
        </div>

        <span class="flex min-w-0 flex-col in-data-flux-sidebar-collapsed-desktop:hidden">
            <span class="truncate text-sm leading-5 font-bold text-zinc-800 dark:text-zinc-100">{{ $siteName }}</span>
            @if (filled($siteTagline))
                <span class="truncate text-xs leading-4 font-medium text-zinc-500 dark:text-zinc-400">{{ $siteTagline }}</span>
            @endif
        </span>
    </a>
@else
    <flux:brand :name="$siteName" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-transparent text-accent-foreground">
            @if ($logoDarkUrl !== $logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="size-8 rounded-md object-contain dark:hidden" />
                <img src="{{ $logoDarkUrl }}" alt="{{ $siteName }}" class="hidden size-8 rounded-md object-contain dark:block" />
            @else
                <img src="{{ $logoUrl }}" alt="{{ $siteName }}" class="size-8 rounded-md object-contain" />
            @endif
        </x-slot>
    </flux:brand>
@endif
