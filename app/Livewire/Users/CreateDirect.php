<?php

namespace App\Livewire\Users;

use App\Actions\CreateVerifiedUser;
use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Support\Roles\AssignableRoles;
use Closure;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class CreateDirect extends Component
{
    use PasswordValidationRules;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $role = '';

    public function mount(): void
    {
        $this->authorize('createDirectly', User::class);
    }

    public function save(CreateVerifiedUser $create): void
    {
        $this->authorize('createDirectly', User::class);

        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => $this->passwordRules(),
            'role' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $actor = auth()->user();

                    if (! $actor instanceof User || ! app(AssignableRoles::class)->allows($actor, is_string($value) ? $value : null)) {
                        $fail(__('Invalid role.'));
                    }
                },
            ],
        ]);

        $create->handle(auth()->user(), $validated['name'], $validated['email'], $validated['password'], $validated['role'] ?: null);

        Flux::toast(variant: 'success', text: __('User created.'));

        $this->redirect(route('admin.users.index'), navigate: true);
    }

    public function render(AssignableRoles $assignableRoles): View
    {
        /** @var User $actor */
        $actor = auth()->user();

        return view('livewire.users.create-direct', [
            'roleOptions' => $assignableRoles->for($actor)
                ->mapWithKeys(fn ($role): array => [$role->name => $assignableRoles->label($role)])
                ->all(),
        ]);
    }
}
