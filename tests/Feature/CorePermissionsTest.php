<?php

use App\Actions\IssueUserInvitation;
use App\Actions\SyncPermissions;
use App\Ai\ChatService;
use App\Enums\KnowledgeAudience;
use App\Enums\Role as RoleEnum;
use App\Livewire\Ai\Chat;
use App\Livewire\Users\Edit as UsersEdit;
use App\Livewire\Users\Index as UsersIndex;
use App\Models\KnowledgeBase;
use App\Models\KnowledgeDocument;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Navigation\MenuResolver;
use Database\Seeders\NavigationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    app()->setLocale('en');
    $this->seed(RolePermissionSeeder::class);
});

it('syncs the six lnx permissions and grants them to admin without losing admin capabilities', function () {
    $expected = [
        'lnx.view_users',
        'lnx.manage_users',
        'lnx.invite_users',
        'lnx.manage_knowledge',
        'lnx.configure_chat',
        'lnx.manage_roles',
    ];

    $this->artisan('permissions:sync')->assertSuccessful();

    expect(Permission::query()->whereIn('name', $expected)->count())->toBe(6);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    foreach ($expected as $permission) {
        expect($admin->can($permission))->toBeTrue();
    }

    $target = User::factory()->create();
    $base = KnowledgeBase::factory()->create(['audience' => KnowledgeAudience::Admin]);

    expect(Gate::forUser($admin)->allows('viewAny', User::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $target))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', UserInvitation::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('manageAny', KnowledgeBase::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $base))->toBeTrue();

    $conversation = app(ChatService::class)->createConversation($admin, 'Admin chat');

    Livewire::actingAs($admin)
        ->test(Chat::class)
        ->assertViewHas('canConfigure', true)
        ->set('activeConversationId', $conversation->id)
        ->set('systemPrompt', 'Admin prompt')
        ->call('updateConversationConfig')
        ->assertSet('errorMessage', null);
});

it('allows a custom role with only lnx.view_users to view users and see the menu entry but not edit', function () {
    $this->seed(NavigationSeeder::class);
    $this->artisan('navigation:sync')->assertSuccessful();

    $viewerRole = Role::create([
        'name' => 'user_viewer',
        'guard_name' => 'web',
        'label' => 'User viewer',
        'is_system' => false,
    ]);
    $viewerRole->givePermissionTo('lnx.view_users');

    $viewer = User::factory()->create();
    $viewer->assignRole($viewerRole);

    $target = User::factory()->create();

    $this->actingAs($viewer)
        ->get(route('admin.users.index'))
        ->assertOk();

    $this->actingAs($viewer)
        ->get(route('admin.users.edit', $target))
        ->assertForbidden();

    Livewire::actingAs($viewer)
        ->test(UsersIndex::class)
        ->call('deleteUser', $target->id)
        ->assertForbidden();

    $labels = collect(app(MenuResolver::class)->resolve($viewer))
        ->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))
        ->all();

    expect($labels)->toContain('Users');
});

it('allows a custom role with lnx.view_users and lnx.manage_users to edit a standard user but not admin or root', function () {
    $managerRole = Role::create([
        'name' => 'user_manager',
        'guard_name' => 'web',
        'label' => 'User manager',
        'is_system' => false,
    ]);
    $managerRole->givePermissionTo(['lnx.view_users', 'lnx.manage_users']);

    $manager = User::factory()->create();
    $manager->assignRole($managerRole);

    $standardUser = User::factory()->create();
    $adminUser = User::factory()->create();
    $adminUser->assignRole(RoleEnum::Admin->value);
    $rootUser = User::factory()->create();
    $rootUser->assignRole(RoleEnum::Root->value);

    Livewire::actingAs($manager)
        ->test(UsersEdit::class, ['user' => $standardUser])
        ->set('name', 'Updated Name')
        ->call('save')
        ->assertHasNoErrors();

    expect($standardUser->fresh()->name)->toBe('Updated Name');

    $this->actingAs($manager)
        ->get(route('admin.users.edit', $adminUser))
        ->assertForbidden();

    $this->actingAs($manager)
        ->get(route('admin.users.edit', $rootUser))
        ->assertForbidden();
});

