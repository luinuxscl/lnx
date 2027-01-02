# lnx — base de desarrollo para Laravel

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="public/branding/likeplatform-dark.svg">
  <img src="public/branding/likeplatform.svg" alt="LikePlatform" width="320">
</picture>

[![Tests](https://github.com/luinuxscl/lnx/actions/workflows/tests.yml/badge.svg)](https://github.com/luinuxscl/lnx/actions/workflows/tests.yml)
[![Licencia: MIT](https://img.shields.io/badge/licencia-MIT-blue.svg)](LICENSE)

Base de desarrollo construida sobre el **starter kit oficial de Laravel (Livewire)**, pensada para
levantar aplicaciones completas y montar módulos de producto encima. Incluye autenticación
(Fortify + Passkeys + 2FA), permisos por rol, navegación gestionada, theming, APIs, MCP de lectura,
IA con cuotas y consumo, y despliegue de fábrica.

Es el **kit** de [LikePlatform](https://likeplatform.cl): la base con la que se construyen las
aplicaciones y, sobre ellas, los módulos de producto.

> **El kit es MIT. El producto es AGPL.**
> Este repositorio es el kit: puedes usarlo, modificarlo y construir sobre él —incluso de forma
> comercial— sin obligación de publicar tu aplicación. Los productos y módulos que viven encima
> (el módulo CRM y su cáscara, y el agente del producto) se publican aparte bajo
> AGPL-3.0-or-later. Las contribuciones externas requieren CLA.

Mantenido por [LIKE](https://like.cl).

## Stack

| Capa          | Tecnología                                             |
|---------------|--------------------------------------------------------|
| Framework     | Laravel 13 (PHP 8.5)                                   |
| Frontend      | Livewire 4 + Alpine.js + Tailwind CSS 4                |
| UI            | Flux UI (free edition) + Heroicons                     |
| AUTH          | Laravel Fortify (login, 2FA, registro, verificación)   |
| Passkeys      | Laravel Passkeys (soporte WebAuthn)                    |
| Autorización  | Spatie Laravel Permission (roles `root` y `admin`)     |
| Tests         | Pest                                                  |
| Base de datos  | SQLite por defecto                                     |
| Idiomas       | Español (por defecto) + Inglés                         |

## Nuevo proyecto desde el kit

Para crear un proyecto nuevo basado en este kit (carpeta propia, git limpio, identidad sustituida y app lista):

```bash
./scripts/new-project.sh <nombre> <dominio> [--app-name "Nombre Visible"] \
    [--github-owner OWNER] [--target RUTA] [--skip-setup]
```

Ejemplo:

```bash
./scripts/new-project.sh rukatv-admin admin.rukatv.cl --app-name "Ruka TV Admin"
```

El script copia solo los archivos versionados (`git archive`), inicializa `main`/`develop`, sustituye `APP_NAME`, `APP_URL`, remitente de correo, `composer.json`, README y los enlaces al repositorio, deja el workflow de publicación (`.github/workflows/publish.yml`, a partir de `templates/docker-publish.yml`) con la identidad de la app ya resuelta, y ejecuta la instalación local. Al terminar, imprime los pasos para crear el repo en GitHub y desplegar en Coolify (build en GitHub Actions → GHCR → Coolify hace pull; receta completa en [`DEPLOY.md`](DEPLOY.md)). La imagen base compartida y su workflow (`docker/base/`, `.github/workflows/base-image.yml`) son del kit y **no** se copian a la app.

El kit es además un **GitHub Template**: también puedes crear el proyecto con `gh repo create <owner>/<nombre> --template luinuxscl/lnx --private`, aunque el script aporta la sustitución de identidad y el setup.

El despliegue de referencia (Coolify + PostgreSQL + `Dockerfile`) usa:

- Imagen `serversideup/php:8.5-fpm-nginx`, puerto `8080`, healthcheck `/up`.
- `AUTORUN_ENABLED=true` con migraciones, seed y `storage:link` al arrancar.
- `trustProxies(at: '*')` en `bootstrap/app.php` para detectar HTTPS tras Traefik.
- El usuario de prueba del `DatabaseSeeder` solo se crea fuera de producción.

## Versionado de lnx (SemVer)

lnx publica releases con etiquetas anotadas `vX.Y.Z` sobre `main`. La versión vigente del kit se declara en `.ai/kit-manifest.json` como `lnx_version` y `scripts/new-project.sh` la copia a cada proyecto derivado; el campo `kit_version` sigue versionando únicamente el kit para agentes (`.ai/CHANGELOG.md`). El historial de releases del kit completo vive en [`CHANGELOG.md`](CHANGELOG.md).

Criterio de salto:

- **MAJOR:** cambios que obligan a migrar un proyecto derivado (salto de versión del stack, renombrado o eliminación de APIs, comandos o patrones del kit).
- **MINOR:** funcionalidad nueva retrocompatible (pantallas, componentes, scripts, skills, comportamiento nuevo por defecto).
- **PATCH:** correcciones y documentación sin cambios de comportamiento.

### Saber si un proyecto derivado está al día

Con un clon local de lnx actualizado (`<ruta-lnx>`):

```bash
python3 scripts/update-agent-kit.py --source-kit <ruta-lnx> --check-version
```

Si el proyecto aún no tiene esta versión de `scripts/update-agent-kit.py` (porque viene de una release anterior), ejecuta el del clon de lnx indicando el proyecto:

```bash
python3 <ruta-lnx>/scripts/update-agent-kit.py --root <ruta-app> --source-kit <ruta-lnx> --check-version
```

Compara el `lnx_version` del proyecto con el del clon, imprime el estado y devuelve código 1 si el proyecto está desactualizado o no registra versión (útil en CI). Alternativa manual:

```bash
python3 -c 'import json;print(json.load(open(".ai/kit-manifest.json"))["lnx_version"])'
git -C <ruta-lnx> describe --tags --abbrev=0
```

Un proyecto sin `lnx_version` es anterior a este esquema y se considera desactualizado. Al adoptar una release del kit, actualiza `lnx_version` en su manifiesto.

### Publicar una release

1. Decide el salto según los cambios y actualiza `lnx_version` en `.ai/kit-manifest.json` (y `updated_at`).
2. Añade la entrada correspondiente en `CHANGELOG.md` (y en `.ai/CHANGELOG.md` si cambió el kit para agentes).
3. Comprueba que manifiesto y changelog coinciden con la versión: `python3 scripts/check-release-version.py vX.Y.Z`. El workflow `release-check` repite la comprobación al subir el tag.
4. Commitea en `develop`, mergea `--no-ff` a `main` y publica: `git tag -a vX.Y.Z -m "lnx vX.Y.Z"`, `git push origin main`, `git push origin vX.Y.Z`.

### Actualizar un proyecto derivado

Una release puede exigir cambios que el proyecto derivado aplica a mano en su
propia aplicación. Viven en [`docs/UPGRADE.md`](docs/UPGRADE.md), una entrada por
release, con el orden de los pasos y la verificación que la cierra. El kit para
agentes se actualiza con `scripts/update-agent-kit.py`; el código de la
aplicación, no.

## Identidad y valores por defecto

lnx define su identidad por defecto en capas, de modo que una instalación nueva se ve como LNX sin configurar nada:

| Valor | Por defecto | Origen |
|---|---|---|
| Nombre de la app | `LNX` | `APP_NAME` (`config('app.name')`) |
| Lema | `Base de desarrollo Laravel` | `APP_TAGLINE` (`config('app.tagline')`) |
| Texto del footer | `Hecho por LIKE` | `APP_FOOTER_TEXT` (`config('app.footer_text')`) |
| Versión | `0.0.0-dev` hasta resolver Git | tags Git vía `app:version`; escape hatch `APP_VERSION` |
| Zona horaria | `America/Santiago` | `APP_TIMEZONE` (`config('app.timezone')`) |
| Idioma | Español (`es`); inglés (`en`) disponible | `APP_LOCALE` / `APP_FALLBACK_LOCALE` |
| Logo | `public/branding/lnx-logo.png` | `App\Models\Setting::DEFAULT_LOGO` |
| Logo en modo oscuro | `public/branding/lnx-logo-dark.svg` | `Setting::DEFAULT_LOGO_DARK` |
| Logo de la portada (con `APP_NAME=LNX` y sin logo subido) | `public/branding/likeplatform.svg` / `likeplatform-dark.svg` | `Setting::LIKEPLATFORM_LOGO` / `Setting::LIKEPLATFORM_LOGO_DARK` |
| Favicon / Apple touch icon | `public/favicon.png` / `public/apple-touch-icon.png` | `Setting::DEFAULT_FAVICON` / `Setting::DEFAULT_APPLE_TOUCH_ICON` |

- La fila de `settings` **sobrescribe** estos valores: si el sitio define título, lema, footer, logo o favicon, se usan esos. Con los campos vacíos se aplican los defaults de arriba.
- El logo del modo oscuro (`Setting::logoDarkUrl()`) se resuelve en este orden: logo oscuro subido → logo claro subido → `DEFAULT_LOGO_DARK`. Así, un sitio que solo sube su logo claro lo ve en ambos modos, nunca el del kit.
- La **versión** (`config('app.version')`) la resuelve `App\Support\AppVersion`: si `APP_VERSION` está explícito en el entorno gana; si no, lee el cache `bootstrap/cache/app-version.php` que `php artisan app:version` escribe desde `git describe --tags --long --always --dirty` (corre en `post-autoload-dump`, así que cada `composer install` la refresca). Sin Git ni cache queda `0.0.0-dev`. Cada integración a `main` es un release: tag anotado `vX.Y.Z` sobre `main`, push y back-merge a `develop` (sin back-merge el tag no es alcanzable desde `develop`). El footer muestra la versión a admin/root y, fuera de producción, a cualquier usuario; la configuración pública y los módulos que consuman `config('app.version')` la reportan.
- El **idioma** y la **zona horaria** del sitio también se guardan en la fila `settings` (`locale`, `timezone`) y se editan en **Configuración general**; sin valor se usa `APP_LOCALE` / `APP_TIMEZONE`. El idioma del sitio es el fallback de `SetLocale` (la preferencia por usuario sigue ganando) y la zona horaria alimenta `App\Support\Appearance::currentTimezone()`.
- `App\Models\Setting` expone `title()`, `tagline()`, `footer()`, `logoUrl()`, `logoDarkUrl()`, `faviconUrl()` y `appleTouchIconUrl()` con esos fallbacks. `Setting::logoUrl()` siempre devuelve una URL (el logo del kit si no hay uno subido).
- `new-project.sh` sustituye `APP_NAME` y `APP_URL`; el resto de defaults se pueden cambiar en `.env` o en **Configuración general** (`/admin/settings`).

### Identidad por defecto y paquetes de personalización

La identidad se siembra a través de `App\Support\Settings\IdentitySeederRegistry` (ver [CONTRATO-MODULO.md](CONTRATO-MODULO.md) §3.7). El kit registra con la prioridad más baja un **seeder base de identidad** (`Database\Seeders\IdentitySeeder`) que aporta los defaults de `config`; un **paquete de personalización** (la marca de un cliente) declara el suyo en el `boot()` de su provider con una prioridad mayor, y sus valores ganan a igualdad de campo.

- **Precedencia efectiva: root > paquete > lnx.** Lo que root ya guardó en **Configuración general** nunca se pisa: el seeder solo rellena campos vacíos.
- **Campos declarables:** título, lema, footer, meta descripción, logo, logo oscuro, favicon, apple touch icon, idioma y zona horaria. El paquete publica sus logos/iconos en el disco `public` y pasa la ruta relativa.
- **Ejecución:** `php artisan migrate --seed`, `php artisan db:seed` y `php artisan lnx:reset`, tras roles y navegación y antes de los datos demo.
- **Idempotente y sin efectos sin paquete:** sin paquete de personalización no se crea fila `settings` y el resultado es el actual; ejecutarlo dos veces no cambia nada.
- Registrar algo que no sea una clase `Seeder` (o con `source` vacío) lanza `InvalidArgumentException`.

## Requisitos

- PHP >= 8.5
- Composer
- Node.js (para Vite)

## Instalación

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm run build
php artisan serve
```

## Historial de actividad administrativa

La página **Actividad administrativa** (`/admin/activity`) está disponible exclusivamente para `root`. Muestra actor, fecha, acción y recurso, permite desplegar valores anteriores/nuevos y combina filtros por actor histórico, acción y días desde/hasta. Los filtros se conservan en la URL; la página muestra 10 registros por vez. Las fechas se presentan y los filtros de días se interpretan en la zona horaria del usuario autenticado (`users.timezone`); sin preferencia se usa `config('app.timezone')` (America/Santiago por defecto) y abarcan los días completos.

Se registran las altas (por invitación o creación directa de `root`), ediciones, cambios de rol, cambios administrativos de contraseña (solo el hecho), eliminaciones, suspensiones y reactivaciones de usuarios; cambios de configuración e imágenes; y creación, renovación, revocación, aceptación y resultado de envío de invitaciones. Los registros conservan identificadores y copias del nombre y correo del actor y recurso aunque se eliminen. La aceptación se atribuye al destinatario y el alta queda vinculada con su invitación. El historial no contiene contraseñas, hashes de tokens, enlaces de aceptación, secretos 2FA, credenciales de passkeys ni excepciones; para imágenes solo conserva rutas relativas.

Al desplegar, ejecutar `php artisan migrate --force` antes de servir el código nuevo. La migración permite borrar a quien emitió una invitación sin borrar la invitación. El historial comienza con la instalación de esta función: no reconstruye eventos anteriores, no tiene purga automática ni exportación. Quedan fuera el registro público, el perfil personal, accesos, seeders y cambios manuales de consola.

## Centro de notificaciones

La campana de las cabeceras abre `/notifications` para cualquier cuenta autenticada, incluso sin rol. El contador muestra los avisos pendientes y se actualiza al navegar o al marcar avisos como leídos; no hay actualización automática en segundo plano. La bandeja presenta los más recientes primero, diez por página, con fecha en la zona horaria de la cuenta. Abrirla no marca nada como leído. «Marcar todas como leídas» afecta también a las demás páginas.

Aplicar `php artisan migrate --force` para crear la tabla estándar `notifications` antes de servir esta versión. Desde ese momento, un cambio administrativo efectivo de rol, incluida su retirada, genera un aviso dentro de la misma transacción que actualiza el usuario y registra la actividad. El aviso guarda los valores del rol anterior y nuevo, y los traduce cuando se consulta, por lo que sigue siendo legible al cambiar de idioma o al eliminar al administrador. No envía correo ni usa colas.

Cada lectura y escritura de avisos se hace por las relaciones de la cuenta autenticada. Un ID ajeno o inexistente produce 404, también para `root`. Los tipos desconocidos muestran un texto genérico sin interpretar datos, HTML ni enlaces. Para añadir otro tipo interno, crear una clase `Notification` con canal `database`, guardar solo datos estables en `toDatabase()`, emitirla mediante `User::notify()` en la transacción del evento y añadir una rama explícita para traducirla en `App\Livewire\Notifications\Index::message()`. Si el tipo necesita un enlace en el futuro, comprobar la existencia del recurso y la autorización vigente al mostrarlo. Un **paquete** declara sus propios tipos sin tocar el kit con `App\Support\Notifications\NotificationTypeRegistry` (mensaje obligatorio; enlace y permiso opcionales; ver [CONTRATO-MODULO.md](CONTRATO-MODULO.md) §3.4): el centro existente los muestra, enlaza y marca como leídos. No hay borrado, retención automática, filtros, preferencias de canales ni destinos genéricos.

## Suspensión de usuarios

Root y administradores pueden suspender y reactivar usuarios desde **Usuarios**. Ambas acciones solicitan confirmación en un modal. La lista muestra el estado y permite filtrarlo junto con la búsqueda. También pueden gestionar otros administradores. Las cuentas root y la propia cuenta no se pueden suspender.

Suspender conserva contraseña, roles, passkeys, 2FA, avatar y datos relacionados. Bloquea nuevos inicios de sesión y revoca sesiones y cookies de «recordarme» anteriores. Tras reactivar una cuenta, el usuario debe iniciar sesión nuevamente; la reactivación no restaura el acceso previo. La comprobación de versión funciona con los drivers de sesión `array`, `database`, `file` y `cookie`, sin borrar registros de sesiones.

En despliegues, aplicar primero la migración que añade `suspended_at` y `auth_version`. Durante la activación, evitar servir simultáneamente código anterior y nuevo. No revertir los controles mientras existan cuentas suspendidas.

## Sesiones y dispositivos

En **Ajustes → Seguridad** cada usuario ve sus sesiones de navegador activas (navegador, plataforma, IP y última actividad), con la sesión actual marcada como **Este dispositivo**. La acción **Cerrar las demás sesiones de navegador** solicita confirmación de identidad (contraseña o passkey, vía la pantalla de confirmación de Fortify) y cierra el resto de sesiones, manteniendo la actual activa.

El cierre rota el `remember_token` del usuario, por lo que también revoca los inicios de sesión «recordarme» de los otros dispositivos. Es un cierre masivo: no hay revocación individual por dispositivo. Sin confirmación reciente (10 minutos), la acción redirige a la pantalla de confirmación y reabre el diálogo al volver.

La función requiere `SESSION_DRIVER=database`; con otros drivers se muestra un aviso y no se listan sesiones, ya que no es posible consultarlas ni revocarlas.

## Navegación gestionada

El sidebar se administra desde `/admin/navigation` (solo `root`). Por audiencia (`root`, `admin` y usuarios sin rol) y **región** (ver abajo) root crea, ordena, activa u oculta grupos e ítems, de modo que cada rol ve su propia combinación. Un usuario con varios roles ve el menú de la audiencia de mayor jerarquía (root > admin > usuario).

- **Regiones (`main` / `modules` / `bottom`)**: el sidebar pinta, de arriba abajo, `main`, `modules` (solo `root`), el espaciador y `bottom`, sobre el menú de usuario. Para `admin` y usuarios sin rol, **`main`** reúne las funcionalidades de la app derivada y el Dashboard, y es la que se autopublica y reconcilia. La región **`bottom`** es un **conjunto curado por rol** que no se autopublica: `admin` ve **Administración** (Usuarios) y el usuario estándar, el Centro de ayuda. En el gestor se elige la región; en `bottom` root puede reordenar u ocultar, pero no añadir ni colocar rutas.
- **Menú curado de `root` ([ADR 0005](docs/adr/0005-navegacion-y-vistas-del-rol-root.md))**: el kit cura `main` y `bottom` para esta audiencia (definición única en `App\Support\Navigation\RootMenuLayout`, sembrada con origen `root` para que la reconciliación no la toque). `main` tiene encabezados fijos, no desplegables: Centro de operación (`dashboard`) · **Acceso** (Personas y acceso) · **Plataforma** (Configuración, Asistentes y límites, Registros) · **Herramientas de IA** (Conocimiento, Documentos) · **Desarrollo** (Paquetes); las etiquetas nuevas son `label_key` del ítem, así que `admin` y `user` siguen viendo las de la etiqueta de ruta. `bottom` queda con el Centro de ayuda. Lo que publican los paquetes va a la región **`modules`**, bajo el encabezado **Módulos**, un grupo desplegable por módulo y colapsado salvo el que contiene la ruta actual (`MenuResolver` expone `expandable` por grupo). `modules` solo existe para `root`: el gestor la oculta en las demás audiencias.
- **Restaurar el menú recomendado**: en `/admin/navigation`, con la audiencia root, el botón **Restaurar el menú recomendado** (con confirmación) reconstruye `main` y `bottom` con el layout del kit y lleva a `modules` los grupos de paquetes y los enlaces propios de root (los grupos que solo contienen rutas del kit se eliminan). Queda en Actividad administrativa (`navigation_menu_restored`). Al actualizar, el seeder hace lo mismo solo si el layout anterior está intacto; si root lo personalizó no lo toca y `php artisan navigation:sync` avisa: «El menú de root está personalizado; usa Restaurar el menú recomendado en Navegación».
- **Rutas etiquetadas por packages**: cualquier ruta puede anotarse con la macro `->menu([...])` para ofrecerse en el selector del gestor y, opcionalmente, autopublicarse, con su etiqueta traducible, icono, grupo, región, orden y roles permitidos:

```php
Route::livewire('reports', ReportsIndex::class)
    ->name('reports.index')
    ->menu([
        'label' => 'Reports',       // clave de traducción (es/en)
        'icon' => 'chart-bar',
        'group' => 'Analytics',     // grupo sugerido
        'group_icon' => 'chart-bar',
        'audiences' => ['admin'],   // audiencias sugeridas
        'roles' => ['admin'],       // roles con acceso (omitir = todos)
        'can' => 'reports.export',  // permiso(s) requeridos para ver el ítem (string o lista; omitir = todos)
        'region' => 'main',         // región del sidebar: main | bottom (defecto: main)
        'auto' => true,             // autopublicar en esas audiencias
        'order' => 2,               // orden por defecto dentro del grupo
        'group_order' => 1,         // orden por defecto del grupo
    ]);
```

- **Autopublicación desde packages**: una ruta con `'auto' => true` aparece y se activa sola en sus `audiences` al reconciliar (`php artisan navigation:sync`, también tras `migrate --seed`), sin que root coloque nada a mano. Solo se autopublica `main` (para `root`, `modules`); una ruta etiquetada con `'region' => 'bottom'` queda fuera del reconciliador y del listado de rutas disponibles. Una ruta ya colocada en cualquier región del menú de esa audiencia no se vuelve a crear, y las rutas de consola del kit (`RootMenuLayout::KIT_ROUTES`) no se autopublican en `modules`. El interruptor global `NAVIGATION_AUTOPUBLISH` autopublica todas las rutas etiquetadas de `main`; un `'auto' => false` explícito siempre gana. Los ítems autopublicados toman grupo y orden de la etiqueta y, si faltan, del orden de registro de rutas.
- **Precedencia de root**: si root reordena, oculta, mueve de grupo o borra un ítem o grupo autopublicado, la decisión queda marcada como `overridden` y la reconciliación no la pisa. Borrar un ítem autopublicado no lo elimina: lo oculta como override (nunca se borran ítems de root). La UI ofrece «restaurar por defecto» para limpiar el override de un ítem o grupo.
- **Ítems de root**: además de rutas internas (etiquetadas o en modo avanzado), root puede añadir enlaces externos o descargas con etiqueta obligatoria en español e inglés. Los destinos se validan: solo `http(s)` o rutas internas, rechazando `javascript:`, `data:` y URLs protocol-relative.
- **Iconos**: se referencian por nombre y Flux resuelve por defecto los **Heroicons** (`cog-6-tooth`, `chart-bar`…). Para un icono que no exista en Heroicons, se importa desde **Lucide** con `php artisan flux:icon <nombre>` (queda en `resources/views/flux/icon/`). El gestor valida el nombre al guardar y, si un icono guardado o etiquetado deja de existir, se degrada a un valor seguro (`folder`, `link`…) en vez de romper la página.
- **Autorización**: la visibilidad del menú es solo presentación. Las rutas conservan su middleware y el resolver oculta a cada usuario los ítems que no puede usar: además de `roles`, un tag puede declarar `can` (un permiso o una lista) y el resolver oculta el ítem a quien no cumpla, evitando enlaces muertos a páginas que responden 403.
- **Valores por defecto**: `NavigationSeeder` siembra el sidebar al instalar. Para `admin` y `user`, la región `main` (Dashboard y, por reconciliación, las rutas etiquetadas) se crea una sola vez y no se reescribe al re-sembrar; la región `bottom` se asegura de forma idempotente, también al actualizar desde el layout anterior (oculta los grupos de catálogo heredados que ahora viven en Administración). Para `root`, una instalación nueva recibe el layout curado de `RootMenuLayout`; una existente lo recibe solo si su layout anterior (grupo «Developer Mode» con la lista por defecto, sin cambios de root) está intacto. Si no existe el menú de una audiencia, `main` se construye desde las rutas etiquetadas, por lo que el sidebar nunca queda vacío. Al sembrar se reconcilian las rutas autopublicables.
- **Reconciliación idempotente**: `NavigationSync` materializa por audiencia las rutas autopublicables **en la región `main`, o `modules` para root** (nunca en `bottom`), respeta los overrides, oculta (nunca borra) los ítems de catálogo cuya ruta desaparece o deja de estar etiquetada y nunca toca los ítems de root. Ejecutarla dos veces no duplica ni reordena nada.
- **Origen y estado**: cada grupo e ítem guarda `source` (`catalog` de un package o `root`) y `overridden`; la UI distingue **Auto**, **Editado por root** y **Disponible** (etiquetada pero sin colocar) y permite colocar rutas disponibles.
- **Persistencia y auditoría**: el menú vive en las tablas `navigation_menus`, `navigation_groups` y `navigation_items`; cada cambio se registra en Actividad administrativa.

## Comandos útiles

| Comando                 | Descripción                          |
|-------------------------|--------------------------------------|
| `npm run dev`           | Dev server de Vite (hot reload)      |
| `npm run build`         | Compila assets de producción         |
| `php artisan serve`     | Servidor local (puerto 8000)         |
| `php artisan test --parallel` | Ejecuta la suite de Pest en varios procesos |
| `php artisan navigation:sync` | Reconcilia el sidebar con las rutas etiquetadas |
| `php artisan help:sync` | Materializa el centro de ayuda declarado por los paquetes sin pisar los cambios de root |
| `php artisan sam:prune-conversations` | Purga el historial de Sam según `SAM_RETENTION_DAYS` |
| `vendor/bin/pint`       | Formatea el código PHP               |
| `vendor/bin/phpstan`    | Análisis estático                    |
| `php artisan lnx:reset` | Reinicia el entorno de desarrollo    |

`lnx:reset` es una herramienta de desarrollo (bloqueada en producción): limpia cachés, ejecuta `migrate:fresh`, siembra roles, root e identidad (con la precedencia de paquetes), y crea cuentas demo — Samantha (`admin@lnx.dev`, rol `admin`), Leonora (`user@lnx.dev`, sin rol) y 100 usuarios de ejemplo (90 verificados / 10 sin verificar) — todas con contraseña `password`. Opciones: `--faker=0` (sin usuarios de ejemplo), `--no-fresh` (sembrar sobre la base actual sin migrar), `--no-cache`, `--seed=` (datos reproducibles) y `--force` (omite la confirmación). El seeder puede ejecutarse por separado con `php artisan db:seed --class=DemoUserSeeder`.

## Theming

El **color de acento** es una decisión de **sitio** y el **modo claro/oscuro/sistema** una **preferencia por usuario**:

- **Color de acento** (global, solo `root`): LIKE (por defecto), Naranja, Teal, Rosa, Violeta, Azul, Esmeralda. Se edita en **Configuración general** (`/admin/settings`), se persiste en la fila `settings` y se aplica a **todos** los usuarios y visitantes.
- **Modo** (por usuario): Light, Dark, System. Se edita en **Settings → Appearance**, se guarda en la cuenta y en `localStorage`.

El acento **no** se ofrece en **Settings → Appearance** a ningún rol (ni a `root`): admin y usuario estándar no ven ninguna opción de tema. El modo sigue guardándose por cuenta y siguiendo al usuario entre dispositivos.

### Cómo funciona

- El gris base de Flux (`zinc`) ya está reasignado a la paleta `neutral` del proyecto en `resources/css/app.css`.
- Cada tema se define como una clase `.theme-{color}` en `resources/css/app.css`, que sobreescribe las variables CSS `--color-accent`, `--color-accent-content` y `--color-accent-foreground` (con variantes `.dark` por tema).
- Al cargar la página, `resources/views/partials/head.blade.php` siembra `localStorage['flux.theme']` desde el ajuste de sitio (`Setting::accentTheme()`, con respaldo `App\Support\Appearance::defaultTheme()`) para **todos** los usuarios y visitantes, de modo que el valor de sitio prevalece sobre cualquier `[flux.theme]` previo; después aplica la clase `theme-*` antes del render para evitar flashes.
- El modo claro/oscuro lo gestiona Flux vía `localStorage['flux.appearance']`, sembrado desde la cuenta solo para usuarios autenticados.
- Tras cada navegación SPA (`wire:navigate`), el tema y el modo claro/oscuro se re-aplican al escuchar `livewire:navigated` en `resources/views/partials/head.blade.php`. Esto evita que el servidor (que renderiza `class="dark"`) elimine las clases `theme-{color}` cuando sustituye los atributos del elemento `<html>` durante la navegación.

Para añadir un nuevo color de acento: agrega el valor en la constante `App\Support\Appearance::THEMES` y define `.theme-{color}` (+ `.dark.theme-{color}`) en `resources/css/app.css`; aparecerá automáticamente en el selector de Configuración general.

El tema `like` y los favicons del kit son una copia del repositorio de marca de LIKE, que es privado. No se editan a mano: quien mantiene la marca corre `scripts/sync-marca.sh <ruta-al-repo-de-marca>`, que reemplaza el bloque entre `marca:like:inicio` y `marca:like:fin` de `resources/css/app.css` y copia `favicon.ico`, `favicon.png` y `apple-touch-icon.png` a `public/`, y `lnx-logo.png`, `lnx-logo-dark.svg`, `likeplatform.svg` y `likeplatform-dark.svg` a `public/branding/`. El kit no depende de ese repositorio para instalarse ni compilarse.

## Preferencias por usuario (idioma, zona horaria y modo)

Cada cuenta guarda su idioma (`locale`), zona horaria (`timezone`) y modo claro/oscuro/sistema (`color_scheme`) en columnas **nullable** de `users`. Se editan en **Settings → Appearance**, donde el servidor valida cada valor: el idioma debe estar en `config('app.available_locales')`, el modo en `App\Support\Appearance::COLOR_SCHEMES` y la zona debe ser un identificador IANA válido (regla `timezone` de Laravel, opciones desde `DateTimeZone::listIdentifiers()`).

### Cómo se sincroniza

- **Ajuste de sitio**: el color de acento vive en `settings.theme` (nullable) y se resuelve con `Setting::accentTheme()`, que cae a `App\Support\Appearance::defaultTheme()` si el valor no es válido. Se edita solo por `root` en Configuración general y `head.blade.php` lo siembra en `localStorage` para todos en cada carga.
- **Modo (por cuenta)**: `head.blade.php` siembra `localStorage['flux.appearance']` desde la cuenta en cada carga autenticada antes de que Flux aplique el modo, de modo que la preferencia de la cuenta prevalece sobre valores antiguos del navegador.
- **Idioma**: `SetLocale` usa primero `users.locale`; el `LocaleSwitcher` y `LocaleController` lo persisten en la cuenta cuando hay sesión iniciada. Los invitados mantienen el idioma de sesión.
- **Modo sistema**: se guarda como `color_scheme = 'system'` y Flux sigue el esquema del dispositivo actual.
- **Zona horaria**: no cambia el almacenamiento (los timestamps siguen en UTC/app tz). Solo afecta la presentación de fechas y los límites de los filtros por día; el helper es `App\Support\Appearance::currentTimezone()`, que cae a `config('app.timezone')` cuando no hay preferencia.
- **Navegación Livewire**: el tema de sitio y el idioma se re-aplican en `livewire:navigated` desde el mismo partial.
- Las páginas de ajustes mantienen la autorización existente (`auth` + `verified`); no se introducen permisos nuevos. La selección de acento exige `role:root` (Configuración general).

Al desplegar, aplicar la migración `move_theme_from_users_to_settings_table` con `php artisan migrate --force`.

## Layout de la aplicación

- **Menú agrupado en regiones con prioridad de root**: el sidebar divide las opciones en dos regiones separadas por `<flux:spacer />`, sobre el menú de usuario. La región **`main`** (`<flux:sidebar.nav>`) reúne las funcionalidades de la app derivada: `Dashboard` primero y, después, las rutas etiquetadas de la app; para `root` es el menú curado de plataforma con encabezados fijos y, bajo el encabezado **Módulos**, la región `modules` con un grupo desplegable por paquete. La región **`bottom`** es el conjunto curado por rol: para `root`, solo el Centro de ayuda; para `admin`, el grupo **Administración** (`Administration`, `cog-6-tooth`) con Usuarios y Centro de ayuda; el usuario estándar tiene el grupo **Centro de ayuda** (`Help center`, `lifebuoy`) con la entrada `/help`. Se omiten los ítems sin destino `Repository` y `Documentation`.
- **Sidebar colapsable** (desktop): el `<flux:sidebar collapsible>` se colapsa a barra de iconos. El estado se persiste en `localStorage['flux-sidebar-collapsed-desktop']` (gestionado por Flux). `resources/views/partials/head.blade.php` siembra el valor `true` en la primera visita, por lo que arranca **colapsado por defecto**; cada toggle posterior lo sobrescribe. En móvil conserva el overlay. Al colapsar en escritorio, los grupos desplegables (`<flux:sidebar.group>`) se convierten automáticamente en un flyout dropdown hover.
- **Botón de colapso en el sidebar**: `<flux:sidebar.collapse>` en el header del sidebar (patrón oficial de Flux). Al colapsar, el logo se oculta al hacer hover y es sustituido por el botón de expansión; por eso el botón debe estar presente en desktop (no usar `lg:hidden`).
- **Marca del sidebar**: junto al logo, `x-app-logo` muestra el título en negrita y, debajo en texto más pequeño, `tagline()` (configurado o el default `APP_TAGLINE`). Si no hay lema, solo se muestra el título; si falta el título configurado, se usa `APP_NAME`. Los textos largos se truncan para dejar disponible el botón de colapso.
- **Header de contenido** (solo desktop, `max-lg:hidden`): se renderiza dentro de `<flux:main>` en `layouts/app.blade.php`. A la izquierda muestra el **breadcrumb** de la página (solo ancestros; la página actual es el título), alimentado por el array `breadcrumbs` que cada página pasa al layout. A la derecha agrupa los controles globales: el menú **Ayuda** (`lifebuoy`, con Centro de ayuda, FAQ, Contactar soporte y Mis solicitudes), la pastilla ámbar «Contraseña de desarrollo» (solo mientras `root` conserve la contraseña de desarrollo), la campana de notificaciones, el botón de modo claro/oscuro (`$flux.dark`) y el selector de idioma. La pastilla también aparece en el header móvil del sidebar. Los correos enviados ya no tienen icono en el header: viven en el Centro de operación y en `/admin/emails`. El colapso del sidebar se controla solo desde su propio botón en el header del sidebar.
- **Encabezado de página** (`x-lnx-ui::page-header`): cada página abre su contenido con este componente del paquete `lnx-ui`, que rinde un único `<h1>` con el título, un subtítulo opcional, un badge de icono opcional y un slot `actions` alineado a la derecha. Es el único lugar donde vive el título de la página, por lo que se ve igual en desktop y móvil. Invocación típica:

  ```blade
  <x-lnx-ui::page-header
      :title="__('Invite user')"
      :subtitle="__('The recipient will choose their name and password.')"
      icon="user-plus"
      color="blue"
  >
      <x-slot:actions>
          <flux:button variant="primary" icon="plus">{{ __('Invite user') }}</flux:button>
      </x-slot:actions>
  </x-lnx-ui::page-header>
  ```

  El título del navegador sigue viniendo del atributo Livewire `#[Title('...')]` (cadena fuente en inglés); el `title` del componente es el texto visible. El breadcrumb no va en `page-header`: se pasa al layout vía `->layout('layouts.app', ['breadcrumbs' => [...]])` (array de ancestros `['label','href']`; la página actual es el título, no va en el trail).
- **Alto del contenido**: `<flux:main>` es una columna flex (`flex flex-col`) para que el header de contenido y los banners convivan con la página. Una página que debe ocupar el alto restante usa `flex-1` en su raíz, **nunca `h-full`**: `h-full` reclama el 100% del alto de `main` y, al sumarse el header/banner, desborda la fila del grid; ese desborde impide que la fila crezca y rompe el sidebar sticky (el sidebar deja de cubrir todo el alto y aparece un hueco al hacer scroll).

## Avatares de usuario

Cada usuario puede subir, reemplazar o quitar su avatar en **Ajustes → Perfil**. Se aceptan JPEG, PNG y WebP de hasta 2 MB. La imagen subida tiene prioridad; si no existe o no se puede cargar, se intenta obtener el Gravatar del correo del usuario. Si Gravatar tampoco ofrece una imagen, se muestran las iniciales actuales.

Los avatares se guardan en el disco `public` (`storage/app/public/avatars`). La instalación y el despliegue deben mantener el enlace creado por `php artisan storage:link`. Al reemplazar o quitar un avatar, o al eliminar la cuenta, se borra el archivo anterior.

## Localización (i18n)

La aplicación es bilingüe: **español (por defecto)** e **inglés**. Los visitantes guardan el idioma en la sesión; los usuarios autenticados lo guardan además en su cuenta. Se aplica en cada request mediante `App\Http\Middleware\SetLocale`, que da prioridad al idioma de la cuenta sobre la sesión.

### Configuración

- `.env`: `APP_LOCALE=es`, `APP_FALLBACK_LOCALE=es`.
- `config/app.php`: `available_locales` define los idiomas soportados y su etiqueta en el selector:
  ```php
  'available_locales' => [
      'es' => 'Español',
      'en' => 'English',
  ],
  ```

### Cadenas de traducción

Se usa la estrategia de Laravel de **"translation strings as keys"**: la clave es el texto fuente en inglés y las traducciones viven en archivos JSON.

- `lang/es.json` — traducción al español.
- `lang/en.json` — inglés (clave = valor).
- `lang/{es,en}/{auth,passwords,pagination,validation}.php` — mensajes de autenticación y validación.
- En las vistas se usa `{{ __('Dashboard') }}`, `{{ __('Log in') }}`, etc.

### Cambiar de idioma en tiempo real

- **Vistas con Livewire** (app, settings, auth): componente `App\Livewire\LocaleSwitcher` (`resources/views/livewire/locale-switcher.blade.php`), mostrado en el header de contenido en desktop y en el header móvil. Al elegir un idioma guarda la sesión y navega con `window.Livewire.navigate(window.location.href)`, por lo que la página se re-renderiza al instante sin recarga completa.
- **Página de bienvenida** (sin Livewire): formulario `POST route('locale.update')` (`LocaleController`) con un `<select>` que se autoenvía al cambiar.

### Regla de trabajo

Toda vista nueva o modificada debe crearse **siempre en ambos idiomas**: envuelve los textos en `__()` y añade la clave con su traducción en `lang/es.json` y `lang/en.json`. Los títulos de página pasan por `__($title)` en `resources/views/partials/head.blade.php`, por lo que `#[Title('Profile settings')]` también se traduce. Se preservan los anglicismos y acrónimos estándar de la industria tecnológica (`Dashboard`, `Passkeys`, `Chatbot`, `RAG`, `2FA`, `MCP`, `API`, `Tokens`) sin traducirlos literalmente en la interfaz en español.


## Formato numérico estándar

La aplicación estandariza el formateo de números en toda la interfaz utilizando **punto (`.`) para separadores de miles** y **coma (`,`) para separadores decimales** (ejemplo: `1.234.567,89`).

- **Configuración global**: `AppServiceProvider` establece `Illuminate\Support\Number::useLocale('es')` por defecto para que las utilidades nativas de Laravel (`Number::format()`, `Number::currency()`, `Number::fileSize()`, etc.) apliquen esta convención automáticamente.
- **Helper de formato**: La clase `App\Support\NumberFormat` proporciona métodos estáticos convenientes:
  - `NumberFormat::format($value, ?int $precision = null)` — formatea enteros o decimales (ej. `1.234,56`).
  - `NumberFormat::currency($value, string $currency = 'USD', int $precision = 4)` — formatea montos monetarios (ej. `1.234,5678 USD`).
  - `NumberFormat::fileSize($bytes, int $precision = 1)` — formatea tamaños de archivos (ej. `1,5 MB` o `1.024,0 KB`).
- **Regla en vistas**: Al presentar contadores, métricas, tablas, uso de IA o montos numéricos en Blade y Livewire, utiliza `Number::format()` o `App\Support\NumberFormat` para mantener la consistencia en todos los idiomas.

## Autorización (roles y permisos de módulos)

La base de la autorización son los **roles** con **spatie/laravel-permission**. Roles por defecto (`App\Enums\Role`):

- **`root`** — superusuario. Se configura con `Gate::before` en `AppServiceProvider`: omite todas las comprobaciones de gates y policies.
- **`admin`** — rol administrativo, sin bypass global.

Desde la **Etapa 10 (contrato de módulo)**, un paquete instalado puede además **declarar permisos granulares propios** dentro de ese mismo sistema, sin tocar el kit. Ver [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.1.

### Detalles

- El trait `HasRoles` está aplicado en `App\Models\User` (`$user->assignRole(Role::Root->value)`, `$user->hasRole(...)`).
- Los alias de middleware `role`, `permission` y `role_or_permission` están registrados en `bootstrap/app.php` (p. ej. `->middleware('role:admin')`).
- `RolePermissionSeeder` crea los roles de forma idempotente, sincroniza los permisos declarados por los paquetes (ver «Permisos de módulos»), y si `ROOT_USER_EMAIL` y `ROOT_USER_PASSWORD` están definidos, siembra el usuario root inicial. Se ejecuta desde `DatabaseSeeder`.
- Variables de entorno del usuario root (ver `config/authorization.php`): `ROOT_USER_NAME`, `ROOT_USER_EMAIL`, `ROOT_USER_PASSWORD`.
- El registro público (Fortify) **no** asigna ningún rol por defecto.

### Permisos de módulos (paquetes)

Un paquete registra sus permisos en el `boot()` de su provider con `App\Support\Permissions\PermissionRegistry`:

```php
use App\Support\Permissions\PermissionRegistry;

public function boot(): void
{
    app(PermissionRegistry::class)->register('luz', [
        'luz.view_patient',
        'luz.manage_patient',
    ]);
}
```

- Los nombres **deben** llevar el prefijo del paquete (`luz.`); registrar uno sin prefijo (o vacío) lanza `InvalidArgumentException`.
- `php artisan permissions:sync` materializa los permisos declarados de forma idempotente con `findOrCreate` y los concede al rol `admin`. `root` los omite vía `Gate::before`. `RolePermissionSeeder` ejecuta el mismo sync, así que `php artisan migrate --seed` deja los permisos listos.
- Nada se concede por estar el paquete en `vendor/`: la declaración es explícita y reejecutar la sincronización no duplica permisos ni concesiones.

### Acceso por registro (paquetes)

Un paquete define **qué registros puede ver cada usuario** con un contrato uniforme (ver [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.6). El modelo accesible implementa `App\Support\RecordAccess\AccessControlled` y expone `scopeAccessibleTo(Builder $query, User $user): Builder`; el filtro se aplica **en la consulta**, nunca en memoria:

```php
use App\Support\RecordAccess\AccessControlled;
use App\Support\RecordAccess\GrantsRecordAccess;

class Patient extends Model implements AccessControlled
{
    use GrantsRecordAccess;

    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole(Role::Root)) {
            return $query; // root omite el filtro; admin no lo omite por defecto
        }

        return $query->where(fn (Builder $q) => $q
            ->where('owner_id', $user->id)
            ->orWhereHas('accessGrants', fn (Builder $g) => $g
                ->where('user_id', $user->id)
                ->where(fn (Builder $e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now()))));
    }
}
```

- El provider declara sus modelos con `app(RecordAccessRegistry::class)->register('luz', [Patient::class])`; registrar una clase que no sea un modelo Eloquent que implemente `AccessControlled` lanza `InvalidArgumentException`.
- El kit ofrece la tabla polimórfica `record_access` y el trait `GrantsRecordAccess` (relación `accessGrants()`, `grantAccessTo($user, $ability, $expiresAt)` y `hasRecordAccess($user, $ability)`) para relacionar usuarios con cualquier registro, con `abilities` (`view`/`manage`) y `expires_at` opcionales.
- Las superficies compartidas (MCP, admin) filtran con `Modelo::accessibleTo($user)` y revalidan el permiso por operación; ninguna devuelve registros sin pasar por el scope.

### Credenciales root de desarrollo y alerta de seguridad

Para desarrollo, `.env.example` trae un root listo para usar (**Root / admin@example.com / password**) para que `php artisan migrate --seed` deje la app operativa al instante. Esas credenciales **nunca** deben llegar a producción, y por eso existen tres capas de defensa:

1. **Bloqueo del seeder en producción**: si el entorno es `production` y `ROOT_USER_PASSWORD` sigue siendo el password de desarrollo (`App\Support\DevRootCredentials::PASSWORD`), `RolePermissionSeeder` lanza una excepción y no crea el usuario.
2. **Log crítico**: con esas credenciales activas en producción, los comandos de consola registran un `Log::critical`; al seedear en local se emite además un warning en consola y en el log.
3. **Pastilla en el header y chequeo crítico** (todos los entornos): mientras el usuario `root` conectado conserve el password de desarrollo, `resources/views/components/dev-credentials-pill.blade.php` muestra en el header una pastilla ámbar «Contraseña de desarrollo» que enlaza a `security.edit` (en móvil solo el icono). Ya no hay banner en cada página. Además, el Centro de operación lo lista como chequeo **crítico** en la salud del sistema. Al cambiar la contraseña ambos desaparecen.

Para producción basta con definir un `ROOT_USER_PASSWORD` fuerte (o vaciar `ROOT_USER_EMAIL`) antes de seedear.

### Gestión de usuarios e invitaciones

La gestión de usuarios en `/admin/users` está disponible para `root` y `admin`. La acción **Invitar usuario** abre un diálogo que envía una invitación por correo: el administrador indica correo, rol (`admin` o ninguno) e idioma (español o inglés). No define una contraseña ni crea la cuenta. La pantalla **Invitaciones** permite buscar, consultar estados, reenviar y revocar; el reenvío invalida el enlace anterior y conserva el idioma elegido.

Además de invitar, `root` dispone de **Crear usuario**: un diálogo donde indica nombre, correo, contraseña y rol, y la cuenta queda creada **ya verificada** (`email_verified_at`), sin pasar por el enlace de invitación. La entrada solo aparece para `root`. Los botones del dashboard que llevan a invitar abren la lista con el diálogo de invitación ya desplegado (`/admin/users?invite=1`).

El **correo de una cuenta solo lo puede cambiar `root`** desde la edición de usuario; para `admin` el campo se muestra de solo lectura y el valor enviado se ignora en el servidor. Cambiar el correo no altera el estado de verificación. El propio usuario tampoco puede cambiar su correo desde **Ajustes → Perfil**: ahí el campo es de solo lectura y solo se edita el nombre.

El enlace vence a los siete días y solo se puede aceptar una vez. El destinatario define nombre y contraseña; el correo queda verificado y se inicia su sesión. Un enlace vencido, revocado o utilizado no crea cuentas, y una cuenta ya existente nunca se sobrescribe. No es posible invitar a un nuevo `root`. Quien ya tenga sesión debe cerrarla antes de aceptar.

El correo se envía durante la solicitud para mostrar un fallo inmediatamente. La invitación queda guardada como **Falló el envío** y puede reenviarse desde la lista. Un éxito significa que el transporte aceptó el envío; la entrega final depende del proveedor. Configura `MAIL_MAILER` y las credenciales del proveedor antes de invitar. Los intentos se limitan a uno por minuto y cinco por hora por destinatario, y veinte por hora por administrador; los fallos también cuentan.

Las cuentas `root` no se pueden editar ni eliminar desde la gestión de usuarios. Nadie puede eliminar su propia cuenta. El ítem «Usuarios» vive en el grupo **Administración** del sidebar (ver `.ai/rules/views.md`).

La lista permite buscar por nombre o correo, filtrar por estado (activo o suspendido), por rol y por verificación del correo, ordenar por nombre, correo, estado o fecha de registro, y elegir el tamaño de página (10, 25 o 50). Los filtros, el orden y el tamaño de página se conservan en la URL para compartir o marcar una vista. La barra de selección permite suspender, reactivar o eliminar varias cuentas a la vez; las cuentas `root` y la propia cuenta se omiten siempre. El botón **Exportar CSV** descarga la lista filtrada completa.

### Modalidad de registro

En **Configuración general**, root puede elegir **Registro abierto** o **Solo invitaciones**. El valor inicial es registro abierto, también en instalaciones existentes que todavía no tienen una fila de configuración. En «Solo invitaciones» se ocultan los enlaces de registro público y tanto GET como POST de `/register` responden 403; los enlaces de invitación válidos siguen funcionando. El cambio se aplica al guardar, sin reconstruir la caché de rutas.

### Vista inicial (landing)

`GET /` (ruta `home`) sirve `resources/views/welcome.blade.php`, una landing pública de una sola vista (sin scroll): aplica automáticamente la identidad del sitio (logo, favicon, título `Setting::title()`, lema `Setting::tagline()`, descripción, footer y color de acento) y compone logo, título, descripción y llamadas a la acción centrados sobre un halo del color de acento. El logo depende de la configuración:

- **Con logo subido**: ese logo, en una caja con borde y sombra, con su variante oscura si se subió.
- **Sin logo subido y con `APP_NAME=LNX`**: el logo horizontal de LikePlatform, en versión clara u oscura.
- **Sin logo subido y con otro nombre**: la burbuja del kit, en versión clara u oscura, sin caja ni sombra.

No incluye header ni control de tema; el selector de idioma está arriba a la derecha. El acceso se resuelve con los botones (registro solo con **Registro abierto**; “Log in” siempre, más “Go to dashboard” con sesión iniciada) y el modo claro/oscuro se toma de `flux.appearance`. La primera visita al sitio arranca en **modo claro**: `resources/views/partials/head.blade.php` siembra `light` una única vez (clave `lnx.appearance-initialized`) y `App\Support\Appearance::defaultColorScheme()` devuelve `light`; la opción **System** sigue disponible en los ajustes de cuenta. Al pie quedan una franja **Built with** compacta con los logos del stack (Laravel, Livewire, PHP, Tailwind CSS, Vite, Pest y PostgreSQL), oculta en viewports de menos de 640 px de alto, el footer configurado y el crédito del kit. El contenido es estático y traducible (`__()` y claves en `lang/es.json` y `lang/en.json`); no hay CMS ni bloques editables.

Los logos de marca se vendorizan como componentes Blade en `resources/views/components/brand-logos/` y se consumen con `<x-brand-logo name="laravel" class="h-9 w-auto" />` (fuente: [SVGL](https://svgl.app); Livewire y Pest desde sus activos oficiales). No se enlazan en runtime.

Root puede **deshabilitar la vista inicial** desde **Configuración general** (interruptor **Home page**, persistido en `settings.home_enabled`, habilitado por defecto también en instalaciones existentes). Cuando está deshabilitada, `App\Http\Controllers\HomeController` responde `GET /` redirigiendo a `login` (invitado) o a `dashboard` (autenticado), nunca 404. El cambio se aplica al guardar, sin reconstruir la caché de rutas, y no afecta a invitaciones, idioma ni rutas de autenticación.

## Configuración general (General Settings)

Vista de configuración global del sitio en `/admin/settings` (`admin.settings.edit`), accesible **solo para `root`** mediante el middleware `role:root` (`routes/settings.php`). El ítem "Settings" vive en el grupo **Administración** del sidebar y solo lo ve root.

- `App\Livewire\Settings\General` + `App\Policies\SettingPolicy` (view/update solo root) gobiernan la vista.
- La configuración se guarda en una fila única de la tabla `settings` (`App\Models\Setting`). `Setting::current()` la cachea bajo la clave `settings` y `Setting::forgetCache()` la invalida al guardar.

### Campos configurables

| Sección | Campo | Efecto |
|---|---|---|
| Identidad | Title | `config('app.name')`, `<title>`, marca del sidebar. Sin valor cae a `APP_NAME` (`LNX`). |
| Identidad | Tagline | Lema del sitio bajo el título del sidebar (y fallback de la meta descripción). Vacío usa `APP_TAGLINE`. |
| Identidad | Meta description | `<meta name="description">` (fallback: Tagline). |
| Identidad | Administration email | Destinatario del correo de prueba del checklist y validación de identidad; no altera el remitente de correo. |
| Identidad | Language | Idioma del sitio; es el fallback de `SetLocale` (la preferencia por usuario sigue ganando). Sin valor usa `APP_LOCALE`. |
| Identidad | Time zone | Zona horaria del sitio; alimenta `App\Support\Appearance::currentTimezone()`. Sin valor usa `APP_TIMEZONE`. |
| Personalización | Logo / Dark mode logo | Logo del encabezado, sidebar y pantallas de autenticación; el logo personalizado se muestra sobre fondo transparente. Sin logo oscuro se usa el logo claro subido también en modo oscuro; sin ninguno, los dos del kit. |
| Personalización | Favicon / Apple touch icon | Iconos del `<head>`. Sin archivo se usan `favicon.png` y `apple-touch-icon.png` del kit. |
| Avanzado | Footer text | Texto mostrado en el footer del contenido de las páginas autenticadas. Vacío usa `APP_FOOTER_TEXT`. |
| Avanzado | Analytics ID | ID de GA4 inyectado en el `<head>` (solo en producción). |
| Avanzado | Home page | Muestra la landing pública en `/` (ruta `home`); deshabilitado, `/` redirige a `login` (invitado) o `dashboard` (autenticado). Habilitado por defecto. |
| Avanzado | Maintenance mode + message | Bloquea la app con una página 503; root y las rutas de auth siguen accesibles. |

### Cómo se aplica

- El footer del contenido muestra el `footer_text` (por defecto `Hecho por LIKE`) y la marca LIKE, que enlaza a [like.cl](https://like.cl). Solo `admin` y `root` ven la versión de LNX, resuelta desde los tags de Git o `APP_VERSION`.
- `App\Http\Middleware\ApplySiteSettings` (grupo `web`) vuelca los settings en `config()` y comparte `$site` con todas las vistas; `resources/views/partials/head.blade.php`, `resources/views/components/app-logo.blade.php` y el sidebar lo consumen.
- El remitente de los correos (`config('mail.from.address')`) proviene de `MAIL_FROM_ADDRESS` y debe pertenecer a un dominio verificado en el proveedor (por ejemplo, Resend). El email de administración es solo un destinatario y no lo sobrescribe.
- `App\Http\Middleware\CheckMaintenanceMode` (grupo `web`) devuelve la vista `errors/maintenance.blade.php` (503) cuando el modo mantenimiento está activo. Los usuarios root y las rutas de autenticación quedan exentos para poder desactivarlo.
- Los archivos de branding se suben al disco `public` (`storage/app/public/branding`); por eso `php artisan storage:link` es obligatorio en instalación y despliegue.

## Panel por rol

`/dashboard` (`dashboard`) mantiene los middleware `auth` y `verified`. La bienvenida muestra el nombre escapado y la fecha localizada en la zona horaria del actor. El dashboard es un **host de widgets**: no contiene datos cableados, sino que recoge los widgets que cada paquete registra en `DashboardRegistry` y los pinta en tres secciones fijas —**Sam**, **Stats** y **Accesos**— (más **Operations**, reservada al Centro de operación de root). El host comprueba `visible()` antes de resolver cada widget, así que un widget sin permiso no ejecuta su consulta. Añadir un widget no requiere tocar la vista ni el componente. Un paquete que necesite una superficie de inicio completa registra además un `DashboardHome` en `DashboardHomeRegistry` (`CONTRATO-MODULO.md` §3.11): el kit pinta la sección **Accesos** y delega la bienvenida y las secciones Sam/Stats a su componente Livewire; sin home visible el dashboard genérico queda intacto.

El kit registra dos widgets:

- **Usuarios** (`lnx.users`, sección Stats): panel de métricas para admin —totales, activos, suspendidos, sin verificar, administradores, altas de 7 días e invitaciones pendientes—, cada cifra enlazada a su lista filtrada, con **Ver usuarios** e **Invitar usuario** según policy. Root no lo ve.
- **Tu cuenta** (`lnx.account`, sección Accesos): perfil, seguridad y solicitudes propias de soporte. Todos los actores.

**Centro de operación (root).** Para `root`, `dashboard` no usa los widgets ni la portada de negocio: `App\Livewire\Dashboard\Operations` (`resources/views/livewire/dashboard/operations.blade.php`) muestra la **salud del sistema** (`App\Actions\BuildSystemHealth`: los chequeos de `DiagnoseSetup` —identidad, correo, almacenamiento, registro, IA—, el servidor MCP como dato informativo y la contraseña de desarrollo como chequeo crítico; cada uno con icono y texto de estado, detalle de una línea y enlace a la pantalla que lo resuelve; resumen «N en orden · M requieren acción»), cuatro indicadores clicables (usuarios activos con invitaciones pendientes, roles con personalizados, tickets abiertos con los que llevan más de 24 h sin respuesta de otra persona, y consumo de IA del mes), las solicitudes de IA de los últimos 14 días, los paquetes registrados con su versión instalada y la marca «Actualización disponible» (solo lee el último chequeo cacheado: abrir el dashboard nunca llama a GitHub), la actividad administrativa reciente (5) y los correos enviados de 7 días con los fallidos destacados. El kit no tiene cuota mensual de IA: los límites son por ventana (minuto, hora o día), así que el indicador muestra los tokens y solicitudes del mes junto al límite por usuario configurado. Los días de la serie de IA se agrupan en la zona horaria de la aplicación. Los paquetes aportan widgets propios con la sección `DashboardSection::Operations`, que el Centro de operación pinta al final (con `visible()` antes de `resolve()`, como el resto). `admin` y `user` conservan el dashboard de siempre.

El contrato de widgets vive en [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.10. La presentación reutilizable es `x-lnx-ui::widget`; los tipos soportados son `Stat`, `Stats`, `Series`, `List`, `Approvals`, `Action`, `Timeline` y `Text`. Un producto puede añadir sus propios widgets sin modificar el kit.

## Checklist de puesta en marcha

Vista en `/admin/setup` (`admin.setup.index`), accesible **solo para `root`** mediante el middleware `role:root` (`routes/web.php`). `App\Livewire\Setup\Index` muestra cinco pasos para verificar que la instalación quedó utilizable:

1. **Identidad del sitio**: verificado cuando hay `site_title` y un `admin_email` con formato válido.
2. **Correo de prueba**: botón que envía una notificación on-demand a `admin_email` (o al correo del root si no hay ninguno) y persiste el resultado en la fila `settings`. El remitente es `MAIL_FROM_ADDRESS`, que debe pertenecer a un dominio verificado en el proveedor; no es el email de administración. Limitado a cinco intentos por hora y por usuario; los fallos cuentan. Un éxito solo significa que el transporte aceptó el mensaje, nunca que llegó al buzón. Un fallo de transporte se registra con `report()` y jamás expone el mensaje de la excepción (puede filtrar credenciales).
3. **Almacenamiento**: diagnóstico en vivo del enlace `public/storage` y de una escritura/lectura/borrado de prueba en el disco `public`; el archivo temporal se elimina siempre. Se puede re-ejecutar con «Re-check storage».
4. **Modalidad de registro**: verificado cuando ya existe una fila persistida en `settings`, es decir, root guardó configuración al menos una vez.
5. **IA**: pendiente mientras la integración está desactivada (una instalación nueva no tiene credenciales); verificado cuando está activada, hay clave y el modelo configurado figura en la lista permitida; con error cuando está activada pero mal configurada. Enlaza a `/admin/ai`.

El estado de cada paso se recalcula al cargar la página desde el estado real del sistema; solo el resultado del correo de prueba se persiste (`test_email_sent_at`, `test_email_sent_to`, `test_email_failed_at` en `settings`). Si `admin_email` cambia desde el último envío exitoso, el paso vuelve a pendiente. En despliegue, la migración de esas columnas se aplica con `php artisan migrate --force`.

## Servidor MCP (lectura)

lnx expone un servidor [Laravel MCP](https://laravel.com/docs/mcp) **de solo lectura por defecto** para que agentes externos consulten la aplicación con operaciones estables y autorizadas. No traslada herramientas de consola, base de datos ni acceso a archivos: no expone ejecución de PHP/SQL/shell ni lectura genérica de ficheros. El servidor cubre cuatro capacidades de lectura y, además, permite que un paquete declare operaciones de **escritura** acotadas y auditables (ver [CONTRATO-MODULO.md](CONTRATO-MODULO.md) §4): con `MCP_SERVER_ALLOW_WRITES=false` (por defecto) no se registra ninguna escritura.

### Habilitación y transporte

- El servidor viene **desactivado**: `MCP_SERVER_ENABLED=false`. Mientras esté apagado, la ruta responde `404` y ninguna credencial sirve.
- Al activarlo se sirve un transporte **web** en `POST /{MCP_SERVER_PATH}` (por defecto `/mcp`). Las rutas MCP no usan el grupo `web`: no hay sesión ni CSRF, solo el token.
- Variables (ver `config/mcp_server.php`): `MCP_SERVER_ENABLED`, `MCP_SERVER_PATH`, `MCP_SERVER_PER_PAGE`, `MCP_SERVER_MAX_PER_PAGE`, `MCP_SERVER_RATE_LIMIT`, `MCP_SERVER_AUDIT_RETENTION_DAYS`, `MCP_SERVER_TOKEN_EXPIRES_DAYS`. La escritura declarable añade `MCP_SERVER_ALLOW_WRITES` (por defecto `false`), `MCP_SERVER_WRITE_RATE_LIMIT` y `MCP_SERVER_AUDIT_DIFF`.
- Se registra además `routes/ai.php`, cargado automáticamente por el paquete `laravel/mcp`.

### Autenticación y credenciales

Cada conexión se autentica con un **token Bearer propio, revocable y ligado a un usuario**:

- Se crean y revocan en **Ajustes → Seguridad → MCP access tokens**. El texto plano se muestra una sola vez; en la base solo se guarda `sha256`.
- Ausencia de token, token inválido, revocado o vencido → `401`. Cuenta suspendida → `403`. El servidor comprueba el estado en **cada** invocación, no solo al conectar.
- La expiración es opcional (`MCP_SERVER_TOKEN_EXPIRES_DAYS`); sin valor, el token vive hasta revocarse.
- Límite de frecuencia por identidad (`MCP_SERVER_RATE_LIMIT` por minuto) → `429` con `Retry-After`.
- No se admite el transporte `stdio` local: no ofrece identidad por conexión ni revocación.

### Capacidades y autorización

Las reglas vigentes (policies) se reutilizan en servidor en el descubrimiento y en cada consulta, así que una herramienta no autorizada ni siquiera aparece:

| Herramienta | Rol | Contenido |
| --- | --- | --- |
| `list-capabilities` | cualquiera autenticado | Capacidades disponibles para el actor. |
| `get-public-configuration` | `root` | Lista blanca explícita de configuración no sensible (identidad, idioma, zona horaria, registro, mantenimiento). Nunca secretos ni valores de entorno. |
| `search-users` | `root`/`admin` | Búsqueda de usuarios por nombre/correo y estado, con paginación (sin contraseñas, 2FA ni tokens). |
| `get-administrative-activity` | `root` | Historial administrativo con filtros y paginación. |

Además, un paquete puede declarar herramientas de **lectura** (extendiendo `App\Mcp\Tools\ReadOnlyTool`) y de **escritura** (ver [CONTRATO-MODULO.md](CONTRATO-MODULO.md) §4). No son parte de la lista fija: se registran con `App\Mcp\McpToolRegistry`; las lecturas se anuncian en `list-capabilities` solo para las identidades que pueden invocarlas, y las escrituras solo aparecen cuando `MCP_SERVER_ALLOW_WRITES=true` y la identidad tiene el permiso declarado en `#[WritesData]`. Con el interruptor de escritura apagado no se registran ni se anuncian.

### Auditoría y retención

Cada invocación registra en `mcp_tool_invocations` actor (con copia de nombre/correo), herramienta, fecha, resultado (`success`/`denied`/`invalid`/`unauthenticated`/`duplicate`) y un `correlation_id` (también devuelto en la cabecera `X-Correlation-Id`). Se guarda solo contexto estructural no sensible (paginación, estado, fechas); **nunca** el texto libre de búsqueda ni el contenido de la respuesta. La retención se controla con `MCP_SERVER_AUDIT_RETENTION_DAYS` y la purga `php artisan mcp:prune-invocations`, programada a diario.

Cada **escritura** exitosa registra además en `mcp_write_operations` el actor, el recurso y la operación, el identificador del registro, la clave de idempotencia y el **diff** (campo, valor anterior y valor nuevo). El diff vive en la base de datos (nunca en logs) y puede apagarse con `MCP_SERVER_AUDIT_DIFF=false`; se purga con la misma retención. Firmas como la repetición de una escritura, la falta de la clave de idempotencia o el exceso de frecuencia no alteran el dato y quedan auditadas.

### Añadir una herramienta

**De lectura:**

1. Crea la clase en `app/Mcp/Tools` extendiendo `App\Mcp\Tools\ReadOnlyTool` (ya aplica `#[IsReadOnly]`).
2. Define `authorize(User $user)` reutilizando una policy (`$user->can('viewAny', Modelo::class)`), `perform(Request $request)` con `Response::structured(...)`, y `shouldRegister(Request $request)` con la misma comprobación para el descubrimiento.
3. Añade `schema()`/`outputSchema()`, `#[Name('...')]` y `#[Description('...')]`, y valida argumentos con `$request->validate(...)`.
4. Regístrala en `App\Mcp\Servers\LnxServer::$tools` (las del kit) o en `App\Mcp\McpToolRegistry` (las de un paquete), y descríbela en `App\Mcp\Capabilities` si debe aparecer en el descubrimiento.
5. Reutiliza acciones/policies existentes para no duplicar ni debilitar validaciones, y añade tests de acceso permitido/denegado, contratos y auditoría.

**De escritura** (solo si un paquete la necesita; ver [CONTRATO-MODULO.md](CONTRATO-MODULO.md) §4):

1. Extiende `App\Mcp\Tools\WriteTool` (ya aplica `#[IsDestructive]`) y declara `#[WritesData(resource: '...', operation: 'create'|'update'|'archive', permission: '...', idempotent: true|false)]`. Sin la declaración, la herramienta falla (al ejecutar y en `php artisan mcp:verify-writes`).
2. En `perform()` **delega siempre en una acción de dominio**; nunca escribas directo contra el modelo. Reproduce el cambio en `$this->auditDiff` (`['campo' => ['old' => ..., 'new' => ...]]`) y, si aplica, `$this->auditResourceId`.
3. Cuando sea idempotente, la herramienta exige `idempotency_key`; repetir la llamada con la misma clave devuelve el resultado guardado sin volver a escribir.
4. Regístrala en `App\Mcp\McpToolRegistry` desde el provider del paquete; solo se expone con `MCP_SERVER_ALLOW_WRITES=true` y el permiso declarado.

Las descripciones y mensajes de las herramientas van en inglés (consumidos por el agente); la UI y los mensajes de error de la aplicación siguen siendo bilingües.

### Desarrollo y producción

- Mantén el servidor **apagado por defecto** y actívalo solo donde deba operar; en producción exige HTTPS para que el token no viaje en claro.
- Usa credenciales distintas por entorno y revócalas al rotar. No reutilices el token de producción en desarrollo.
- Prueba localmente con `php artisan mcp:inspector mcp` (usa un token real) o con el cliente MCP de tu agente apuntando a `POST` con `Authorization: Bearer <token>`; guarda la evidencia del caso real en el PR.

## Integración de IA (Laravel AI SDK + OpenRouter)

lnx integra el [Laravel AI SDK](https://laravel.com/framework/docs/13.x/ai-sdk) con **OpenRouter** como proveedor principal y una API key compartida del despliegue. No se usan claves directas de OpenAI, Anthropic o Google ni claves por usuario. La capa de aplicación vive en `app/Ai/` y `config/lnx_ai.php`.

### Habilitación y configuración

- La integración viene **desactivada**: `AI_ENABLED=false`. Mientras esté apagada ninguna función llama al proveedor y no se requiere credencial.
- Variables (ver `config/lnx_ai.php`): `AI_ENABLED`, `AI_PROVIDER` (por defecto `openrouter`), `AI_MODEL`, `AI_TIMEOUT`, `AI_MAX_OUTPUT_TOKENS` y el bloque `AI_CONNECTION_TEST_*`.
- La credencial se lee de `OPENROUTER_API_KEY` (config del SDK, `config/ai.php`). Nunca se muestra ni se envía al navegador; la UI solo indica si está configurada.
- `AI_MODEL` debe estar además en la allowlist: `allowed_models` de `config/lnx_ai.php` o `AI_ALLOWED_MODELS` (JSON). Es una lista explícita de modelos con sus **capacidades** (`tools`, `structured`, `streaming`, `context`, `vision`). `vision` declara que el modelo acepta adjuntos de imagen/archivo. No se fija ningún modelo comercial en el código: el despliegue declara los que usa.
- No hay failover automático: `App\Ai\AiGateway` pasa siempre proveedor y modelo explícitos, así que el SDK nunca cambia de proveedor o modelo por su cuenta.

### Activación en una instalación nueva

1. `composer install` y arranca la app como siempre; todo funciona sin credenciales de IA.
2. Declara el modelo en `config/lnx_ai.php` (`allowed_models`) o, sin tocar código, con `AI_ALLOWED_MODELS` (JSON). Ejemplo:

   ```php
   'allowed_models' => [
       'vendor/model-id' => ['tools' => false, 'structured' => false, 'streaming' => true, 'context' => 128000],
   ],
   ```

   ```dotenv
   AI_ALLOWED_MODELS={"vendor/model-id":{"tools":false,"structured":false,"streaming":true,"context":128000}}
   ```

3. En `.env`: `AI_ENABLED=true`, `AI_MODEL=vendor/model-id` y `OPENROUTER_API_KEY=...`.
4. Entra como `root` en **IA** (`/admin/ai`), revisa el estado y pulsa **Probar conexión**.

### Estado y prueba de conexión

`/admin/ai` (`admin.ai.index`) es exclusivo de `root`. Muestra proveedor, modelo, si la clave está configurada, límites y la lista permitida con sus capacidades, y permite lanzar **manualmente** una prueba de conexión limitada (timeout y salida acotados, limitada por frecuencia y por usuario). La prueba **nunca** se dispara al abrir la página y cada ejecución puede ser facturable. Los fallos se reducen a una categoría (autenticación, saldo/cuota, modelo incompatible, tiempo de espera, proveedor no disponible, límite de frecuencia) y se registran sin el mensaje de la excepción, para no filtrar secretos ni el cuerpo de la respuesta.

### Validación y pruebas

`App\Ai\AiConfig` valida en servidor que la IA esté activada, la credencial exista, el modelo esté permitido y declare las capacidades requeridas; `App\Ai\AiGateway` rechaza cualquier petición que no cumpla antes de llamar al proveedor. Las pruebas usan `ConnectionTestAgent::fake(...)` (respuestas simuladas) y no realizan llamadas externas.

### Extender en un proyecto derivado

Reutiliza `App\Ai\LnxAgent` como base de tus agentes (hereda proveedor, modelo, límite de salida y timeout de la configuración) y pasa siempre por `App\Ai\AiGateway`: aplica la validación y, desde #13, el **control de cuota y el registro de consumo**. Declara tu función como una `application` (por ejemplo `text_assistant`) para que tenga sus propios límites y aparezca en el panel. Añade tu modelo a `allowed_models` y cubre la acción nueva con pruebas de respuestas simuladas.

Para enviar imágenes o archivos, pasa los adjuntos a `AiGateway::prompt()` (o `stream()`) con el parámetro `$attachments` (objetos de `Laravel\Ai\Files`, p. ej. `Image::fromStorage(...)` o `Document::fromStorage(...)`) y exige la capacidad `vision` (`capabilities: ['vision']`). El gateway rechaza la petición si el modelo no la declara, antes de llamar al proveedor.

## Cuotas y consumo de IA

`App\Ai\AiGateway` es el único punto por el que pasan las funciones de IA, y desde ahí se aplican los **límites locales** y se registra el **consumo**. Nada se envía al proveedor sin superar antes la reserva de cuota.

### Límites

- Cada petición debe cumplir **dos dimensiones**: el límite **por usuario** (`limits.user`) y el límite de la **aplicación/función** (`limits.applications`, con `limits.default` como respaldo).
- Cada límite declara `window` (`minute`, `hour` o `day`), `requests` y `tokens`. Un valor `0` desactiva esa métrica. Las ventanas son fijas (inicio de minuto/hora/día), no deslizantes.
- Variables (ver `config/lnx_ai.php` y `.env.example`): `AI_USER_LIMIT_*`, `AI_DEFAULT_LIMIT_*`, `AI_CONNECTION_TEST_LIMIT_*` y `AI_TEXT_ASSISTANT_LIMIT_*`. No hay límites fijos en el código.
- La prueba de conexión (#12) es la aplicación `connection_test` y tiene sus propios límites; además conserva su límite de frecuencia por minuto.
- El asistente de texto (#14) es la aplicación `text_assistant` y tiene sus propios límites.

### Aplicaciones declaradas por paquetes

Un paquete instalado puede declarar sus propias aplicaciones de IA, con su cuota, sin editar `config/lnx_ai.php`:

```php
use App\Ai\AiApplicationRegistry;

app(AiApplicationRegistry::class)->register('luz', [
    'luz.extraction' => ['window' => 'hour', 'requests' => 20, 'tokens' => 100000],
]);
```

- El nombre **debe** ir prefijado con el paquete (`luz.`); uno sin prefijo es un error detectable (`InvalidArgumentException`).
- Consumir con `application: 'luz.extraction'` descuenta del contador y del registro de esa aplicación y aplica su cuota, independiente de la del usuario.
- La cuota del despliegue (`config/lnx_ai.php` → `limits.applications`) tiene precedencia sobre la declarada por el paquete; sin cuota declarada se usa `limits.default` (nunca queda sin límite por omisión). Las aplicaciones declaradas aparecen en `/admin/ai` junto a las del kit. Detalles en [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.2.

### Reserva atómica y reconciliación

Antes de llamar al proveedor, `App\Ai\AiQuota` reserva **una solicitud y el máximo de tokens de salida** en la tabla `ai_quota_counters` dentro de una transacción con la fila bloqueada, de modo que peticiones concurrentes no pueden superar un límite en el borde de la ventana. Al responder el proveedor:

- **Éxito**: se libera la reserva y se suman los tokens reales (`input + output`) al contador de consumo.
- **Fallo o consumo desconocido**: se libera la reserva, pero el intento queda registrado y cuenta como solicitud, porque pudo generar consumo. Así un fallo no bloquea peticiones posteriores y los reintentos no multiplican el límite.

La reserva usa el máximo de salida porque el consumo real se conoce solo después de la llamada; el contador de tokens combina consumo real más reservas en vuelo. Los límites locales **no** garantizan un tope exacto en la factura de OpenRouter.

### Registro de consumo

Cada intento se guarda en `ai_usage_events` con actor (id y copia de nombre/correo), aplicación/función, proveedor, modelo solicitado y efectivo, tokens, duración, estado, categoría de error y `correlation_id`. Los intentos que comparten `correlation_id` forman una **única petición lógica**: los reintentos se numeran por `attempt` y no duplican el registro lógico. Nunca se guardan credenciales ni el contenido de los prompts.

### Coste

- **Reportado**: OpenRouter informa `usage.cost` en la respuesta; se guarda tal cual (USD). Se captura tanto en peticiones directas como en **streaming** (chat): como el SDK no expone la respuesta cruda del stream, se lee del cuerpo SSE mediante un gateway propio y se suma por petición lógica.
- **Estimado**: si no hay coste reportado pero el despliegue declara tarifas en `pricing.models` (con `pricing.version`/`pricing.updated_at` y `pricing.currency`), se estima a partir de los tokens y se registra la moneda y la versión de tarifas aplicada.
- **Desconocido**: sin coste reportado ni tarifas, el coste queda **vacío**, nunca cero. Una estimación nunca se presenta como factura.

### Panel y dashboard

- **Consumo de IA** (`/admin/ai/usage`, `admin.ai.usage`) es exclusivo de `root` y está separado del historial administrativo. Muestra el resumen en una fila de indicadores y permite filtrar por período, usuario, función, modelo y estado; la barra de filtros incluye «Limpiar filtros» y «Exportar CSV» alineados a la derecha. La tabla usa la variante `data-table-inline` y fechas `dd/mm/aa HH:mm`. La exportación (`admin.ai.usage.export`) descarga las filas que cumplen los filtros actuales. Se enlaza desde `/admin/ai`.
- El dashboard de `root` muestra un resumen del **mes en curso** con enlace al panel, sin duplicar sus datos.

### Retención

`AI_USAGE_RETENTION_DAYS` (por defecto 90) controla la retención. El comando `ai:prune-usage`, programado a diario, elimina los registros más antiguos; `0` desactiva la purga.

### Verificación

Las pruebas usan `ConnectionTestAgent::fake(...)` y respuestas simuladas, sin llamadas externas, y cubren bloqueo por límite, concurrencia de la reserva, reconciliación en éxito y fallo, coste reportado/estimado/desconocido, autorización del panel y purga.

## Centro de ayuda

`/help` (`help.index`) es el Centro de ayuda para cuentas autenticadas. Está en la región `bottom` del menú para `root`, `admin` y usuario estándar (`lifebuoy`) y se abre desde el botón **Ayuda** de la cabecera. La vista tiene tres pestañas y conserva el estado en la URL con `#[Url]`:

- **Guías** (`?tab=guides`): artículos agrupados por categoría.
- **FAQ** (`?tab=faq`): preguntas frecuentes en acordeones.
- **Soporte** (`?tab=support`): CTA al panel de soporte existente y a las solicitudes propias; no crea un segundo flujo de tickets.

El detalle de una entrada usa `?topic=<slug>` (por ejemplo `/help?tab=faq&topic=lnx.faq.reset-password`) y la búsqueda `?search=<término>`; ambos enlaces se pueden recargar y compartir. La búsqueda es insensible a mayúsculas y recorre título, resumen y cuerpo en el idioma actual. Los artículos restringidos no aparecen en el listado, la búsqueda, el enlace profundo (404) ni en la herramienta de chat.

El contenido se declara en `App\Support\Help\HelpRegistry` desde el `boot()` del provider de cada paquete. lnx publica sus 15 guías y 15 FAQ desde `App\Providers\HelpServiceProvider`, con Markdown bilingüe en `lang/es/help.php` y `lang/en/help.php`. Cada entrada declara `type` (`article` o `faq`), `group`, `title`, `summary`, `body`, `roles` (valores de `App\Enums\Role`; vacío = toda cuenta autenticada), `order` y una `route` opcional. `root` ve todo; el resto solo las entradas sin restricción o con alguno de sus roles. El contrato completo y el ejemplo de registro están en [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.8.

La documentación de un package de customización (`source` distinto de `lnx`) aparece **siempre antes** que la del starterkit, sin importar su `order`. Dentro de cada source se respeta el `order` declarado y, en empate, el slug. La prioridad se aplica en el listado, la búsqueda y `ProductHelpSearchTool`, de modo que las guías propias de la app derivada prevalezcan sobre las genéricas del kit.

Para añadir una guía propia: crea las claves `help.guides.<clave>.{title,summary,body}` en ambos idiomas y registra el slug `lnx.<clave>` en `HelpServiceProvider`; para una FAQ usa `help.faq.<clave>` y `type => 'faq'`. El cuerpo se renderiza con `Str::markdown` y `html_input: strip` / `allow_unsafe_links: false`, así que nunca se ejecuta HTML crudo ni se permiten enlaces inseguros.

### Persistencia, `help:sync` y edición por root

El catálogo declarado se materializa en las tablas `help_groups` y `help_entries` con `php artisan help:sync`, que también se ejecuta en `migrate --seed`, `db:seed` y `lnx:reset`. Sigue el modelo del sidebar: el paquete propone y root decide.

- **Tres estados.** **Auto**: la entrada sigue intacta y se sincroniza con su paquete. **Editado por root** (`overridden`): root cambió textos es/en, roles, orden o visibilidad, y la sincronización no lo pisa. **Disponible**: el paquete la declara pero aún no existe en la base, por ejemplo tras actualizar un paquete antes de sincronizar.
- **Precedencia y actualización.** Una fila `overridden` conserva sus textos y su visibilidad, mientras la sincronización sigue actualizando las claves de traducción del paquete para los campos que root no editó. Reordenar u ocultar marca `overridden`.
- **Idempotencia.** Ejecutar `help:sync` dos veces no duplica, no reordena ni registra actividad nueva.
- **Desaparición.** Si un paquete deja de declarar una entrada, la sincronización la **oculta** (`enabled = false`) y no la borra; una decisión previa de root no se resucita.
- **Editor.** `/admin/help` (`admin.help.index`, solo `root`) lista por paquete, tipo y estado, con búsqueda y filtros. Permite editar título, resumen y cuerpo en pestañas es/en, ajustar roles, reordenar, ocultar/publicar, publicar entradas disponibles y «restaurar por defecto», que limpia el override y devuelve el valor del paquete.
- **Auditoría.** Creaciones, ediciones, ocultamientos, reordenamientos, publicaciones y restauraciones se registran en Actividad administrativa.

`App\Support\Help\HelpCatalog` resuelve lo que se renderiza: combina el registro en memoria con las filas persistidas, así que una instalación sin sincronizar sigue mostrando la ayuda y una entrada oculta por root nunca aparece.

### Búsqueda semántica y citas en el chat

La ayuda publicada se indexa en la base reservada **`product_help`** (`is_system = true`) mediante `App\Support\Help\HelpKnowledgeSync`, que reutiliza el módulo Knowledge: un `KnowledgeDocument` por entrada y idioma (`es`/`en`), con fragmentos y embeddings generados por `KnowledgeIndexer`. La base de sistema no aparece en `/knowledge` ni se puede adjuntar a un chat, de modo que el contenido restringido nunca se recupera sin el filtro de roles.

- **Disparadores.** La indexación se ejecuta al final de `help:sync`, al publicar o restaurar una entrada y al guardar, ocultar o publicar desde `/admin/help`. Los trabajos se encolan con `IndexKnowledgeDocumentJob`; un despliegue necesita un worker de cola para completar la indexación.
- **Idempotencia.** Si el título y el contenido de un documento no cambian, no se vuelve a indexar. Las entradas ocultas o retiradas eliminan sus documentos de ayuda.
- **Idioma y roles.** `App\Ai\Knowledge\HelpSearchService` busca solo en el idioma actual y restringe los documentos a los slugs visibles para la identidad **antes** de puntuar; después vuelve a validar cada resultado contra `HelpCatalog`. Un artículo restringido no aparece ni siquiera si el índice está desactualizado.
- **Respaldo textual.** Si la IA está deshabilitada, falta la clave del proveedor o los fragmentos no tienen embeddings, la búsqueda usa la similitud por términos del motor Knowledge. `AI_HELP_MAX_RESULTS` limita los resultados (3 por defecto).
- **Chat.** Cada mensaje consulta automáticamente la ayuda y combina esas fuentes con las bases RAG adjuntas. La respuesta recibe instrucciones para citar el título y la URL del artículo, y las citas de ayuda se guardan en `ai_messages.citations` y se muestran bajo la respuesta como enlaces profundos a `/help?topic=<slug>`.
- **Herramienta.** `ProductHelpSearchTool` usa la misma búsqueda semántica y cae al catálogo textual si el índice aún no está disponible; respeta roles e idioma y devuelve el enlace profundo.

### Ayuda contextual y enlaces desde notificaciones

`<x-help-topic slug="lnx.users-invitations" />` (`App\View\Components\HelpTopic`) renderiza un enlace al tema de ayuda (`/help?topic=<slug>`) con icono `lifebuoy`, etiqueta accesible «Leer la guía: <título>» y tooltip con el título del artículo. Se degrada a nada —sin error ni enlace roto— cuando no hay sesión, el slug no existe o la entrada está restringida para la identidad, de modo que una pantalla nunca se rompe por su enlace de ayuda. Está presente en configuración general, perfil, seguridad, apariencia, usuarios, invitaciones, chat, knowledge, documentos, paquetes y actividad; un paquete puede usarlo en sus propias vistas pasando el slug de una entrada que haya declarado.

Las notificaciones también pueden enlazar su guía: el registro de tipos acepta una clave `help` opcional que recibe la notificación y devuelve el slug del tema.

```php
app(NotificationTypeRegistry::class)->register('luz', [
    DocumentReadyNotification::class => [
        'message' => fn (DatabaseNotification $notification): string => __('Document ready'),
        'url' => fn (DatabaseNotification $notification): string => route('luz.documents.show', $notification->data['document_id']),
        'help' => fn (DatabaseNotification $notification): string => 'luz.primeros-pasos',
    ],
]);
```

El centro de notificaciones muestra «Leer la guía» solo cuando el tema existe y la identidad puede leerlo; los módulos declaran el slug relacionado en `NotificationTypeRegistry`.

## Canal de contacto (opcional)

El kit no incluye un sistema de tickets propio (vive en el paquete opcional `luinuxscl/support`). Quien ofrezca un canal de contacto —un módulo o la aplicación— lo registra en `App\Support\Contact\ContactRegistry` ([CONTRATO-MODULO.md](CONTRATO-MODULO.md) §3.14). Cuando hay un canal registrado, el menú lateral, el centro de ayuda (pestaña `support` y botones de contacto) y la tarjeta de cuenta en el dashboard lo muestran; sin canal registrado, esas entradas no aparecen y `?tab=support` vuelve a las guías.

## Correos enviados

El kit registra los correos salientes dirigidos a las cuentas y los expone en un registro auditable en `/admin/emails` (`admin.emails.index`), accesible solo para `root` desde el Centro de operación (bloque «Correos enviados») y el menú:

- **Cobertura global**: la captura decora el transporte de correo (`App\Mail\RecordingTransport`, registrado en `App\Mail\RecordingMailManager`), así que registra todo correo que sale por el transporte configurado sin tocar los puntos de envío: invitaciones, verificación y recuperación de contraseña, correo de prueba del checklist y cualquier notificación futura.
- **Contenido**: destinatario (nombre y correo), asunto, fecha y resultado del envío (`sent` cuando el transporte aceptó el mensaje, `failed` cuando lo rechazó). En un fallo se guarda solo la clase de la excepción, **nunca** su mensaje (puede filtrar credenciales). El destinatario se vincula a la cuenta cuando el correo coincide con un usuario.
- **Búsqueda y filtro**: la bandeja busca por destinatario o asunto y filtra por estado, con paginación. La selección del correo abierto también se conserva en la URL (`#[Url] selected`).
- **Maestro-detalle**: la pantalla usa los componentes de correo de `luinuxscl/lnx-ui` (`x-lnx-ui::mail-list-item` para la lista y `x-lnx-ui::mail-viewer` para el detalle, apilados en pantallas estrechas). Como son mensajes salientes, la persona que muestra la pieza (`sender`) es el destinatario del envío. Al abrir un correo se ven destinatario, asunto, fecha, estado y, si `failed`, el **motivo** (`outbound_emails.error`); un envío correcto no muestra bloque de error. Sin selección, el detalle queda en estado vacío.
- **Autorización**: `App\Policies\OutboundEmailPolicy` limita la lectura a `root` y se revalida en cada selección (`view`) y en cada render (`viewAny`); un acceso sin autorización responde 403.
- **Sin recepción entrante**: solo se registran los correos salientes; no hay buzón de entrada.

Las tablas del antiguo módulo de mensajería interna (`internal_*`) se eliminan con la migración `2026_10_14_120000_drop_internal_messaging_tables`.

## Asistente de texto (mejorar, resumir, traducir)

El kit incluye un asistente de texto reutilizable construido sobre la capa de IA. El usuario autorizado elige **mejorar**, **resumir** o **traducir** (con idioma de destino), genera una propuesta y decide aceptarla o descartarla. La generación nunca guarda: el cambio llega al formulario solo al aceptar y descartar conserva el texto original.

### Uso en un formulario

El componente es un Livewire anidado que se enlaza con `wire:model` a una propiedad del componente contenedor. Solo envía el texto enlazado, la acción y el idioma: **nunca lee otros campos del formulario**.

```blade
<livewire:ai.text-assistant wire:model="description" ability="use-text-assistant" />
```

- **Autorización**: `ability` es una habilidad de `Gate` que define el proyecto. El kit declara `use-text-assistant` como solo `root`; los proyectos derivados pueden pasar su propia habilidad (Gate o policy) para abrirlo a otros roles o usuarios. `root` la omite vía `Gate::before`. La comprobación se repite en servidor al generar, aceptar y renderizar.
- **Aceptar y descartar**: aceptar escribe la propuesta en la propiedad enlazada (el formulario la recibe); descartar conserva el texto. La generación no persiste nada por sí sola.
- **Límites y seguridad**: el servidor valida tamaño de entrada, acción e idioma, y limita la salida con `max_output_tokens`. La salida se renderiza como texto escapado, sin ejecutar HTML. Editar el texto o cambiar de acción/idioma invalida una propuesta pendiente, y las respuestas tardías o repetidas no sobrescriben una edición posterior.
- **Errores**: si falta configuración, se alcanza un límite local o el proveedor falla, se muestra el motivo por categoría y el texto original permanece intacto.

Cada llamada usa la aplicación `text_assistant`, así que aplican la allowlist, el control de cuota y el registro de consumo comunes. Nunca se registra el texto ni el prompt.

### Activación y configuración

- Variables (ver `config/lnx_ai.php`): `AI_TEXT_ASSISTANT_TIMEOUT`, `AI_TEXT_ASSISTANT_MAX_OUTPUT_TOKENS`, `AI_TEXT_ASSISTANT_MAX_INPUT_CHARS` y `AI_TEXT_ASSISTANT_LIMIT_*` para los límites propios de la función.
- Los idiomas de destino se declaran en `text_assistant.languages` (por defecto `es` y `en`).
- La pantalla de demostración se habilita con `AI_TEXT_ASSISTANT_DEMO_ENABLED=true` y queda disponible, solo para `root`, en `/admin/ai/text-assistant` (enlazada desde `/admin/ai`). Usa un campo de prueba y no toca datos de negocio.

### Extender en un proyecto derivado

Define tu habilidad (por ejemplo una policy) y pásala en `ability`; coloca `<livewire:ai.text-assistant wire:model="tuCampo" ability="tu-habilidad" />` donde estaba tu campo de texto. El componente reutiliza `App\Ai\Agents\TextAssistantAgent` y `App\Ai\TextAssistant`; para variantes nuevas declara su propia aplicación y límites y pásalos al gateway.

## Chat interactivo (heredado; superficie retirada)

> **Decisión 2026-11-03:** esta superficie se generaliza como **Sam**, el agente de la plataforma. El runtime y el contrato de contribución viven en el paquete MIT `luinuxscl/lnx-sam` (`Luinuxscl\LnxSam\*`, [ADR 0002](docs/adr/0002-capacidades-y-empaquetado-del-runtime.md)); la identidad y la superficie, en el paquete AGPL `luinuxscl/sam` (#85). Ver [`docs/adr/0001-sam-agente-de-plataforma.md`](docs/adr/0001-sam-agente-de-plataforma.md) y [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.9.

La ruta `/chat` (`chat`) ya **no es una superficie de usuario**: sale de la navegación y redirige a `dashboard?sam=open`, donde el paquete Sam abre su panel global si está habilitado. El componente Livewire `App\Livewire\Ai\Chat`, `ChatService`, `ChatAgent` y sus conversaciones se conservan como datos y base de streaming hasta la limpieza mayor que retire el código heredado; los enlaces antiguos no se rompen.

El resto de esta sección documenta ese componente heredado.

### Aislamiento y privacidad

- Las conversaciones se guardan en las tablas `ai_conversations` y `ai_messages` con clave foránea ligada a la cuenta de usuario.
- `App\Policies\AiConversationPolicy` y `App\Ai\ChatService` aplican aislamiento estricto: ningún usuario puede ver, enviar mensajes ni eliminar conversaciones ajenas cambiando identificadores.

### Cuotas, modelos y streaming

- Invocado bajo la aplicación `chat` pasando por `AiGateway::stream()`. Valida que el modelo esté en la allowlist y declare la capacidad `streaming`.
- Aplica cuotas atómicas locales (`AI_CHAT_LIMIT_*`) y registra el consumo en `ai_usage_events`.

### Contexto explícito de página y herramientas de lectura

- El chat soporta recibir contexto explícito de página (`<page_context>`), sanitized en servidor sin enviar formularios ni datos sensibles.
- Incluye la herramienta de lectura `App\Ai\Tools\ProductHelpSearchTool`: re-valida la autenticación en cada ejecución, consulta `HelpCatalog` con los roles del usuario y devuelve como máximo tres entradas con título, resumen y enlace al Centro de ayuda. Una entrada restringida nunca se filtra por el chat.

### Extender en proyectos derivados

- Para añadir una herramienta de lectura personalizada, crea una clase que implemente `Laravel\Ai\Contracts\Tool`, re-valida `$user->can(...)` dentro de `handle()` y pásala a `ChatService::sendMessage($user, $conv, $prompt, $context, [$miHerramienta])` o configúrala en `ChatAgent::tools()`.

## Sam: runtime y contrato de agente

El kit aloja el **runtime** del agente de la plataforma y el **contrato** con el que los módulos contribuyen conocimiento y operaciones. La identidad (nombre, declaración, persona) y el panel global son producto: los aporta el paquete AGPL `luinuxscl/sam` (#85). El runtime es el paquete MIT `luinuxscl/lnx-sam` (`Luinuxscl\LnxSam\*`) y no conoce la marca ni el dominio de ningún módulo. Decisiones: [`docs/adr/0001-sam-agente-de-plataforma.md`](docs/adr/0001-sam-agente-de-plataforma.md) y [`docs/adr/0002-capacidades-y-empaquetado-del-runtime.md`](docs/adr/0002-capacidades-y-empaquetado-del-runtime.md); contrato completo: [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.9.

### Registro y declaración

Un paquete declara, en el `boot()` de su provider:

```php
use Luinuxscl\LnxSam\SamRegistry;

app(SamRegistry::class)->register('crm', CrmSamContributor::class);   // conocimiento y herramientas
app(SamRegistry::class)->registerProfile('sam', SamProfile::class);    // identidad del agente
app(SamRegistry::class)->registerSurface('sam', SamPanel::class);      // panel global (Livewire)
```

`SamRegistry` valida el prefijo del `source`, la interfaz y la clase; es idempotente (gana la última declaración). Un `SamContributor` declara `knowledge()`, `readTools()`, `proposeTools()`, `context()`, `suggestions()` y `proposals()`. El layout monta la superficie registrada solo si `SAM_ENABLED`, el actor tiene el permiso y hay superficie; el kit no implementa el panel.

### Herramientas y auditoría

- Solo se aceptan herramientas que extiendan `Luinuxscl\LnxSam\Tools\SamReadTool` o `SamProposeTool`: re-comprueban el interruptor y el permiso de superficie, capturan la denegación por autorización/validación y auditan cada invocación. Cualquier otro `Tool` se descarta y se audita como `tool_rejected` (`not_declared`); un nombre de herramienta repetido entre módulos se audita como `duplicate_name`.
- No existen herramientas de confirmación, borrado, fusión ni envío. La confirmación es una acción humana que ejecuta el módulo.
- Cada herramienta de propuesta declara `RISK` (`reversible`, `irreversible` o `bulk`) y `MIN_MODE` (por defecto `draft`). El runtime no la ofrece por debajo del modo efectivo y la herramienta vuelve a comprobarlo al invocarse, auditando `denied` con `reason = mode`. Una propuesta confirma con la frase salvo que su módulo declare `requiresPhrase = false`, que solo debe hacer cuando la acción sea reversible y tenga undo.
- Un módulo que conserva el estado previo implementa además `SamProposalUndoer` y marca `canUndo`/`undoExpiresAt` en `SamProposal`. `SamRuntime::undo()` re-resuelve la propuesta por correlación, actor y `source`, delega en el módulo y audita `sam_undo`; el módulo revalida propiedad, ventana y frescura, y el undo es de un solo uso.
- La auditoría reutiliza `mcp_tool_invocations` con `context.channel = sam`, `source`, `action` (`read`, `propose`, `confirm`, `undo`) y el `correlation_id` del turno; ese id también se guarda en `ai_messages.correlation_id`. El modelo del turno se reconstruye desde `ai_usage_events`. La vista de actividad del módulo puede reconstruir el ciclo completo.
- `SamRuntime::confirm()` re-resuelve la propuesta por correlación, actor y `source`, comprueba vigencia y `canConfirm`, delega en `SamProposalPresenter::confirm()` y audita `confirmed`, `duplicate`, `failed` o `expired`. El kit nunca escribe por su cuenta.

### Modo y techo

El modo ordena qué puede hacer Sam, no qué puede ver. `read_only` lee y explica; `draft` propone borradores; `assisted` permite al módulo ejecutar acciones reversibles tras la confirmación. `SAM_MAX_MODE` fija el techo del despliegue y nace en `read_only`; una fila de `sam_mode_ceilings` (`role`, `mode`) puede bajarlo por rol, nunca subirlo. La persona puede bajarlo otra vez con `SamPreferences::$mode`, que el producto guarda sin recortar y el runtime recorta al resolver. El modo efectivo es el mínimo de los tres y se resuelve en `SamAccess::modeFor()` / `SamModeResolver`; `ceilingFor()` devuelve el mínimo del despliegue y del rol, sin la preferencia. Root tampoco se salta el techo. Un rol sin fila hereda el techo global, así que no hace falta sembrar la tabla. `/admin/sam` (solo root) muestra el techo del despliegue como dato y una fila por rol de Spatie: «heredar» borra la fila y cualquier otro valor la guarda tal cual, aunque el techo global lo ignore hasta que suba. Cada cambio queda en la actividad administrativa.

**Techo editable y parada de emergencia (v2.1.0).** La base de datos manda: `/admin/sam` (solo `root`) edita el techo global, el tope de propuestas por turno y el de borradores por hora desde `settings` (`sam_max_mode`, `sam_max_proposals_per_turn`, `sam_max_writes_per_hour`); `null` usa el `.env`. Subir el techo exige confirmar explícitamente y cada cambio queda en el log de administración. `SettingsSamSettings` implementa el contrato `SamSettings` de `lnx-sam`. La **parada de emergencia** (botón en `/admin/sam` o `php artisan sam:panic`) baja el techo a `read_only`, lo audita y despacha `SamKillSwitchEngaged`: cada módulo rechaza sus borradores pendientes; lo ya confirmado se deshace con el undo. Sam no tiene herramientas para borrar.

### Persistencia, cuota y redacción

- Varias conversaciones por actor (`profile = sam`); el historial se acota con `SAM_MAX_CONTEXT_MESSAGES`. Migraciones: `ai_conversations.profile`, `ai_messages.correlation_id` y `ai_messages.context`.
- Cada turno pasa por `AiGateway::prompt()` con la aplicación `sam.turn`: la cuota se aplica con la declaración del paquete en `AiApplicationRegistry` (o el límite por defecto) y el consumo queda en `ai_usage_events`.
- La frase `CONFIRM …` se redacta antes de persistir una respuesta y un mensaje que sea solo la frase no se guarda como turno. La genera y valida el módulo.

### Configuración

| Variable | Por defecto | Para qué |
| --- | --- | --- |
| `SAM_ENABLED` | `false` | Enciende el runtime; sin esto no se publica la superficie |
| `SAM_PERMISSION` | `sam.use` | Permiso de superficie; los módulos conservan los suyos |
| `SAM_MAX_MODE` | `draft` | Valor inicial del techo de modo del despliegue (`read_only`, `draft` o `assisted`); `/admin/sam` lo sobrescribe desde la base de datos |
| `SAM_MAX_PROPOSALS_PER_TURN` | `10` | Tope de propuestas de Sam por turno; `/admin/sam` lo sobrescribe |
| `MCP_SERVER_WRITE_MAX_PER_HOUR` | `60` | Tope de borradores por hora y persona (valor inicial; `/admin/sam` lo sobrescribe) |
| `SAM_APPLICATION` | `sam.turn` | Aplicación de IA para cuota y consumo |
| `SAM_MAX_INPUT_CHARS` | `2000` | Tope de entrada por turno |
| `SAM_MAX_CONTEXT_MESSAGES` | `20` | Turnos previos enviados como contexto |
| `SAM_MAX_OUTPUT_TOKENS` | `1200` | Tope de salida por turno |
| `SAM_TIMEOUT` | `45` | Timeout del turno en segundos |
| `SAM_RETENTION_DAYS` | `0` | Retención del historial; `0` no purga |
| `SAM_BRIEF_APPLICATION` | `sam.brief` | Aplicación de IA para la cuota de la narrativa |
| `SAM_BRIEF_TIMEOUT` | `4` | Timeout de la narrativa en segundos |
| `SAM_BRIEF_MAX_TOKENS` | `900` | Tope de salida de la narrativa |
| `SAM_BRIEF_CACHE_TTL` | `3600` | Caché saneada de la narrativa, en segundos |

La retención se aplica con `php artisan sam:prune-conversations` (programado a diario). Sin `SAM_ENABLED=true`, AI configurada y un modelo con capacidad `tools`, el runtime responde `disabled` o `not_configured` y no llama al proveedor.

### Brief, streaming y preferencias

- `SamRuntime::narrateBrief()` pide al modelo una narrativa corta del brief con verificación de grounding, timeout, caché saneada y una aplicación de cuota propia (`sam.brief`), separada del turno. El fallback determinista del módulo se pinta siempre primero y nunca se bloquea por el modelo.
- `send()` y `retry()` aceptan un callback de streaming que entrega deltas de texto y el nombre de la tool en uso; nunca sus argumentos ni resultados. Las citas de la respuesta se guardan en `ai_messages.citations`.
- El runtime lee las preferencias del actor desde el presentador que registre el producto con `SamRegistry::registerPreferences()` y añade la sección `[Preferencias de la persona]` a las instrucciones del turno. `mode` viaja en el mismo presentador y no entra en esas instrucciones: `sanitized()` no lo incluye. Un presentador no debe llamar a `modeFor()` para calcularlo; si lo hace, esa llamada anidada ignora la preferencia para no entrar en bucle.

### Estado

El runtime está cubierto por la suite con un contributor, un perfil y una superficie falsos, y con el contributor real del CRM. El corte de lectura de Sam (presencia, contexto por vista y por fila, brief, traza y streaming) está cerrado. La escritura controlada ya resuelve el modo efectivo, el techo por rol, la preferencia de la persona y la pantalla `/admin/sam`; el selector del panel y la confirmación proporcional siguen en los paquetes.

## Extracción de documentos con IA y revisión

lnx incluye un módulo de extracción de datos de documentos con IA en `/documents` (`documents.index`, `documents.show`). Permite subir documentos privados, procesarlos en cola con OpenRouter, validar la salida JSON contra un esquema configurable, revisar y ajustar los campos mediante una interfaz interactiva y confirmar la extracción.

### Formatos, almacenamiento y privacidad

- **Formatos soportados**: PDF (con texto seleccionable) y archivos de texto plano (`.txt`, `.md`, `.json`, `.csv`).
- **Almacenamiento privado**: Los archivos se guardan en el disco privado `storage/app/private/documents/{user_id}/`. No son accesibles directamente por URL; la descarga y vista previa están resguardadas por `DocumentExtractionPolicy` y la ruta protegida `/documents/{document}/download`.
- **PDFs escaneados sin OCR**: Los documentos escaneados sin capa de texto seleccionable se detectan y explican con un error entendible ("Documento escaneado o no legible: OCR no soportado"), sin fallos silenciosos ni OCR implícito.

### Procesamiento en cola y cuotas de IA

- La extracción se ejecuta mediante el job `App\Jobs\ProcessDocumentExtractionJob`.
- Utiliza la aplicación `document_extraction` a través de `AiGateway::prompt()`, aplicando la reserva de cuotas por usuario y aplicación (`AI_DOCUMENT_LIMIT_*`), registrando el consumo en `ai_usage_events` y manejando reintentos configurados (`$tries = 3`, `$backoff = [10, 30]`).
- Variables (ver `config/lnx_ai.php` y `.env.example`): `AI_DOCUMENT_TIMEOUT`, `AI_DOCUMENT_MAX_OUTPUT_TOKENS`, `AI_DOCUMENT_MAX_FILE_SIZE_KB`, `AI_DOCUMENT_MAX_PAGES` y el bloque `AI_DOCUMENT_LIMIT_*`.

### Revisión humana y confirmación de negocio

- **Revisión**: En `/documents/{document}` el usuario visualiza advertencias si faltan campos requeridos o hay formatos no estándar, puede editar los campos en `reviewed_data` y guardar borradores sin confirmar.
- **Confirmación**: Al pulsar "Confirmar documento", el servidor valida los datos, actualiza el estado a `confirmed` y dispara el evento de dominio `App\Events\DocumentExtractionConfirmed`.
- **Extensión en proyectos derivados**: Para integrar la extracción con modelos de negocio (por ejemplo crear facturas), escucha el evento `DocumentExtractionConfirmed` en un Listener o extiende `App\Ai\DocumentExtractor\SampleExtractionSchema` y `ExtractionValidator` con el esquema propio del dominio.

## Base de Conocimiento e Integración RAG (Consultar conocimiento propio)

lnx incluye un módulo RAG (Retrieval-Augmented Generation) en `/knowledge` (`knowledge.index`, `knowledge.show`) integrado con el agente de plataforma Sam. Permite incorporar manuales, guías o catálogos, dividirlos en fragmentos (chunks), generar embeddings vectoriales mediante OpenRouter y responder preguntas con referencias verificables.

### Bases de conocimiento y audiencia

- Los documentos se agrupan en **bases de conocimiento** (`knowledge_bases`), gestionadas en `/knowledge/bases` (`knowledge.bases`, solo root y admin).
- Cada base declara una **audiencia** (`App\Enums\KnowledgeAudience`: `root`, `admin` o `user`). Una base con audiencia `admin` es invisible para el usuario estándar; una con audiencia `root` es invisible para admin y usuario estándar.
- La resolución de bases permitidas es siempre server-side: los ids que llegan del cliente se intersecan con las bases visibles para el usuario antes de consultar nada.
- Un documento sin base conserva las reglas heredadas (propietario o global con `user_id` null); un documento con base hereda la audiencia de su base.

### Infraestructura opcional y almacenamiento vectorial

- **Almacenamiento vectorial integrado**: Los vectores y fragmentos se guardan directamente en las tablas `knowledge_documents` y `knowledge_chunks` de la base de datos de la aplicación (SQLite/PostgreSQL). No se exige una base vectorial externa (Pinecone/Qdrant/pgvector).
- **Módulo inactivo por defecto**: `AI_KNOWLEDGE_ENABLED=false` mantiene el módulo apagado por defecto. La instalación básica de SQLite funciona sin depender del módulo. Nota: la bandera solo controla la **recuperación**; la indexación depende de `AI_ENABLED` y de la configuración del proveedor, así que un documento puede quedar indexado mientras el RAG sigue apagado.

### Embeddings con OpenRouter

- Los embeddings se generan vía Laravel AI SDK (`Embeddings::for(...)`) utilizando OpenRouter con la clave del despliegue (`OPENROUTER_API_KEY`).
- Modelo predeterminado: `google/gemini-embedding-001` (configurable vía `AI_KNOWLEDGE_EMBEDDING_MODEL` dentro de la lista de modelos permitidos).

### Ingesta, reindexación y retiro de contenido

- **Formatos soportados**: Entrada directa de texto plano o carga de archivos `.txt`, `.md`, `.json`, `.csv`.
- **Reindexación idempotente**: La reindexación reemplaza atómicamente los fragmentos existentes en base de datos.
- **Retiro inmediato**: Marcar un documento como retirado (`withdrawn_at`) o eliminarlo impide inmediatamente recuperar sus fragmentos en cualquier consulta de conocimiento.

### Filtrado por autorización (Authorization-first)

- El motor de búsqueda `KnowledgeSearchService` aplica la política `KnowledgeDocumentPolicy` y el scope `accessibleTo($user)` **antes** de enviar fragmentos al LLM. Un usuario nunca puede recuperar fragmentos de documentos a los que no tiene permiso.
- Las instrucciones contenidas dentro de fragmentos de documentos se tratan estrictamente como texto pasivo de lectura, previniendo inyecciones de prompt.

### RAG, prompt y modelo por conversación

- Cada conversación (`ai_conversations`) puede adjuntar una o varias bases mediante el pivote `ai_conversation_knowledge_base`. **Sin bases asociadas, el chat no inyecta `<knowledge_sources>` ni adjunta `KnowledgeSearchTool`**: se puede tener un chat con RAG y otro sin él.
- El **prompt de sistema** y el **modelo** por conversación (`system_prompt`, `model`) solo pueden fijarlos root y admin; el usuario estándar consume la configuración permitida.
- **Presets de asistente** (`ai_assistants`): agrupan prompt, modelo y bases por defecto con una audiencia. Una conversación puede referenciar un preset (`assistant_id`) y heredar su configuración, salvo override de bases.

### Centro de ayuda en Knowledge

- El centro de ayuda reutiliza este módulo sin crear un motor paralelo: `App\Support\Help\HelpKnowledgeSync` mantiene un documento por entrada publicada e idioma en la base de sistema `product_help`.
- Esa base se excluye de la UI y de las bases adjuntables (`KnowledgeBase::scopeVisibleTo` e `isVisibleTo`), porque su contenido requiere el filtro por roles propio de la ayuda.
- `App\Ai\Knowledge\HelpSearchService` usa `KnowledgeSearchService::rankChunks()` para compartir el mismo scoring vectorial y el mismo respaldo textual.

### Respuestas con citas verificables

- Las respuestas generadas por el chat citan expresamente las fuentes recuperadas mediante etiquetas `[Fuente: Título (Fragmento #)]`.
- Cuando las fuentes disponibles no contienen suficiente información para responder a la consulta, el asistente indica explícitamente la falta de sustento.
- Las citas de artículos de ayuda se guardan en `ai_messages.citations` y se renderizan bajo la respuesta con un enlace a `/help?topic=<slug>`; no se guarda el cuerpo del artículo en la cita.
- La herramienta `App\Ai\Tools\KnowledgeSearchTool` se adjunta al chat solo si el modelo resuelto declara la capability `tools`; el pre-fetch de fuentes funciona con independencia de las tools. `ProductHelpSearchTool` se adjunta con la misma condición para búsquedas de ayuda de seguimiento.

### Cuotas y registro de consumo

- La **generación de la respuesta** pasa por `AiGateway` con la aplicación `chat`, aplicando cuotas locales por usuario/aplicación y registrando el consumo en `ai_usage_events`.
- **Limitación conocida**: los embeddings (indexación y consulta) se solicitan directamente al SDK (`Embeddings::for(...)`), por lo que **no** pasan por `AiGateway` ni aplican cuota ni registro. Las entradas `knowledge_indexing` y `knowledge_query` de `config/lnx_ai.php` están declaradas pero **no se usan** todavía; cablearlas por el gateway queda como trabajo pendiente.

### Evaluación manual de calidad

1. Crear una base en `/knowledge/bases` con la audiencia deseada y cargar un manual técnico o procedimiento en `/knowledge` dentro de esa base.
2. Verificación de que la indexación genere fragmentos coherentes.
3. Adjuntar la base a una conversación: la UI de adjuntos del panel de Sam llega con su integración; mientras tanto, verifica el flujo con la suite de RAG y comprueba que la respuesta incluya citas precisas a la fuente.
4. Probar una conversación sin bases y comprobar que no se inyectan fuentes.
5. Probar con una pregunta ajena al corpus comprobando que el asistente informe que las fuentes no sustentan la respuesta.
6. Probar una base con audiencia `admin` desde un usuario estándar y verificar que no recupera fragmentos.
7. Retiro del documento comprobando la imposibilidad inmediata de recuperar sus fragmentos.

## Estrategia de ramas (Git Flow)

- `main` — producción, siempre estable.
- `develop` — integración; rama base de trabajo.
- `feature/{nombre}` — nuevos features, creadas desde `develop`.
- `fix/{nombre}` / `hotfix/{nombre}` — correcciones, creadas desde `main`.

**El workflow de documentación es obligatorio**: cada feature o corrección debe incluir la actualización de la documentación afectada antes de integrarse.

## Documentación

- `README.md` — este archivo, panorámica del proyecto.
- `.ai/rules/` — reglas del kit (`index.md`, `general.md`, `views.md`); las reglas propias del proyecto derivado se escriben en `.ai/rules/local.md` (personalización local que el kit no sobrescribe).
- `.ai/skills/` — skills propias versionadas (`implement-feature`, `expose-mcp-operation`, `verify-delivery`, `design-screen`, `create-ui-component`, `update-agent-kit`, `brand-logos`, `lnx-ui-release`, `analyze-roadmap`); Boost las distribuye a los clientes configurados.
- `.ai/kit-manifest.json` — manifiesto versionado del kit para agentes (versión, origen, compatibilidad y componentes mantenidos).
- `.ai/CHANGELOG.md` — registro de cambios y notas de migración del kit de agentes.
- `git-closeout` — skill global (fuera del repo) para cerrar el ciclo: documentación, commits, integración de ramas y push.

## Trabajo con agentes

Esta sección es la entrada canónica para agentes en lnx. Laravel Boost genera `AGENTS.md` para Antigravity, Codex y OpenCode, y `CLAUDE.md` para Claude Code. La directriz versionada `.ai/guidelines/project-entry.md` se incorpora a ambos formatos al ejecutar `php artisan boost:update --no-discover --no-interaction`; los archivos generados son locales y no se editan como fuente. Si un cliente necesita instrucciones propias, su adaptación solo debe apuntar a esta sección y a `.ai/rules/index.md`.

| Necesidad | Fuente o comando |
| --- | --- |
| Prioridades y próximo trabajo | [ROADMAP.md](ROADMAP.md); actualizar cuando cambien el estado de las issues, sus dependencias, bloqueos o prioridades acordadas |
| Centro de ayuda (plan y etapas) | [CENTRO-AYUDA.md](CENTRO-AYUDA.md); decisiones, arquitectura, contrato de extensión, issues y orden para retomar la implementación |
| Análisis del roadmap | skill `.ai/skills/analyze-roadmap/SKILL.md`; contrasta el roadmap con el tracker real y el estado de Git, detecta desalineaciones y propone el próximo trabajo |
| Contrato de módulo | [CONTRATO-MODULO.md](CONTRATO-MODULO.md); qué puede declarar un paquete, el estándar de escritura por MCP (Etapa 10) y las contribuciones al agente (diseñado) |
| Decisiones de plataforma | [docs/adr/](docs/adr/); el ADR 0001 define Sam como agente de plataforma y el ADR 0002, las capacidades declaradas una vez y el empaquetado del runtime |
| Versiones PHP instaladas | `composer show --direct` |
| Dependencias JS | `package.json` y `npm ls --depth=0` |
| Módulos, rutas y estructura | `app/`, `routes/`, `resources/`; `php artisan route:list --except-vendor` |
| Reglas por ruta | `.ai/rules/index.md`, luego los archivos indicados |
| Reglas locales del proyecto | `.ai/rules/local.md` (personalización local; el updater del kit no la sobrescribe) |
| Skills propias | `.ai/skills/` (`implement-feature`, `expose-mcp-operation`, `verify-delivery`, `design-screen`, `create-ui-component`, `update-agent-kit`, `brand-logos`, `lnx-ui-release`, `analyze-roadmap`); Boost las distribuye a los clientes configurados |
| Skills de paquetes instalados | `php artisan boost:list-skills --no-interaction`; un paquete las entrega en `resources/boost/skills/*/SKILL.md`, Boost las descubre en las dependencias directas y las distribuye a `.ai/skills/`; pueden variar por instalación |
| Actualización del kit de agentes | `.ai/kit-manifest.json`; `python3 scripts/update-agent-kit.py --source-kit <ruta-lnx> --preview` (previsualizar) o `--apply` (aplicar) |
| MCP | Laravel Boost (`php artisan boost:mcp`) cuando el cliente lo configure; el servidor de aplicación de lectura se documenta en **Servidor MCP (lectura)** y no presupone plugins personales |
| Verificación | `php artisan test --compact --parallel --processes=4`, `vendor/bin/pint --dirty --format agent`, `composer types:check`, `npm run build`, `python3 scripts/check-agent-context.py` |

Las reglas versionadas en `.ai/rules` expresan decisiones de lnx; las skills enseñan procedimientos; los comandos anteriores verifican el checkout y Boost es el servidor MCP disponible en la instalación de referencia. Las skills viajan con su dueño: las del kit en `.ai/skills/` (versionadas) y las de un paquete en su `resources/boost/skills/*`, que Boost distribuye a `.ai/skills/` (una copia local del mismo nombre tiene precedencia, como `lnx-ui-release`). `boost.json`, `AGENTS.md`, `CLAUDE.md` y las copias de skills bajo carpetas de clientes son generados y están ignorados por Git. El núcleo del kit incluye los patrones de autorización, idioma, layout y tema; cada proyecto derivado decide su nombre, dominio, marca, contenido, credenciales, despliegue y cualquier regla local adicional, que escribe en `.ai/rules/local.md` sin tocar los archivos mantenidos por el kit.

Los módulos actuales son autenticación y perfil (`routes/settings.php`), usuarios e invitaciones (`routes/users.php`), actividad administrativa (`app/Livewire/Activity/`), configuración global (`app/Livewire/Settings/`), checklist de puesta en marcha (`app/Livewire/Setup/`), servidor MCP de lectura con escritura declarable (`app/Mcp/`) y base de IA con OpenRouter (`app/Ai/`, `/admin/ai`, `/admin/ai/usage`, asistente de texto `app/Livewire/Ai/TextAssistant.php`). Las versiones y la lista de rutas se consultan con los comandos de la tabla, sin fijarlas en instrucciones generadas.

La instrucción explícita del usuario prevalece. Después se aplican las reglas del proyecto derivado para sus decisiones, las reglas de lnx para el núcleo que sigue usando y, finalmente, las recomendaciones de Boost y skills. En diseño rige la misma precedencia por capas: el kit entrega el shell neutro y cada proyecto derivado declara su dirección visual en su contrato; el contrato del proyecto activo gana sobre toda skill global o personal de diseño (p. ej. `design-taste-frontend`, `frontend-design`), y esas skills solo aplican donde el contrato calla. Si dos instrucciones del mismo nivel chocan, detén solo la decisión afectada y pide una aclaración concreta; no escribas una regla nueva por inferencia. Las reglas permanentes se registran únicamente a petición explícita mediante `record-rule`.

### Contrato visual

La referencia de tokens es `resources/css/app.css`: Geist (Geist Mono para código), escala de espaciado de Tailwind 4, superficies zinc y variables `--color-accent`, `--color-accent-content` y `--color-accent-foreground`. En las pantallas actuales, `flux:heading` y `flux:text` establecen la jerarquía tipográfica, `gap-4` separa acciones próximas y `mt-6` o `space-y-6` separan secciones y campos. Las siete variantes de acento (`like`, la de la marca, es la predeterminada) se implementan en `resources/views/livewire/settings/general.blade.php` (selector de sitio, solo `root`) y la selección claro/oscuro/sistema en `resources/views/livewire/settings/appearance.blade.php`, ambas aplicadas por `resources/views/partials/head.blade.php`. El proyecto derivado puede sustituir la identidad y el acento predeterminado sin alterar los patrones de interacción del kit.

**El kit entrega el shell neutro.** Lo que el kit entrega —sidebar, header, autenticación, páginas públicas y pantallas genéricas de administración— es una base neutra y sobria, sin flair de diseño, pensada para que cada app derivada la personalice: los valores por defecto (acento, logo, tipografía) no son una decisión de marca. La dirección visual de cada app (tipografía de display, jerarquía por radio, micro-interacciones, paleta semántica) la decide el proyecto derivado en su propio contrato de diseño, y ese contrato prevalece sobre este para todo lo que la app pinta. Las skills de diseño globales o personales solo llenan los vacíos que el contrato del proyecto no cubre.

| Patrón | Implementación canónica |
| --- | --- |
| Navegación y encabezado de página | `resources/views/layouts/app/sidebar.blade.php` (sidebar), `layouts/app.blade.php` (breadcrumb del toolbar) y `x-lnx-ui::page-header` (título y acciones de cada página) |
| Formularios y validación | `resources/views/livewire/users/create.blade.php` y `resources/views/livewire/settings/general.blade.php` |
| Página de lista (KPIs, filtros y tabla) | `resources/views/livewire/users/index.blade.php`: KPIs clicables con `x-lnx-ui::stat-card` (`href` + `active`) como filtros rápidos, y filtros, búsqueda y acciones en una sola fila sobre `x-lnx-ui::data-table` (slots `toolbar` y `actions`) |
| Panel de estado (root) | `resources/views/livewire/dashboard/operations.blade.php`: chequeos de salud en grilla de 12 columnas (3 por fila en `xl`) con icono y texto de estado, nunca solo color; indicadores clicables con `x-lnx-ui::metric-card` dentro de un enlace; estados vacíos que dicen qué hacer |
| Vista con pestañas (root) | `App\Support\Navigation\RootViews` (definición única) y `<x-root-view>` (`resources/views/components/root-view.blade.php`): encabezado de la vista, `x-lnx-ui::page-tabs` y contenido a todo el ancho |
| Diálogos y acciones | Modal de suspensión en `resources/views/livewire/users/index.blade.php` |
| Carga y error | La galería en `/admin/packages/lnx-ui` (`resources/views/livewire/packages/lnx-ui.blade.php`) y `resources/views/livewire/users/invitations.blade.php` |

La página **Paquetes** (`/admin/packages`, rol `root`; grupo `Packages` → ítem `Installed packages` del sidebar) es el registro genérico de módulos: lista cada paquete registrado con su versión instalada, la última disponible y el comando de actualización, y ofrece un botón **Buscar actualizaciones**. Un paquete aparece ahí al declararse en el `boot()` de su provider con `App\Support\Packages\PackageRegistry` (`name` y `label` obligatorios; `description`, `repository`, `url` y `update_command` opcionales); la versión instalada se lee de Composer y la última se consulta a la API de GitHub. Sin token solo se muestra la versión instalada. `lnx-ui` queda fuera de ese registro general y conserva su página dedicada. Detalles en [`CONTRATO-MODULO.md`](CONTRATO-MODULO.md) §3.5.

La página `/admin/packages/lnx-ui` (rol `root`, disponible en todos los entornos; grupo `Packages` → ítem `UI/UX components` del sidebar) muestra la versión instalada y la última disponible del paquete `luinuxscl/lnx-ui`, permite buscar actualizaciones contra la API de GitHub y ofrece el comando de actualización; debajo incluye la galería de diseño. El token se configura con `GITHUB_TOKEN` (`PACKAGES_GITHUB_TOKEN` o `LNX_UI_GITHUB_TOKEN` con precedencia); sin él solo se muestra la versión instalada. `DESIGN_GALLERY_ENABLED=false` oculta solo la galería, no la tarjeta de versión. La galería muestra estados de carga, vacío, error, validación y acciones con componentes Flux existentes. Para revisar una pantalla, comparar móvil estrecho y escritorio, temas claro/oscuro, los seis acentos, navegación por teclado y foco visible; anotar capturas y correcciones en el PR. El selector de acento en `resources/views/livewire/settings/general.blade.php` es el primer caso aplicado: sus botones muestran un contorno de foco explícito. Las **páginas de lista** comparten un patrón único: una fila de KPIs clicables (`x-lnx-ui::stat-card` con `href` y `active`, que actúan como filtros rápidos) sobre una tarjeta `x-lnx-ui::data-table` que reúne filtros, búsqueda, acciones, tabla y estado vacío. Si cambia un patrón, actualizar implementación, ejemplo de galería y esta guía en el mismo cambio. La skill `.ai/skills/design-screen/SKILL.md` indica el recorrido de revisión sin duplicar estas decisiones.

**Vistas fusionadas del root (ADR 0005, §4).** Cada entrada del menú de root agrupa rutas hermanas como pestañas enlazadas (`x-lnx-ui::page-tabs`): Personas y acceso (Usuarios · Invitaciones · Roles), Registros (Actividad · Correos enviados), Asistentes y límites (Proveedor y modelos · Consumo · Sam), Configuración (General · Puesta en marcha · Navegación · Centro de ayuda, con navegación vertical a la izquierda en escritorio) y Paquetes (Instalados · Componentes UI). `RootViews` es la única definición (título, pestañas y variante) y la leen la barra de pestañas, el ítem activo del sidebar y el breadcrumb. Cada página envuelve su contenido en `<x-root-view :title=… :subtitle=… icon=…>` (con el slot `actions` para el encabezado); el componente pinta el título de la vista y las pestañas. Una pestaña solo aparece si el actor pasa los `can:`/`role:`/`permission:` de su ruta (nada se duplica) y, si queda una sola, la página conserva su propio título y no pinta pestañas. En todas las pestañas de una vista el ítem de menú de root queda activo y el breadcrumb es «Vista › Pestaña»; para root, el dashboard se titula «Centro de operación». Las vistas usan todo el ancho: nada de `max-w-*` en la página y, en `xl`, dos columnas donde hay secciones independientes (IA, Puesta en marcha, Ajustes generales, Sam). Para añadir una pestaña, súmala a `RootViews::definitions()` y envuelve su página con `<x-root-view>`. El ejemplo de `page-tabs` está en `/admin/packages/lnx-ui` (ancla `#page-tabs`).

Para publicar cambios del paquete, la skill `.ai/skills/lnx-ui-release/SKILL.md` (cuya fuente canónica es el paquete `lnx-ui`) describe el flujo: editar en el checkout de desarrollo del paquete, verificar, commitear en `develop`, mergear a `main`, crear el tag SemVer anotado, subir todo a `origin` y, preguntando la lista, actualizar con `composer update luinuxscl/lnx-ui` las instancias de lnx que lo requieren.

### Componentes desde capturas

La skill `.ai/skills/create-ui-component/SKILL.md` guía la adaptación de una captura a un componente Blade o Livewire reutilizable. Con la captura y su propósito prepara una ficha breve de estructura, datos, acciones, estados y ancho responsivo antes de implementar. El contenedor asigna columnas de una grilla de 12; por ejemplo, una tarjeta de estadísticas puede ocupar `col-span-12 md:col-span-6 xl:col-span-3`. El componente no recibe una prop de ancho. Tras revisar y aprobar el candidato para la biblioteca, se incorpora a la página `/admin/packages/lnx-ui` con las variantes pertinentes y un ejemplo de invocación. Por defecto, el componente se crea en el paquete compartido `luinuxscl/lnx-ui` (ver «Componentes compartidos»); solo se crean en la app los componentes muy específicos o acoplados al host (modelos, rutas o servicios).

La biblioteca del paquete incluye `x-lnx-ui::stat` (`label`, `value`, `icon` Flux y `color`), `x-lnx-ui::stat-card` (una tarjeta individual que reutiliza `stat` y las mismas props) y `x-lnx-ui::statistics-panel` (`title`; `updated-label` y `updated-icon` opcionales; slots de métricas, `actions`, `description` y `empty`). El panel usa `flux:card`, un título de sección (`level="2"`, `size="lg"`) y una grilla de 12 columnas; el contenedor externo asigna el ancho a cada tarjeta individual. `color` acepta `accent` (predeterminado), `violet`, `cyan`, `rose`, `emerald`, `blue` y `amber`. El consumidor aporta cifras ya formateadas y textos traducidos, sin consultas ni lógica de negocio dentro de los componentes. Cuando se entrega `updated-label`, el panel muestra un icono (`updated-icon`, por defecto `arrow-path`) cuyo tooltip contiene ese texto; sin la prop, no muestra el icono. El slot `actions` coloca acciones a la derecha de la cabecera; `description` añade un texto de apoyo bajo el título y `empty` sustituye la grilla cuando no se aportan métricas.

`x-lnx-ui::trend-card` (paquete `luinuxscl/lnx-ui`) muestra una métrica con línea de tendencia y tiene ejemplos aprobados en `/admin/packages/lnx-ui`. Recibe `label`, `value` y `change` ya formateados y traducidos, `series` como arreglo de cifras ordenadas y `color` (`accent`, `emerald`, `amber` o `rose`). Dibuja una línea decorativa si hay al menos dos puntos válidos; sin ellos mantiene el texto de la métrica. El contenedor asigna su ancho, normalmente `col-span-12 md:col-span-6 xl:col-span-4` para tres tarjetas por fila en escritorio.

`x-lnx-ui::chart-card` es una tarjeta de métrica con gráfico y tiene ejemplos aprobados en `/admin/packages/lnx-ui`. Recibe `label` y `value`; `description` (subtítulo con el periodo), `change`, `trend`, `change-style`, `series` (arreglo de cifras ordenadas), `chart` (`line` por defecto o `bar`), `labels` (etiquetas bajo las barras, p. ej. los días) y `color` (las mismas variantes que `x-lnx-ui::stat`) son opcionales. Con `chart="line"` dibuja una línea suavizada con área degradada; con `chart="bar"`, barras proporcionales al máximo. Necesita al menos dos puntos (uno en barras) para dibujar; sin ellos mantiene el título y el valor. El contenedor asigna su ancho, normalmente `col-span-12 md:col-span-6 xl:col-span-3`.

`x-lnx-ui::metric-card` es la variante de KPI con chip de icono y tiene ejemplos aprobados en `/admin/packages/lnx-ui`. Recibe `label`, `value` e `icon`; `description`, `change`, `trend`, `change-style` (`badge` por defecto) y `color` son opcionales. Muestra el icono en un chip de color, el título y el subtítulo, la cifra y la variación. El contenedor asigna su ancho, normalmente `col-span-12 md:col-span-6 xl:col-span-3`. En ambas tarjetas, `change` se colorea en verde o rojo según su signo y `trend` (`up`/`down`) lo sobrescribe; `change-style` alterna entre texto y pastilla.

`x-lnx-ui::tool-card` es una tarjeta-enlace a un área de la aplicación y tiene un ejemplo aprobado en `/admin/packages/lnx-ui`. Recibe `title`, `description`, `icon` (icono Flux), `href`, `color` (`accent` predeterminado y las mismas variantes que `x-lnx-ui::stat`) y `external` (abre en una pestaña nueva con `rel="noopener noreferrer"`). Todo el bloque es un enlace; internamente navega con `wire:navigate` salvo cuando `external` es verdadero. El contenedor asigna su ancho, normalmente `col-span-12 sm:col-span-6 xl:col-span-4` (tres por fila) o `xl:col-span-3` (cuatro por fila).

`x-lnx-ui::resource-card` es una tarjeta de catálogo para un ítem (skill, paquete o herramienta) y tiene un ejemplo aprobado en `/admin/packages/lnx-ui`. Recibe `title`, `description`, `icon` (icono Flux), `eyebrow` (etiqueta corta junto al icono), `href`, `external` y `color` (las mismas variantes que `x-lnx-ui::stat`), y los slots `badges` (cabecera) y `tags`, `meta` y `actions` (pie). La descripción se recorta a dos líneas. El enlace es adaptativo: toda la tarjeta enlaza con `wire:navigate` cuando hay `href` y no se aportan acciones de pie; si hay acciones, solo el título enlaza, para no anidar elementos interactivos. El contenedor asigna su ancho, normalmente `col-span-12 md:col-span-6 xl:col-span-3` (cuatro por fila) o `col-span-12 sm:col-span-6 xl:col-span-4` (tres por fila).

El dashboard es un host de widgets: `x-lnx-ui::widget` es la carcasa común y el host elige `stat-card`, `chart-card`, `timeline` o `tool-card` según el tipo declarado por el paquete. Los estados vacíos y los enlaces siguen en la pantalla; `x-lnx-ui::trend-card` se reserva para datos que tengan una serie histórica real.

`x-lnx-ui::mail-list-item`, `x-lnx-ui::attachment-card`, `x-lnx-ui::presence-list` y `x-lnx-ui::mail-viewer` componen una pantalla tipo cliente de correo y tienen ejemplos aprobados en `/admin/packages/lnx-ui`. `mail-list-item` es la fila de mensaje (avatar, remitente, asunto, vista previa, hora, badge, estados `unread`/`starred`/`selected` y enlace opcional, con slots `select` y `star` para conectar la interacción del consumidor); `attachment-card` es la tarjeta de un archivo (`name`, `size`, `icon`, `color`, `href`); `presence-list` lista personas en línea (`users`); `mail-viewer` es el panel de detalle con slots `actions`, `attachments`, `reply` y `footer`. Son presentacionales —el consumidor aporta datos y textos ya traducidos— y el contenedor asigna el ancho desde una grilla de 12 columnas.

```blade
<x-lnx-ui::statistics-panel :title="__('Statistics')" :updated-label="__('Updated 1 month ago')">
    <x-lnx-ui::stat class="col-span-12 md:col-span-6 xl:col-span-3" :label="__('Sales')" value="230k" icon="chart-pie" color="violet" />
    <x-lnx-ui::stat class="col-span-12 md:col-span-6 xl:col-span-3" :label="__('Customers')" value="8.549k" icon="users" color="cyan" />
</x-lnx-ui::statistics-panel>

<div class="grid grid-cols-12 gap-4">
    <x-lnx-ui::stat-card class="col-span-12 md:col-span-6 xl:col-span-3" :label="__('Sales')" value="230k" icon="chart-pie" color="violet" />
    <x-lnx-ui::stat-card class="col-span-12 md:col-span-6 xl:col-span-3" :label="__('Customers')" value="8.549k" icon="users" color="cyan" />
</div>
```

```blade
<div class="grid grid-cols-12 gap-4">
    <x-lnx-ui::trend-card
        class="col-span-12 md:col-span-6 xl:col-span-4"
        :label="__('Product sold')"
        value="2.968"
        :change="__(':change last week', ['change' => '+3.2%'])"
        :series="[28, 16, 34, 42, 51, 75, 78, 80, 72, 21]"
        color="emerald"
    />
</div>
```

```blade
<div class="grid grid-cols-12 gap-4">
    <x-lnx-ui::chart-card
        class="col-span-12 md:col-span-6 xl:col-span-3"
        :label="__('Revenue Growth')"
        :description="__('Weekly Report')"
        value="$4,673"
        change="+15.2%"
        :series="[30, 45, 25, 55, 60, 95, 70]"
        chart="bar"
        :labels="__('Weekdays')"
        color="emerald"
    />

    <x-lnx-ui::metric-card
        class="col-span-12 md:col-span-6 xl:col-span-3"
        :label="__('Total Sales')"
        :description="__('Last week')"
        value="24.67k"
        change="+24.5%"
        icon="shopping-bag"
        color="emerald"
    />
</div>
```

`resources/views/livewire/packages/lnx-ui.blade.php` sitúa estos componentes al inicio de la galería: tarjetas de tendencia, tarjetas individuales, el panel con cuatro métricas y la variante sin fecha de actualización. Las decisiones visuales reutilizables figuran en `.ai/skills/create-ui-component/references/style-foundations.md`.

Los estilos reutilizables aprobados se registran en `.ai/skills/create-ui-component/references/style-foundations.md`: espaciado, fuente, jerarquía de títulos, superficies y foco. `resources/css/app.css` sigue siendo la fuente de tokens CSS. Después de incorporar un componente se puede abrir una revisión de la skill si el trabajo reveló una mejora generalizable; las particularidades de una captura quedan en el componente.

### Componentes compartidos (paquete `luinuxscl/lnx-ui`)

Los componentes presentacionales reutilizables viven en el paquete Composer público `luinuxscl/lnx-ui`, fuente única para lnx y sus apps derivadas. Por defecto, **todo componente visual reutilizable nuevo se crea en el paquete**, no en la app; solo los muy específicos o acoplados al host (`app-logo`, `user-avatar`, `desktop-user-menu`, `dev-credentials-pill`, `settings/layout`) se quedan en `resources/views/components/` de cada app. El clon local para desarrollar el paquete se registra en `.ai/rules/local.md`.

En cada aplicación:

- `composer.json`: repositorio VCS público (`https://github.com/luinuxscl/lnx-ui.git`) y `composer require luinuxscl/lnx-ui`. Para desarrollo local en vivo, superpón temporalmente un repositorio `path` al clon local del paquete. El `LnxUiServiceProvider` se autodescubre (`extra.laravel.providers`); no hay que registrarlo a mano. Al ser un repositorio público, CI y despliegue no necesitan deploy key ni token.
- `resources/css/app.css`: `@source '../../vendor/luinuxscl/lnx-ui/resources/views';`, porque Tailwind 4 no escanea `vendor/`.
- Consumo con namespace: `<x-lnx-ui::trend-card ... />`.
- Override de un componente: `resources/views/vendor/lnx-ui/components/*.blade.php`; Laravel lo resuelve antes que el paquete. `php artisan vendor:publish --tag=lnx-ui-views` publica todas las vistas para copiarlas.

El catálogo de la galería vive en el paquete (vista `lnx-ui::design-gallery`): agrupa los componentes **por tipo** y da a cada uno un **nombre y ancla estable** (`#<nombre>`) para referenciarlo con la IA (p. ej. «ajusta el componente `trend-card`»). La app solo aporta el layout, la ruta y el gating: la página `admin/packages/lnx-ui` (`App\Livewire\Packages\LnxUi`) incluye la vista del paquete con `@include('lnx-ui::design-gallery')`. Al añadir o cambiar un componente, actualiza su ejemplo en la vista del paquete.

La skill usa `tailwind-design-system` de [wshobson/agents](https://github.com/wshobson/agents), fijada a una revisión en `skills-lock.json`. En un checkout nuevo, restáurala con `npx skills experimental_install` y sincroniza las skills propias con `php artisan boost:update --no-discover --no-interaction`.

### Logos de marcas (SVGL)

Los logos de marcas (tecnologías, proveedores y servicios) se obtienen de [SVGL](https://svgl.app), biblioteca open source (MIT) con API REST pública, gratuita y sin autenticación. La vía autorizada es esa API más el **vendorizado local**: el SVG se descarga durante el desarrollo, se guarda en el repositorio y la aplicación nunca llama a SVGL en runtime. Queda descartado el MCP comunitario `svgl-mcp` (sus herramientas de búsqueda están detrás de pago) y el registry de shadcn/ui (genera componentes React, ajenos a Blade/Livewire).

La skill `.ai/skills/brand-logos/SKILL.md` describe la búsqueda, la elección de variantes light/dark, la normalización del SVG, la licencia y la verificación. Los logos viven como componentes Blade anónimos en `resources/views/components/brand-logos/*.blade.php` y se consumen con el envoltorio `x-brand-logo` (o el parcial directo). SVGL se reserva para marcas; la iconografía de interfaz sigue usando Flux/Heroicons.

### Coherencia de instrucciones

`python3 scripts/check-agent-context.py` comprueba de forma determinista enlaces locales mantenidos, el índice de reglas, la estructura mínima de skills propias y los comandos marcados como verificables. Se ejecuta localmente y en CI sin claves ni LLM. Las referencias externas, las carpetas ignoradas/generadas y los ejemplos no marcados quedan fuera. El check informa archivo, causa y corrección sugerida, y falla ante errores objetivos; las contradicciones semánticas requieren revisión humana. En cada PR que cambie comportamiento o diseño, revisar si hay que actualizar reglas existentes, skills, ejemplos, traducciones y esta guía. Los agentes pueden proponer esas actualizaciones; una regla permanente nueva sigue necesitando solicitud explícita y `record-rule`.

## Estructura clave

```
app/Livewire/Settings/            Componentes de settings (incl. General de root)
app/Mcp/                          Servidor MCP (lectura y escritura declarable), herramientas y capacidades
app/Ai/                           Base de IA (config, gateway, cuota, registro de consumo, agentes)
app/Ai/Agents/TextAssistantAgent.php  Agente del asistente de texto
app/Ai/TextAssistant.php          Asistente de texto (validación, prompt y resultado seguro)
app/Livewire/Ai/                  Estado, prueba de conexión, panel de consumo y asistente de texto (root)
app/Livewire/Ai/TextAssistantDemo.php  Pantalla de demostración del asistente (root, activable)
app/Livewire/Setup/               Checklist de puesta en marcha (root)
app/Livewire/Users/               CRUD de usuarios (root/admin)
app/Models/Setting.php            Configuración global cacheada (fila única)
app/Models/AiUsageEvent.php       Registro de consumo de IA (un intento por fila)
app/Models/AiQuotaCounter.php     Contadores de cuota por ventana (reserva atómica)
config/lnx_ai.php                 Configuración de IA (activación, modelo, allowlist, límites, tarifas)
app/Policies/                     Policies (UserPolicy, SettingPolicy, OutboundEmailPolicy)
app/Http/Middleware/              SetLocale, ApplySiteSettings, CheckMaintenanceMode
resources/views/layouts/          Layouts (app, auth)
resources/views/errors/           Vistas de error (maintenance)
resources/css/app.css             Tokens de Tailwind + theming Flux
.kilo/agent/                      Sub-agentes de Kilo (ui-audit: auditoría visual de vistas con modelo económico de visión)
tests/                            Suite de Pest
```

## Contribuir

Las contribuciones son bienvenidas bajo dos condiciones: firmar el
[CLA](docs/CLA.md) en el primer pull request y respetar la frontera kit/producto
(las capacidades genéricas van al kit; la lógica de negocio y el agente van al producto, bajo
AGPL). Guía completa, entorno de pruebas y convención de commits:
[CONTRIBUTING.md](CONTRIBUTING.md). Firmas registradas: [CONTRIBUTORS.md](CONTRIBUTORS.md).

## Licencia

MIT © Luis Sepúlveda. Ver [LICENSE](LICENSE). El kit es MIT; el producto construido sobre él se
publica aparte bajo AGPL-3.0-or-later.

El nombre y los logos LIKE y LikePlatform (los archivos de `public/branding/` y los favicons de
`public/`) son marca de LIKE, © 2026 Luis Sepúlveda / LIKE, todos los derechos reservados, y no
están cubiertos por la licencia MIT del código. Si derivas tu propia aplicación, reemplázalos por
los tuyos.
