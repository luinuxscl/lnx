<section class="w-full space-y-6">
    <x-lnx-ui::page-header
        :title="__('Sam')"
        :subtitle="__('Ceiling, limits and role ceilings for Sam.')"
        icon="sparkles"
    />

    <flux:card class="space-y-4">
        <div class="flex flex-col gap-1">
            <flux:heading size="lg">{{ __('Deployment ceiling') }}</flux:heading>
            <flux:text>{{ __('The highest mode any person can reach. It is kept in the database, so changing it does not need a restart; the .env only sets the starting value.') }}</flux:text>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <flux:select wire:model.live="mode" :label="__('Ceiling')">
                @foreach ($modeOptions as $option)
                    <flux:select.option :value="$option['value']" :key="$option['value']">{{ $option['label'] }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="proposalsPerTurn" type="number" min="1" max="1000" :label="__('Proposals per turn')" :placeholder="__('No limit')" />
            <flux:input wire:model="writesPerHour" type="number" min="1" max="1000" :label="__('Drafts per hour, per person')" :placeholder="__('No limit')" />
        </div>

        @if ($raising)
            <flux:callout variant="warning" icon="exclamation-triangle">
                <flux:callout.heading>{{ __('You are raising what Sam can do.') }}</flux:callout.heading>
                <flux:callout.text>{{ __('Sam will be able to put drafts in front of people. Nothing is written without a confirmation, and what can be undone stays undoable.') }}</flux:callout.text>
            </flux:callout>
            <flux:checkbox wire:model="acknowledged" :label="__('I understand what raising the ceiling allows.')" />
            @error('acknowledged')
                <flux:text class="text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
            @enderror
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <flux:text>{{ __('Effective ceiling') }}</flux:text>
                <flux:badge>{{ __($global->label()) }}</flux:badge>
            </div>
            <div class="flex gap-2">
                <flux:button
                    variant="danger"
                    wire:click="panic"
                    wire:confirm="{{ __('Sam goes back to read only and every pending draft is rejected. Continue?') }}"
                    wire:loading.attr="disabled"
                    wire:target="panic"
                >
                    {{ __('Emergency stop') }}
                </flux:button>
                <flux:button variant="primary" wire:click="saveGlobal" wire:loading.attr="disabled" wire:target="saveGlobal">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </div>
    </flux:card>

    <flux:callout variant="warning" icon="exclamation-triangle">
        <flux:callout.heading>{{ __('The deployment ceiling always wins.') }}</flux:callout.heading>
        <flux:callout.text>
            {{ __('If the deployment ceiling is read only, setting draft on a role does not change the effective mode.') }}
            {{ __('A higher role ceiling is stored and applies only after the deployment ceiling rises.') }}
        </flux:callout.text>
    </flux:callout>

    @error('ceilings')
        <flux:callout variant="danger">{{ $message }}</flux:callout>
    @enderror

    <div class="space-y-3">
        @foreach ($rows as $row)
            <div wire:key="sam-ceiling-{{ $row['id'] }}" class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="min-w-0 flex-1">
                        <flux:select wire:model.live="ceilings.{{ $row['id'] }}" :label="$row['label']">
                            @foreach ($options as $option)
                                <flux:select.option :value="$option['value']" :key="$option['value']">{{ $option['label'] }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        @error('ceilings.'.$row['id'])
                            <flux:text class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
                        @enderror
                    </div>
                    <flux:button wire:click="save({{ $row['id'] }})" wire:loading.attr="disabled" wire:target="save({{ $row['id'] }})">
                        {{ __('Save') }}
                    </flux:button>
                </div>
                @if ($row['exceeds'])
                    <flux:callout variant="warning" icon="exclamation-triangle" class="mt-3">
                        <flux:callout.text>{{ __('This ceiling is above the deployment ceiling, so it does not change the effective mode.') }}</flux:callout.text>
                    </flux:callout>
                @endif
            </div>
        @endforeach
    </div>
</section>
