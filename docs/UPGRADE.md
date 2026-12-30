# Actualizar un proyecto derivado

Cada release del kit puede traer cambios que un proyecto derivado **sí** debe
aplicar a mano. Este archivo reúne esas migraciones, una por release, con el
orden exacto y la verificación que las cierra. Las releases sin entrada aquí se
adoptan actualizando dependencias y `lnx_version` en `.ai/kit-manifest.json`
(ver [«Versionado de lnx»](../README.md#versionado-de-lnx-semver)).

## Marca LIKE por defecto y logo para modo oscuro (3.1.0)

> **Si tu aplicación tiene marca propia, NO adoptes el logo, los favicons ni el
> tema `like`.** Conserva los tuyos, porta solo el soporte de logo claro/oscuro y
> define tu propio `DEFAULT_LOGO_DARK`.

Las apps derivadas nacen de una copia del kit: porta los cambios, no sobrescribas
los archivos. En `resources/css/app.css` conserva tus líneas `@source` y tus
estilos propios.

### Para cualquier app

1. `app/Models/Setting.php`: añade `DEFAULT_LOGO_DARK` (con tu archivo, si tienes
   marca propia) y haz que `logoDarkUrl()` resuelva logo oscuro subido → logo
   claro subido → `DEFAULT_LOGO_DARK`.
2. `app/Actions/ApplyIdentityDefaults.php`: porta el valor por defecto del logo
   oscuro.
3. `resources/views/components/app-logo.blade.php` y `app-logo-icon.blade.php`:
   muestran el par claro/oscuro y el logo subido.
4. `resources/views/welcome.blade.php`: porta el par claro/oscuro. Con marca
   propia, omite la rama del logo LikePlatform y el cambio de nombre del pie.
5. `resources/views/livewire/settings/general.blade.php`: porta la vista previa
   del logo oscuro.
6. Desde 3.1.2: porta `Setting::defaultAssetUrl()` y úsalo en lugar de `asset()`
   para los archivos por defecto, en el modelo y en las vistas
   `partials/head.blade.php`, `errors/maintenance.blade.php`,
   `components/app-logo.blade.php`, `components/app-logo-icon.blade.php` y
   `welcome.blade.php`. Así el navegador no conserva la marca anterior.

### Solo para apps que llevan la marca LIKE

- Tema `like`: `app/Support/Appearance.php`, `resources/css/app.css` (bloque entre
  `marca:like:inicio` y `marca:like:fin`, más el bloque `@theme static` con
  `--color-like-500`, desde 3.1.1), `resources/views/partials/head.blade.php`,
  las traducciones de `lang/es.json` y `lang/en.json`, y el selector de acento de
  `resources/views/livewire/settings/general.blade.php`.
- Geist y Geist Mono: `resources/css/app.css` y `vite.config.js`.
- Favicons de `public/` y logos de `public/branding/`, incluidos las constantes
  `LIKEPLATFORM_LOGO` y `LIKEPLATFORM_LOGO_DARK` de `Setting` y su uso en la
  portada.
- `scripts/sync-marca.sh`, solo si mantienes la marca.
- Pie «LIKE»: `config/app.php`, `.env.example`, `resources/views/welcome.blade.php`,
  `resources/views/layouts/app.blade.php` y las traducciones.

### Valores guardados

Las columnas `theme`, `footer_text`, `logo_path`, `logo_dark_path`,
`favicon_path` y `apple_touch_icon_path` de `settings`, y la variable
`APP_FOOTER_TEXT`, tienen prioridad sobre el código. Revísalos en cada
instalación; no hay migración que los pise. Un `.env` creado desde el
`.env.example` anterior puede conservar
`APP_FOOTER_TEXT="Hecho por Like Innovación"`.

### Cierre

1. Actualiza `lnx_version` a `3.1.0` en `.ai/kit-manifest.json`.
2. Ejecuta `composer ci:check` y `npm run build`.
3. Revisa portada, login, dashboard y sidebar colapsado, en claro y en oscuro.

## Extracción del soporte al módulo `luinuxscl/support` (3.0.0, cambio incompatible)

El sistema de tickets y el panel de soporte salen del kit hacia el paquete
`luinuxscl/support`. El kit conserva únicamente los puntos de enganche
(`ContactRegistry` e `IndicatorRegistry`), sin registrar ningún canal ni
indicador por defecto.

Archivos del kit que debes borrar en tu proyecto derivado al portar este cambio:

- `app/Events/SupportPublicReplyAdded.php`, `SupportTicketCreated.php`, `SupportTicketStatusChanged.php`
- `app/Http/Controllers/SupportAttachmentController.php`
- `app/Livewire/Support/Index.php`, `Panel.php`, `Show.php`
- `app/Models/SupportAttachment.php`, `SupportMessage.php`, `SupportTicket.php`
- `app/Notifications/SupportTicketUpdated.php`
- `app/Support/TicketService.php`
- `database/factories/SupportTicketFactory.php`
- `database/migrations/2026_10_04_163922_create_support_tickets_table.php`
- `database/migrations/2026_10_04_163923_create_support_messages_table.php`
- `database/migrations/2026_10_04_163924_create_support_attachments_table.php`
- `database/migrations/2026_10_04_165750_create_support_status_changes_table.php`
- `database/migrations/2026_10_20_210651_add_help_topic_to_support_tickets_table.php`
- `resources/views/livewire/support/index.blade.php`, `panel.blade.php`, `show.blade.php`
- `tests/Feature/HelpSupportTest.php`, `tests/Feature/SupportTicketTest.php`

Elige uno de los dos caminos según si tu aplicación usa soporte:

### Camino A: con módulo (`luinuxscl/support`)

1. Añade el repositorio VCS `https://github.com/luinuxscl/support.git` al
   `composer.json` e instala el paquete: `composer require luinuxscl/support:^0.1`.
2. Borra los archivos del kit listados arriba y aplica el parche del kit (rutas,
   `AppServiceProvider`, `HelpServiceProvider`, `TextAssistant`, `Notifications/Index`,
   `RootMenuLayout`, `Breadcrumbs`, traducciones y migraciones de mensajería interna).
3. Ejecuta en orden:
   - `php artisan migrate` (las cinco migraciones originales conservan su nombre y
     Laravel las da por ejecutadas; la migración de datos del paquete actualiza
     notificaciones y slugs de ayuda de forma idempotente)
   - `php artisan permissions:sync` (crea `support.manage` y lo asigna a `admin`)
   - `php artisan help:sync`
   - `php artisan navigation:sync`

### Camino B: sin módulo

1. **Antes de desplegar**, cuenta las filas existentes en producción:
   `SELECT COUNT(*) FROM support_tickets;`
   Si hay datos, expórtalos y confirma con el mantenedor antes de continuar.
2. Borra los archivos del kit listados arriba y aplica el parche del kit.
3. **Conserva las tablas** (`support_tickets`, `support_messages`,
   `support_attachments`, `support_status_changes`) en la base de datos: no las
   elimines automáticamente.
4. Ejecuta `php artisan help:sync` y `php artisan navigation:sync` (la entrada
   huérfana de menú queda oculta sin romper la navegación).

## Mostrar la versión real en la imagen desplegada

En `.github/workflows/publish.yml`: añade `fetch-depth: 0` al checkout, un paso
`Resolve version` (`id: version`) que escriba `value=$(git describe --tags --always)`
en `$GITHUB_OUTPUT`, y `APP_VERSION=${{ steps.version.outputs.value }}` en los
`build-args`. En el `Dockerfile`, al final de la etapa `app`:
`ARG APP_VERSION=0.0.0-dev` y `ENV APP_VERSION=$APP_VERSION`. No definas
`APP_VERSION` en Coolify, porque pisaría la de la imagen.

## Corregir `lnx_version` en apps ya creadas

Las releases `v2.1.0` y `v2.1.1` salieron con `lnx_version` en `2.0.0`, así que
una app creada o actualizada con ellas quedó registrada como `2.0.0`. Mira de qué
etiqueta partió (mensaje del commit inicial o del último porte) y escribe esa
versión en `.ai/kit-manifest.json`. Compruébalo con
`python3 scripts/update-agent-kit.py --source-kit <ruta-lnx> --check-version`.

> El kit para agentes (`.ai/`) se sincroniza con
> `scripts/update-agent-kit.py`; el código de la aplicación, no. Si una entrada
> de este archivo toca `app/`, `config/` o `composer.json`, es trabajo manual.

## Menú del root con región `modules` (3.0.0, ADR 0005 corte 2)

El menú de `root` pasa a un layout curado por el kit y a una región nueva,
`modules`, para lo que publican los paquetes. Es código de `app/`, `database/`,
`resources/` y `lang/`, así que se porta a mano (parche de tres vías desde la
release de partida). Archivos principales: `App\Enums\NavigationRegion`,
`App\Support\Navigation\RootMenuLayout`, `App\Actions\ApplyRootMenuLayout`,
`NavigationSync`, `MenuResolver`, `NavigationSeeder`, `NavigationSyncCommand`,
`App\Livewire\Navigation\Index` y las vistas del sidebar y del gestor.

Qué pasa al actualizar (en cada despliegue corre `NavigationSeeder`):

- **Layout anterior intacto** (`bottom` con un solo grupo «Developer Mode» con su
  lista por defecto, con o sin Roles, sin ítems editados ni ocultos, y `main` sin
  grupos de root): se sustituye por el nuevo. Los grupos de catálogo de `main`
  con rutas de paquetes pasan a `modules`; los grupos que solo contienen rutas
  del kit (los heredados ya ocultos) se eliminan.
- **Layout personalizado por root:** no se toca. `php artisan navigation:sync`
  avisa y root usa **Restaurar el menú recomendado** en `/admin/navigation`
  (audiencia root), que reconstruye `main` y `bottom` y lleva a `modules` los
  grupos de paquetes y sus enlaces propios.
- **Instalación nueva:** recibe el layout nuevo directamente.
- `admin` y `user` no cambian.

Si tu app añade rutas de consola propias a `root`, no las pierdas: al restaurar
se tratan como módulos (pasan a `modules`) salvo que estén en
`RootMenuLayout::KIT_ROUTES`. Verifica con `php artisan db:seed --class=NavigationSeeder`
y `php artisan navigation:sync`.

## Roles dinámicos y permisos declarados (3.0.0, ADR 0003)

Cortes 1–3 del [ADR 0003](adr/0003-roles-dinamicos-y-permisos-declarados.md):
roles personalizados en `/admin/roles`, núcleo autorizado por permisos `lnx.*` y
ayuda visible por permiso. Es código de `app/`, así que se porta a mano.

### 1. Porta el código del kit

El cambio toca unos 90 archivos (políticas, Livewire de usuarios, roles y ayuda,
rutas, vistas, traducciones, pruebas). Lo más simple es un parche de tres vías
desde la release de partida:

```bash
git fetch <ruta-lnx> develop:refs/lnx/develop 'refs/tags/v2.2.0:refs/lnx/v2.2.0'
git diff refs/lnx/v2.2.0 refs/lnx/develop -- . ':!CHANGELOG.md' ':!.ai/kit-manifest.json' > lnx.patch
git apply --3way lnx.patch
```

Copia también `docs/adr/0003-roles-dinamicos-y-permisos-declarados.md`: lo enlaza
`.ai/rules/general.md` y `check-agent-context.py` falla sin él. En `lang/*.json`
conserva las claves de la app y añade las del kit; no reordenes el archivo.

### 2. Revisa los chequeos de rol propios de la app

`tests/Feature/AuthorizationArchitectureTest.php` falla si hay `hasRole` o
`hasAnyRole` fuera de su lista permitida. Pasa cada uso a un permiso
(`$user->can(...)`), a `$user->isRoot()` si es consola de root, o, si es una
regla propia que aún no tiene permiso, añádelo a la lista con un comentario.

### 3. Migra y sincroniza permisos

```bash
php artisan migrate          # metadata en roles y help_entries.permissions
php artisan permissions:sync # concede lnx.* a admin
```

Sin `permissions:sync`, los admins pierden el acceso a usuarios, invitaciones y
conocimiento. Hazlo también en producción tras desplegar (o deja que lo corra el
arranque del contenedor si siembra al iniciar). `help:sync` avisará de entradas
de ayuda con roles obsoletos: pásalas a `permissions`.

Para adoptar las plantillas de rol declaradas por paquetes ([ADR 0004](adr/0004-plantillas-de-rol-y-gestion-delegada.md) corte 1), ejecuta `php artisan migrate` (añade `template` y `template_state` en `roles` y crea `retired_role_templates`) y luego `php artisan permissions:sync` para materializar las plantillas registradas.

Para la gestión delegada de roles ([ADR 0004](adr/0004-plantillas-de-rol-y-gestion-delegada.md) corte 2), ejecuta `php artisan permissions:sync` para conceder `lnx.manage_roles` a `admin`: la ruta `/admin/roles` pasa de `role:root` a `can:lnx.manage_roles` y sin el sync los admins pierden el acceso a la pantalla.

### 4. Verifica

`php artisan test --compact`, Pint y PHPStan. Entra como admin a Usuarios y como
root a `/admin/roles`.

## API OAuth y webhooks firmados (2.2.0)

El kit incorpora de fábrica `luinuxscl/lnx-oauth` (`^0.1`, Laravel Passport 13)
y `luinuxscl/lnx-webhooks` (`^0.1`, Standard Webhooks v1), más el resolvedor de
tokens personales MCP para las rutas protegidas con `lnx.api`.

> **Nota para apps con `luinuxscl/crm`:** si la aplicación usa `luinuxscl/crm`
> `< 0.36`, debe actualizar primero a `^0.36` siguiendo el `UPGRADE.md` del CRM.

### 1. Agrega los repositorios VCS e instala los paquetes

En `composer.json`, añade a `repositories`:

```json
{
    "type": "vcs",
    "url": "https://github.com/luinuxscl/lnx-webhooks.git"
},
{
    "type": "vcs",
    "url": "https://github.com/luinuxscl/lnx-oauth.git"
}
```

Y en `require` (orden alfabético): `"luinuxscl/lnx-oauth": "^0.1"` y
`"luinuxscl/lnx-webhooks": "^0.1"`. Luego ejecuta:

```bash
composer update luinuxscl/lnx-webhooks luinuxscl/lnx-oauth --with-dependencies
```

### 2. Genera llaves de Passport y ejecuta migraciones

```bash
php artisan passport:keys --force
php artisan migrate
```

Verifica que `/storage/*.key` esté en `.gitignore` y que `git status` no muestre
`storage/oauth-*.key`.

### 3. Añade el resolvedor de tokens personales y su prueba

1. Crea `app/Support/Api/McpPersonalTokenResolver.php` copiando el archivo del
   kit (`App\Support\Api\McpPersonalTokenResolver` implementando
   `Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver`).
2. En `app/Providers/AppServiceProvider.php::register()`, enlaza:

   ```php
   $this->app->bind(PersonalTokenResolver::class, McpPersonalTokenResolver::class);
   ```

3. Copia `tests/Feature/McpPersonalTokenResolverTest.php` del kit.

### 4. Actualiza `.env.example` y CI

1. Añade a `.env.example` las variables:

   ```env
   WEBHOOKS_ENABLED=false
   WEBHOOKS_ALLOW_PRIVATE=false
   WEBHOOKS_RETENTION_DAYS=30
   LNX_API_RATE_LIMIT=60
   # PASSPORT_PRIVATE_KEY=
   # PASSPORT_PUBLIC_KEY=
   ```

2. En los workflows de `.github/workflows/*.yml` que ejecutan pruebas, añade
   `php artisan passport:keys --force` después de `composer setup` (o tras
   preparar `.env`/`key:generate`) y antes de correr las pruebas.

### 5. Configura llaves y worker en Coolify

En Coolify, carga `PASSPORT_PRIVATE_KEY` y `PASSPORT_PUBLIC_KEY` como variables
multilínea (solo runtime, producción y preview), y asegúrate de tener un queue
worker activo para entregas y recepciones de webhooks (ver `DEPLOY.md`).

## Runtime de Sam empaquetado (2.0.0)

El runtime de Sam dejó de vivir en la aplicación. Ahora es el paquete público
**MIT `luinuxscl/lnx-sam`** (namespace `Luinuxscl\LnxSam`): el registro de
contribuciones, el manifiesto de capacidades, las bases de herramientas, el
modo efectivo, las conversaciones y los comandos de introspección. El kit ya no
lo publica y el andamio de nuevos proyectos lo instala como dependencia.

Motivo: [`docs/adr/0002-capacidades-y-empaquetado-del-runtime.md`](adr/0002-capacidades-y-empaquetado-del-runtime.md).
Contrato vigente: [`CONTRATO-MODULO.md`](../CONTRATO-MODULO.md) §3.9.

### 1. Requiere el paquete

```bash
composer config repositories.lnx-sam vcs https://github.com/luinuxscl/lnx-sam.git
composer require "luinuxscl/lnx-sam:^0.2"
```

El paquete es público, así que basta el repositorio VCS: no necesita token ni
credencial de GitHub. `LnxSamServiceProvider` se descubre solo; **no** lo añadas
a `bootstrap/providers.php`.

### 2. Borra la copia del runtime en la app

- El directorio completo `app/Ai/Sam/`.
- Los cuatro comandos `app/Console/Commands/SamCapabilitiesCommand.php`,
  `SamDescribeCommand.php`, `SamRunCommand.php` y `SamDoctorCommand.php`. Los
  registra el paquete bajo el mismo nombre (`sam:capabilities`, `sam:describe`,
  `sam:run`, `sam:doctor`).
- Los `singleton(SamRegistry::class)` y `singleton(SamAccess::class)` del
  proveedor de la aplicación: los declara el paquete.

`sam:prune-conversations` **se queda** en la app: purga sus propias tablas y
solo usa el runtime para leer la retención.

### 3. Reapunta los imports al namespace del paquete

Todos los consumidores —contribuidores, herramientas, componentes Livewire,
pruebas y comandos propios— pasan de `App\Ai\Sam\*` a `Luinuxscl\LnxSam\*`.

El paquete publica alias de compatibilidad para `App\Ai\Sam\*` y para los
cuatro comandos, pero **son un puente, no una solución**:

- no cubren **declaraciones de tipo**: PHP no autoloada la clase del parámetro
  al comprobar el tipo, así que un `SamContext $context` con el nombre viejo
  falla;
- no cubren **claves del contenedor**, que son cadenas:
  `app()->instance('App\Ai\Sam\SamInstructions', …)` no afecta a la clase real.

Sustituye el texto, no confíes en el alias. Comprobación rápida:

```bash
grep -rn "App\\\\Ai\\\\Sam" app/ tests/ config/ database/ --include='*.php' | grep -v vendor
```

Debe quedar vacío. Los alias se retiran en la próxima versión mayor.

### 4. Conserva lo que es de la app

- `config/lnx_sam.php`: es tuyo. El paquete trae sus valores por defecto, pero
  una copia publicada en la app gana para las claves que ya existían; revisa las
  nuevas comparando con `vendor/luinuxscl/lnx-sam/config/lnx_sam.php`.
- Las migraciones `ai_conversations.profile`, `ai_messages.correlation_id` y
  `ai_messages.context`.
- `.env`: mismas variables (`SAM_ENABLED`, `SAM_PERMISSION`, `SAM_MAX_MODE`,
  `SAM_MAX_CONTEXT_MESSAGES`, `SAM_RETENTION_DAYS`…). La tabla de claves vive en
  [`CONTRATO-MODULO.md`](../CONTRATO-MODULO.md) §3.9 y en el README del paquete.

### 5. Adopta el rechazo auditable (runtime `^0.2`)

Una herramienta de módulo que se niega a leer o a proponer ya no devuelve un
texto suelto: lanza `Luinuxscl\LnxSam\Tools\SamToolDenied` con el motivo
(`forbidden`, `out_of_scope`, `validation`, `failed`) y el mensaje que debe leer
el modelo. El runtime audita `denied` con esa razón.

Si tu módulo devolvía una cadena para negarse (`return 'not allowed'`), la
invocación quedaba auditada como éxito sin payload: un resultado falso en la
actividad que ve la persona usuaria. Migra esos retornos al lanzamiento, o
traduce tu excepción de dominio con `SamToolDenied::forbidden()` y compañía.

### 6. Verifica

```bash
php artisan sam:doctor --actor=<email>       # sin drift: capacidades ↔ herramientas
php artisan sam:run <clave> --actor=<email> --dry-run   # previsualiza sin escribir
php artisan test
vendor/bin/pint --dirty --format agent
```

En CI, `sam:doctor` con código de salida distinto de cero es drift: una
capacidad sin herramienta, una herramienta sin capacidad o un `WritesData` que
contradice el manifiesto.

### 7. Deuda que esta migración deja anotada

- Los alias `App\Ai\Sam\*` y los cuatro comandos existen solo como puente y se
  retiran en la siguiente versión mayor.
- El paquete no trae identidad ni interfaz: eso sigue en `luinuxscl/sam` y en
  `luinuxscl/lnx-ui`.

## `/chat` deja de ser superficie (2.0.0)

La ruta `/chat` sale de la navegación y redirige a `dashboard?sam=open`, donde
se abre el panel global de Sam si `SAM_ENABLED` y el actor tiene `sam.use`. Tras
actualizar el código, ejecuta `php artisan navigation:sync` en instalaciones
existentes para ocultar el ítem huérfano. El componente, el servicio y las
conversaciones heredadas se conservan hasta la limpieza mayor.

### 6. Techo editable de Sam (runtime `^0.3`, kit v2.1.0)

- Sube `luinuxscl/lnx-sam` a `^0.3` y ejecuta `php artisan migrate`: `settings` gana `sam_max_mode`, `sam_max_proposals_per_turn` y `sam_max_writes_per_hour` (todas nulas = usa el `.env`).
- `config/lnx_sam.php` es tuyo: una copia publicada gana sobre la del paquete. Cambia `max_mode` a `env('SAM_MAX_MODE', 'draft')` si quieres el nuevo valor por defecto y añade `'max_proposals_per_turn' => env('SAM_MAX_PROPOSALS_PER_TURN', 10)`. Añade `default_max_per_hour` y `max_per_hour` en `config/mcp_server.php` (`writes`).
- Enlaza `Luinuxscl\LnxSam\SamSettings` a `App\Support\SettingsSamSettings` en tu `AppServiceProvider` (el kit ya lo hace) para que `/admin/sam` mande sobre el `.env`.
- Los módulos que escuchan `SamKillSwitchEngaged` (por ejemplo `luinuxscl/crm` v0.30.0) rechazan sus borradores pendientes con `sam:panic`. `CRM_SAM_PROPOSE` desaparece: el módulo CRM expone sus propuestas cuando el techo es `draft` o más.
