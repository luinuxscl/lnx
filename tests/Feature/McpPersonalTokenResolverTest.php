<?php

use App\Actions\IssueMcpToken;
use App\Actions\RevokeMcpToken;
use App\Models\User;
use App\Support\Api\McpPersonalTokenResolver;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;

it('resolves an active token to its user and records the use', function () {
    $user = User::factory()->create();
    $issued = app(IssueMcpToken::class)->handle($user, 'CRM API');

    expect($issued['token']->last_used_at)->toBeNull();

    $resolved = app(McpPersonalTokenResolver::class)->resolve($issued['plain_text']);

    expect($resolved)->toBeInstanceOf(User::class);
    expect($resolved?->is($user))->toBeTrue();
    expect($issued['token']->fresh()->last_used_at)->not->toBeNull();
});

it('returns null for unknown, revoked or expired tokens', function () {
    $user = User::factory()->create();
    $resolver = app(McpPersonalTokenResolver::class);

    $revoked = app(IssueMcpToken::class)->handle($user, 'Revoked');
    app(RevokeMcpToken::class)->handle($user, $revoked['token']);

    $expired = app(IssueMcpToken::class)->handle($user, 'Expired');
    $expired['token']->forceFill(['expires_at' => now()->subMinute()])->save();

    expect($resolver->resolve('lnx_mcp_unknown_token'))->toBeNull();
    expect($resolver->resolve($revoked['plain_text']))->toBeNull();
    expect($resolver->resolve($expired['plain_text']))->toBeNull();
    expect($revoked['token']->fresh()->last_used_at)->toBeNull();
    expect($expired['token']->fresh()->last_used_at)->toBeNull();
});

it('returns null when the user is suspended', function () {
    $user = User::factory()->create();
    $issued = app(IssueMcpToken::class)->handle($user, 'Suspended');

    $user->forceFill(['suspended_at' => now()])->save();

    expect(app(McpPersonalTokenResolver::class)->resolve($issued['plain_text']))->toBeNull();
    expect($issued['token']->fresh()->last_used_at)->toBeNull();
});

it('is bound as the personal token resolver', function () {
    expect(app(PersonalTokenResolver::class))->toBeInstanceOf(McpPersonalTokenResolver::class);
});
