<?php

use App\Livewire\Help\Index as HelpIndex;
use App\Models\User;
use App\Support\Contact\ContactRegistry;
use App\Support\Dashboard\Widgets\AccountWidget;
use Database\Seeders\NavigationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;
use Tests\Fixtures\Help\HelpTestServiceProvider;

beforeEach(function () {
    $this->seed([RolePermissionSeeder::class, NavigationSeeder::class]);
});

it('rejects invalid contact channel declarations', function (array $channel) {
    $registry = new ContactRegistry;

    expect(fn () => $registry->register('demo', $channel))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'missing label' => [[
        'icon' => 'lifebuoy',
        'event' => 'support-open',
    ]],
    'missing icon' => [[
        'label' => 'Contact support',
        'event' => 'support-open',
    ]],
    'neither event nor url' => [[
        'label' => 'Contact support',
        'icon' => 'lifebuoy',
    ]],
    'both event and url' => [[
        'label' => 'Contact support',
        'icon' => 'lifebuoy',
        'event' => 'support-open',
        'url' => fn (): string => 'https://support.example.com',
    ]],
]);

it('lets the last registered contact channel win', function () {
    $registry = new ContactRegistry;

    expect($registry->current())->toBeNull();

    $registry->register('module', [
        'label' => 'Contact support',
        'icon' => 'lifebuoy',
        'event' => 'support-open',
        'component' => 'support.panel',
        'requests_url' => fn (): string => 'https://example.com/requests',
    ]);

    $registry->register('app', [
        'label' => 'External helpdesk',
        'icon' => 'chat-bubble-left-right',
        'url' => fn (): string => 'https://helpdesk.example.com',
    ]);

    expect($registry->current())->toBe([
        'source' => 'app',
        'label' => 'External helpdesk',
        'icon' => 'chat-bubble-left-right',
        'event' => null,
        'url' => 'https://helpdesk.example.com',
        'component' => null,
        'requests_url' => null,
    ]);
});

it('shows contact button, support tab, sidebar item and account widget card when a channel is registered', function () {
    app(ContactRegistry::class)->register('demo', [
        'label' => 'Contactar soporte',
        'icon' => 'lifebuoy',
        'event' => 'support-open',
        'requests_url' => fn (): string => 'https://example.com/my-requests',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('help.index'))
        ->assertOk()
        ->assertSee('Contactar soporte')
        ->assertSee('tab=support');

    $this->actingAs($user)
        ->get(route('help.index', ['tab' => 'support']))
        ->assertOk()
        ->assertSee('Mis solicitudes')
        ->assertSee('https://example.com/my-requests');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="contact-sidebar-item"', false)
        ->assertSee('Revisa tus propias solicitudes de soporte.');

    $widget = new AccountWidget;
    $data = $widget->resolve($user);

    expect(collect($data->items)->pluck('href')->all())
        ->toContain('https://example.com/my-requests');
});

it('hides contact buttons, support tab, callouts and account widget support card when no channel is registered', function () {
    app()->instance(ContactRegistry::class, new ContactRegistry);
    app()->register(HelpTestServiceProvider::class);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('help.index'))
        ->assertOk()
        ->assertDontSee('Contactar soporte')
        ->assertDontSee('tab=support');

    $this->actingAs($user)
        ->get(route('help.index', ['topic' => 'demo.getting-started']))
        ->assertOk()
        ->assertDontSee('Contactar soporte')
        ->assertDontSee('¿Esto no respondió tu pregunta?');

    Livewire::actingAs($user)
        ->test(HelpIndex::class, ['tab' => 'support'])
        ->assertSet('tab', 'guides');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="contact-sidebar-item"', false)
        ->assertDontSee('Revisa tus propias solicitudes de soporte.');

    $widget = new AccountWidget;
    $data = $widget->resolve($user);

    expect(collect($data->items)->pluck('label')->all())
        ->not->toContain(__('Support'));
});

it('links buttons and sidebar entry to the channel url and hides my requests when requests_url is absent', function () {
    $registry = new ContactRegistry;
    $registry->register('app', [
        'label' => 'External portal',
        'icon' => 'arrow-top-right-on-square',
        'url' => fn (): string => 'https://portal.example.com/support',
    ]);
    app()->instance(ContactRegistry::class, $registry);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('help.index'))
        ->assertOk()
        ->assertSee('External portal')
        ->assertSee('https://portal.example.com/support');

    $this->actingAs($user)
        ->get(route('help.index', ['tab' => 'support']))
        ->assertOk()
        ->assertSee('https://portal.example.com/support')
        ->assertDontSee('Mis solicitudes');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="contact-sidebar-item"', false)
        ->assertSee('https://portal.example.com/support');

    $widget = new AccountWidget;
    $data = $widget->resolve($user);

    expect(collect($data->items)->pluck('label')->all())
        ->not->toContain(__('Support'));
});

it('compiles the channel event and help topic into the click handlers', function () {
    app(ContactRegistry::class)->register('demo', [
        'label' => 'Contactar soporte',
        'icon' => 'lifebuoy',
        'event' => 'support-open',
    ]);
    app()->register(HelpTestServiceProvider::class);
    $user = User::factory()->create();

    foreach ([route('help.index'), route('help.index', ['tab' => 'support']), route('dashboard')] as $url) {
        $this->actingAs($user)->get($url)
            ->assertOk()
            ->assertSee('$dispatch(\'support-open\')', false)
            ->assertDontSee('@js(', false);
    }

    $this->actingAs($user)->get(route('help.index', ['topic' => 'demo.getting-started']))
        ->assertOk()
        ->assertSee('help_topic: \'demo.getting-started\'', false)
        ->assertDontSee('@js(', false);
});
