<?php

use App\Ai\Agents\TextAssistantAgent;
use App\Ai\TextAssistant;

function configureEmailAssistant(): void
{
    config()->set('lnx_ai.enabled', true);
    config()->set('lnx_ai.provider', 'openrouter');
    config()->set('lnx_ai.default_model', 'test/model');
    config()->set('lnx_ai.allowed_models', ['test/model' => ['tools' => false, 'structured' => false, 'streaming' => true, 'context' => 128000]]);
    config()->set('ai.providers.openrouter.key', 'test-key');
}

it('keeps the email actions out of the generic action list', function () {
    $assistant = app(TextAssistant::class);

    expect($assistant->actions())->not->toContain('email_rewrite')
        ->and($assistant->emailActions())->toBe(TextAssistant::EMAIL_ACTIONS);
});

it('runs every email action and keeps the merge tags rule in the prompt', function (string $action) {
    configureEmailAssistant();
    TextAssistantAgent::fake(['Resultado']);

    $result = app(TextAssistant::class)->run('Hola {{contact.first_name|amigo}}, te escribo por la propuesta.', $action, null);

    expect($result['status'])->toBe('success')
        ->and($result['text'])->toBe('Resultado');

    TextAssistantAgent::assertPrompted(
        fn ($prompt): bool => str_contains($prompt->prompt, '{{contact.first_name|amigo}}')
            && str_contains($prompt->prompt, '<text>')
    );
})->with(TextAssistant::EMAIL_ACTIONS);

it('tells the model to preserve placeholders when rewriting an email', function () {
    configureEmailAssistant();
    TextAssistantAgent::fake(['Resultado']);

    app(TextAssistant::class)->run('Hola', 'email_formal', null);

    TextAssistantAgent::assertPrompted(
        fn ($prompt): bool => str_contains($prompt->prompt, 'placeholder exactly as written')
    );
});

it('still rejects unknown actions', function () {
    app(TextAssistant::class)->run('Hola', 'email_hack', null);
})->throws(InvalidArgumentException::class);
