<?php

use App\Models\User;
use App\Support\Dashboard\IndicatorRegistry;

it('rejects an empty source', function () {
    app(IndicatorRegistry::class)->register('   ', []);
})->throws(InvalidArgumentException::class);

it('rejects an indicator without a non-empty string key', function () {
    app(IndicatorRegistry::class)->register('test', [
        ['order' => 10, 'resolve' => fn (User $actor): ?array => null],
    ]);
})->throws(InvalidArgumentException::class);

it('rejects an indicator without an integer order', function () {
    app(IndicatorRegistry::class)->register('test', [
        'sample' => ['order' => '10', 'resolve' => fn (User $actor): ?array => null],
    ]);
})->throws(InvalidArgumentException::class);

it('rejects an indicator without a closure resolver', function () {
    app(IndicatorRegistry::class)->register('test', [
        'sample' => ['order' => 10, 'resolve' => 'not-a-closure'],
    ]);
})->throws(InvalidArgumentException::class);

it('rejects a resolver that returns an incomplete payload', function () {
    $registry = new IndicatorRegistry;
    $registry->register('test', [
        'broken' => [
            'order' => 10,
            'resolve' => fn (User $actor): array => ['label' => 'Only label'],
        ],
    ]);

    $registry->resolvedFor(User::factory()->make());
})->throws(InvalidArgumentException::class);

it('replaces the indicators of a source when registered twice', function () {
    $registry = new IndicatorRegistry;
    $actor = User::factory()->make();

    $payload = fn (string $label): array => [
        'label' => $label,
        'value' => '1',
        'description' => 'desc',
        'tone' => 'muted',
        'href' => '/test',
    ];

    $registry->register('test', [
        'first' => ['order' => 10, 'resolve' => fn (User $user): array => $payload('First')],
    ]);

    $registry->register('test', [
        'second' => ['order' => 20, 'resolve' => fn (User $user): array => $payload('Second')],
    ]);

    $keys = array_column($registry->resolvedFor($actor), 'key');

    expect($keys)->toBe(['second']);
});

it('sorts resolved indicators by order and omits resolvers returning null', function () {
    $registry = new IndicatorRegistry;
    $actor = User::factory()->make(['name' => 'Root Actor']);

    $registry->register('pkg', [
        'late' => [
            'order' => 50,
            'resolve' => fn (User $user): array => [
                'label' => 'Late',
                'value' => $user->name,
                'description' => 'late',
                'tone' => 'muted',
                'href' => '/late',
            ],
        ],
        'hidden' => [
            'order' => 15,
            'resolve' => fn (User $user): ?array => null,
        ],
        'early' => [
            'order' => 5,
            'resolve' => fn (User $user): array => [
                'label' => 'Early',
                'value' => '2',
                'description' => 'early',
                'tone' => 'muted',
                'href' => '/early',
            ],
        ],
    ]);

    $resolved = $registry->resolvedFor($actor);

    expect(array_column($resolved, 'key'))->toBe(['early', 'late'])
        ->and($resolved[1]['value'])->toBe('Root Actor');
});
