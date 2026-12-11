@php
    $audienceLabels = [
        'root' => __('Root'),
        'admin' => __('Admin'),
        'user' => __('Users without role'),
    ];
    $regionLabels = [
        'main' => __('Main'),
        'modules' => __('Modules'),
        'bottom' => __('Bottom'),
    ];
    $isBottom = $region === \App\Enums\NavigationRegion::Bottom;
@endphp

<section class="w-full space-y-6">
    <x-lnx-ui::page-header
        :title="__('Navigation')"
        :subtitle="__('Configure the sidebar for each audience. Package routes are offered by their labels; root decides what is shown and in what order.')"
        icon="bars-3"
        color="violet"
    >
        <x-slot:actions>
            @if ($isRoot)
                <flux:modal.trigger name="restore-recommended-menu">
                    <flux:button variant="ghost" icon="arrow-path">
                        {{ __('Restore recommended menu') }}
                    </flux:button>
                </flux:modal.trigger>
            @endif

            @unless ($isBottom)
                <flux:button variant="primary" icon="plus" wire:click="openGroupCreator">
                    {{ __('Add group') }}
                </flux:button>
            @endunless
        </x-slot:actions>
    </x-lnx-ui::page-header>

    <div class="flex flex-wrap items-end gap-4">
        <div class="max-w-xs">
            <flux:select wire:model.live="audience" :label="__('Audience')">
                @foreach ($audiences as $case)
                    <flux:select.option :value="$case->value">{{ $audienceLabels[$case->value] ?? $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="max-w-xs">
            <flux:select wire:model.live="region" :label="__('Region')">
                @foreach ($regions as $case)
                    <flux:select.option :value="$case->value">{{ $regionLabels[$case->value] ?? $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        @if ($isBottom)
            <flux:badge color="zinc">{{ __('Curated set for this role. Items can be reordered or hidden, but not autopublished.') }}</flux:badge>
        @endif
    </div>

    <div wire:sort="handleGroupSort" class="space-y-4">
        @forelse ($groups as $group)
            <flux:card wire:key="group-{{ $group->id }}" wire:sort:item="{{ $group->id }}">
                <div class="flex flex-wrap items-center gap-3">
                    <flux:button size="sm" variant="ghost" icon="bars-3" wire:sort:handle :aria-label="__('Reorder group')" />

                    <flux:icon :name="$group->menuIcon()" variant="mini" class="size-4 text-zinc-400" />

                    <div class="min-w-0 flex-1">
                        <flux:heading>{{ $group->label() ?? __('No heading') }}</flux:heading>
                        @if ($group->label() === null && $group->label_key === null)
                            {{-- Un grupo sin etiqueta no pinta encabezado en el sidebar; sin la
                                aclaración, «Sin título» parece una fila rota (crm#16). --}}
                            <flux:text class="text-xs">{{ __('Groups without a label render their items without a heading in the sidebar.') }}</flux:text>
                        @elseif ($group->label_key !== null)
                            <flux:text class="text-xs">{{ __('Translation key: :key', ['key' => $group->label_key]) }}</flux:text>
                        @endif
                    </div>

                    @if ($group->source === \App\Enums\NavigationSource::Catalog)
                        <flux:badge :color="$group->overridden ? 'amber' : 'blue'">
                            {{ $group->overridden ? __('Edited by root') : __('Auto') }}
                        </flux:badge>
                    @endif

                    @unless ($group->enabled)
                        <flux:badge color="amber">{{ __('Hidden') }}</flux:badge>
                    @endunless

                    @if ($group->source === \App\Enums\NavigationSource::Catalog && $group->overridden)
                        <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="restoreGroup({{ $group->id }})">
                            {{ __('Restore default') }}
                        </flux:button>
                    @endif

                    <flux:button
                        size="sm"
                        variant="ghost"
                        :icon="$group->enabled ? 'eye' : 'eye-slash'"
                        wire:click="toggleGroup({{ $group->id }})"
                    >
                        {{ $group->enabled ? __('Hide') : __('Show') }}
                    </flux:button>

                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openGroupEditor({{ $group->id }})">
                        {{ __('Edit') }}
                    </flux:button>

                    @unless ($isBottom)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="trash"
                            wire:click="deleteGroup({{ $group->id }})"
                            wire:confirm="{{ __('Delete this group and all of its items?') }}"
                        >
                            {{ __('Delete') }}
                        </flux:button>
                    @endunless
                </div>

                <div
                    wire:sort="handleItemSort"
                    wire:sort:group="navigation-items"
                    wire:sort:group-id="{{ $group->id }}"
                    class="mt-4 space-y-2"
                >
                    @foreach ($group->items as $item)
                        <div
                            wire:key="item-{{ $item->id }}"
                            wire:sort:item="{{ $item->id }}"
                            class="flex flex-wrap items-center gap-3 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700"
                        >
                            <flux:button size="sm" variant="ghost" icon="bars-3" wire:sort:handle :aria-label="__('Reorder item')" />

                            <flux:icon :name="$item->menuIcon() ?? ($item->type === \App\Enums\NavigationItemType::Route ? 'link' : 'arrow-top-right-on-square')" variant="mini" class="size-4 text-zinc-400" />

                            <div class="min-w-0 flex-1">
                                <flux:text class="truncate font-medium">{{ $item->menuLabel() }}</flux:text>
                                <flux:text class="truncate text-xs text-zinc-500">{{ $item->destination() }}</flux:text>
                            </div>

                            <flux:badge color="zinc">{{ $item->type === \App\Enums\NavigationItemType::Route ? __('Route') : __('Link') }}</flux:badge>

                            @if ($item->source === \App\Enums\NavigationSource::Catalog)
                                <flux:badge :color="$item->overridden ? 'amber' : 'blue'">
                                    {{ $item->overridden ? __('Edited by root') : __('Auto') }}
                                </flux:badge>
                            @endif

                            @unless ($item->enabled)
                                <flux:badge color="amber">{{ __('Hidden') }}</flux:badge>
                            @endunless

                            @if ($item->source === \App\Enums\NavigationSource::Catalog && $item->overridden)
                                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="restoreItem({{ $item->id }})">
                                    {{ __('Restore default') }}
                                </flux:button>
                            @endif

                            <flux:button
                                size="sm"
                                variant="ghost"
                                :icon="$item->enabled ? 'eye' : 'eye-slash'"
                                wire:click="toggleItem({{ $item->id }})"
                            >
                                {{ $item->enabled ? __('Hide') : __('Show') }}
                            </flux:button>

                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openItemEditor({{ $item->id }})">
                                {{ __('Edit') }}
                            </flux:button>

                            @unless ($isBottom)
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="trash"
                                    wire:click="deleteItem({{ $item->id }})"
                                    wire:confirm="{{ __('Delete this item?') }}"
                                >
                                    {{ __('Delete') }}
                                </flux:button>
                            @endunless
                        </div>
                    @endforeach
                </div>

                @unless ($isBottom)
                    <div class="mt-3">
                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="openItemCreator({{ $group->id }})">
                            {{ __('Add item') }}
                        </flux:button>
                    </div>
                @endunless
            </flux:card>
        @empty
            <flux:card>
                <flux:text>{{ __('This menu has no groups yet.') }}</flux:text>
            </flux:card>
        @endforelse
    </div>

    @unless ($isBottom)
        <flux:card>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-1">
                    <flux:heading>{{ __('Available routes') }}</flux:heading>
                    <flux:text>{{ __('Routes offered by packages that are not placed in this audience yet.') }}</flux:text>
                </div>
                <flux:badge color="zinc">{{ count($available) }}</flux:badge>
            </div>

            <div class="mt-4 space-y-2">
                @forelse ($available as $entry)
                    <div
                        wire:key="available-{{ $entry['route_name'] }}"
                        class="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-zinc-300 px-3 py-2 dark:border-zinc-600"
                    >
                        <flux:icon :name="$entry['icon'] ?? 'link'" variant="mini" class="size-4 text-zinc-400" />

                        <div class="min-w-0 flex-1">
                            <flux:text class="truncate font-medium">{{ __($entry['label_key'] ?? $entry['route_name']) }}</flux:text>
                            <flux:text class="truncate text-xs text-zinc-500">{{ $entry['route_name'] }}</flux:text>
                        </div>

                        @if ($entry['group_key'] !== null)
                            <flux:badge color="zinc">{{ __($entry['group_key']) }}</flux:badge>
                        @endif

                        <flux:badge :color="$entry['auto'] ? 'blue' : 'zinc'">
                            {{ $entry['auto'] ? __('Auto') : __('Available') }}
                        </flux:badge>

                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="placeRoute('{{ $entry['route_name'] }}')">
                            {{ __('Add') }}
                        </flux:button>
                    </div>
                @empty
                    <flux:text class="text-sm text-zinc-500">{{ __('No available routes for this audience.') }}</flux:text>
                @endforelse
            </div>
        </flux:card>
    @endunless

    @if ($isRoot)
        <flux:modal name="restore-recommended-menu" class="max-w-md space-y-6">
            <flux:heading size="lg">{{ __('Restore recommended menu') }}</flux:heading>

            <flux:text>{{ __('The Main and Bottom regions of the root menu will be rebuilt with the layout recommended by the kit. Package groups and your own links move to Modules; your other changes to those regions are lost.') }}</flux:text>

            <div class="flex justify-end gap-3">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:click="restoreRecommendedMenu" data-test="restore-recommended-menu">{{ __('Restore recommended menu') }}</flux:button>
            </div>
        </flux:modal>
    @endif

    <flux:modal name="navigation-group" wire:model.self="showGroupModal" @close="closeGroupModal" class="max-w-md space-y-6">
        <flux:heading size="lg">{{ $editingGroupId === null ? __('Add group') : __('Edit group') }}</flux:heading>

        <flux:input wire:model="groupLabelEs" :label="__('Label (Spanish)')" />
        <flux:input wire:model="groupLabelEn" :label="__('Label (English)')" />
        <flux:input wire:model="groupIcon" :label="__('Icon')" :placeholder="__('Heroicon name, e.g. cog-6-tooth')" />

        <div class="flex justify-end gap-3">
            <flux:button variant="ghost" wire:click="closeGroupModal">{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" wire:click="saveGroup">{{ __('Save') }}</flux:button>
        </div>
    </flux:modal>

    <flux:modal name="navigation-item" wire:model.self="showItemModal" @close="closeItemModal" class="max-w-lg space-y-6">
        <flux:heading size="lg">{{ $editingItemId === null ? __('Add item') : __('Edit item') }}</flux:heading>

        <flux:radio.group wire:model.live="itemType" :label="__('Type')">
            <flux:radio value="route" :label="__('Internal route')" />
            <flux:radio value="link" :label="__('External link or download')" />
        </flux:radio.group>

        @if ($itemType === 'route')
            <flux:select wire:model.live="routePicker" :label="__('Available routes')">
                <flux:select.option value="">{{ __('— Choose a route —') }}</flux:select.option>
                @foreach ($routeOptions as $option)
                    <flux:select.option :value="$option['value']">{{ $option['label'] }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="itemRoute" :label="__('Route name')" :placeholder="__('Or type a route name (advanced)')" />

            @if (blank($itemRoute) || \Illuminate\Support\Facades\Route::has($itemRoute) === false || ! is_array(\Illuminate\Support\Facades\Route::getRoutes()->getByName($itemRoute)?->defaults['menu'] ?? null))
                <flux:input wire:model="itemLabelEs" :label="__('Label (Spanish)')" />
                <flux:input wire:model="itemLabelEn" :label="__('Label (English)')" />
            @endif
        @else
            <flux:input wire:model="itemUrl" :label="__('Destination')" :placeholder="__('https://example.com or /internal/path')" />
            <flux:input wire:model="itemLabelEs" :label="__('Label (Spanish)')" />
            <flux:input wire:model="itemLabelEn" :label="__('Label (English)')" />
        @endif

        <flux:input wire:model="itemIcon" :label="__('Icon')" :placeholder="__('Heroicon name (optional)')" />

        <div class="flex justify-end gap-3">
            <flux:button variant="ghost" wire:click="closeItemModal">{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" wire:click="saveItem">{{ __('Save') }}</flux:button>
        </div>
    </flux:modal>
</section>