it('denies a user without a role access to admin users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

it('allows issuing invitations with lnx.invite_users and denies without it', function () {
    $inviterRole = Role::create([
        'name' => 'inviter',
        'guard_name' => 'web',
        'label' => 'Inviter',
        'is_system' => false,
    ]);
    $inviterRole->givePermissionTo('lnx.invite_users');

    $inviter = User::factory()->create();
    $inviter->assignRole($inviterRole);

    $created = app(IssueUserInvitation::class)->create($inviter, 'invitee@example.com', null, 'es');
    expect($created)->toBeTrue()
        ->and(UserInvitation::query()->where('email', 'invitee@example.com')->exists())->toBeTrue();

    $plainUser = User::factory()->create();

    expect(fn () => app(IssueUserInvitation::class)->create($plainUser, 'other@example.com', null, 'es'))
        ->toThrow(HttpException::class);
});

it('gates knowledge management and chat configuration behind their respective lnx permissions', function () {
    $owner = User::factory()->create();
    $base = KnowledgeBase::factory()->create(['audience' => KnowledgeAudience::User]);
    $legacyDoc = KnowledgeDocument::create([
        'user_id' => $owner->id,
        'title' => 'Legacy Doc',
        'source_type' => 'text',
        'content' => 'Legacy content',
        'status' => 'draft',
    ]);

    $knowledgeRole = Role::create([
        'name' => 'kb_manager',
        'guard_name' => 'web',
        'label' => 'Knowledge manager',
        'is_system' => false,
    ]);
    $knowledgeRole->givePermissionTo('lnx.manage_knowledge');

    $kbManager = User::factory()->create();
    $kbManager->assignRole($knowledgeRole);

    $plain = User::factory()->create();

    expect(Gate::forUser($kbManager)->allows('manageAny', KnowledgeBase::class))->toBeTrue()
        ->and(Gate::forUser($kbManager)->allows('update', $base))->toBeTrue()
        ->and(Gate::forUser($kbManager)->allows('update', $legacyDoc))->toBeTrue()
        ->and(KnowledgeDocument::query()->accessibleTo($kbManager)->whereKey($legacyDoc->id)->exists())->toBeTrue()
        ->and(Gate::forUser($plain)->allows('manageAny', KnowledgeBase::class))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('update', $legacyDoc))->toBeFalse()
        ->and(KnowledgeDocument::query()->accessibleTo($plain)->whereKey($legacyDoc->id)->exists())->toBeFalse();

    $chatRole = Role::create([
        'name' => 'chat_configurator',
        'guard_name' => 'web',
        'label' => 'Chat configurator',
        'is_system' => false,
    ]);
    $chatRole->givePermissionTo('lnx.configure_chat');

    $chatUser = User::factory()->create();
    $chatUser->assignRole($chatRole);

    $conversation = app(ChatService::class)->createConversation($chatUser, 'Chat user');

    Livewire::actingAs($chatUser)
        ->test(Chat::class)
        ->assertViewHas('canConfigure', true)
        ->set('activeConversationId', $conversation->id)
        ->set('systemPrompt', 'Custom prompt')
        ->call('updateConversationConfig')
        ->assertSet('errorMessage', null);

    $plainConversation = app(ChatService::class)->createConversation($plain, 'Plain chat');

    Livewire::actingAs($plain)
        ->test(Chat::class)
        ->assertViewHas('canConfigure', false)
        ->set('activeConversationId', $plainConversation->id)
        ->set('systemPrompt', 'Forbidden prompt')
        ->call('updateConversationConfig')
        ->assertSet('errorMessage', __('You are not allowed to change the prompt or model.'));
});

it('lists orphaned permissions without deleting them and removes them with --prune', function () {
    $orphan = Permission::findOrCreate('legacy.orphan', 'web');
    $customRole = Role::create([
        'name' => 'custom_with_orphan',
        'guard_name' => 'web',
        'label' => 'Custom',
        'is_system' => false,
    ]);
    $customRole->givePermissionTo($orphan);

    $summary = app(SyncPermissions::class)->handle(prune: false);

    expect($summary['orphaned'])->toContain('legacy.orphan')
        ->and($summary['pruned'])->toBe(0)
        ->and(Permission::query()->where('name', 'legacy.orphan')->exists())->toBeTrue();

    $this->artisan('permissions:sync')
        ->expectsOutputToContain('legacy.orphan')
        ->assertSuccessful();

    expect(Permission::query()->where('name', 'legacy.orphan')->exists())->toBeTrue();

    $this->artisan('permissions:sync --prune')
        ->expectsOutputToContain('Pruned 1 orphaned permission(s): legacy.orphan')
        ->assertSuccessful();

    expect(Permission::query()->where('name', 'legacy.orphan')->exists())->toBeFalse()
        ->and($customRole->fresh()->permissions()->where('name', 'legacy.orphan')->exists())->toBeFalse();
});
