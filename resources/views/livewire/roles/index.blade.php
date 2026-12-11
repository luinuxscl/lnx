<section class="w-full space-y-6">
    <x-lnx-ui::page-header
        :title="__('Roles')"
        :subtitle="__('Create custom roles from the permissions declared by installed modules.')"
        icon="shield-check"
    >
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="openCreate">
                {{ __('Create role') }}
            </flux:button>
        </x-slot:actions>
    </x-lnx-ui::page-header>

    @error('role')
        <flux:callout variant="danger">{{ $message }}</flux:callout>
    @enderror

    <div class="space-y-3">
        @foreach ($roles as $role)
            <div wire:key="role-row-{{ $role['id'] }}" class="flex flex-col gap-4 rounded-lg border border-zinc-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700 dark:bg-zinc-900">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading size="md">{{ $role['label'] }}</flux:heading>
                        <flux:badge size="sm" variant="pill">{{ $role['name'] }}</flux:badge>
                        @if ($role['is_system'])
                            <flux:badge size="sm" color="zinc">{{ __('System') }}</flux:badge>
                        @elseif ($role['is_template'])
                            <flux:badge size="sm" color="blue">{{ __('Template') }}</flux:badge>
                            @if ($role['template_state'] === 'edited')
                                <flux:badge size="sm" color="amber">{{ __('Edited') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="green">{{ __('Auto') }}</flux:badge>
                            @endif
                        @else
                            <flux:badge size="sm" color="zinc">{{ __('Custom') }}</flux:badge>
                        @endif
                    </div>

                    @if (filled($role['description']))
                        <flux:text class="text-sm">{{ $role['description'] }}</flux:text>
                    @endif

                    <div class="flex flex-wrap items-center gap-4 text-xs text-zinc-500 dark:text-zinc-400">
                        <span>{{ trans_choice('{0} 0 users|{1} 1 user|[2,*] :count users', $role['users_count'], ['count' => $role['users_count']]) }}</span>
                        <span>{{ trans_choice('{0} 0 permissions|{1} 1 permission|[2,*] :count permissions', $role['permissions_count'], ['count' => $role['permissions_count']]) }}</span>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    @if ($role['is_system'])
                        <flux:button size="sm" variant="ghost" icon="eye" wire:click="openInspect({{ $role['id'] }})">
                            {{ __('View permissions') }}
                        </flux:button>
                    @elseif ($role['can_touch'])
                        @if ($role['is_template'] && $role['template_state'] === 'edited')
                            <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="restoreTemplate('{{ $role['template'] }}')">
                                {{ __('Restore') }}
                            </flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $role['id'] }})">
                            {{ __('Edit') }}
                        </flux:button>
                        <flux:button
                            size="sm"
                            variant="danger"
                            icon="trash"
                            wire:click="delete({{ $role['id'] }})"
                            wire:confirm="{{ __('Delete this role? Its Sam mode ceiling will also be removed.') }}"
                        >
                            {{ __('Delete') }}
                        </flux:button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if ($retiredTemplates !== [])
        <div class="space-y-3 pt-4">
            <flux:heading size="md">{{ __('Retired role templates') }}</flux:heading>

            <div class="space-y-3">
                @foreach ($retiredTemplates as $retired)
                    <div wire:key="retired-template-{{ $retired['template'] }}" class="flex flex-col gap-4 rounded-lg border border-dashed border-zinc-300 bg-white p-4 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700 dark:bg-zinc-900">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:heading size="md">{{ $retired['label'] }}</flux:heading>
                                <flux:badge size="sm" variant="pill">{{ $retired['template'] }}</flux:badge>
                                <flux:badge size="sm" color="zinc">{{ __('Retired') }}</flux:badge>
                            </div>

                            @if (filled($retired['description']))
                                <flux:text class="text-sm">{{ $retired['description'] }}</flux:text>
                            @endif
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            @if ($retired['can_restore'])
                                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="restoreTemplate('{{ $retired['template'] }}')">
                                    {{ __('Restore') }}
                                </flux:button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <flux:modal wire:model.self="showFormModal" class="max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ $editingRoleId === null ? __('Create role') : __('Edit role') }}
                </flux:heading>
                <flux:text>
                    {{ __('The role identifier is generated when created and cannot be changed later.') }}
                </flux:text>
            </div>

            <flux:input wire:model="label" :label="__('Name')" type="text" required :disabled="$editingIsTemplate" autofocus />

            <flux:textarea wire:model="description" :label="__('Description')" rows="2" :disabled="$editingIsTemplate" />

            <div class="space-y-4">
                <flux:heading size="sm">{{ __('Permissions') }}</flux:heading>
                @error('permissions')
                    <flux:callout variant="danger">{{ $message }}</flux:callout>
                @enderror

                @forelse ($permissionGroups as $group)
                    <div wire:key="perm-group-{{ $group['group'] }}" class="space-y-2 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:heading size="sm">{{ $group['label'] }}</flux:heading>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($group['permissions'] as $permission)
                                <label wire:key="perm-{{ $permission['name'] }}" class="flex items-start gap-2 text-sm">
                                    <flux:checkbox
                                        wire:model="selectedPermissions"
                                        value="{{ $permission['name'] }}"
                                        :disabled="$actorPermissions !== null && ! in_array($permission['name'], $actorPermissions)"
                                    />
                                    <span class="min-w-0">
                                        <span class="block font-medium text-zinc-900 dark:text-white">{{ __($permission['label']) }}</span>
                                        @if ($permission['description'] !== null)
                                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __($permission['description']) }}</span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <flux:text>{{ __('No permissions have been declared by installed modules.') }}</flux:text>
                @endforelse
            </div>

            <div class="flex items-center justify-end gap-3">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model.self="showInspectModal" class="max-w-xl">
        @if ($inspectedRole !== null)
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ $inspectedRole['label'] }}</flux:heading>
                    <flux:text>{{ __('System role permissions are managed automatically and cannot be edited here.') }}</flux:text>
                </div>

                @if ($inspectedRole['permissions'] === [])
                    <flux:text>{{ __('This role has no explicit permissions (superusers bypass all gates).') }}</flux:text>
                @else
                    <ul class="space-y-2 text-sm">
                        @foreach ($inspectedRole['permissions'] as $permissionName)
                            <li wire:key="inspect-{{ $permissionName }}" class="rounded border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                                <span class="font-medium">{{ __($definitions[$permissionName]['label'] ?? $permissionName) }}</span>
                                <span class="ms-2 text-xs text-zinc-500">{{ $permissionName }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="flex justify-end">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">{{ __('Close') }}</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
