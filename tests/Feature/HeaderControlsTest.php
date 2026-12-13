<?php

use App\Models\User;

it('keeps the language control out of the app header but restores the theme toggle for development', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="locale-switcher"', false)
        ->assertSee('data-test="theme-toggle"', false);
});

it('keeps the language and color scheme controls in the appearance settings', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('appearance.edit'))
        ->assertOk()
        ->assertSee(__('Language'))
        ->assertSee(__('Color scheme'));
});

it('renders help as a plain button that links to the help center without a dropdown', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="help-button"', false)
        ->getContent();

    expect($html)->toContain('href="'.route('help.index').'"');

    $document = new DOMDocument;
    @$document->loadHTML($html);
    $xpath = new DOMXPath($document);
    $helpButton = $xpath->query('//*[@data-test="help-button"]')->item(0);

    expect($helpButton)->not->toBeNull()
        ->and($helpButton->nodeName)->toBe('a')
        ->and($helpButton->getAttribute('href'))->toBe(route('help.index'));

    $headerHtml = (string) $document->saveHTML($helpButton->parentNode);

    expect($headerHtml)->not->toContain(route('help.index', ['tab' => 'faq']))
        ->not->toContain(route('support.index', ['mine' => 1]));
});
