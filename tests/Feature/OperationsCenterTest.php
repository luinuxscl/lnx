<?php

use App\Actions\BuildSystemHealth;
use App\Enums\AdministrativeAction;
use App\Enums\Role;
use App\Livewire\Dashboard\Operations;
use App\Models\AdministrativeActivity;
use App\Models\AiUsageEvent;
use App\Models\OutboundEmail;
use App\Models\Setting;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Dashboard\DashboardHome;
use App\Support\Dashboard\DashboardHomeRegistry;
use App\Support\Dashboard\DashboardRegistry;
use App\Support\Dashboard\DashboardSection;
use App\Support\Dashboard\IndicatorRegistry;
use App\Support\Dashboard\TextData;
use App\Support\Dashboard\Widget;
use App\Support\Dashboard\WidgetData;
use App\Support\Dashboard\WidgetType;
use App\Support\DevRootCredentials;
use App\Support\Packages\PackageRegistry;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;
use Livewire\Component;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function operationsUser(Role $role): User
{
    $user = User::factory()->create(['password' => 'a-strong-password']);
    $user->assignRole($role->value);

    return $user;
}

/**
 * @return array<string, mixed>
 */
function operationsCheck(User $root, string $key): array
{
    return collect(app(BuildSystemHealth::class)->handle($root))->firstWhere('key', $key);
}

class OperationsHomeSurfaceStub extends Component
{
    public function render()
    {
        return '<div>portada-de-negocio-de-prueba</div>';
    }
}

class OperationsHomeStub implements DashboardHome
{
    public function source(): string
    {
        return 'ops-test';
    }

    public function priority(): int
    {
        return 10;
    }

    public function visible(User $actor): bool
    {
        return true;
    }

    public function livewireComponent(): string
    {
        return 'ops-test-home';
    }
}

class OperationsVisibleWidget extends Widget
{
    public function id(): string
    {
        return 'ops.visible';
    }

    public function section(): DashboardSection
    {
        return DashboardSection::Operations;
    }

    public function type(): WidgetType
    {
        return WidgetType::Text;
    }

    public function title(): ?string
    {
        return 'Widget de operación visible';
    }

    public function resolve(User $actor): ?WidgetData
    {
        return new TextData('cuerpo-del-widget-de-operacion');
    }
}

class OperationsHiddenWidget extends OperationsVisibleWidget
{
    public static int $resolved = 0;

    public function id(): string
    {
        return 'ops.hidden';
    }

    public function title(): ?string
    {
        return 'Widget de operación oculto';
    }

    public function visible(User $actor): bool
    {
        return false;
    }

    public function resolve(User $actor): ?WidgetData
    {
        self::$resolved++;

        return parent::resolve($actor);
    }
}

it('shows root the operations center even when a business home is registered', function () {
    Livewire::component('ops-test-home', OperationsHomeSurfaceStub::class);
    app(DashboardHomeRegistry::class)->register('ops-test', OperationsHomeStub::class);

    $this->actingAs(operationsUser(Role::Root))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Centro de operación')
        ->assertSee('Estado de la instalación, accesos y servicios.')
        ->assertSee('Salud del sistema')
        ->assertSee('Buscar actualizaciones')
        ->assertSee(route('admin.packages.index'))
        ->assertDontSee('portada-de-negocio-de-prueba');
});

it('keeps the business home and widgets for admin and user', function () {
    Livewire::component('ops-test-home', OperationsHomeSurfaceStub::class);
    app(DashboardHomeRegistry::class)->register('ops-test', OperationsHomeStub::class);

    $this->actingAs(operationsUser(Role::Admin))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('portada-de-negocio-de-prueba')
        ->assertDontSee('Salud del sistema');

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()
        ->assertSee('portada-de-negocio-de-prueba')
        ->assertDontSee('Salud del sistema');
});

it('does not let non-root users mount the operations center', function () {
    Livewire::actingAs(operationsUser(Role::Admin))->test(Operations::class)->assertForbidden();
});

