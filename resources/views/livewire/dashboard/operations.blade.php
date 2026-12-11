@php
    $badges = [
        'ok' => ['color' => 'green', 'icon' => 'check-circle'],
        'warning' => ['color' => 'amber', 'icon' => 'clock'],
        'critical' => ['color' => 'red', 'icon' => 'exclamation-triangle'],
        'info' => ['color' => 'zinc', 'icon' => 'information-circle'],
    ];
    $summaryText = __(':ok in order · :action need action', ['ok' => $summary['ok'], 'action' => $summary['action']]);

    if ($summary['info'] > 0) {
        $summaryText .= ' · '.trans_choice('{1} 1 informative|[2,*] :count informative', $summary['info'], ['count' => $summary['info']]);
    }
@endphp

<div class="space-y-6" data-test="operations-center">
    <x-lnx-ui::page-header
        :title="__('Operations center')"
        :subtitle="__('Installation status, access and services.')"
    >
        <x-slot:meta>
            <flux:badge icon="server" data-test="operations-environment">{{ $environment }} · {{ $version }}</flux:badge>
        </x-slot:meta>

        <x-slot:actions>
            <flux:button icon="arrow-path" :href="route('admin.packages.index')" wire:navigate>
                {{ __('Check for updates') }}
            </flux:button>
        </x-slot:actions>
    </x-lnx-ui::page-header>

    <div class="grid grid-cols-12 gap-4">
        {{-- System health --}}
        <x-lnx-ui::widget :title="__('System health')" :span="12" data-test="system-health">
            <x-slot:actions>
                <flux:button size="sm" variant="ghost" :href="route('admin.setup.index')" wire:navigate>
                    {{ __('View setup') }}
                </flux:button>
            </x-slot:actions>

            <div>
                <flux:badge class="h-auto! whitespace-normal!" :color="$summary['action'] > 0 ? 'amber' : 'green'" :icon="$summary['action'] > 0 ? 'exclamation-triangle' : 'check-circle'">
                    {{ $summaryText }}
                </flux:badge>
            </div>

            <ul class="grid grid-cols-12 gap-3">
                @foreach ($checks as $check)
                    @php($badge = $badges[$check['state']])
                    <li
                        class="col-span-12 flex flex-col gap-2 rounded-xl border border-zinc-200 p-4 md:col-span-6 xl:col-span-4 dark:border-zinc-700"
                        data-test="health-{{ $check['key'] }}"
                        data-state="{{ $check['state'] }}"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <flux:heading level="4">{{ $check['name'] }}</flux:heading>
                            <flux:badge size="sm" :color="$badge['color']" :icon="$badge['icon']">{{ $check['status'] }}</flux:badge>
                        </div>

                        <flux:text class="text-sm">{{ $check['detail'] }}</flux:text>

                        @if ($check['href'] !== null)
                            <div class="mt-auto pt-1">
                                <flux:link :href="$check['href']" wire:navigate class="text-sm font-medium">{{ $check['action'] }}</flux:link>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-lnx-ui::widget>

        {{-- Indicators --}}
        @foreach ($indicators as $indicator)
            <a
                href="{{ $indicator['href'] }}"
                wire:navigate
                class="group col-span-12 block rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent sm:col-span-6 xl:col-span-3"
                data-test="indicator-{{ $indicator['key'] }}"
            >
                <x-lnx-ui::metric-card
                    class="transition duration-200 group-hover:border-zinc-300 dark:group-hover:border-zinc-600"
                    :label="$indicator['label']"
                    :value="$indicator['value']"
                    :description="$indicator['description']"
                    :icon="$indicator['icon']"
                    :color="$indicator['color']"
                />
            </a>
        @endforeach

        {{-- AI requests and packages --}}
        @if ($aiSeries['total'] > 0)
            <x-lnx-ui::chart-card
                class="col-span-12 xl:col-span-8"
                :label="__('AI requests')"
                :description="__('Last :days days', ['days' => 14])"
                :value="\Illuminate\Support\Number::format($aiSeries['total'])"
                :series="$aiSeries['series']"
                :labels="$aiSeries['labels']"
                chart="bar"
                color="accent"
            />
        @else
            <x-lnx-ui::widget
                :title="__('AI requests')"
                :description="__('Last :days days', ['days' => 14])"
                :span="8"
                :href="route('admin.ai.usage')"
                :href-label="__('View AI usage')"
                :empty="__('No AI requests yet. Configure the provider under AI to start recording usage.')"
            />
        @endif

        <x-lnx-ui::widget
            :title="__('Installed packages')"
            :description="__('Registered packages and installed version.')"
            :span="4"
            :href="route('admin.packages.index')"
            :href-label="__('View packages')"
            :empty="__('No packages registered. A module appears here once its provider declares it in the package registry.')"
            data-test="operations-packages"
        >
            @if ($packages !== [])
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($packages as $package)
                        <li class="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __($package['label']) }}</p>
                                <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $package['version'] }}</p>
                            </div>

                            @switch($package['state'])
                                @case('update')
                                    <flux:badge size="sm" color="amber" icon="arrow-up-circle">{{ __('Update available') }}</flux:badge>
                                    @break
                                @case('current')
                                    <flux:badge size="sm" color="green" icon="check-circle">{{ __('Up to date') }}</flux:badge>
                                    @break
                                @default
                                    <flux:badge size="sm" icon="minus-circle">{{ __('Not checked') }}</flux:badge>
                            @endswitch
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-lnx-ui::widget>

        {{-- Administrative activity and emails --}}
        <x-lnx-ui::timeline
            class="col-span-12 xl:col-span-6"
            :title="__('Recent administrative activity')"
            :items="$activity"
            :empty="__('No administrative activity recorded yet. Changes to users, roles and settings will appear here.')"
            data-test="operations-activity"
        >
            <x-slot:actions>
                <flux:button size="sm" variant="ghost" :href="route('admin.activity.index')" wire:navigate>
                    {{ __('View activity') }}
                </flux:button>
            </x-slot:actions>
        </x-lnx-ui::timeline>

        <x-lnx-ui::widget
            :title="__('Sent emails')"
            :description="__('Last :days days', ['days' => 7])"
            :span="6"
            :href="route('admin.emails.index')"
            :href-label="__('View sent emails')"
            :empty="__('No emails sent in the last 7 days. Send a test email from the setup page to check delivery.')"
            data-test="operations-emails"
        >
            @if ($emails['total'] > 0)
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-display text-3xl font-semibold leading-none tabular-nums text-zinc-900 dark:text-zinc-100">{{ \Illuminate\Support\Number::format($emails['total']) }}</span>
                    <flux:text class="text-sm">{{ __('sent') }}</flux:text>

                    @if ($emails['failed'] > 0)
                        <flux:badge color="red" icon="exclamation-triangle" data-test="emails-failed">
                            {{ trans_choice('{1} 1 failed|[2,*] :count failed', $emails['failed'], ['count' => $emails['failed']]) }}
                        </flux:badge>
                    @endif
                </div>

                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($emails['latest'] as $email)
                        <li class="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $email['to'] }}</p>
                                <p class="truncate text-sm text-zinc-500 dark:text-zinc-400">{{ $email['subject'] }} · {{ $email['when'] }}</p>
                            </div>

                            @if ($email['failed'])
                                <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('Failed') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="green" icon="check-circle">{{ __('Sent') }}</flux:badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-lnx-ui::widget>
    </div>

    {{-- Widgets contributed by packages to the Operations section --}}
    @if ($widgets !== [])
        <section aria-labelledby="dashboard-operations-heading" class="space-y-4">
            <flux:heading id="dashboard-operations-heading" level="2">{{ $operationsLabel }}</flux:heading>

            <div class="grid grid-cols-12 gap-4">
                @foreach ($widgets as $entry)
                    @include('livewire.dashboard.widget', $entry)
                @endforeach
            </div>
        </section>
    @endif
</div>
