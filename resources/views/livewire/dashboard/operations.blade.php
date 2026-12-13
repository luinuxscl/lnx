@php
    $summaryText = __(':ok in order · :action need action', ['ok' => $summary['ok'], 'action' => $summary['action']]);

    if ($summary['info'] > 0) {
        $summaryText .= ' · '.trans_choice('{1} 1 informative|[2,*] :count informative', $summary['info'], ['count' => $summary['info']]);
    }

    $statusBadges = [
        'update' => ['color' => 'amber', 'icon' => 'arrow-down-tray', 'label' => 'Update available'],
        'current' => ['color' => 'green', 'icon' => 'check', 'label' => 'Up to date'],
        'unchecked' => ['color' => 'zinc', 'icon' => 'minus-circle', 'label' => 'Not checked'],
    ];
    $rowClasses = 'flex min-h-12 items-center justify-between gap-3 border-t border-zinc-100 dark:border-white/10';
@endphp

<div class="space-y-6" data-test="operations-center">
    <x-lnx-ui::page-header
        :title="__('Operations center')"
        :subtitle="__('Installation status, access and services.')"
    >
        <x-slot:actions>
            <flux:badge variant="pill" icon="server" data-test="operations-environment">{{ $environment }} · {{ $version }}</flux:badge>

            <flux:button icon="arrow-path" :href="route('admin.packages.index')" wire:navigate>
                {{ __('Check for updates') }}
            </flux:button>
        </x-slot:actions>
    </x-lnx-ui::page-header>

    {{-- System health --}}
    <x-lnx-ui::widget
        :title="__('System health')"
        :span="12"
        :href="route('admin.setup.index')"
        :href-label="__('View setup')"
        href-variant="text"
        data-test="system-health"
    >
        <x-slot:meta>
            <flux:badge size="sm" variant="pill" color="zinc">{{ $summaryText }}</flux:badge>
        </x-slot:meta>

        <div class="grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(300px,1fr))]">
            @foreach ($checks as $check)
                <x-lnx-ui::check-card
                    :name="$check['name']"
                    :status="$check['status']"
                    :tone="$check['state']"
                    :detail="$check['detail']"
                    :href="$check['href']"
                    :action="$check['action']"
                    data-test="health-{{ $check['key'] }}"
                    data-state="{{ $check['state'] }}"
                />
            @endforeach
        </div>
    </x-lnx-ui::widget>

    {{-- Indicators --}}
    @if ($indicators !== [])
        @php
            $indicatorColumns = match (count($indicators)) {
                1 => 'grid-cols-1',
                2 => 'sm:grid-cols-2',
                3 => 'sm:grid-cols-2 lg:grid-cols-3',
                default => 'sm:grid-cols-2 xl:grid-cols-4',
            };
        @endphp

        <div class="grid gap-4 {{ $indicatorColumns }}">
            @foreach ($indicators as $indicator)
                <x-lnx-ui::kpi-tile
                    :href="$indicator['href']"
                    :label="$indicator['label']"
                    :value="$indicator['value']"
                    :note="$indicator['description']"
                    :note-tone="$indicator['tone']"
                    data-test="indicator-{{ $indicator['key'] }}"
                />
            @endforeach
        </div>
    @endif

    {{-- AI requests and packages --}}
    <div class="grid grid-cols-12 items-start gap-4">
        <x-lnx-ui::widget
            :title="__('AI requests, last :days days', ['days' => 14])"
            :span="8"
            :stretch="false"
            :href="route('admin.ai.usage')"
            :href-label="__('View AI usage')"
            href-variant="text"
            :empty="__('No AI requests yet. Configure the provider under AI to start recording usage.')"
        >
            @if ($aiSeries['total'] > 0)
                <x-slot:actions>
                    <span class="text-[13px] text-zinc-600 dark:text-zinc-400">{{ __('Total: :requests', ['requests' => trans_choice('{1} 1 request|[2,*] :count requests', $aiSeries['total'], ['count' => \Illuminate\Support\Number::format($aiSeries['total'])])]) }}</span>
                </x-slot:actions>

                <x-lnx-ui::bar-chart
                    :series="$aiSeries['series']"
                    :labels="$aiSeries['labels']"
                    :titles="$aiSeries['titles']"
                    :label="__('AI requests per day between :from and :to', ['from' => $aiSeries['from'], 'to' => $aiSeries['to']])"
                />
            @endif
        </x-lnx-ui::widget>

        <x-lnx-ui::widget
            :title="__('Packages')"
            :span="4"
            :stretch="false"
            :href="route('admin.packages.index')"
            :href-label="__('View packages')"
            href-variant="text"
            :empty="__('No packages registered. A module appears here once its provider declares it in the package registry.')"
            data-test="operations-packages"
        >
            @if ($packages !== [])
                <ul class="m-0 flex list-none flex-col p-0">
                    @foreach ($packages as $package)
                        @php($badge = $statusBadges[$package['state']])
                        <li class="{{ $rowClasses }}">
                            <div class="flex min-w-0 flex-col">
                                <span class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ __($package['label']) }}</span>
                                <span class="text-[13px] text-zinc-600 dark:text-zinc-400">{{ $package['version'] }}</span>
                            </div>

                            <flux:badge size="sm" variant="pill" :color="$badge['color']" :icon="$badge['icon']" class="shrink-0">{{ __($badge['label']) }}</flux:badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-lnx-ui::widget>
    </div>

    {{-- Administrative activity and emails --}}
    <div class="grid grid-cols-12 items-start gap-4">
        <x-lnx-ui::widget
            :title="__('Recent administrative activity')"
            :span="6"
            :stretch="false"
            :href="route('admin.activity.index')"
            :href-label="__('View records')"
            href-variant="text"
            :empty="__('No administrative activity recorded yet. Changes to users, roles and settings will appear here.')"
            data-test="operations-activity"
        >
            @if ($activity !== [])
                <div class="overflow-x-auto">
                    <table class="table w-full min-w-[460px] border-collapse">
                        <thead>
                            <tr class="text-left text-xs text-zinc-600 dark:text-zinc-400">
                                <th class="p-2 text-left font-medium">{{ __('Who') }}</th>
                                <th class="p-2 text-left font-medium">{{ __('Action') }}</th>
                                <th class="p-2 text-left font-medium">{{ __('Object') }}</th>
                                <th class="p-2 text-left font-medium">{{ __('When') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($activity as $entry)
                                <tr class="h-11 border-t border-zinc-100 text-sm hover:bg-zinc-50 dark:border-white/10 dark:hover:bg-white/5">
                                    <td class="px-2 font-medium text-zinc-900 dark:text-zinc-100">{{ $entry['who'] }}</td>
                                    <td class="px-2">{{ $entry['action'] }}</td>
                                    <td class="px-2">{{ $entry['object'] !== '' ? $entry['object'] : '—' }}</td>
                                    <td class="whitespace-nowrap px-2 text-zinc-600 dark:text-zinc-400"><time datetime="{{ $entry['datetime'] }}">{{ $entry['when'] }}</time></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-lnx-ui::widget>

        <x-lnx-ui::widget
            :title="__('Sent emails')"
            :span="6"
            :stretch="false"
            :href="route('admin.emails.index')"
            :href-label="__('View sent emails')"
            href-variant="text"
            :empty="__('No emails sent in the last 7 days. Send a test email from the setup page to check delivery.')"
            data-test="operations-emails"
        >
            @if ($emails['total'] > 0)
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-2xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">{{ \Illuminate\Support\Number::format($emails['total']) }}</span>
                    <span class="text-[13px] text-zinc-600 dark:text-zinc-400">{{ __('in the last :days days', ['days' => 7]) }}</span>

                    @if ($emails['failed'] > 0)
                        <flux:badge size="sm" variant="pill" color="red" icon="x-circle" data-test="emails-failed">
                            {{ trans_choice('{1} 1 failed|[2,*] :count failed', $emails['failed'], ['count' => $emails['failed']]) }}
                        </flux:badge>
                    @endif
                </div>

                <ul class="m-0 flex list-none flex-col p-0">
                    @foreach ($emails['latest'] as $email)
                        <li class="{{ $rowClasses }}">
                            <div class="flex min-w-0 flex-col">
                                <span class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $email['to'] }}</span>
                                <span class="truncate text-[13px] text-zinc-600 dark:text-zinc-400">{{ $email['subject'] }} · {{ $email['when'] }}</span>
                            </div>

                            @if ($email['failed'])
                                <flux:badge size="sm" variant="pill" color="red" icon="x-circle" class="shrink-0">{{ __('Failed') }}</flux:badge>
                            @else
                                <flux:badge size="sm" variant="pill" color="green" icon="check" class="shrink-0">{{ __('Sent') }}</flux:badge>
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
