<?php

namespace App\Livewire\Users;

use App\Actions\IssueUserInvitation;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Roles\AssignableRoles;
use Closure;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class Create extends Component
{
    public string $email = '';

    public string $role = '';

    public string $locale = 'es';

    public function mount(): void
    {
        $this->authorize('create', UserInvitation::class);
        $this->locale = app()->getLocale();
    }

    public function save(IssueUserInvitation $issue): void
    {
        $this->authorize('create', UserInvitation::class);
        $validated = $this->validate([
            'email' => ['required', 'email', 'max:255'],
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
            'locale' => ['required', Rule::in(['es', 'en'])],
        ]);

        if (! $issue->create(auth()->user(), $validated['email'], $validated['role'] ?: null, $validated['locale'])) {
            $this->addError('email', __('The invitation was saved, but the email could not be sent. Reissue it from the invitation list.'));

            return;
        }

        Flux::toast(variant: 'success', text: __('Invitation sent.'));
        $this->redirect(route('admin.users.invitations'), navigate: true);
    }

    public function render(AssignableRoles $assignableRoles): View
    {
        /** @var User $actor */
        $actor = auth()->user();

        return view('livewire.users.create', [
            'roleOptions' => $assignableRoles->for($actor)
                ->mapWithKeys(fn ($role): array => [$role->name => $assignableRoles->label($role)])
                ->all(),
        ]);
    }
}
