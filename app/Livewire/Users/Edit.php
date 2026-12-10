<?php

namespace App\Livewire\Users;

use App\Actions\RecordAdministrativeActivity;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\AdministrativeAction;
use App\Enums\Role;
use App\Models\User;
use App\Notifications\RoleChanged;
use App\Support\Roles\AssignableRoles;
use Closure;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Edit user')]
class Edit extends Component
{
    use PasswordValidationRules, ProfileValidationRules;

    public User $user;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $role = '';

    /**
     * Mount the component.
     */
    public function mount(User $user): void
    {
        abort_if($user->hasRole(Role::Root), 403, 'Root accounts cannot be edited.');

        $this->authorize('update', $user);

        $this->user = $user;
        $this->name = $user->name;
        $this->email = $user->email;

        $this->role = $user->roleName() ?? '';
    }

    /**
     * Update the given user.
     */
    public function save(): void
    {
        abort_if($this->user->hasRole(Role::Root), 403, 'Root accounts cannot be edited.');

        $this->authorize('update', $this->user);

        $rules = [
            'name' => $this->nameRules(),
            'role' => $this->roleRules(),
        ];

        if ($this->canChangeEmail()) {
            $rules['email'] = $this->emailRules($this->user->id);
        }

        if ($this->password !== '') {
            $rules['password'] = $this->passwordRules();
        }

        $validated = $this->validate($rules);

        DB::transaction(function () use ($validated): void {
            $user = User::query()->whereKey($this->user->id)->firstOrFail();
            abort_if($user->hasRole(Role::Root), 403);
            $this->authorize('update', $user);
            $old = ['name' => $user->name, 'email' => $user->email];
            $oldRole = $user->roleName();
            $attributes = ['name' => $validated['name']];
            if ($this->canChangeEmail()) {
                $attributes['email'] = $validated['email'];
            }
            $user->fill($attributes);
            if ($this->password !== '') {
                $user->password = $validated['password'];
            }
            $user->save();
            $newRole = $validated['role'] ?: null;
            if ($oldRole !== $newRole) {
                $user->syncRoles($newRole === null ? [] : [$newRole]);
            }
            $record = app(RecordAdministrativeActivity::class);
            $record->handle(auth()->user(), AdministrativeAction::UserUpdated, $user, $old, ['name' => $user->name, 'email' => $user->email]);
            if ($oldRole !== $newRole) {
                $record->handle(auth()->user(), AdministrativeAction::UserRoleChanged, $user, ['role' => $oldRole], ['role' => $newRole]);
                $user->notify(new RoleChanged($oldRole, $newRole));
            }
            if ($this->password !== '') {
                $record->handle(auth()->user(), AdministrativeAction::UserPasswordChanged, $user);
            }
            $this->user = $user;
        });

        Flux::toast(variant: 'success', text: __('User updated.'));

        $this->redirect(route('admin.users.index'), navigate: true);
    }

    /**
     * Determine whether the current actor may change the user's email.
     *
     * Only superusers can change another user's email address.
     */
    public function canChangeEmail(): bool
    {
        return auth()->user()?->hasRole(Role::Root) ?? false;
    }

    /**
     * Get the validation rules for the role field.
     *
     * @return array<int, mixed>
     */
    protected function roleRules(): array
    {
        return [
            'nullable',
            'string',
            function (string $attribute, mixed $value, Closure $fail): void {
                // Keeping the current role is always allowed, so editing other
                // fields never fails because of a role the actor cannot grant.
                if ($value === $this->user->roleName()) {
                    return;
                }

                $actor = auth()->user();

                if (! $actor instanceof User || ! app(AssignableRoles::class)->allows($actor, is_string($value) ? $value : null)) {
                    $fail(__('Invalid role.'));
                }
            },
        ];
    }

    public function render(AssignableRoles $assignableRoles): View
    {
        /** @var User $actor */
        $actor = auth()->user();

        return view('livewire.users.edit', [
            'roleOptions' => $assignableRoles->for($actor)
                ->mapWithKeys(fn ($role): array => [$role->name => $assignableRoles->label($role)])
                ->all(),
        ])->layout('layouts.app');
    }
}
