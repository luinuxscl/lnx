<?php

namespace App\Support\Dashboard;

use App\Models\User;
use Closure;
use InvalidArgumentException;

/**
 * In-memory registry of the operations center indicators declared by packages.
 *
 * Declarations are validated on registration, and registering the same source
 * twice replaces its indicators so a double boot stays idempotent.
 */
class IndicatorRegistry
{
    /**
     * Registered indicators, keyed by source and then by indicator key.
     *
     * @var array<string, array<string, array{order: int, resolve: Closure(User): mixed}>>
     */
    private array $indicators = [];

    /**
     * Declare the indicators a package contributes to the operations center.
     *
     * Each entry is keyed by the indicator key and must declare an integer
     * `order` and a `resolve` `Closure(User): ?array{label: string, value: string, description: string, tone: string, href: string}`.
     *
     * @param  array<array-key, mixed>  $indicators
     *
     * @throws InvalidArgumentException when the source or any indicator declaration is invalid
     */
    public function register(string $source, array $indicators): void
    {
        $source = trim($source);

        if ($source === '') {
            throw new InvalidArgumentException('The indicator source must be a non-empty string.');
        }

        $registered = [];

        foreach ($indicators as $key => $definition) {
            if (! is_string($key) || trim($key) === '') {
                throw new InvalidArgumentException("Each indicator declared by [{$source}] must have a non-empty string key.");
            }

            $key = trim($key);

            if (! is_array($definition)) {
                throw new InvalidArgumentException("The indicator [{$key}] declared by [{$source}] must be an array.");
            }

            if (! array_key_exists('order', $definition) || ! is_int($definition['order'])) {
                throw new InvalidArgumentException("The indicator [{$key}] declared by [{$source}] must declare an integer order.");
            }

            if (! array_key_exists('resolve', $definition) || ! $definition['resolve'] instanceof Closure) {
                throw new InvalidArgumentException("The indicator [{$key}] declared by [{$source}] must declare a Closure resolver.");
            }

            $registered[$key] = [
                'order' => $definition['order'],
                'resolve' => $definition['resolve'],
            ];
        }

        $this->indicators[$source] = $registered;
    }

    /**
     * Resolve all registered indicators for the given actor, omitting nulls and sorting by order.
     *
     * @return list<array{key: string, order: int, label: string, value: string, description: string, tone: string, href: string}>
     *
     * @throws InvalidArgumentException when a resolver returns an invalid indicator payload
     */
    public function resolvedFor(User $actor): array
    {
        $resolved = [];

        foreach ($this->indicators as $source => $indicators) {
            foreach ($indicators as $key => $definition) {
                $payload = ($definition['resolve'])($actor);

                if ($payload === null) {
                    continue;
                }

                if (! is_array($payload)) {
                    throw new InvalidArgumentException("The indicator [{$key}] declared by [{$source}] must resolve to an array or null.");
                }

                foreach (['label', 'value', 'description', 'tone', 'href'] as $field) {
                    if (! array_key_exists($field, $payload) || ! is_string($payload[$field])) {
                        throw new InvalidArgumentException("The indicator [{$key}] declared by [{$source}] must resolve with a string [{$field}].");
                    }
                }

                $resolved[] = [
                    'key' => $key,
                    'order' => $definition['order'],
                    'label' => $payload['label'],
                    'value' => $payload['value'],
                    'description' => $payload['description'],
                    'tone' => $payload['tone'],
                    'href' => $payload['href'],
                ];
            }
        }

        usort($resolved, static fn (array $left, array $right): int => [$left['order'], $left['key']] <=> [$right['order'], $right['key']]);

        return $resolved;
    }
}
