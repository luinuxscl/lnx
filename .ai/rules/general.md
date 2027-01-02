---
paths:
  - '**'
---

# General

## Estrategia Git Flow para ramas
Este repo usa Git Flow: `main` (producción, estable), `develop` (integración), ramas `feature/nombre` para features nuevos (creadas desde `develop`) y ramas `fix/nombre` o `hotfix/nombre` para correcciones (creadas desde `main`). Antes de trabajar en un nuevo feature o corrección, avisar al usuario y crear la rama correspondiente.

## Versión de la app: ritual de release obligatorio
La versión que muestra la app no se edita a mano: la resuelve `App\Support\AppVersion` desde los tags de Git (ver la sección de versión del README de cada repo). Por eso, **cada integración a `main` es un release y exige el ritual completo**; ningún agente debe hacer merge a `main` sin tag ni dar por cerrado un corte sin él:

1. Commit del trabajo en `develop`.
2. Merge `--no-ff` a `main` y tag anotado `vX.Y.Z` sobre `main` (SemVer: patch para fixes, minor para features, major para breaking).
3. Push de `develop`, `main` y el tag.
4. Back-merge de `main` a `develop` y push (sin él el tag no es alcanzable desde `develop` y `git describe` degrada a hash pelado).

El número visible lo refresca `php artisan app:version` (enganchado a `post-autoload-dump`; para verlo al instante: `php artisan app:version`). Si una verificación muestra `0.0.0-dev` o un hash sin tag donde se esperaba un corte, faltó el ritual: completarlo antes de dar por terminado el trabajo.

## Documentación siempre actualizada y prioritaria
La documentación es prioritaria y obligatoria. Antes de dar por terminado un feature o corrección, verificar y actualizar la documentación afectada (README.md, guías en .ai/rules, o docs relevantes). Toda funcionalidad nueva o cambio de comportamiento debe reflejarse en la documentación en el mismo PR o commit, nunca después. Cuando se trabaja en áreas no documentadas del repositorio, proponer crear su documentación.

## Ejecución de pruebas
- **Mientras se trabaja:** ejecutar solo lo afectado, sin paralelo: `php artisan test --compact <archivo>` o `--filter=<nombre>`.
- **Suite completa, antes de entregar:** `php artisan test --compact --parallel --processes=4`. Sin `--processes`, Pest abre un proceso por núcleo físico y tarda más. `composer test` ejecuta lo mismo con Pint y PHPStan, igual que el CI.
- No lanzar dos suites completas a la vez en el mismo equipo, y guardar la salida completa: si algo falla, hace falta saber qué prueba fue.
- Si una preparación costosa se repite en muchas pruebas, reutilizar su resultado dentro del proceso antes que recortar pruebas.
- Un `use` de una clase global en un archivo de pruebas sin namespace (`use InvalidArgumentException;`) impide arrancar en paralelo.

## Cierre de issues de GitHub
Al finalizar un feature o corrección asociado a uno o más issues, revisar sus criterios de aceptación contra la implementación integrada. Cerrar en GitHub cada issue que esté completamente resuelto y dejar abiertos los que tengan trabajo pendiente; no asumir que un merge los cerró automáticamente. Antes de terminar el trabajo, comprobar que los issues resueltos figuren como `CLOSED`.

## Autorización por roles
La autorización usa `spatie/laravel-permission` según el [ADR 0003](../../docs/adr/0003-roles-dinamicos-y-permisos-declarados.md): el código comprueba **permisos** declarados en `PermissionRegistry` (`$user->can(...)`, `can:` en rutas, `can` en el tag `menu`), nunca nombres de rol. El núcleo declara los suyos con la fuente `lnx` (`lnx.view_users`, `lnx.manage_users`, `lnx.invite_users`, `lnx.manage_knowledge`, `lnx.configure_chat`). Solo la consola de root (settings, paquetes, navegación, ayuda, Sam, IA, mantenimiento, actividad) se protege por rol, con `$user->isRoot()` o el middleware `role:root`; `root` omite gates y policies vía `Gate::before`. Los roles de sistema (`App\Enums\Role`: `root`, `admin`) se nombran siempre con el enum; los roles personalizados viven en datos y el código no los nombra. `tests/Feature/AuthorizationArchitectureTest.php` falla si aparece `hasRole`/`hasAnyRole` fuera de su lista permitida. Las credenciales root de desarrollo (`App\Support\DevRootCredentials`) nunca deben llegar a producción: el seeder lo bloquea y la UI muestra un banner mientras sigan activas.

## Paquete de UI compartido (`luinuxscl/lnx-ui`)
Los componentes visuales compartidos viven en el paquete Composer `luinuxscl/lnx-ui` (licencia MIT, repositorio público; ver la regla de vistas para el uso y el override). Para incorporarlo a una app: añade en `composer.json` un repositorio VCS (`https://github.com/luinuxscl/lnx-ui.git`) y `composer require luinuxscl/lnx-ui` (el provider se autodescubre); para desarrollo local en vivo, superpón temporalmente un repositorio `type: path` al clon local del paquete y restáuralo antes de commitear. Añade `@source '../../vendor/luinuxscl/lnx-ui/resources/views';` en `resources/css/app.css`, porque Tailwind 4 no escanea `vendor/`. CI y despliegue no necesitan credenciales: el repositorio es público. Nunca edites archivos dentro de `vendor/`.
El paquete se desarrolla en el clon local indicado en `.ai/rules/local.md`: edita ahí, verifica con `vendor/bin/pest`, publica (commit en `develop`, tag `vX.Y.Z`, merge a `main`, push) y ejecuta `composer update luinuxscl/lnx-ui` en la app. Por defecto, los componentes visuales reutilizables nuevos se crean en el paquete, no en la app (ver la regla de vistas).

## Vault de Obsidian (contexto de proyectos de Luis)

Los proyectos de Luis tienen ficha y decisiones en el vault `luinuxscl/obsidian-vault` (copia local `~/Obsidian Vault`; en el VPS `/root/Obsidian Vault`). Antes de trabajar en un proyecto que tenga ficha en el vault, consulta `~/Obsidian Vault/AGENTS.md` (política) y `Notes/Proyectos/_indice.md` (mapa de proyectos). Al registrar conocimiento duradero, hazlo en el vault siguiendo su política (pull antes de leer, push al terminar, autoría del agente, sin credenciales). Usa la skill `project-vault-onboard` para crear o refrescar la ficha del proyecto.
