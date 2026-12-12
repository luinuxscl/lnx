# lnx-core, entrega 1 (el marco) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. En este proyecto la ejecución se delega con la skill `delegar` (un brief por tarea) y Claude revisa cada diff.

**Goal:** Paquete `luinuxscl/lnx-core` dueño del header, el menú, los layouts y el gestor de navegación, adoptado por `lnx`, `like-innovacion` y `crm-app`, que borran su copia.

**Architecture:** El código se mueve desde el kit con un script repetible (`bin/adopt.php`) que borra la copia local y reescribe los `use`; el mismo script sirve para el kit y para cada app. El paquete no conoce clases `App\`: la app implementa dos contratos, escucha un evento y registra sus piezas en `ShellRegistry`. Las vistas del paquete son de reserva: si la app tiene un archivo con el mismo nombre, gana el suyo y debe estar declarado.

**Tech Stack:** Laravel 13, PHP 8.5, Livewire 4, Flux UI + lnx-ui, Pest, Pint, Larastan nivel 7, SQLite y PostgreSQL 17.

**Spec:** `docs/superpowers/specs/2026-12-12-lnx-core-design.md` (aprobado el 2026-12-12). Cubre §5, §6 y §7. Las entregas de §8 tendrán plan propio.

## Global Constraints

- Repo público `luinuxscl/lnx-core` en `~/Code/lnx-core`, licencia **MIT**, ramas `main` y `develop`, PR a `develop`.
- Espacio de nombres `Luinuxscl\LnxCore\`; provider autodescubierto `Luinuxscl\LnxCore\LnxCoreServiceProvider`; clave de config `lnx-core`.
- `require`: `php ^8.3`, `illuminate/support ^13.0`, `livewire/livewire ^4.1`, `livewire/flux ^2.20`, `spatie/laravel-permission ^8.3`, `luinuxscl/lnx-ui ^1.42`. No requiere `lnx-sam`: el panel de Sam lo registra la app.
- **Cero referencias a `App\`** en `src/`, `resources/`, `database/` y `config/` del paquete. Una prueba lo comprueba.
- Los módulos no cambian: `->menu([...])` y `layouts.app` siguen funcionando con el mismo contrato.
- Las migraciones conservan su **nombre de archivo exacto**.
- Se conservan nombres de ruta, de comando (`navigation:sync`), de tablas, claves de traducción y atributos `data-test` y `data-nav-*`.
- Textos en español e inglés. Cada tarea del paquete termina con `composer test` en verde y un commit.
- El ejecutor no crea repositorios, no publica versiones, no despliega y no toca bases fuera de su worktree. Eso lo hace Claude; desplegar requiere además el visto bueno de Luis.

## Review Focus

1. **App con caché de rutas y vistas** (`php artisan optimize`, como en producción): la macro `->menu`, los layouts del paquete y los puntos de extensión deben funcionar igual. Prueba en Task 4.
2. **Instalación nueva y existente:** la misma migración no puede correr dos veces ni faltar; `migrate:fresh` y `migrate` sobre una base ya migrada deben dar el mismo esquema. Prueba en Task 2.
3. **Contribución que falla o no es visible:** una no visible no ejecuta consultas ni deja hueco; una clave repetida avisa al arrancar, no al pintar. Prueba en Task 1.
4. **Menú personalizado por root antes de adoptar:** grupos movidos, ocultos y enlaces propios se conservan exactamente. Prueba en Task 2 y comparación en Tasks 6 y 7.
5. **Páginas sin sesión** (login, invitación, error): el layout de acceso y `head` no pueden asumir usuario ni `$site`. Prueba en Task 4.

## Estructura del paquete

| Ruta | Responsabilidad |
|---|---|
| `src/Contracts/{ShellUser,SiteIdentity}.php` | Lo que la app debe ofrecer |
| `src/Shell/{ShellSlot,ShellContribution,ShellRegistry}.php` | Puntos de extensión |
| `src/Navigation/**` | Menú: resolver, catálogo, caché, sync, layout de root, modelos, enums |
| `src/Livewire/Navigation/Index.php` | Gestor de menú |
| `src/Events/NavigationChanged.php` | Aviso para la actividad administrativa |
| `src/Console/{NavigationSyncCommand,OverridesCommand}.php` | Comandos |
| `resources/views/{layouts,partials,components,livewire}/**` | Vistas, con los nombres actuales |
| `bin/{test-host.sh,adopt.php}` | Pruebas en el kit y adopción |

---

### Task 0: Repositorio, host de pruebas y contratos

**Files:**
- Create: `composer.json`, `LICENSE`, `README.md`, `CHANGELOG.md`, `pint.json`, `bin/test-host.sh`, `.github/workflows/tests.yml`, `config/lnx-core.php`, `src/LnxCoreServiceProvider.php`, `src/Contracts/ShellUser.php`, `src/Contracts/SiteIdentity.php`, `src/Navigation/NavigationAudience.php`
- Test: `tests/Feature/PackageTest.php`

**Interfaces:**
- Produces:
  - `interface ShellUser { public function isRoot(): bool; public function navigationAudience(): NavigationAudience; }`
  - `interface SiteIdentity { title(): string; tagline(): ?string; description(): ?string; footer(): ?string; logoUrl(): ?string; logoDarkUrl(): ?string; faviconUrl(): ?string; appleTouchIconUrl(): ?string; accentTheme(): string; analyticsId(): ?string; }`
  - `enum NavigationAudience: string { Root='root'; Admin='admin'; User='user' }` con `label()`, sin `forUser()`
  - `config('lnx-core')`: `overrides` (`[]`), `footer.credits` (`true`)
  - `composer test [-- args de pest]`, con host en `${LNX_CORE_HOST_DIR:-$HOME/.cache/lnx-core-host}` y `LNX_REF` (por defecto `develop`; desde Task 2, `feat/lnx-core`)

- [ ] **Step 1:** Claude crea el repositorio público, lo clona y crea `develop`.
- [ ] **Step 2:** Copiar el esqueleto de `~/Code/lnx-webhooks` y adaptar nombres, incluida la matriz SQLite/PostgreSQL. `test-host.sh` debe actualizar el checkout del host cuando `LNX_REF` avance (`git fetch` y `reset --hard` dentro de `~/.cache/lnx-core-host`).
- [ ] **Step 3: Pruebas que fallan** en `PackageTest.php`:

```php
it('publishes its defaults', function () {
    expect(config('lnx-core.overrides'))->toBe([])
        ->and(config('lnx-core.footer.credits'))->toBeTrue();
});

it('never references the host namespace', function () {
    $root = dirname((new ReflectionClass(LnxCoreServiceProvider::class))->getFileName(), 2);
    $hits = collect(['src', 'resources', 'database', 'config'])
        ->filter(fn ($dir) => is_dir("$root/$dir"))
        ->flatMap(fn ($dir) => File::allFiles("$root/$dir"))
        ->filter(fn ($file) => preg_match('/\\\\?\bApp\\\\/', $file->getContents()) === 1)
        ->map->getRelativePathname()->values()->all();
    expect($hits)->toBe([]);
});
```

- [ ] **Step 4:** `composer test` → FAIL. Implementar provider, contratos y enum. → PASS.
- [ ] **Step 5:** Commit `chore: esqueleto de lnx-core y contratos con la app`.

### Task 1: Puntos de extensión

**Files:**
- Create: `src/Shell/ShellSlot.php`, `src/Shell/ShellContribution.php`, `src/Shell/ShellRegistry.php`, `resources/views/components/shell-slot.blade.php`
- Test: `tests/Feature/ShellRegistryTest.php`

**Interfaces:**
- Produces:
  - `enum ShellSlot: string { HeaderStart='header.start'; HeaderActions='header.actions'; MobileActions='mobile.actions'; UserMenu='user.menu'; ContentBefore='content.before'; BodyEnd='body.end' }`
  - `ShellRegistry::add(ShellSlot $slot, string $key, ?string $view = null, string|Closure|null $livewire = null, int $order = 100, ?Closure $visible = null): void` — exactamente uno de `view` o `livewire`; `livewire` como Closure resuelve el nombre al pintar y `null` omite la pieza (lo necesita Sam)
  - `ShellRegistry::for(ShellSlot $slot, ?ShellUser $user): list<ShellContribution>`
  - `<x-lnx-core::shell-slot :slot-name="ShellSlot::HeaderActions" placement="desktop" />`; la vista recibe `$placement` (`desktop` o `mobile`)

- [ ] **Step 1: Pruebas que fallan:**
  - `it('orders contributions by order and then key')` — `b`(10), `a`(10), `c`(5) → `['c','a','b']`.
  - `it('rejects a repeated key in the same slot')` — la segunda `add` lanza `InvalidArgumentException`; la misma clave en otro punto se admite.
  - `it('requires exactly one of view or livewire')` — ninguno o ambos lanzan `InvalidArgumentException`.
  - `it('does not render nor query for a hidden contribution')` — `visible: fn () => false` con una vista que consulta `users`: `DB::getQueryLog()` vacío y salida sin contenido. *(Review Focus 3)*
  - `it('skips a livewire contribution that resolves to null')`.
  - `it('passes the placement to the view')` — `desktop` y `mobile`.
- [ ] **Step 2:** `composer test -- --filter=ShellRegistry` → FAIL. Implementar (singleton registrado en `register()`). → PASS.
- [ ] **Step 3:** Commit `feat: puntos de extensión del marco`.

### Task 2: Navegación y script de adopción

Se trabaja en dos repos: el paquete recibe el código y el kit, en la rama `feat/lnx-core`, pierde su copia.

**Files:**
- Create (paquete): `bin/adopt.php`, `bin/moved.php`, `src/Navigation/**`, `src/Livewire/Navigation/Index.php`, `src/Events/NavigationChanged.php`, `src/Console/NavigationSyncCommand.php`, `resources/views/livewire/navigation/index.blade.php`, `config/navigation.php`, `lang/{es,en}.json`, `database/migrations/*`, `database/factories/*`
- Modify (kit): `app/Models/User.php`, `app/Models/Setting.php`, `app/Actions/RecordAdministrativeActivity.php`, `app/Providers/AppServiceProvider.php`, `bootstrap/providers.php`, `composer.json`
- Test: mover al paquete `Navigation{Admin,Autopublish,Icon,Menu,Region}Test`, `RootMenuLayoutTest`, `RootViewsTest` y `SidebarMenuTest`; crear `AdoptionTest.php`

**Interfaces:**
- Consumes: contratos de Task 0.
- Produces:
  - `bin/moved.php` devuelve `['classes' => [App\X => Luinuxscl\LnxCore\Y], 'files' => [rutas que la app borra]]`
  - `php vendor/luinuxscl/lnx-core/bin/adopt.php <ruta-app> [--dry-run]`: reescribe las clases en `app`, `database`, `routes`, `config`, `resources` y `tests`; borra los archivos de `files` **solo si son iguales a la versión del kit `8db8db3`**, cuyos hashes guarda `moved.php`, y lista los distintos sin borrarlos. La migración `add_display` admite además el hash de `crm-app`. Las migraciones de menú que son solo de `crm-app` no están en la lista y se quedan allí. Repetirlo no cambia nada.
  - Clases: `App\Support\Navigation\*`, `App\Enums\Navigation*`, `App\Actions\{NavigationSync,ApplyRootMenuLayout}` y `App\Rules\ExistsNavigationIcon` → `Luinuxscl\LnxCore\Navigation\*`; `App\Models\Navigation*` → `Luinuxscl\LnxCore\Navigation\Models\*`; `App\Livewire\Navigation\Index` → `Luinuxscl\LnxCore\Livewire\Navigation\Index`
  - `NavigationChanged(string $action, Model $resource, array $before, array $after, ?Authenticatable $actor)`; `$action` es el valor actual de `AdministrativeAction` (p. ej. `navigation_group_updated`)

- [ ] **Step 1: Pruebas que fallan** en `AdoptionTest.php`, sobre un directorio temporal:
  - `it('rewrites imports and deletes untouched copies')`.
  - `it('keeps and reports a copy the app changed')` — el archivo modificado sigue y aparece en la salida; código de salida 2.
  - `it('is idempotent')` — la segunda ejecución no modifica archivos.
  - `it('keeps the migration file names')` — los seis nombres existen en el paquete: las cinco `navigation` del kit y `2026_11_01_000000_add_display_to_navigation_groups.php`.
- [ ] **Step 2:** Mover el código y escribir el script. Las migraciones usan SQL propio y `NavigationCache` del paquete. El CRM de la migración `display` sale de ella: `crm-app` ya lo aplica en su seeder.
- [ ] **Step 3:** En el kit: ejecutar `adopt.php`; `User implements ShellUser` (`navigationAudience()` con la lógica actual de `forUser`); `Setting implements SiteIdentity` (`analyticsId()` devuelve `analytics_id`); un listener de `NavigationChanged` llama a `RecordAdministrativeActivity` con `AdministrativeAction::from($event->action)`. Quitar `NavigationServiceProvider`: la macro la registra el paquete en `register()`.
- [ ] **Step 4: Pruebas nuevas del paquete:**
  - `it('gives the same schema on a fresh and on an already migrated database')` — comparar columnas de las tres tablas. *(Review Focus 2)*
  - `it('keeps a root customized menu untouched after adopting')` — grupo movido, ítem oculto y enlace propio; el árbol de `MenuResolver` es idéntico antes y después de `NavigationSeeder` + `navigation:sync`. *(Review Focus 4)*
  - `it('stores navigation changes as before')` — `resource_type` es `navigation_group` y `actor_id` es root.
- [ ] **Step 5:** `composer test` en el paquete y `php artisan test --compact` en el kit → PASS. El kit usa el paquete por repositorio `path` solo en local; en la rama queda `dev-develop` por VCS.
- [ ] **Step 6:** Commits `feat: navegación en lnx-core y script de adopción` (paquete) y `refactor: la navegación pasa a lnx-core` (kit).

### Task 3: Mejoras del menú que suben de crm-app

**Files:**
- Create: `src/Navigation/NavigationGroupDisplay.php`
- Modify: `src/Navigation/{MenuResolver,NavigationCatalog,NavigationSync,NavigationCache,RootMenuLayout}.php`, `src/Navigation/Models/NavigationGroup.php`, `src/Livewire/Navigation/Index.php` y su vista
- Test: traer de `~/Code/crm-app/tests/Feature` `NavigationActiveStateTest`, `NavigationGroupDisplayTest` y los casos propios de `RootMenuLayoutTest`

**Interfaces:**
- Produces: `NavigationGroupDisplay { Expandable='expandable'; Section='section' }` con `fromValue(?string): self` (por defecto `Expandable`); cada grupo resuelto trae `display` y `expandable`; la etiqueta de ruta admite `group_display`; `NavigationCache::STRUCTURE_VERSION = 4`.

- [ ] **Step 1:** Llevar las pruebas y sustituir el grupo CRM por uno de prueba (`Billing`): el paquete no conoce `crm`. Añadir `it('keeps groups expandable by default')`. → FAIL.
- [ ] **Step 2:** Portar el código desde `crm-app` `develop`, con las cuatro listas antiguas de `RootMenuLayout`. → PASS.
- [ ] **Step 3:** Commit `feat: grupos como sección y resaltado de la página activa`.

### Task 4: Layouts, vistas de reserva y excepciones declaradas

**Files:**
- Create (paquete): `resources/views/layouts/**`, `resources/views/partials/{head,navigation-sidebar,navigation-sidebar-item,navigation-sidebar-heading}.blade.php`, `resources/views/components/{root-view,app-logo}.blade.php`, `src/Console/OverridesCommand.php`
- Create (kit): `app/Providers/ShellServiceProvider.php`, `resources/views/shell/{help,bell,dev-credentials,sam-trigger,user-menu}.blade.php`
- Modify (kit): `resources/css/app.css` (`@source '../../vendor/luinuxscl/lnx-core/resources/views';`), `composer.json` (`ci:check` añade `@php artisan lnx:overrides --check`)
- Test: `tests/Feature/{LayoutResolutionTest,ShellLayoutTest,OverridesCommandTest}.php`

**Interfaces:**
- Consumes: `ShellRegistry` y `<x-lnx-core::shell-slot>` de Task 1.
- Produces: `php artisan lnx:overrides [--check]`; `config('lnx-core.overrides')` es `['layouts/app.blade.php' => 'motivo']`. El kit registra `lnx.dev-credentials` (10), `lnx.help` (30), `lnx.bell` (40), `lnx.sam` (90), `lnx.user-menu`, y en `BodyEnd` `lnx.support-panel` (10) y `lnx.sam-surface` (20).

- [ ] **Step 1: Pruebas que fallan:**
  - `LayoutResolutionTest`: las tres formas (`layouts.app`, `layouts::app`, `<x-layouts::app>`) usan la vista del paquete; con un archivo en la app, las tres usan la de la app. **Va primero:** si `<x-layouts::x>` no diera prioridad a la app, se registra la ruta de componentes del paquete después de las de Livewire (`$this->app->booted`).
  - `ShellLayoutTest`:
    - `it('renders a contribution in every slot')`, en escritorio y móvil.
    - `it('hides the footer credits when disabled')` — `footer.credits = false` quita «Coded with» y conserva la versión.
    - `it('renders the auth layout without user nor site')`. *(Review Focus 5)*
    - `it('works with cached routes, config and views')` — `optimize`, `GET /dashboard` como root da 200 con menú y campana; `optimize:clear` en `finally`. *(Review Focus 1)*
  - `OverridesCommandTest`: sin excepciones sale 0; sin declarar sale 1 y nombra el archivo; declarada sale 0; declarada e inexistente sale 1; motivo vacío sale 1.
- [ ] **Step 2:** Mover las vistas, sustituir las piezas ajenas por puntos de extensión y añadir a `head` los estilos de «reducir movimiento». `head` usa `SiteIdentity` y valores por defecto propios.
- [ ] **Step 3:** En el kit: `ShellServiceProvider`, borrar las vistas con `adopt.php` y `npm run build`.
- [ ] **Step 4:** Suites del paquete y del kit, Pint, PHPStan y `lnx:overrides --check` → PASS. Claude compara capturas del kit antes y después como root, admin y usuario: claro, oscuro, 390 px y menú colapsado.
- [ ] **Step 5:** Commits `feat: layouts con puntos de extensión` y `refactor: el marco pasa a lnx-core`.

### Task 5: Versión 0.1.0 y kit

**Files:**
- Modify (paquete): `README.md`, `CHANGELOG.md`
- Modify (kit): `composer.json`, `composer.lock`, `docs/UPGRADE.md`, `CHANGELOG.md`, `CONTRATO-MODULO.md`, `.ai/rules/general.md`, `.ai/kit-manifest.json`, `scripts/new-project.sh` si nombra archivos movidos

- [ ] **Step 1:** README del paquete: contratos, puntos de extensión, excepciones y cómo publicar. Regla en `.ai/rules/general.md`: «Lo que pertenece a la base se cambia en `luinuxscl/lnx-core`, nunca solo en una app. Una excepción se declara en `config/lnx-core.php` con su motivo».
- [ ] **Step 2:** `docs/UPGRADE.md`: requerir el paquete, `adopt.php`, contratos, listener, `ShellServiceProvider`, `@source`, `lnx:overrides --check` y `migrate`.
- [ ] **Step 3:** Claude fusiona el paquete, etiqueta **v0.1.0**, cambia el kit a `^0.1` y fusiona su PR con el CI en verde.
- [ ] **Step 4:** Crear una app de prueba con `scripts/new-project.sh` en un directorio temporal; `migrate --seed`, suite completa y `/dashboard` → correctos.

### Task 6: Adopción en like-innovacion

**Files:**
- Modify: los de la guía de `UPGRADE.md`, más `.github/dependabot.yml`

- [ ] **Step 1:** Antes de tocar nada, sobre una **copia** de la base local, guardar en JSON el resultado de `MenuResolver::resolve()` para root, admin y un usuario, y las capturas.
- [ ] **Step 2:** Seguir `UPGRADE.md`. La diferencia de `NavigationSeeder` (Soporte en el menú de `admin`) se conserva: ese archivo sigue en la app.
- [ ] **Step 3:** Repetir el JSON sobre la copia migrada. Debe ser **igual**, salvo las claves nuevas `display` y `expandable` y los ítems activos por Task 3. Cualquier otra diferencia detiene la tarea.
- [ ] **Step 4:** `dependabot.yml`: ecosistema `composer` diario, con grupo `lnx` (`luinuxscl/lnx-*`), sin espera para esos paquetes, y `ignore` para `luinuxscl/billing` y `luinuxscl/catalog` (fijados a `dev-develop`). Al acceder a repos privados, Claude comprueba que Dependabot tenga su credencial; si falta, la pide Luis en GitHub.
- [ ] **Step 5:** Suite completa, Pint, PHPStan, build y `lnx:overrides --check` → PASS. PR y fusión en `develop`. No se despliega.

### Task 7: Adopción en crm-app

**Files:**
- Create: `app/Providers/ShellServiceProvider.php`, `resources/views/shell/{search-trigger,demo-trigger}.blade.php`
- Modify: los de `UPGRADE.md`, `config/lnx-core.php`, `.github/dependabot.yml`
- Test: `tests/Feature/ShellContributionsTest.php`

- [ ] **Step 1:** Instantánea del menú y capturas, como en Task 6.
- [ ] **Step 2: Pruebas que fallan:** el buscador aparece en `HeaderStart` y `MobileActions`, con `global-search` en `BodyEnd`; el botón y el aviso de demo, solo con `demo.enabled`; el pie no muestra «Coded with».
- [ ] **Step 3:** Seguir `UPGRADE.md`. Las copias que `adopt.php` reporta como modificadas se borran tras comprobar que su diferencia está en Task 3, en un punto de extensión o en `footer.credits = false`. Objetivo: `overrides` vacío; si queda alguna, va declarada y en el PR.
- [ ] **Step 4:** Comparar menú y capturas. Suites de la app, de `crm` y de `sam` → PASS. PR y fusión en `develop`. No se despliega.

### Task 8: Prueba de que un cambio llega a todas

- [ ] **Step 1:** Publicar `v0.1.1` con un cambio pequeño y real del header (`data-test="app-header"` en el contenedor) y su prueba.
- [ ] **Step 2:** En las tres, sin tocar otros archivos, `composer update luinuxscl/lnx-core` deja el atributo en el HTML. Comprobar que Dependabot propone la actualización en las dos apps; si no abre el PR en 24 h, revisar su registro.
- [ ] **Step 3:** Marcar los criterios de la issue #99 y cerrarla; actualizar `ROADMAP.md` y el vault.
- [ ] **Step 4:** Preguntar a Luis por el despliegue de las dos apps.
