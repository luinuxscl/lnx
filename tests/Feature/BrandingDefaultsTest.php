<?php

use App\Models\Setting;
use App\Models\User;

it('exposes the kit defaults when no settings row exists', function () {
    $settings = Setting::current();

    expect($settings->title())->toBe('LNX')
        ->and($settings->tagline())->toBe('Base de desarrollo Laravel')
        ->and($settings->footer())->toBe('Hecho por LIKE')
        ->and($settings->logoUrl())->toContain(Setting::DEFAULT_LOGO)
        ->and($settings->faviconUrl())->toContain(Setting::DEFAULT_FAVICON)
        ->and($settings->appleTouchIconUrl())->toContain(Setting::DEFAULT_APPLE_TOUCH_ICON);

    expect(config('app.timezone'))->toBe('America/Santiago');
    expect(config('app.locale'))->toBe('es');
});

it('renders the kit identity on the dashboard by default', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('LNX')
        ->assertSee('Base de desarrollo Laravel')
        ->assertSee('Hecho por LIKE')
        ->assertSee(asset(Setting::DEFAULT_FAVICON), false);
});

it('lets configured settings override the kit defaults', function () {
    Setting::factory()->create([
        'site_title' => 'Acme Portal',
        'site_tagline' => 'Custom tagline',
        'footer_text' => 'Custom footer',
    ]);

    expect(Setting::current()->title())->toBe('Acme Portal')
        ->and(Setting::current()->tagline())->toBe('Custom tagline')
        ->and(Setting::current()->footer())->toBe('Custom footer');
});

it('serves the new settings after a write that follows an earlier read', function () {
    Setting::current();

    $settings = Setting::factory()->create(['site_title' => 'Acme Portal']);

    expect(Setting::current()->title())->toBe('Acme Portal');

    $settings->delete();

    expect(Setting::current()->exists)->toBeFalse();
});

it('uses the dark logo of the kit when no logo is uploaded', function () {
    $settings = Setting::current();

    expect($settings->logoUrl())->toBe(asset(Setting::DEFAULT_LOGO))
        ->and($settings->logoDarkUrl())->toBe(asset(Setting::DEFAULT_LOGO_DARK));

    expect(public_path(Setting::DEFAULT_LOGO_DARK))->toBeFile();
});

it('shows both default logo variants on the dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('lnx-logo.png', false)
        ->assertSee('lnx-logo-dark.svg', false);
});

it('shows both default logo variants on the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('lnx-logo.png', false)
        ->assertSee('lnx-logo-dark.svg', false);
});

it('reuses an uploaded light logo in dark mode', function (string $route) {
    $settings = Setting::factory()->create(['logo_path' => 'branding/acme.png']);

    expect($settings->logoDarkUrl())->toBe($settings->logoUrl())
        ->and($settings->logoUrl())->toContain('branding/acme.png');

    if ($route === 'dashboard') {
        $this->actingAs(User::factory()->create());
    }

    $this->get(route($route))
        ->assertOk()
        ->assertSee('branding/acme.png', false)
        ->assertDontSee('lnx-logo-dark.svg', false);
})->with(['dashboard', 'login']);

it('shows the LikePlatform logo on the home page of the kit', function () {
    config()->set('app.name', 'LNX');

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('alt="LikePlatform"', false)
        ->assertSee(asset(Setting::LIKEPLATFORM_LOGO), false)
        ->assertSee(asset(Setting::LIKEPLATFORM_LOGO_DARK), false);

    expect(public_path(Setting::LIKEPLATFORM_LOGO))->toBeFile()
        ->and(public_path(Setting::LIKEPLATFORM_LOGO_DARK))->toBeFile();
});

it('shows the default bubble on the home page of an app with another name', function () {
    config()->set('app.name', 'Acme');

    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('LikePlatform')
        ->assertSee(asset(Setting::DEFAULT_LOGO), false)
        ->assertSee(asset(Setting::DEFAULT_LOGO_DARK), false);
});

it('shows the uploaded logo instead of LikePlatform on the home page', function (string $column) {
    config()->set('app.name', 'LNX');
    Setting::factory()->create([$column => 'branding/acme.png']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('branding/acme.png', false)
        ->assertDontSee('LikePlatform')
        ->assertDontSee('likeplatform', false);
})->with(['logo_path', 'logo_dark_path']);

it('keeps the like accent swatch color in the build with a static theme block', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toMatch('/@theme static\s*\{[^}]*--color-like-500\s*:/');
});