it('shows the environment and version pill', function () {
    config()->set('app.version', '9.9.9');

    Livewire::actingAs(operationsUser(Role::Root))->test(Operations::class)
        ->assertSeeHtml('data-test="operations-environment"')
        ->assertSee(app()->environment().' · 9.9.9')
        ->assertSeeHtmlInOrder(['data-test="operations-environment"', 'Buscar actualizaciones']);
});

it('reflects the state of each health check', function () {
    $root = operationsUser(Role::Root);

    // Identity and registration: pending on a fresh install, verified once configured.
    Setting::query()->delete();
    Setting::forgetCache();
    expect(operationsCheck($root, 'identity')['state'])->toBe('warning')
        ->and(operationsCheck($root, 'registration')['state'])->toBe('warning');

    Setting::query()->create(['site_title' => 'Acme', 'admin_email' => 'admin@acme.test', 'registration_mode' => 'invitation_only']);
    Setting::forgetCache();
    $identity = operationsCheck($root, 'identity');
    expect($identity['state'])->toBe('ok')->and($identity['href'])->toBeNull()
        ->and(operationsCheck($root, 'registration')['state'])->toBe('ok');

    // Email: pending -> verified -> error, linking to the setup page while unresolved.
    $email = operationsCheck($root, 'email');
    expect($email['state'])->toBe('warning')->and($email['href'])->toBe(route('admin.setup.index'));

    Setting::current()->forceFill(['test_email_sent_at' => now(), 'test_email_sent_to' => 'admin@acme.test'])->save();
    Setting::forgetCache();
    expect(operationsCheck($root, 'email')['state'])->toBe('ok');

    Setting::current()->forceFill(['test_email_failed_at' => now()->addMinute()])->save();
    Setting::forgetCache();
    expect(operationsCheck($root, 'email')['state'])->toBe('critical');

    // AI: disabled integration needs action and points to the AI screen.
    $ai = operationsCheck($root, 'ai');
    expect($ai['state'])->toBe('warning')->and($ai['href'])->toBe(route('admin.ai.index'));

    // Every check carries a textual status, never only a color.
    foreach (app(BuildSystemHealth::class)->handle($root) as $check) {
        expect($check['status'])->not->toBe('')->and($check['detail'])->not->toBe('');
    }
});

it('reports the MCP server as informative', function () {
    $root = operationsUser(Role::Root);

    config()->set('mcp_server.enabled', false);
    $mcp = operationsCheck($root, 'mcp');
    expect($mcp['state'])->toBe('info')->and($mcp['status'])->toBe('Deshabilitado')->and($mcp['href'])->toBeNull();

    config()->set('mcp_server.enabled', true);
    expect(operationsCheck($root, 'mcp')['status'])->toBe('Habilitado');

    $summary = app(BuildSystemHealth::class)->summarize(app(BuildSystemHealth::class)->handle($root));
    expect($summary['info'])->toBe(1);
});

it('flags the development password as critical only while it is active', function () {
    $root = operationsUser(Role::Root);
    User::query()->where('id', '<>', $root->id)->role(Role::Root->value)->get()
        ->each(fn (User $user) => $user->forceFill(['password' => 'a-strong-password'])->save());

    expect(operationsCheck($root, 'development-password')['state'])->toBe('ok');

    $root->forceFill(['password' => DevRootCredentials::PASSWORD])->save();
    $check = operationsCheck($root, 'development-password');

    expect($check['state'])->toBe('critical')->and($check['href'])->toBe(route('security.edit'));

    Livewire::actingAs($root)->test(Operations::class)
        ->assertSeeHtml('data-state="critical"')
        ->assertSee('Contraseña de desarrollo');
});

