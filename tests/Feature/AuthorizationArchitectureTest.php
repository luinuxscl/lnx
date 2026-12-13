<?php

use Symfony\Component\Finder\Finder;

it('does not use hasRole or hasAnyRole outside the allowed authorization boundaries', function () {
    $allowedFiles = [
        'app/Models/User.php',
        'app/Enums/NavigationAudience.php',
        'app/Enums/KnowledgeAudience.php',
        'app/Livewire/Help/Admin/Index.php',
        'app/Support/Roles/AssignableRoles.php',
        'app/Support/DemoUsers.php',
        // Tag 'roles' del menú: reservado a la consola de root.
        'app/Support/Navigation/MenuResolver.php',
        // Espeja el middleware `role:` de la ruta para decidir qué pestañas ve el actor.
        'app/Support/Navigation/RootViews.php',
    ];

    $allowedPrefixes = [
        'app/Support/Help/',
    ];

    $finder = new Finder;
    $finder->files()->in([
        base_path('app'),
        base_path('resources/views'),
        base_path('routes'),
    ]);

    $violations = [];

    foreach ($finder as $file) {
        $relativePath = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getRealPath());
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);

        if (in_array($relativePath, $allowedFiles, true)) {
            continue;
        }

        $isAllowedPrefix = false;
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($relativePath, $prefix)) {
                $isAllowedPrefix = true;
                break;
            }
        }

        if ($isAllowedPrefix) {
            continue;
        }

        $lines = file($file->getRealPath(), FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            continue;
        }

        foreach ($lines as $index => $line) {
            if (preg_match('/\b(hasRole|hasAnyRole)\s*\(/', $line) === 1) {
                $lineNumber = $index + 1;
                $violations[] = "{$relativePath}:{$lineNumber}: ".trim($line);
            }
        }
    }

    expect($violations)->toBe(
        [],
        "Unexpected hasRole/hasAnyRole usages found:\n".implode("\n", $violations),
    );
});
