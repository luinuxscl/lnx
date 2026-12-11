@props([
    'title',
    'subtitle' => null,
    'icon' => null,
    'color' => 'accent',
])

{{--
    Shell of a root page that belongs to a merged view (ADR 0005, section 4):
    page header, the view's page-tabs and the content. Without two or more
    visible tabs the page keeps its own title and no tabs are drawn. The
    `actions` slot goes to the page header.
--}}
@php
    $view = app(\App\Support\Navigation\RootViews::class)->resolve(auth()->user(), request()->route()?->getName());
    $vertical = $view !== null && $view['variant'] === 'vertical';
@endphp

<section {{ $attributes->class('w-full space-y-6') }}>
    <x-lnx-ui::page-header
        :title="$view['title'] ?? $title"
        :subtitle="$subtitle"
        :icon="$icon"
        :color="$color"
    >
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
    </x-lnx-ui::page-header>

    @if ($view === null)
        {{ $slot }}
    @elseif ($vertical)
        <div class="grid gap-6 lg:grid-cols-[14rem_minmax(0,1fr)]">
            <x-lnx-ui::page-tabs variant="vertical" :items="$view['items']" :label="$view['title']" />

            <div class="min-w-0 space-y-6">
                {{ $slot }}
            </div>
        </div>
    @else
        <x-lnx-ui::page-tabs :items="$view['items']" :label="$view['title']" />

        {{ $slot }}
    @endif
</section>