it('summarizes the checks as in order versus needing action', function () {
    $root = operationsUser(Role::Root);
    $health = app(BuildSystemHealth::class);
    $checks = $health->handle($root);
    $summary = $health->summarize($checks);

    expect($summary['ok'] + $summary['action'] + $summary['info'])->toBe(count($checks));

    Livewire::actingAs($root)->test(Operations::class)
        ->assertSee($summary['ok'].' en orden · '.$summary['action'].' requieren acción');
});

it('links the four indicators and computes their figures', function () {
    $root = operationsUser(Role::Root);
    operationsUser(Role::Admin);
    User::factory()->create()->forceFill(['suspended_at' => now()])->save();

    DB::table('roles')->insert(['name' => 'editor', 'guard_name' => 'web', 'is_system' => false, 'created_at' => now(), 'updated_at' => now()]);

    $author = User::factory()->create();
    $unanswered = SupportTicket::factory()->create(['user_id' => $author->id, 'created_at' => now()->subDays(2)]);
    $answered = SupportTicket::factory()->create(['user_id' => $author->id, 'created_at' => now()->subDays(2)]);
    SupportMessage::query()->create(['support_ticket_id' => $answered->id, 'user_id' => $root->id, 'body' => 'respuesta', 'internal' => false, 'request_key' => (string) str()->uuid()]);
    SupportTicket::factory()->create(['user_id' => $author->id, 'status' => 'closed', 'created_at' => now()->subDays(5)]);
    SupportTicket::factory()->create(['user_id' => $author->id, 'created_at' => now()]);

    AiUsageEvent::factory()->count(2)->create(['recorded_at' => now(), 'total_tokens' => 1500]);

    $component = Livewire::actingAs($root)->test(Operations::class);
    $indicators = collect($component->viewData('indicators'))->keyBy('key');

    expect($indicators['users']['href'])->toBe(route('admin.users.index'))
        ->and($indicators['users']['value'])->toBe((string) User::query()->whereNull('suspended_at')->count())
        ->and($indicators['roles']['href'])->toBe(route('admin.roles.index'))
        ->and($indicators['roles']['description'])->toContain('1 rol personalizado')
        ->and($indicators['tickets']['href'])->toBe(route('support.index'))
        ->and($indicators['tickets']['value'])->toBe('3')
        ->and($indicators['tickets']['description'])->toContain('1 sin respuesta')
        ->and($indicators['tickets']['tone'])->toBe('warning')
        ->and($indicators['users']['tone'])->toBe('muted')
        ->and($indicators['ai']['href'])->toBe(route('admin.ai.usage'))
        ->and($indicators['ai']['description'])->toContain('2 solicitudes');

    expect($unanswered->exists)->toBeTrue();

    $component->assertSeeHtml('data-test="indicator-users"')->assertSeeHtml('data-test="indicator-ai"');
});

it('shows the monthly AI cost when there is one and tokens otherwise', function () {
    $root = operationsUser(Role::Root);

    AiUsageEvent::factory()->create(['recorded_at' => now(), 'total_tokens' => 1500, 'reported_cost' => null, 'estimated_cost' => null]);
    $tokens = collect(Livewire::actingAs($root)->test(Operations::class)->viewData('indicators'))->keyBy('key')['ai'];
    expect($tokens['value'])->toContain('tokens')->and($tokens['value'])->not->toContain('$');

    AiUsageEvent::factory()->create(['recorded_at' => now(), 'total_tokens' => 500, 'reported_cost' => 1.25, 'estimated_cost' => 9.0]);
    AiUsageEvent::factory()->create(['recorded_at' => now(), 'total_tokens' => 500, 'reported_cost' => null, 'estimated_cost' => 0.75]);

    $cost = collect(Livewire::actingAs($root)->test(Operations::class)->viewData('indicators'))->keyBy('key')['ai'];
    expect($cost['value'])->toBe(Number::currency(2.0, 'USD', locale: app()->getLocale()))
        ->and($cost['description'])->toContain('3 solicitudes')->toContain('tokens');
});

