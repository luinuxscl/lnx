<?php

use App\Actions\PanicSam;
use App\Actions\UpdateSamSettings;
use App\Enums\AdministrativeAction;
use App\Enums\Role;
use App\Livewire\Sam\Index;
use App\Models\AdministrativeActivity;
use App\Models\Setting;
use App\Models\User;
use App\Support\SettingsSamSettings;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;
use Luinuxscl\LnxSam\Events\SamKillSwitchEngaged;
use Luinuxscl\LnxSam\SamMode;
use Luinuxscl\LnxSam\SamModeResolver;
use Luinuxscl\LnxSam\SamTurn;
use Tests\Fixtures\Sam\FakeProposeTool;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    resetSamFixtures();

    $this->root = User::factory()->create();
    $this->root->assignRole(Role::Root->value);
});

it('uses the configuration until the ceiling is saved and then the database wins', function (): void {
    config()->set('lnx_sam.max_mode', 'read_only');

    expect(app(SamModeResolver::class)->global())->toBe(SamMode::ReadOnly);

    app(UpdateSamSettings::class)->handle($this->root, 'draft', null, null, true);

    config()->set('lnx_sam.max_mode', 'read_only');

    expect(app(SamModeResolver::class)->global())->toBe(SamMode::Draft)
        ->and(Setting::current()->sam_max_mode)->toBe('draft');
});

it('requires an acknowledgement to raise the ceiling but not to lower it', function (): void {
    config()->set('lnx_sam.max_mode', 'read_only');

    expect(fn () => app(UpdateSamSettings::class)->handle($this->root, 'draft', null, null))
        ->toThrow(InvalidArgumentException::class);

    app(UpdateSamSettings::class)->handle($this->root, 'draft', null, null, true);

    expect(app(UpdateSamSettings::class)->handle($this->root, 'read_only', null, null))->toBeTrue()
        ->and(app(SamModeResolver::class)->global())->toBe(SamMode::ReadOnly);
});

it('audits the ceiling and the limits with their old and new values', function (): void {
    app(UpdateSamSettings::class)->handle($this->root, 'draft', 5, 40, true);

    $activity = AdministrativeActivity::query()->where('action', AdministrativeAction::SamSettingsUpdated)->sole();

    expect($activity->actor_id)->toBe($this->root->id)
        ->and($activity->changes['sam_max_mode']['new'])->toBe('draft')
        ->and($activity->changes['sam_max_proposals_per_turn']['new'])->toBe(5)
        ->and($activity->changes['sam_max_writes_per_hour']['new'])->toBe(40);

    expect(app(UpdateSamSettings::class)->handle($this->root, 'draft', 5, 40))->toBeFalse();
});

it('rejects an invalid mode or limit', function (): void {
    expect(fn () => app(UpdateSamSettings::class)->handle($this->root, 'god', null, null, true))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(UpdateSamSettings::class)->handle($this->root, 'draft', 0, null, true))
        ->toThrow(InvalidArgumentException::class);
});

it('publishes the hourly allowance where the modules read it', function (): void {
    app(UpdateSamSettings::class)->handle($this->root, 'draft', null, 12, true);

    expect(config('mcp_server.writes.max_per_hour'))->toBe(12)
        ->and(app(SettingsSamSettings::class)->maxWritesPerHour())->toBe(12);
});

it('lets root save from the screen and asks for the acknowledgement when raising', function (): void {
    config()->set('lnx_sam.max_mode', 'read_only');

    Livewire::actingAs($this->root)
        ->test(Index::class)
        ->set('mode', 'draft')
        ->call('saveGlobal')
        ->assertHasErrors('acknowledged')
        ->set('acknowledged', true)
        ->call('saveGlobal')
        ->assertHasNoErrors();

    expect(Setting::current()->sam_max_mode)->toBe('draft');
});

it('keeps the ceiling screen out of reach of anyone but root', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    Livewire::actingAs($admin)->test(Index::class)->assertForbidden();
});

it('puts Sam back in read only, audits it and tells the modules', function (): void {
    app(UpdateSamSettings::class)->handle($this->root, 'draft', null, null, true);
    Event::fake([SamKillSwitchEngaged::class]);

    app(PanicSam::class)->handle($this->root);

    expect(app(SamModeResolver::class)->global())->toBe(SamMode::ReadOnly);

    Event::assertDispatched(SamKillSwitchEngaged::class, fn (SamKillSwitchEngaged $event): bool => $event->actor?->is($this->root) === true);

    expect(AdministrativeActivity::query()->where('action', AdministrativeAction::SamKillSwitchEngaged)->count())->toBe(1);
});

it('runs the emergency switch from the command', function (): void {
    app(UpdateSamSettings::class)->handle($this->root, 'draft', null, null, true);

    $this->artisan('sam:panic')->assertSuccessful();

    expect(app(SamModeResolver::class)->global())->toBe(SamMode::ReadOnly);
});

it('stops proposing once the proposals of a turn are used', function (): void {
    configureSam();
    grantSamPermission();
    config()->set('lnx_sam.max_mode', 'draft');
    app(UpdateSamSettings::class)->handle($this->root, 'draft', 2, null, true);

    $user = User::factory()->create();
    $this->actingAs($user);
    SamTurn::start('22222222-2222-2222-2222-222222222222');

    $tool = app(FakeProposeTool::class)->withSource('fake');
    $outputs = collect(range(1, 3))->map(fn (): string => $tool->handle(new Request(['title' => 'Nueva'])));

    expect(FakeProposeTool::$calls)->toBe(2)
        ->and($outputs[2])->toContain('limit of this turn');
});
