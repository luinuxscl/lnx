<?php

use App\Livewire\LocaleSwitcher;
use Illuminate\Notifications\Messages\MailMessage;
use Livewire\Livewire;

it('uses spanish as the default locale', function () {
    expect(config('app.locale'))->toBe('es')
        ->and(config('app.fallback_locale'))->toBe('es')
        ->and(config('app.available_locales'))->toHaveKeys(['es', 'en']);
});

it('translates the home page into spanish by default', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="es">', false)
        ->assertSee('Iniciar sesión');
});

it('stores the selected locale in the session', function () {
    $this->from(route('home'))
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('home'))
        ->assertSessionHas('locale', 'en');
});

it('translates subsequent requests into the selected locale', function () {
    $this->withSession(['locale' => 'en'])
        ->get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="en">', false)
        ->assertSee('Log in');
});

it('falls back to the default locale for unsupported session values', function () {
    $this->withSession(['locale' => 'fr'])
        ->get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="es">', false);
});

it('rejects unsupported locales', function () {
    $this->from(route('home'))
        ->post(route('locale.update'), ['locale' => 'fr'])
        ->assertSessionHasErrors('locale');
});

it('switches the locale through the livewire switcher', function () {
    Livewire::test(LocaleSwitcher::class)
        ->assertSet('locale', 'es')
        ->call('setLocale', 'en')
        ->assertSet('locale', 'en');

    expect(session('locale'))->toBe('en');
});

it('ignores unsupported locales in the livewire switcher', function () {
    Livewire::test(LocaleSwitcher::class)
        ->call('setLocale', 'fr')
        ->assertSet('locale', 'es');

    expect(session('locale'))->toBeNull();
});

it('has json translations for every supported locale', function () {
    foreach (array_keys(config('app.available_locales')) as $locale) {
        expect(file_exists(lang_path("{$locale}.json")))->toBeTrue();
    }
});

it('translates validation messages into spanish', function () {
    expect(__('validation.required', ['attribute' => 'email']))->toBe('El campo email es obligatorio.');
});

it('renders the default mail strings in spanish for a mail with a button', function () {
    app()->setLocale('es');

    $mail = (string) (new MailMessage)
        ->subject('Confirmación de prueba')
        ->line('Esta es una línea de introducción.')
        ->action('Ver la invitación', 'https://example.com/invitation')
        ->line('Esta es una línea de cierre.')
        ->render();

    expect($mail)->toContain('Ver la invitación')
        ->toContain('¡Hola!')
        ->toContain('Saludos,')
        ->toContain('Si tiene problemas para hacer clic en el botón')
        ->toContain('copie y pegue la siguiente URL')
        ->toContain('en su navegador web:')
        ->toContain('Todos los derechos reservados.')
        ->not->toContain('Hello!')
        ->not->toContain('Regards,')
        ->not->toContain("If you're having trouble")
        ->not->toContain('All rights reserved.');

    $errorMail = (string) (new MailMessage)->error()->render();

    expect($errorMail)->toContain('¡Ups!')
        ->not->toContain('Whoops!');
});