it('charts AI requests of the last 14 days and shows a directed empty state', function () {
    $root = operationsUser(Role::Root);

    Livewire::actingAs($root)->test(Operations::class)
        ->assertSee('Aún no hay solicitudes de IA.');

    AiUsageEvent::factory()->count(3)->create(['recorded_at' => now()]);
    AiUsageEvent::factory()->create(['recorded_at' => now()->subDays(20)]);

    $component = Livewire::actingAs($root)->test(Operations::class);
    $series = $component->viewData('aiSeries');

    expect($series['series'])->toHaveCount(14)
        ->and($series['labels'])->toHaveCount(14)
        ->and($series['titles'])->toHaveCount(14)
        ->and($series['total'])->toBe(3)
        ->and(end($series['series']))->toBe(3)
        ->and(end($series['titles']))->toBe(rtrim(now()->translatedFormat('j M'), '.').': 3 solicitudes');

    $component->assertSee('Solicitudes de IA, últimos 14 días')
        ->assertSee('Total: 3 solicitudes')
        ->assertSee('Ver consumo de IA')
        ->assertSeeHtml('title="'.end($series['titles']).'"');
});

it('lists registered packages without calling the network', function () {
    app(PackageRegistry::class)->register('ops-test', ['name' => 'luinuxscl/lnx-ops-test', 'label' => 'Paquete de operación']);
    Http::fake();
    Cache::put('packages:latest-version:luinuxscl/lnx-ops-test', ['version' => '99.0.0', 'error' => null, 'checked_at' => now()->toIso8601String()]);

    Livewire::actingAs(operationsUser(Role::Root))->test(Operations::class)
        ->assertSee('Paquete de operación')
        ->assertSee('Actualización disponible')
        ->assertSee('Ver paquetes')
        ->assertSee(route('admin.packages.index'));

    Http::assertNothingSent();
});

it('shows the five latest administrative activities with a link to the log', function () {
    $root = operationsUser(Role::Root);

    Livewire::actingAs($root)->test(Operations::class)
        ->assertSee('Aún no hay actividad administrativa');

    foreach (range(1, 6) as $index) {
        AdministrativeActivity::query()->create([
            'actor_id' => $root->id,
            'actor_name' => 'Actor '.$index,
            'action' => AdministrativeAction::UserCreated,
            'resource_type' => 'user',
            'resource_name' => 'Objetivo '.$index,
            'occurred_at' => now()->subMinutes(10 - $index),
        ]);
    }

    AdministrativeActivity::query()->create([
        'actor_id' => $root->id,
        'actor_name' => 'Sin objeto',
        'action' => AdministrativeAction::UserCreated,
        'resource_type' => 'user',
        'occurred_at' => now()->subMinute(),
    ]);

    Livewire::actingAs($root)->test(Operations::class)
        ->assertSee('Actor 6')
        ->assertSee('Actor 3')
        ->assertDontSee('Actor 2')
        ->assertDontSee('Actor 1')
        ->assertSee('Ver registros')
        ->assertSee(route('admin.activity.index'))
        ->assertSeeInOrder(['Quién', 'Acción', 'Objeto', 'Cuándo'])
        ->assertSeeHtml('<time datetime=')
        ->assertSee('Objetivo 6')
        ->assertSee('—');

    $first = Livewire::actingAs($root)->test(Operations::class)->viewData('activity')[0];
    expect(array_keys($first))->toBe(['who', 'action', 'object', 'when', 'datetime']);
});

