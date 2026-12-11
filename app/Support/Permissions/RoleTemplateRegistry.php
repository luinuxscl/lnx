<?php

namespace App\Support\Permissions;

use App\Enums\Role as RoleEnum;
use InvalidArgumentException;

/**
 * In-memory registry of role templates declared by installed packages or the app.
 *
 * A provider registers its role templates during boot; `SyncPermissions`
 * materializes them into Spatie roles and keeps them synchronized according to
 * their state (`auto`, `edited`, or `retired`).
 */
class RoleTemplateRegistry
{
    /**
     * Registered role template definitions, keyed by template key.
     *
     * @var array<string, array{key: string, source: string, label: string, description: ?string, permissions: list<string>}>
     */
    private array $templates = [];

    /**
     * Register the role templates declared by a package or the application.
     *
     * @param  array<string, array{label?: string, description?: ?string, permissions?: mixed}>  $templates
     *
     * @throws InvalidArgumentException when a template key or definition is invalid
     */
    public function register(string $source, array $templates): void
    {
        if ($source === '') {
            throw new InvalidArgumentException('The package source must be a non-empty string.');
        }

        foreach ($templates as $key => $definition) {
            if ($key === '') {
                throw new InvalidArgumentException('Role template keys must be non-empty strings.');
            }

            if (in_array($key, [RoleEnum::Root->value, RoleEnum::Admin->value], true)) {
                throw new InvalidArgumentException("Role template key [{$key}] collides with a reserved system role.");
            }

            if (! str_starts_with($key, $source.'.') || strlen($key) <= strlen($source) + 1) {
                throw new InvalidArgumentException(
                    "Role template [{$key}] must be prefixed with the package source [{$source}.]."
                );
            }

            $permissions = $definition['permissions'] ?? null;

            if (! is_array($permissions) || ! array_is_list($permissions)) {
                throw new InvalidArgumentException("Role template [{$key}] permissions must be a list of strings.");
            }

            foreach ($permissions as $permission) {
                if (! is_string($permission) || $permission === '') {
                    throw new InvalidArgumentException("Role template [{$key}] permissions must be a list of non-empty strings.");
                }
            }

            $label = is_string($definition['label'] ?? null) && $definition['label'] !== ''
                ? $definition['label']
                : $key;

            $description = is_string($definition['description'] ?? null) && $definition['description'] !== ''
                ? $definition['description']
                : null;

            /** @var list<string> $normalizedPermissions */
            $normalizedPermissions = array_values(array_unique($permissions));

            $this->templates[$key] = [
                'key' => $key,
                'source' => $source,
                'label' => $label,
                'description' => $description,
                'permissions' => $normalizedPermissions,
            ];
        }
    }

    /**
     * Every registered role template definition, keyed by template key.
     *
     * @return array<string, array{key: string, source: string, label: string, description: ?string, permissions: list<string>}>
     */
    public function all(): array
    {
        return $this->templates;
    }

    /**
     * Retrieve a single registered role template definition by its key.
     *
     * @return array{key: string, source: string, label: string, description: ?string, permissions: list<string>}|null
     */
    public function get(string $key): ?array
    {
        return $this->templates[$key] ?? null;
    }
}
