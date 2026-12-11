<?php

namespace App\Livewire\Roles;

use App\Actions\Roles\CreateRole;
use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\RestoreRoleTemplate;
use App\Actions\Roles\UpdateRole;
use App\Enums\Role as RoleEnum;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Permissions\RoleTemplateRegistry;
use App\Support\Roles\AssignableRoles;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role as SpatieRole;

#[Title('Roles')]
class Index extends Component
{
    public bool $showFormModal = false;

    public bool $showInspectModal = false;

    public ?int $editingRoleId = null;

    public bool $editingIsTemplate = false;

    public ?int $inspectingRoleId = null;

    public string $label = '';

    public string $description = '';

    /**
     * @var array<int, string>
     */
    public array $selectedPermissions = [];

    public function mount(): void
    {
        $this->authorizeRoot();
    }

    public function openCreate(): void
    {
        $this->authorizeRoot();
        $this->resetValidation();
        $this->editingRoleId = null;
        $this->editingIsTemplate = false;
        $this->label = '';
        $this->description = '';
        $this->selectedPermissions = [];
        $this->showFormModal = true;
    }

    public function openEdit(int $roleId): void
    {
        $this->authorizeRoot();
        $this->resetValidation();

        $role = SpatieRole::query()->with('permissions')->findOrFail($roleId);
        abort_if((bool) $role->getAttribute('is_system') || RoleEnum::tryFrom($role->name) !== null, 403);

        $template = $role->getAttribute('template');
        $this->editingRoleId = $roleId;
        $this->editingIsTemplate = is_string($template) && $template !== '';
        $label = $role->getAttribute('label');
        $description = $role->getAttribute('description');
        $this->label = is_string($label) && $label !== ''
            ? ($this->editingIsTemplate ? __($label) : $label)
            : '';
        $this->description = is_string($description) && $description !== ''
            ? ($this->editingIsTemplate ? __($description) : $description)
            : '';
        $this->selectedPermissions = $role->permissions->pluck('name')->values()->all();
        $this->showFormModal = true;
    }

    public function openInspect(int $roleId): void
    {
        $this->authorizeRoot();
        $this->inspectingRoleId = $roleId;
        $this->showInspectModal = true;
    }

    public function save(CreateRole $create, UpdateRole $update): void
    {
        $this->authorizeRoot();

        $validated = $this->validate([
            'label' => $this->editingIsTemplate ? ['nullable', 'string', 'max:255'] : ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['string'],
        ]);

        /** @var User $actor */
        $actor = auth()->user();

        if ($this->editingRoleId === null) {
            $create->handle(
                $actor,
                $validated['label'],
                $validated['description'],
                $validated['selectedPermissions'],
            );

            Flux::toast(variant: 'success', text: __('Role created.'));
        } else {
            $role = SpatieRole::query()->findOrFail($this->editingRoleId);

            $update->handle(
                $actor,
                $role,
                (string) ($validated['label'] ?? ''),
                $validated['description'],
                $validated['selectedPermissions'],
            );

            Flux::toast(variant: 'success', text: __('Role updated.'));
        }

        $this->showFormModal = false;
        $this->editingRoleId = null;
        $this->editingIsTemplate = false;
    }

    public function delete(int $roleId, DeleteRole $delete): void
    {
        $this->authorizeRoot();

        $role = SpatieRole::query()->findOrFail($roleId);

        /** @var User $actor */
        $actor = auth()->user();

        $delete->handle($actor, $role);

        Flux::toast(variant: 'success', text: __('Role deleted.'));
    }

    public function restoreTemplate(string $template, RestoreRoleTemplate $restore): void
    {
        $this->authorizeRoot();

        /** @var User $actor */
        $actor = auth()->user();

        $restore->handle($actor, $template);

        Flux::toast(variant: 'success', text: __('Role template restored.'));
    }

    public function render(
        PermissionRegistry $registry,
        RoleTemplateRegistry $templateRegistry,
        AssignableRoles $assignableRoles,
    ): View {
        $this->authorizeRoot();

        $roles = SpatieRole::query()
            ->withCount(['users', 'permissions'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->toBase()
            ->map(function (SpatieRole $role) use ($assignableRoles): array {
                $isSystem = (bool) $role->getAttribute('is_system') || RoleEnum::tryFrom($role->name) !== null;
                $template = $role->getAttribute('template');
                $isTemplate = ! $isSystem && is_string($template) && $template !== '';
                $rawDescription = $role->getAttribute('description');

                return [
                    'id' => $role->getKey(),
                    'name' => $role->name,
                    'label' => $assignableRoles->label($role),
                    'description' => $isTemplate && is_string($rawDescription) && $rawDescription !== ''
                        ? __($rawDescription)
                        : $rawDescription,
                    'is_system' => $isSystem,
                    'is_template' => $isTemplate,
                    'template' => is_string($template) ? $template : null,
                    'template_state' => $role->getAttribute('template_state'),
                    'users_count' => (int) ($role->getAttribute('users_count') ?? 0),
                    'permissions_count' => (int) ($role->getAttribute('permissions_count') ?? 0),
                ];
            });

        $retiredTemplates = collect(DB::table('retired_role_templates')->orderBy('template')->pluck('template')->all())
            ->map(function (string $key) use ($templateRegistry): ?array {
                $definition = $templateRegistry->get($key);

                if ($definition === null) {
                    return null;
                }

                return [
                    'template' => $key,
                    'label' => __($definition['label']),
                    'description' => $definition['description'] !== null ? __($definition['description']) : null,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $permissionGroups = collect($registry->definitions())
            ->groupBy('group')
            ->map(fn (Collection $items, string $group): array => [
                'group' => $group,
                'label' => __($group),
                'permissions' => $items->values()->all(),
            ])
            ->values()
            ->all();

        $inspectedRole = null;
        if ($this->inspectingRoleId !== null) {
            $inspected = SpatieRole::query()->with('permissions')->find($this->inspectingRoleId);
            if ($inspected instanceof SpatieRole) {
                $inspectedRole = [
                    'label' => $assignableRoles->label($inspected),
                    'name' => $inspected->name,
                    'permissions' => $inspected->permissions->pluck('name')->sort()->values()->all(),
                ];
            }
        }

        return view('livewire.roles.index', [
            'roles' => $roles,
            'retiredTemplates' => $retiredTemplates,
            'permissionGroups' => $permissionGroups,
            'definitions' => $registry->definitions(),
            'inspectedRole' => $inspectedRole,
        ])->layout('layouts.app');
    }

    private function authorizeRoot(): void
    {
        abort_unless(auth()->user()?->isRoot() ?? false, 403);
    }
}