it('summarizes emails of the last 7 days and highlights failures', function () {
    $root = operationsUser(Role::Root);

    Livewire::actingAs($root)->test(Operations::class)
        ->assertSee('No se enviaron correos en los últimos 7 días');

    OutboundEmail::query()->create(['to_email' => 'ok@example.test', 'subject' => 'Bienvenida', 'status' => 'sent', 'sent_at' => now()]);
    OutboundEmail::query()->create(['to_email' => 'mal@example.test', 'subject' => 'Aviso', 'status' => 'failed', 'error' => 'TransportException']);
    $old = OutboundEmail::query()->create(['to_email' => 'viejo@example.test', 'subject' => 'Antiguo', 'status' => 'sent', 'sent_at' => now()->subDays(10)]);
    $old->forceFill(['created_at' => now()->subDays(10)])->save();

    Livewire::actingAs($root)->test(Operations::class)
        ->assertSee('ok@example.test')
        ->assertSee('mal@example.test')
        ->assertDontSee('viejo@example.test')
        ->assertSee('1 fallido')
        ->assertSeeHtml('data-test="emails-failed"')
        ->assertSee('en los últimos 7 días')
        ->assertSee(route('admin.emails.index'));
});

it('renders the widgets of the Operations section only when visible to the actor', function () {
    app(DashboardRegistry::class)->register('ops', [OperationsVisibleWidget::class, OperationsHiddenWidget::class]);
    OperationsHiddenWidget::$resolved = 0;

    $this->actingAs(operationsUser(Role::Root))->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Widget de operación visible')
        ->assertSee('cuerpo-del-widget-de-operacion')
        ->assertDontSee('Widget de operación oculto');

    expect(OperationsHiddenWidget::$resolved)->toBe(0);
});

it('removes the sent emails icon from the header', function () {
    $this->actingAs(operationsUser(Role::Root))->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertDontSee('aria-label="Correos enviados"', false)
        ->assertDontSee('title="Correos enviados"', false);
});

it('does not run queries per row', function () {
    $root = operationsUser(Role::Root);
    AdministrativeActivity::query()->insert(array_map(fn (int $i): array => [
        'actor_name' => 'Actor '.$i, 'action' => 'user_created', 'resource_type' => 'user', 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ], range(1, 5)));

    Livewire::actingAs($root)->test(Operations::class); // warm caches
    DB::enableQueryLog();
    Livewire::actingAs($root)->test(Operations::class);
    $few = count(DB::getQueryLog());

    AdministrativeActivity::query()->insert(array_map(fn (int $i): array => [
        'actor_name' => 'Más '.$i, 'action' => 'user_created', 'resource_type' => 'user', 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ], range(1, 20)));
    DB::flushQueryLog();
    Livewire::actingAs($root)->test(Operations::class);

    expect(count(DB::getQueryLog()))->toBe($few);
});

it('mixes registered indicators with built-in ones, orders by order, and omits nulls', function () {
    $root = operationsUser(Role::Root);

    app(IndicatorRegistry::class)->register('extra', [
        'between' => [
            'order' => 15,
            'resolve' => fn (User $actor): array => [
                'label' => 'Indicador intermedio',
                'value' => '42',
                'description' => 'detalle intermedio',
                'tone' => 'muted',
                'href' => route('admin.settings.edit'),
            ],
        ],
        'omitted' => [
            'order' => 25,
            'resolve' => fn (User $actor): ?array => null,
        ],
    ]);

    $component = Livewire::actingAs($root)->test(Operations::class)
        ->assertSeeHtml('data-test="indicator-between"')
        ->assertSee('Indicador intermedio')
        ->assertDontSeeHtml('data-test="indicator-omitted"');

    $keys = array_column($component->viewData('indicators'), 'key');

    expect($keys)->toBe(['users', 'between', 'roles', 'tickets', 'ai']);
});

it('renders cleanly with three indicators when no external indicator is registered', function () {
    $root = operationsUser(Role::Root);

    app(IndicatorRegistry::class)->register('lnx', []);

    $component = Livewire::actingAs($root)->test(Operations::class)
        ->assertSeeHtml('lg:grid-cols-3')
        ->assertDontSeeHtml('data-test="indicator-tickets"');

    $keys = array_column($component->viewData('indicators'), 'key');

    expect($keys)->toBe(['users', 'roles', 'ai']);
});
