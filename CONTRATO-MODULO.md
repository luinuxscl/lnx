# Contrato de módulo

> **Estado:** implementado (10 de 10 puntos; el punto 10 queda a la espera del primer contributor real, con el paquete Sam ya implementado) · **Etapa 10** ([#39](https://github.com/luinuxscl/lnx/issues/39)), **Etapa 11** ([#53](https://github.com/luinuxscl/lnx/issues/53)) y **Centro de ayuda** ([#78](https://github.com/luinuxscl/lnx/issues/78)) · **Última revisión:** 2026-11-03
> Define **qué puede declarar un módulo (paquete Composer) en lnx** y **bajo qué reglas**. El contrato se deriva de módulos reales: los puntos implementados se validan con **Luz** (`luinuxscl/luz`) y el punto 10 se valida con el **CRM**. Nada entra aquí que un módulo real no use. El punto 10 (contribuciones al agente Sam) se diseñó el 2026-11-03 y aún no está implementado; su decisión vive en [`docs/adr/0001-sam-agente-de-plataforma.md`](docs/adr/0001-sam-agente-de-plataforma.md).

---

## 1. Qué es un módulo

Un **módulo** es un paquete Composer que aporta funcionalidad a cualquier app derivada de lnx. El provider se autodescubre con `extra.laravel.providers`; la app no lo registra a mano.

- **La funcionalidad vive en el módulo**, no en el kit.
- La app es una **cáscara**: identidad, `.env`, dominio y `composer require <owner>/<modulo>`.
- Regla de diseño antes de agregar algo al kit: *¿esto sirve a toda app derivada?* Si no, va al módulo.

## 2. Lo que un paquete puede declarar

| Capacidad | Cómo | Estado |
| --- | --- | --- |
| Rutas, migraciones, traducciones, comandos, políticas, Livewire | Provider del paquete (estándar Laravel) | ✅ |
| Vistas sobrescribibles por la app | `loadViewsFrom` + `resources/views/vendor/<paquete>` | ✅ |
| Clases Tailwind dentro de `vendor/` | `@source '../../vendor/<owner>/<paquete>/resources/views'` en `resources/css/app.css` | ✅ |
| Menú del sidebar | Macro `->menu([...])` + `php artisan navigation:sync` (autopublicación y precedencia de root) | ✅ |
| Identidad por defecto | `App\Support\Settings\IdentitySeederRegistry` en el `boot()` del provider, con prioridad sobre el kit | ✅ |
| Skills para agentes | `resources/boost/skills/<skill>/SKILL.md`; Boost las distribuye | ✅ |
| Contribuciones al agente (Sam) | Registro `SamRegistry` + `SamContributor` (§3.9) | 🟢 runtime implementado |

## 3. El contrato (puntos y estado)

| # | Punto | Estado |
| --- | --- | --- |
| 1 | **Permisos propios**: el paquete registra y siembra sus permisos (idempotente); `admin` los recibe por defecto | ✅ Implementado (§3.1) |
| 2 | **Acceso por registro**: relacionar un usuario con los registros que puede ver | ✅ Implementado (§3.6) |
| 3 | **Aplicaciones de IA**: el paquete declara sus aplicaciones, con cuota y consumo propios | ✅ Implementado (§3.2) |
| 4 | **Notificaciones propias**: tipos del módulo dentro del centro existente | ✅ Implementado (§3.4) |
| 5 | **Página de paquete genérica**: generalizar `LnxUiPackage` + `/admin/packages` a un registro de paquetes | ✅ Implementado (§3.5) |
| 6 | **Escritura por MCP declarable** | ✅ Implementado (§4) |
| 7 | **Skills del módulo vía Boost** | ✅ Documentado (§3.3) |
| 8 | **Identidad por defecto**: el paquete aporta sus defaults de marca con prioridad sobre el kit | ✅ Implementado (§3.7) |
| 9 | **Documentación y FAQ**: el paquete publica guías y preguntas frecuentes en el Centro de ayuda, filtradas por permiso | ✅ Implementado (§3.8) |
| 10 | **Contribuciones al agente (Sam)**: el paquete declara conocimiento, lecturas, propuestas, contexto y sugerencias para Sam | 🟢 Runtime implementado (§3.9); capacidades unificadas en migración ([ADR 0002](docs/adr/0002-capacidades-y-empaquetado-del-runtime.md)) |
| 11 | **Scopes de API**: el paquete declara scopes OAuth 2 y protege rutas con `lnx.api:<scope>` | ✅ Implementado (§3.12) |
| 12 | **Eventos y manejadores de webhooks**: el paquete declara eventos salientes y manejadores entrantes firmados | ✅ Implementado (§3.13) |

### 3.1 Permisos propios (implementado)

Un paquete registra sus permisos granulares en el `boot()` de su provider. Los permisos se declaran en código; los roles que los agrupan se definen en datos ([ADR 0003](docs/adr/0003-roles-dinamicos-y-permisos-declarados.md)).

```php
use App\Support\Permissions\PermissionRegistry;

public function boot(): void
{
    app(PermissionRegistry::class)->register('luz', [
        'luz.view_patient' => [
            'label' => 'luz::permissions.view_patient',        // clave de traducción
            'description' => 'luz::permissions.view_patient_help',
            'group' => 'luz::luz.menu.group',                   // agrupa en /admin/roles
        ],
        'luz.manage_patient',                                   // forma corta: sin metadata
    ]);
}
```

- Los nombres **deben** llevar el prefijo del paquete (`luz.`); registrar un nombre sin prefijo (o vacío) lanza `InvalidArgumentException`.
- La metadata es opcional y se puede mezclar con la forma corta. Sin ella, la etiqueta es el nombre del permiso y el grupo es el `source`. `PermissionRegistry::definitions()` devuelve la metadata; `all()` sigue devolviendo solo los nombres.
- `permissions:sync` crea cada permiso declarado con `findOrCreate` y lo concede **solo** al rol de sistema `admin`. Nunca toca roles personalizados: un permiso nuevo no llega a ellos hasta que root lo marque. `root` omite todo por `Gate::before`.
- `RolePermissionSeeder` crea los roles de sistema (`root`, `admin`, con `is_system`) y ejecuta el mismo sync. Reejecutarlo no duplica permisos ni concesiones.
- **Roles personalizados.** Root los crea en `/admin/roles` marcando permisos declarados. El nombre interno se deriva de la etiqueta al crear y no cambia (los techos de Sam lo usan); los roles de sistema son de solo lectura; un rol con usuarios no se elimina. Cada cambio queda en Actividad administrativa.
- **Gestión delegada.** Quien tiene el permiso `lnx.manage_roles` (root lo es siempre por `Gate::before`; `admin` lo recibe por `permissions:sync`, y también puede ir en un rol personalizado) crea, edita, elimina y restaura roles personalizados y de plantilla en `/admin/roles` ([ADR 0004](docs/adr/0004-plantillas-de-rol-y-gestion-delegada.md) §3). La regla de subconjunto limita a quien no es root: solo concede permisos que él mismo tiene y solo toca roles cuyos permisos ya son un subconjunto de los suyos (`App\Support\Roles\RoleManagementPolicy`, validado en servidor), y no puede editar ni eliminar el rol que él mismo tiene asignado, así que nadie se escala a sí mismo. Los roles de sistema siguen sin editarse.
- **Asignación.** Un usuario tiene un rol. Nadie asigna `root`; quien no es root solo asigna roles cuyos permisos ya tiene (`App\Support\Roles\AssignableRoles`), validado en servidor. No hay permisos directos a usuarios.
- **Menú.** Para que una entrada solo aparezca a quien puede usarla, declara `can` en el tag `menu` de la ruta (permiso o lista).
- **Permisos retirados.** `permissions:sync` avisa de los permisos que hay en base de datos y ningún paquete declara; `permissions:sync --prune` los elimina (y con ello los quita de todos los roles). Revisa la lista antes de podar: un permiso creado fuera del registro también aparece como huérfano.
- **Root.** No nombres el rol en el paquete: lo que pasa por el Gate ya lo cubre `Gate::before`; en un *scope* de consulta usa `$user->isRoot()`.
- Nada se concede por estar el paquete en `vendor/`: la declaración es explícita. Una identidad sin la concesión no pasa `$user->can('luz.view_patient')`.

#### Plantillas de rol

Un paquete (o la propia app, con fuente `app`) puede declarar plantillas de rol en `RoleTemplateRegistry::register()` desde el `boot()` de su provider ([ADR 0004](docs/adr/0004-plantillas-de-rol-y-gestion-delegada.md)). Las claves **deben** llevar el prefijo `<fuente>.` y no pueden chocar con `root` ni `admin`.

```php
use App\Support\Permissions\RoleTemplateRegistry;

public function boot(): void
{
    app(RoleTemplateRegistry::class)->register('crm', [
        'crm.sales' => [
            'label' => 'crm::roles.sales',               // clave de traducción
            'description' => 'crm::roles.sales_desc',    // opcional (?string)
            'permissions' => ['crm.view_contact', 'sam.use'],
        ],
    ]);
}
```

- Una plantilla puede incluir permisos de otras fuentes (por ejemplo `sam.use`); si alguno no existe aún en base de datos, `permissions:sync` lo omite e informa sin fallar.
- `permissions:sync` materializa y mantiene cada plantilla según su estado (`App\Enums\RoleTemplateState`):
  - **`auto`:** sincronizada con la declaración; `permissions:sync` actualiza etiqueta, descripción y permisos (concede y retira).
  - **`edited`:** root modificó sus permisos en `/admin/roles`; el sync no la toca y solo informa las diferencias (`missing` / `extra`). Si vuelve a coincidir con la declaración, regresa a `auto`.
  - **`retired`:** root eliminó el rol (registrado en `retired_role_templates`); el sync no lo recrea.
- Desde `/admin/roles`, root puede **restaurar** cualquier plantilla editada o retirada a su definición declarada. Si un paquete deja de declarar una plantilla, el rol se desliga (`template=null`, pasa a personalizado) y el sync lo informa.

### 3.2 Aplicaciones de IA del módulo (implementado)

Un paquete declara sus aplicaciones de IA, cada una con su cuota, en el `boot()` de su provider. La app las usa con el `AiGateway` y el consumo se registra y se limita bajo esa aplicación, sin editar `config/lnx_ai.php`.

```php
use App\Ai\AiApplicationRegistry;

public function boot(): void
{
    app(AiApplicationRegistry::class)->register('luz', [
        'luz.extraction' => ['window' => 'hour', 'requests' => 20, 'tokens' => 100000],
        'luz.search'     => ['window' => 'hour', 'requests' => 60, 'tokens' => 150000],
        'luz.analysis'   => ['window' => 'day',  'requests' => 50, 'tokens' => 200000],
    ]);
}
```

- Los nombres **deben** llevar el prefijo del paquete (`luz.`); registrar uno sin prefijo (o vacío) es un error detectable (`InvalidArgumentException`).
- La cuota declarada se aplica de forma independiente a la cuota por usuario: consumir con `application: 'luz.extraction'` descuenta del contador y del registro de esa aplicación, y agota su límite antes que el global.
- Un despliegue puede **sobrescribir** la cuota declarada desde `config/lnx_ai.php` (`limits.applications`); la configuración tiene precedencia sobre el paquete.
- Si el paquete declara la aplicación sin cuota, se usa la cuota `default` del despliegue (nunca queda sin límite por omisión).
- Las aplicaciones declaradas aparecen junto a las del kit en el panel de uso/estado de IA (`/admin/ai`), para que su cuota sea visible y auditable.

### 3.3 Skills del módulo vía Boost (documentado)

Un paquete entrega sus skills a los agentes poniéndolas en `resources/boost/skills/<skill>/SKILL.md`, con el frontmatter estándar (`name` en kebab-case y `description`). Boost las descubre y las distribuye; no hay que registrarlas a mano en la app.

- **Descubrimiento**: Boost mira las dependencias **directas** del proyecto (`composer require <owner>/<paquete>`) y lee su carpeta `resources/boost/skills`. Las dependencias transitivas se excluyen: un paquete no puede inyectar skills por venir arrastrado.
- **Distribución**: `php artisan boost:update` copia cada skill del paquete a `.ai/skills/<skill>/` (ruta canónica) y la enlaza a los agentes configurados en `boost.json`. `php artisan boost:list-skills` lista las skills disponibles mostrando el paquete de origen.
- **Precedencia**: una skill **local** en `.ai/skills/` con el mismo nombre gana sobre la del paquete. lnx mantiene copias versionadas y sincronizadas de las skills load-bearing de sus paquetes —por ejemplo `lnx-ui-release`, cuya fuente canónica es la skill de Boost del paquete `lnx-ui`— con una nota de fuente canónica en la cabecera.
- **Ejemplos verificables** en este checkout: `luinuxscl/lnx-ui` → `lnx-ui-release`, `spatie/laravel-permission` → `laravel-permission-development`, `livewire/blaze` → `blaze-optimize`.

### 3.4 Notificaciones propias del módulo (implementado)

Un paquete declara sus tipos de notificación en el `boot()` de su provider; el centro de notificaciones existente los muestra, enlaza y marca como leídos sin tocar el kit.

```php
use App\Support\Notifications\NotificationTypeRegistry;

public function boot(): void
{
    app(NotificationTypeRegistry::class)->register('luz', [
        LuzDocumentReady::class => [
            'message'    => fn (DatabaseNotification $n): string => __('Document :name is ready.', ['name' => $n->data['name']]),
            'url'        => fn (DatabaseNotification $n): string => route('luz.documents.show', $n->data['document_id']),
            'permission' => 'luz.view_document',
        ],
    ]);
}
```

- El tipo se registra por la **clase** de la notificación que el paquete envía (cualquier subclase de `Illuminate\Notifications\Notification`); nada se renderiza por estar el paquete en `vendor/`.
- `message` (obligatorio) construye el texto a partir de los datos; `url` (opcional) es el destino del enlace; `permission` (opcional) exige que la identidad pueda ver el enlace.
- Un tipo **no declarado** conserva el respaldo genérico y su contenido guardado nunca se renderiza: declarar es lo que habilita mostrar y navegar.
- Marcar como leída funciona de forma genérica por identificador, sin código del paquete.

### 3.5 Página de paquete genérica (implementado)

Un paquete declara su identidad en el `boot()` de su provider; el kit lo lista en la página genérica de paquetes (`/admin/packages`, solo `root`) con su versión instalada, la última disponible y el comando de actualización. `lnx-ui` no forma parte de este registro: al ser el paquete de componentes del propio kit —con su galería de diseño— conserva su página dedicada (`/admin/packages/lnx-ui`), servida por el mismo resolvedor de versiones.

```php
use App\Support\Packages\PackageRegistry;

public function boot(): void
{
    app(PackageRegistry::class)->register('luz', [
        'name'        => 'luinuxscl/luz', // obligatorio, `vendor/package`
        'label'       => 'Luz',           // obligatorio, texto o clave de traducción
        'description' => 'Historial médico familiar.', // opcional
        'repository'  => 'luinuxscl/luz', // opcional; por defecto, el nombre
        'url'         => 'https://…',     // opcional, enlace externo (http/s)
        'update_command' => 'composer update luinuxscl/luz', // opcional; por defecto se deriva
    ]);
}
```

- **Declaración explícita.** Nada aparece por estar el paquete en `vendor/`: declara el propio provider. Registrar dos veces el mismo nombre es idempotente (gana la última declaración).
- **Datos que muestra.** La página lee la versión instalada de Composer y consulta la última etiqueta de versión en la API de GitHub; si la última es mayor, marca **Actualización disponible** y ofrece el comando para copiar. Sin token de GitHub solo muestra la versión instalada (el estado queda `missing_token`).
- **Validación.** El nombre y el repositorio deben tener la forma `vendor/package`, la etiqueta no puede estar vacía y una `url` debe ser `http(s)`. Un descuido es un error detectable (`InvalidArgumentException`), no una fila rota.
- **Resolvedor compartido.** Tanto el registro como la página de `lnx-ui` usan `App\Support\Packages\PackageVersion`, que resuelve la versión instalada (`Composer\InstalledVersions`) y la última disponible por nombre de paquete, con caché por paquete. El token y el TTL viven en `config/packages.php` (`PACKAGES_GITHUB_TOKEN`/`GITHUB_TOKEN`, `PACKAGES_UPDATE_CHECK_TTL`).
- **Alcance.** Registrar aquí es solo para que un módulo sea visible en la superficie de paquetes del admin; no concede permisos, cuotas ni escritura. Esos se declaran en sus propios registros (§3.1, §3.2, §4).

### 3.6 Acceso por registro (implementado)

Un paquete **relaciona a un usuario con los registros que puede ver** y el kit le da un mecanismo uniforme para guardar esa relación, **filtrar las consultas por ella** y hacerla valer en las superficies compartidas (MCP y admin). El dominio decide **quién ve qué**; el kit solo estandariza **la forma**.

**Contrato (lo que el kit garantiza)**

1. **Modelo accesible.** Un modelo que se filtra por identidad implementa `App\Support\RecordAccess\AccessControlled` y expone `scopeAccessibleTo(Builder $query, User $user): Builder`. El filtro se aplica **en la consulta** (authorization-first), nunca en memoria: las superficies comparten `Modelo::accessibleTo($user)`. Un registro hijo hereda el acceso de su padre uniendo contra el scope del padre.
2. **Registro explícito.** El provider declara sus modelos accesibles con `App\Support\RecordAccess\RecordAccessRegistry`; registrar una clase que no sea un modelo Eloquent que implemente `AccessControlled` es un error detectable (`InvalidArgumentException`):
   ```php
   use App\Support\RecordAccess\RecordAccessRegistry;

   public function boot(): void
   {
       app(RecordAccessRegistry::class)->register('luz', [Patient::class]);
   }
   ```
3. **Autorización por registro.** Las policies del paquete comprueban la pertenencia del usuario al registro (ver, editar). Las superficies compartidas (**MCP, admin**) filtran siempre con `accessibleTo($user)` y revalidan el permiso por operación; ninguna devuelve registros sin pasar por el scope.
4. **Pertenencia genérica (opcional).** El kit ofrece la tabla polimórfica `record_access`, el modelo `App\Models\RecordAccess` y el trait `App\Support\RecordAccess\GrantsRecordAccess` para relacionar usuarios con **cualquier** registro. La relación es `accessGrants()`, con dos ayudantes: `grantAccessTo(User $user, RecordAccessAbility $ability = View, ?CarbonInterface $expiresAt = null)` (fusiona abilities y no duplica la fila) y `hasRecordAccess(User $user, RecordAccessAbility $ability = View)`. Es una comodidad, no una obligación: un paquete puede definir su propia relación si necesita algo más rico y aun así cumplir el contrato.

**Ejemplo (Luz, multi-paciente)**

```php
class Patient extends Model implements AccessControlled
{
    use GrantsRecordAccess;

    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole(Role::Root)) {
            return $query; // root omite el filtro; admin NO lo omite por defecto
        }

        return $query->where(fn (Builder $q) => $q
            ->where('owner_id', $user->id)
            ->orWhereHas('accessGrants', fn (Builder $g) => $g
                ->where('user_id', $user->id)
                ->where(fn (Builder $e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now()))));
    }
}
```

- **Hijos** (documentos, prescripciones, exámenes, horas): su `accessibleTo` une contra `patients` con el scope del padre, de modo que heredan el acceso sin duplicar la lista.
- **MVP:** Luis es `root` y ve todos los pacientes; la relación ya existe y no limita. **Fase 2:** la familia recibe `grants` por paciente y los médicos accesos temporales (`expires_at`), sin rediseño.

**Decisiones adoptadas (2026-10-11)**

1. **Alcance de `admin`:** sin bypass; solo `root` omite el filtro (consistente con las policies).
2. **Granularidad de `abilities`:** `view`/`manage` (`App\Support\RecordAccess\RecordAccessAbility`); un grant sin abilities almacenadas cubre ambas.
3. **Accesos temporales:** en el grant (`expires_at`); un grant vencido se ignora tanto en el scope como en `hasRecordAccess`. Los enlaces públicos con token son otra pieza (Fase 2).
4. **Herencia:** convención documentada (unir contra el scope del padre), sin helper del kit.
5. **Verificación:** pruebas Pest del contrato (`tests/Feature/RecordAccessTest.php`).

**Qué NO hace el kit**

- No define la relación de dominio ni el significado clínico; no concede acceso por instalación.
- No sustituye las policies: **complementa** el filtrado en consulta con la comprobación por operación.
- No permite filtrar en memoria ni devolver colecciones sin aplicar `accessibleTo`.

### 3.7 Identidad por defecto (implementado)

Un paquete aporta los **defaults de identidad de su marca** (nombre, lema, footer, meta descripción, logos/iconos, idioma y zona horaria) declarando su propio seeder en el `boot()` de su provider. El kit los ejecuta al sembrar **en orden de prioridad** (`paquete > lnx`) y **solo rellena lo que aún no está definido**, por lo que **la configuración de root siempre gana** y nada se pisa.

```php
use App\Support\Settings\IdentitySeederRegistry;

public function boot(): void
{
    app(IdentitySeederRegistry::class)->register('luz', LuzIdentitySeeder::class, priority: 100);
}
```

`LuzIdentitySeeder` es un `Illuminate\Database\Seeder` cuyo `run()` aplica sus valores con `App\Actions\ApplyIdentityDefaults`:

```php
use App\Actions\ApplyIdentityDefaults;
use Illuminate\Database\Seeder;

class LuzIdentitySeeder extends Seeder
{
    public function run(): void
    {
        app(ApplyIdentityDefaults::class)->handle([
            'site_title' => 'Luz',
            'site_tagline' => 'Historial médico familiar',
            'footer_text' => 'Hecho por Luz',
            'locale' => 'es',
            'timezone' => 'America/Santiago',
            // 'logo_path' => 'branding/luz-logo.png', // el paquete publica el asset en el disco `public`
        ]);
    }
}
```

- **Registro validado.** `register(source, seeder, priority)` exige un `source` no vacío y un `seeder` que extienda `Seeder`; cualquier otra cosa lanza `InvalidArgumentException`. Re-registrar un `source` reemplaza su seeder (idempotente).
- **Precedencia.** Los seeders se ejecutan por `priority` descendente (empate: orden de registro). El kit registra su seeder base con la prioridad más baja (`IdentitySeederRegistry::KIT_PRIORITY`), así que a igualdad de campo gana el del paquete. Un valor ya guardado en la fila `settings` (root) **nunca** se sobrescribe.
- **Campos declarables.** `site_title`, `site_tagline`, `footer_text`, `meta_description`, `logo_path`, `logo_dark_path`, `favicon_path`, `apple_touch_icon_path`, `locale` y `timezone`. Un campo desconocido es un error detectable; los valores vacíos o `null` se ignoran.
- **Sin fila por defecto.** Un valor igual al fallback efectivo del kit (config o los `Setting::DEFAULT_*`) no se persiste, de modo que **sin paquete el resultado es idéntico al actual** (no se crea fila `settings`). Con paquete, se persisten solo los campos que este aporta.
- **Idempotencia.** Ejecutarlo dos veces no cambia nada ni duplica valores.
- **Ejecución.** `SeedIdentity` corre desde `DatabaseSeeder` (`migrate --seed`, `db:seed`) y desde `php artisan lnx:reset`, tras roles y navegación y antes de los datos demo.
- **Assets.** El paquete es responsable de publicar sus logos/iconos en el disco `public` y pasar la ruta relativa; `Setting::logoUrl()` y compañía ya la resuelven.
- **Idioma y zona horaria.** Se guardan en columnas propias de `settings` (`locale`, `timezone`), editables por root en **Configuración general**, y `ApplySiteSettings` las aplica a la request (el idioma del sitio es el fallback de `SetLocale`).

### 3.8 Documentación y FAQ del módulo (implementado)

Un paquete publica sus **guías y preguntas frecuentes** en el Centro de ayuda (`/help`) registrándolas en el `boot()` de su provider. El kit no muestra contenido por el simple hecho de que el paquete esté en `vendor/`: solo aparece lo declarado y solo para las identidades autorizadas.

```php
use App\Support\Help\HelpRegistry;

public function boot(): void
{
    app(HelpRegistry::class)->register('luz', [
        'luz.primeros-pasos' => [
            'type' => 'article',                         // article | faq
            'group' => 'luz::help.groups.getting_started',
            'title' => 'luz::help.getting_started.title',
            'summary' => 'luz::help.getting_started.summary',
            'body' => 'luz::help.getting_started.body',   // Markdown traducido
            'permissions' => 'luz.view_patient',         // string o lista; omitido = toda identidad autenticada
            'order' => 1,
            'route' => 'luz.dashboard',                   // opcional: enlace «Ir a la función»
        ],
        'luz.faq-accesos' => [
            'type' => 'faq',
            'group' => 'luz::help.groups.faq',
            'title' => 'luz::help.faq.access.title',
            'summary' => 'luz::help.faq.access.summary',
            'body' => 'luz::help.faq.access.body',
            'order' => 2,
        ],
    ]);
}
```

- **Slug obligatorio y propio.** Cada entrada se indexa por un slug con el prefijo del paquete (`luz.`). Un slug vacío, sin prefijo o duplicado lanza `InvalidArgumentException`.
- **Campos obligatorios.** `type` (`article` o `faq`), `group`, `title`, `summary` y `body` son claves de traducción no vacías; `permissions` (opcional) es un string no vacío o una lista de strings no vacíos (basta con tener uno); `roles` (opcional, obsoleto salvo `['root']` para consola de root) es un array de valores de `App\Enums\Role`; `order` un entero y `route` una ruta nombrada existente o `null`.
- **Visibilidad.** `root` (`isRoot()`) ve todo lo declarado. El resto ve las entradas sin `permissions` ni `roles` y las que coinciden con alguno de sus permisos (`$user->can()`) o de sus roles (compatibilidad). Un permiso inexistente en base de datos no lanza excepción: la entrada queda oculta. Nada restringido aparece en el listado, la búsqueda, un enlace profundo ni en `ProductHelpSearchTool`.
- **Prioridad de la customización.** Toda entrada de un `source` distinto de `lnx` se muestra **siempre por encima** del contenido del starterkit, con independencia de su `order`. Dentro de cada source se respeta `order` y, en empate, el slug. La regla aplica al listado, la búsqueda y `ProductHelpSearchTool`.
- **Contenido localizado.** El cuerpo se resuelve al idioma actual y se renderiza con `Str::markdown(..., ['html_input' => 'strip', 'allow_unsafe_links' => false])`; nunca se ejecuta HTML crudo ni se permiten enlaces inseguros.
- **Persistencia y precedencia de root.** `php artisan help:sync` materializa los grupos y entradas declaradas en `help_groups` y `help_entries`; se ejecuta también al sembrar, y avisa (`warn`) si una entrada usa un rol obsoleto (cualquiera distinto de `root`) o un permiso no declarado en `PermissionRegistry`. Es idempotente y clasifica cada entrada en **auto** (intacta del paquete), **editado por root** (`overridden`: textos es/en, permisos, roles, orden o visibilidad propios) o **disponible** (declarada pero aún sin fila, por ejemplo antes de sincronizar tras instalar el paquete). La sincronización actualiza las claves de traducción del paquete sin pisar un override, y oculta —nunca borra— las entradas cuya declaración desaparece. El editor `/admin/help` (solo `root`) permite editar textos, permisos (agrupados desde `PermissionRegistry::definitions()`), roles, reordenar, ocultar/publicar y restaurar al valor del paquete, con cada cambio registrado en Actividad administrativa. `HelpCatalog` es el lector que combina declaración y persistencia.
- **Contenido del kit.** lnx declara sus propias guías desde `App\Providers\HelpServiceProvider` con Markdown bilingüe en `lang/es/help.php` y `lang/en/help.php`.
- **Ayuda contextual.** El paquete usa `<x-help-topic slug="luz.primeros-pasos" />` en sus pantallas para enlazar al tema; si el slug no existe o el usuario no puede verlo, el componente no renderiza nada. En el registro de tipos de notificación (`App\Support\Notifications\NotificationTypeRegistry`) la clave opcional `help` declara un callable que devuelve el slug del tema; el centro de notificaciones solo muestra el enlace si la entrada es visible para la identidad.
- **Búsqueda semántica.** El paquete **no declara nada adicional**: sus entradas publicadas se indexan automáticamente en la base de sistema `product_help`, un documento por entrada e idioma, al ejecutar `help:sync` o al guardar desde `/admin/help`. La búsqueda respeta el idioma actual y vuelve a comprobar los permisos y roles de la entrada antes de devolverla; el chat cita el título y enlaza a `/help?topic=<slug>`. La indexación usa `IndexKnowledgeDocumentJob`, por lo que requiere un worker de cola.

### 3.9 Contribuciones al agente (Sam) (runtime implementado)

> **Normativo desde 2026-11-08.** [ADR 0002](../docs/adr/0002-capacidades-y-empaquetado-del-runtime.md) decide que una capacidad se declara **una vez** y la leen todas las superficies (Sam, MCP, API y UI), y que el runtime se empaqueta como `luinuxscl/lnx-sam` (MIT). El paquete está publicado (`v0.2.1`, adoptada en este kit el 2026-11-08) y `lnx`, `crm-app`, `sam` y `crm` ya lo consumen, así que estas reglas obligan a todo módulo que exponga herramientas a Sam.

El **runtime del agente** es el paquete MIT `luinuxscl/lnx-sam` (namespace `Luinuxscl\LnxSam`) y un paquete de producto —`luinuxscl/sam`, AGPL-3.0-or-later— aporta su identidad y su superficie. Un módulo no construye su propio chat: declara **qué sabe Sam de su dominio y qué operaciones puede ejecutar**. Nada se expone por estar el paquete en `vendor/`; la declaración es explícita y se valida.

```php
use Luinuxscl\LnxSam\SamRegistry;

public function boot(): void
{
    app(SamRegistry::class)->register('crm', CrmSamContributor::class);
    app(SamRegistry::class)->registerProfile('sam', SamProfile::class);
    app(SamRegistry::class)->registerSurface('sam', SamPanel::class);
}
```

- **`registerProfile`** declara la identidad del agente (`SamProfile`: nombre, declaración literal e instrucciones). Sin perfil, el runtime solo aplica las reglas de plataforma.
- **`registerSurface`** declara el componente Livewire del panel global. El layout lo monta solo si `SAM_ENABLED`, el actor tiene el permiso de superficie y hay una superficie registrada; el kit no implementa el panel.

Un `SamContributor` declara:

```php
namespace Luinuxscl\LnxSam;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Laravel\Ai\Contracts\Tool;

interface SamContributor
{
    public function source(): string;                 // 'crm'
    public function label(): string;                  // 'CRM'
    public function knowledge(User $actor): ?string;  // dominio, vocabulario, alcance
    /** @return list<Tool> */
    public function readTools(User $actor): array;
    /** @return list<Tool> */
    public function proposeTools(User $actor): array;
    public function context(Request $request): ?SamContext;
    public function rowContext(User $actor, string $resource, string $id, array $filters = []): ?SamContext;
    /** @return list<SamSignal> */
    public function signals(User $actor, SamContext $context): array;
    /** @return list<string> */
    public function suggestions(User $actor, ?SamContext $context): array;
    public function proposals(): ?SamProposalPresenter;
}
```

- **`source` obligatorio y con prefijo.** El `source` del registro debe coincidir con `SamContributor::source()` y con el prefijo del paquete (`crm`); si no coinciden, si el `source` está vacío o si la clase no implementa la interfaz, se lanza `InvalidArgumentException`. Registrar dos veces el mismo `source` es idempotente: gana la última declaración.
- **`knowledge` es instrucción, no contenido público.** Se inserta en el prompt del sistema, nunca se muestra al usuario. Debe ser determinista, sin secretos, sin datos de registros y sin prometer capacidades fuera del alcance del módulo. El runtime la combina con la identidad de Sam y con el Centro de ayuda indexado.
- **`readTools` y `proposeTools` se autorizan por actor.** Cada herramienta vuelve a comprobar `$user->can(...)` dentro de `handle()` y filtra con `accessibleTo()`/policies. Una herramienta de lectura no puede consultar por fuera del alcance; una de propuesta no puede escribir: delega en la acción de dominio del módulo y devuelve un borrador.
- **Sin herramientas de confirmación, borrado, fusión ni envío.** El runtime no las acepta. La confirmación es una acción humana que ejecuta el módulo; Sam solo la solicita.
- **`context` es contexto de pantalla, no un volcado.** Devuelve un `SamContext` con `source`, `resource`, `id`, `label`, `route` y `filters`. No incluye valores de formulario, tokens, hashes ni texto libre del registro. El runtime lo sanea otra vez antes de enviarlo al proveedor.
- **`rowContext` es el contexto de una fila enfocada.** El navegador envía solo `resource` e `id`; el módulo resuelve la etiqueta, los filtros y el permiso otra vez, y responde `null` cuando el registro queda fuera del alcance del actor. Un `id` falsificado nunca se convierte en el registro de otra identidad. El panel lo invoca al pulsar el disparador de la fila (`sam-focus-row`) y vuelve al contexto de ruta en la siguiente navegación.
- **`signals` son observaciones deterministas.** El módulo las calcula en SQL, acotadas al alcance y con un `count()`/`exists()` sobre columnas indexadas: nunca recorren el dataset completo. Cada `SamSignal` lleva un `name` estable, un `value` acotado y una `evidence` opcional con el enlace donde la persona puede comprobarla. El runtime las adjunta al contexto (`screen_context.signals`) y una frase del prompt indica al modelo que son ciertas y que no debe inventar otras.
- **`brief` e `insight` son la lectura determinista del registro.** Un módulo que quiera explicar la ficha en foco implementa también `SamBriefPresenter` (`brief()` e `insight()`). Ambos devuelven `SamBrief`/`SamInsight` compuestos por el módulo a partir de sus propias señales: observaciones ya redactadas y acciones que apuntan a pantallas existentes (`SamAction`), sin ejecutar nada. El runtime no inventa texto: si el módulo devuelve `null` (registro fuera de alcance o sin fila en foco), el panel no muestra brief. `SamRuntime::briefFor()` solo transporta el DTO; la narrativa del modelo, cuando exista, se añade encima y el fallback determinista sigue siendo útil sin proveedor.
- **`suggestions` respeta permisos y alcance.** Son arranques de conversación, no promesas: no ofrecen una capacidad que el actor no pueda ejecutar.
- **`proposals` es opcional.** Si el módulo propone escrituras, implementa `SamProposalPresenter` para que el runtime pueda pintar sus borradores y delegar la confirmación.
- **Bases de herramienta obligatorias.** El runtime solo acepta herramientas que extiendan `Luinuxscl\LnxSam\Tools\SamReadTool` o `SamProposeTool`. Ambas re-comprueban `SAM_ENABLED` y el permiso de superficie, capturan autorización/validación y auditan la invocación; cualquier otro `Tool` se descarta y queda auditado como `tool_rejected` (`reason: not_declared`). Los nombres de herramienta son globales en el turno: un nombre ya expuesto se rechaza con `reason: duplicate_name`. Así el runtime no puede ejecutar confirmación, borrado, fusión ni envío aunque un módulo los declare por error.
- **Modo y riesgo de una propuesta.** Cada `SamProposeTool` declara `RISK` (`SamRisk`: `reversible`, `irreversible` o `bulk`) y `MIN_MODE` (`SamMode`, por defecto `draft`). El modo efectivo del actor es el mínimo entre `SAM_MAX_MODE`, el techo de su rol (`sam_mode_ceilings`) y `SamPreferences::$mode`. La preferencia se guarda sin recortar y se recorta al resolver, así que un techo que suba después aplica sin reescribirla; `null` no cambia el resultado. `SamRuntime::ceilingFor()` devuelve el mínimo del despliegue y del rol, sin la preferencia, para que el panel pueda deshabilitar lo que la persona no puede alcanzar. El presentador registrado con `registerPreferences()` no debe llamar a `modeFor()` para calcular el modo: una llamada anidada ignora la preferencia y evita el bucle. El runtime no ofrece una propuesta por debajo de su `MIN_MODE` y la herramienta lo vuelve a comprobar al invocarse, auditando `denied` con `reason: mode`. Una propuesta reversible puede confirmarse sin frase solo cuando su módulo declara `requiresPhrase = false`, lo que exige que exista undo; irreversible y bulk siempre piden frase. Un rol no puede superar el techo del despliegue: `/admin/sam` lo muestra como dato y advierte antes de guardar un techo que el despliegue va a ignorar.
- **Undo opcional y de un solo uso.** Un módulo que conserva el estado previo implementa además `SamProposalUndoer` (`undo(SamProposal, User)`). El presentador marca en la propuesta `canUndo` y, si tiene ventana, `undoExpiresAt`; el runtime solo ofrece el undo de un presentador que implementa el contrato y re-resuelve la propuesta por correlación, actor y `source` antes de delegar. El módulo vuelve a validar propiedad, ventana y frescura, y rechaza la segunda ejecución; el runtime audita `sam_undo` con `action: undo` y el mismo vocabulario (`confirmed`, `duplicate`, `failed`, `expired`).
- **Auditoría común.** Cada lectura, propuesta y confirmación se registra en `mcp_tool_invocations` con `context.channel = sam`, `source`, `action` (`read`, `propose`, `confirm`, `undo`, `tool_rejected`) y el `correlation_id` del turno, que también se guarda en `ai_messages.correlation_id`. El modelo del turno se reconstruye desde `ai_usage_events` por la misma correlación. La auditoría de ciclo de vida del borrador sigue siendo del módulo.
- **Persistencia y aislamiento.** Varias conversaciones `profile = sam` por actor: el runtime las crea (`startConversation()`), las lista (`conversations()`) y permite elegir el hilo de cada turno (`send()` con `AiConversation`); sin hilo elegido se usa el más reciente, creado en la primera interacción. Cada mensaje del actor guarda el `SamContext` saneado del turno en `ai_messages.context` y el título se deriva del primer mensaje sin llamar al modelo (`SAM_TITLE_CHARS`). `deleteConversation()` borra un hilo y `forgetAll()` todos los del actor, siempre con auditoría de conteos y nunca del contenido. El historial se acota con `SAM_MAX_CONTEXT_MESSAGES` y se purga con `sam:prune-conversations` según `SAM_RETENTION_DAYS`. El runtime nunca lee ni escribe la conversación de otra identidad: un id ajeno se trata como inexistente.
- **Confirmación proporcional.** El módulo genera y valida la frase; el runtime re-resuelve la propuesta por correlación, actor y `source`, comprueba `canConfirm` y la caducidad, exige la frase cuando la propuesta la requiere, delega en `SamProposalPresenter::confirm()` y audita el resultado (`confirmed`, `duplicate`, `failed`, `expired`). La frase se redacta antes de persistir cualquier respuesta y un mensaje que sea solo la frase no se guarda como turno.
- **API del runtime.** `SamRuntime` expone `enabled()`, `ready()`, `canUse()`, `ceilingFor()`, `modeFor()`, `surface()`, `conversations()`, `conversationFor()`, `findConversation()`, `findForActor()`, `startConversation()`, `messages()`, `send()`, `deleteConversation()`, `forgetAll()`, `toolsFor()`, `contextFor()`, `contextForRow()`, `briefFor()`, `suggestions()`, `proposals()`, `confirm()` y `undo()`. La cuota se aplica con la aplicación `sam.turn` (declarada por el paquete con `AiApplicationRegistry`; sin declaración, aplica el límite por defecto).

#### Capacidades declaradas una vez (ADR 0002)

Una capacidad se declara una vez y la leen Sam, MCP, la API y la UI. El paquete
`luinuxscl/lnx-sam` publica el manifiesto, la validación y la introspección.

```php
use Luinuxscl\LnxSam\SamCapability;
use Luinuxscl\LnxSam\SamCapabilityKind;
use Luinuxscl\LnxSam\SamCapabilityProvider;
use Luinuxscl\LnxSam\SamMode;
use Luinuxscl\LnxSam\SamRisk;

class CrmSamContributor implements SamContributor, SamCapabilityProvider
{
    /** @return list<SamCapability> */
    public function capabilities(): array
    {
        return [
            SamCapability::read(
                key: 'crm.get_contact',
                source: 'crm',
                label: 'Leer un contacto',
                permission: 'crm.view_contact',
                handlers: [GetContactTool::class],
            ),
            SamCapability::propose(
                key: 'crm.archive_contact',
                source: 'crm',
                label: 'Archivar contacto',
                risk: SamRisk::Reversible,
                undoable: true,
                permission: 'crm.manage_contact',
                surfaces: ['sam', 'mcp', 'api', 'ui'],
                handlers: [ProposeArchiveContactTool::class, ArchiveContactTool::class],
            ),
        ];
    }
}
```

- **`SamCapabilityProvider` es opcional en el tipo, obligatorio en la práctica.**
  Un contribuidor que no lo implemente sigue funcionando y `sam:doctor` lo
  reporta como pendiente; todo módulo publicado declara su manifiesto, y uno que
  exponga herramientas sin capacidad queda marcado como drift en CI.
- **Una llamada rechazada se audita como rechazo.** Un módulo que se niega a
  leer o a proponer por permiso, alcance o validación lanza
  `Luinuxscl\LnxSam\Tools\SamToolDenied` con su motivo (`forbidden`,
  `out_of_scope`, `validation`, `failed`) y el mensaje que debe leer el modelo.
  El runtime registra `denied` con ese motivo; nunca un éxito sin payload.
- **Motivos de la auditoría.** `unauthenticated`, `disabled`, `forbidden`
  (identidad o módulo sin permiso), `mode` (por debajo del modo mínimo),
  `validation`, `out_of_scope` (el registro no es del actor o no existe),
  `duplicate_name` y `not_declared` (herramienta no declarada con las bases del
  runtime). El alcance no se revela: un registro fuera del alcance responde igual
  que uno inexistente.
- **La clave es global y lleva el prefijo del módulo.** Un prefijo ajeno, una
  clave repetida o un `handler` inexistente lanzan `InvalidArgumentException` al
  registrar, no en el turno.
- **`handlers` son las herramientas que implementan la capacidad.** Aceptan
  `SamReadTool`/`SamProposeTool` y herramientas MCP; `sam:doctor` comprueba que
  el tipo coincide con `kind` y que `WritesData` (permiso y `RISK`) no
  contradice la capacidad.
- La **autorización no se delega a la superficie**: cada capa vuelve a comprobar
  permiso y alcance por registro.
- La **confirmación solo se endurece**: MCP y API exigen siempre la frase; Sam la
  relaja únicamente cuando el riesgo es reversible y existe undo real. Un `risk`
  reversible sin `undoable` es un error de construcción del DTO.
- La introspección es de solo lectura y devuelve código de salida distinto de
  cero cuando encuentra drift:
  - `sam:capabilities [--source=] [--json] [--strict]` — catálogo por módulo.
  - `sam:describe <clave>` — detalle y herramientas que la implementan.
  - `sam:run <clave> --actor=<email|id> --dry-run [--input=<json>]` — comprueba
    interruptor, permiso, modo y resolución del handler; una propuesta solo se
    previsualiza si su herramienta implementa `SamDraftPreview` y nunca se crea
    el borrador.
  - `sam:doctor [--actor=<email|id>]` — capacidades sin herramienta, herramientas
    sin capacidad, `WritesData` que no coincide y módulos sin manifiesto. El
    inventario de herramientas de Sam requiere actor porque el runtime las filtra
    por identidad; sin `--actor` solo se comprueban capacidades y MCP.


DTOs compartidos:

```php
final class SamContext
{
    /**
     * @param  array<string, mixed>  $filters
     * @param  list<SamSignal>  $signals
     */
    public function __construct(
        public readonly string $source,
        public readonly ?string $resource = null,
        public readonly ?string $id = null,
        public readonly ?string $label = null,
        public readonly ?string $route = null,
        public readonly array $filters = [],
        public readonly array $signals = [],
    ) {}
}

final class SamSignal
{
    public function __construct(
        public readonly string $name,
        public readonly string|int|bool $value,
        public readonly ?string $evidence = null,
    ) {}
}

final class SamProposal
{
    /**
     * @param  list<array{field: string, label: string, old: string, new: string}>  $changes
     */
    public function __construct(
        public readonly string $source,
        public readonly string $id,
        public readonly string $correlationId,
        public readonly string $title,
        public readonly string $summary,
        public readonly array $changes,
        public readonly string $status,
        public readonly ?CarbonInterface $expiresAt = null,
        public readonly ?string $recordUrl = null,
        public readonly ?string $reviewUrl = null,
        public readonly bool $canConfirm = false,
        public readonly bool $canReject = false,
        public readonly ?string $rejectUrl = null,
        public readonly SamRisk $risk = SamRisk::Reversible,
        public readonly bool $requiresPhrase = true,
        public readonly bool $canUndo = false,
        public readonly ?CarbonInterface $undoExpiresAt = null,
    ) {}
}

final class SamProposalResult
{
    public function __construct(
        public readonly string $status,   // confirmed | duplicate | failed | expired
        public readonly string $message,
        public readonly ?string $recordUrl = null,
    ) {}
}

interface SamProposalPresenter
{
    /** @return list<SamProposal> */
    public function forCorrelation(string $correlationId, User $actor): array;

    /**
     * Cola permanente del dashboard: borradores pendientes del actor, sin
     * correlación. El módulo acota por actor y por vigencia.
     *
     * @return list<SamProposal>
     */
    public function pendingFor(User $actor, int $limit = 5): array;

    public function confirm(SamProposal $proposal, User $actor, string $phrase): SamProposalResult;
}
```

```php
interface SamBriefPresenter
{
    public function brief(User $actor, SamContext $context): ?SamBrief;

    public function insight(User $actor, SamContext $context): ?SamInsight;
}
```

`SamBriefPresenter` **no ejecuta nada**: compone observaciones y acciones ya aprobadas y responde `null` cuando el actor no puede ver el registro.

`SamProposalPresenter` **delega en la acción de confirmación del módulo**; nunca escribe directo. El runtime comprueba el actor y la vigencia antes de llamarlo, y trata `duplicate`, `failed` y `expired` sin presentarlos como éxito.

**Cola de aprobaciones y descarte.** `SamRuntime::pendingProposals()` agrega `pendingFor()` de todos los módulos y acota el resultado; la sección Sam del dashboard la pinta como cola permanente. `canReject` y `rejectUrl` los declara el módulo dueño del borrador: la superficie solo publica un formulario hacia esa URL, nunca conoce sus rutas ni ejecuta el rechazo. Descartar es **terminal y auditado en el módulo**; el runtime no escribe nada.

Responsabilidades del runtime del kit:

| Responsabilidad | Regla |
| --- | --- |
| Componer instrucciones | Identidad de Sam + reglas de plataforma + `knowledge` de los módulos instalados y autorizados + contexto de pantalla + ayuda indexada |
| Resolver herramientas | Solo lecturas y propuestas del registro, autorizadas por actor; sin confirmación, borrado, fusión ni envío |
| Cuotas y consumo | Aplicación `sam.turn` declarada por el paquete Sam; el `AiGateway` aplica la cuota y registra el consumo |
| Persistencia | `ai_conversations.profile = sam`; `ai_messages.correlation_id`; retención configurable |
| Redacción | La frase `CONFIRM …` no se persiste; se redacta antes de guardar una respuesta |
| Auditoría | Lectura, propuesta y confirmación con actor, correlación, modelo y resultado; visible para el actor |
| Confirmación | Solo la acción del módulo ejecuta; el runtime no escribe ni confirma por su cuenta |
| Aislamiento | Un actor nunca ve conversaciones, borradores ni propuestas de otra identidad; una instancia no comparte datos con otra |
| Interruptores | `SAM_ENABLED` apagado por defecto; modo solo lectura y tope de gasto mediante la cuota de IA |

Superficie:

- El panel es **global**: header, atajo de teclado y panel lateral persistente. Los módulos no crean su propio chat.
- El módulo puede declarar `context()` y usar `<x-sam-trigger :context="...">` de `lnx-ui` para abrir el panel con el registro o los filtros de la pantalla.
- Las propuestas se muestran como tarjetas inline con diff, estado, caducidad y el campo de frase. La confirmación llama a `SamProposalPresenter::confirm()`.
- `/chat` deja de ser una superficie de usuario; el paquete Sam ocupa su lugar. La ruta puede redirigir al panel durante una transición.

Entorno (configuración del paquete Sam):

| Variable | Por defecto | Para qué |
| --- | --- | --- |
| `SAM_ENABLED` | `false` | Enciende el agente; sin esto, el panel no se publica |
| `SAM_MAX_INPUT_CHARS` | `2000` | Tope de entrada por turno |
| `SAM_MAX_CONTEXT_MESSAGES` | `20` | Turnos previos que se envían como contexto |
| `SAM_RETENTION_DAYS` | `0` | Retención del historial; `0` no purga |
| `SAM_PERMISSION` | `sam.use` | Permiso de superficie; los módulos conservan los suyos |
| `SAM_APPLICATION` | `sam.turn` | Aplicación de IA usada para la cuota y el consumo del turno |
| `SAM_MAX_OUTPUT_TOKENS` | `1200` | Tope de salida por turno |
| `SAM_TIMEOUT` | `45` | Timeout del turno en segundos |
| `SAM_TITLE_CHARS` | `60` | Caracteres del título determinista derivado del primer mensaje |

Criterios de aceptación:

- Un contributor registrado solo aporta conocimiento y herramientas a identidades autorizadas; un usuario sin `sam.use` no abre el panel.
- Una herramienta de lectura fuera del alcance del actor devuelve una negativa clara y queda auditada; una de propuesta devuelve un borrador y **no** escribe.
- La confirmación inline ejecuta la acción del módulo con la frase; una segunda confirmación se rechaza y la frase no aparece en el historial.
- Los hilos están aislados por actor y por instancia: listar, seleccionar, leer y borrar una conversación ajena no devuelve ni elimina nada, y «olvidar todo» solo afecta al actor.
- El mensaje del actor conserva su contexto saneado y el título del hilo se deriva del primer mensaje sin llamar al modelo.
- La auditoría reconstruye lectura, propuesta y confirmación con la misma correlación, y registra el borrado de hilos por conteos.
- Un módulo sin contributor no cambia el comportamiento de Sam.
- El contrato se cubre con un contributor falso en la suite del kit antes de conectar el CRM.

> **Estado:** runtime implementado en `lnx` el 2026-11-03 (issue #84), paquete `luinuxscl/sam` implementado (issue #85) con identidad, panel y tarjeta de propuesta, y conversaciones múltiples con contexto por mensaje implementadas el 2026-11-04 (issue #88, portadas a `crm-app`). El runtime del kit está cubierto con contributor, perfil y superficie falsos; la suite del paquete corre en una app derivada. La capacidad no se anuncia como disponible hasta que el primer contributor real pase sus pruebas.

### 3.10 Contribuciones al dashboard (implementado)

El dashboard es un **host de widgets**: el kit fija las secciones y la presentación,
y cada paquete declara qué aporta. Un paquete no devuelve HTML ni Blade: devuelve
**datos tipados** y el host decide cómo se ven.

**Registro.** En el `register()` o `boot()` del `ServiceProvider` del paquete:

```php
use App\Support\Dashboard\DashboardRegistry;

$this->app->make(DashboardRegistry::class)->register('crm', [
    CrmContactsWidget::class,
    CrmCompaniesWidget::class,
]);
```

**Contrato.** Un widget extiende `App\Support\Dashboard\Widget` (o implementa
`DashboardWidget`) y declara:

| Método | Regla |
| --- | --- |
| `id()` | Único y prefijado con el `source`: `crm.contacts` |
| `section()` | `Sam`, `Stats` o `Access`; son fijas. `Operations` aporta widgets al Centro de operación de root (el dashboard de root no pinta las otras tres) |
| `type()` | `Stat`, `Stats`, `Series`, `List`, `Approvals`, `Action`, `Timeline` o `Text` |
| `title()` / `description()` | Textos ya traducidos por el paquete |
| `permission()` | Ability simple, o `null` |
| `visible(User $actor)` | Por defecto comprueba `permission()`; se sobrescribe para policies de modelo |
| `order()` | Orden dentro de la sección; los empates se resuelven por `id` |
| `span()` | Ancho de 1 a 12 columnas |
| `resolve(User $actor)` | Devuelve el DTO del tipo o `null` para ocultar el widget |

**DTOs** (en `App\Support\Dashboard`):

| Tipo | DTO | Uso |
| --- | --- | --- |
| `Stat` | `StatData` | Una cifra con delta, icono y enlace |
| `Stats` | `StatsData` | Un grupo de cifras en un panel |
| `Series` | `SeriesData` | Serie temporal real (12 meses, 8 semanas) |
| `List` | `ListData` | Lista corta de elementos |
| `Approvals` | `ApprovalsData` | Cola de borradores por confirmar |
| `Action` | `ActionData` | Accesos o acciones frecuentes |
| `Timeline` | `TimelineData` | Eventos recientes |
| `Text` | `TextData` | Texto breve, como el brief del agente |

**Reglas:**

- El host comprueba `visible()` **antes** de llamar a `resolve()`: un widget sin
  permiso no ejecuta su consulta.
- `resolve()` devuelve `null` para ocultar el widget; datos vacíos muestran estado
  vacío.
- El paquete acota cada consulta al actor (`accessibleTo`, policies). El host no
  conoce su dominio.
- Registrar dos veces el mismo `source` reemplaza sus widgets (idempotente); un
  `id` duplicado dentro de una declaración es un error.
- El dashboard es igual para todos los actores; la diferencia es qué widgets ven.
  No hay personalización por usuario en este corte.
- Sin caché ni polling: los datos se calculan en cada visita y cada widget debe ser
  una consulta acotada.

Criterios de aceptación:

- Un paquete registrado aparece en su sección sin tocar la vista ni el componente
  del host.
- Un widget sin permiso no ejecuta su consulta; uno que devuelve `null` no se pinta.
- Un id duplicado o sin el prefijo del `source` falla al registrar.
- La suite del kit cubre registry, host y un widget de ejemplo.

> **Estado:** implementado en `lnx` el 2026-11-06 (issue #93). La carcasa visual
> `x-lnx-ui::widget` vive en `lnx-ui` (issue #5) y el host pinta las secciones
> `Sam`, `Stats` y `Access`. Los widgets de producto (CRM y Sam) llegan en las
> issues `crm#26` y `sam#6`. El paquete que necesite reemplazar la bienvenida y
> las secciones `Sam`/`Stats` por una superficie completa usa el contrato aparte
> del §3.11.

### 3.11 Superficie propia de inicio (dashboard home) (implementado)

Un paquete que necesite una **superficie de inicio propia** (p. ej. la agenda
«Hoy» de un CRM) puede reemplazar la bienvenida y las secciones `Sam`/`Stats`
del dashboard por su propio componente Livewire. El kit conserva la sección
`Access` (los accesos del host) y delega el resto al paquete. Sin paquete con
home visible el dashboard genérico se comporta exactamente igual que antes.

**Registro.** En el `register()` o `boot()` del `ServiceProvider` del paquete:

```php
use App\Support\Dashboard\DashboardHomeRegistry;

$this->app->make(DashboardHomeRegistry::class)->register('crm', CrmDashboardHome::class);
```

**Contrato.** Un home implementa `App\Support\Dashboard\DashboardHome`:

| Método | Regla |
| --- | --- |
| `source()` | Identificador del paquete (`crm`); debe coincidir con el source del registro |
| `priority()` | Cuando varios homes son visibles, gana el de mayor prioridad (desempate: `source`, descendente) |
| `visible(User $actor)` | Un home no visible para el actor equivale a no estar registrado |
| `livewireComponent()` | Nombre registrado del componente Livewire (p. ej. `luinuxscl.crm.livewire.today`) |

**Reglas:**

- Con un home visible, el host pinta la sección `Access` y renderiza el
  componente del paquete en el lugar de la cabecera de bienvenida.
- Registrar dos veces el mismo `source` reemplaza el home (idempotente); un
  `source` vacío o no coincidente, o una clase que no implementa el contrato,
  lanza `InvalidArgumentException` al registrar.
- El paquete es responsable de los permisos dentro de su superficie; el kit solo
  decide si hay home y cuál.
- Los archivos del contrato (`DashboardHome.php`, `DashboardHomeRegistry.php`)
  son `kit_maintained`: el updater los entrega a las apps derivadas en
  `App\Support\Dashboard`, la misma ruta que ya usa la implementación local de
  `crm-app`.

Criterios de aceptación:

- Con un home visible, `/dashboard` renderiza el componente del paquete y
  conserva la sección `Access`; sin home visible, el dashboard genérico queda
  intacto (bienvenida, Sam, Stats y Access).
- El registry elige la visible de mayor prioridad, ignora las invisibles y
  reemplaza por `source`.
- La suite del kit cubre registry y render.

> **Estado:** implementado en `lnx` el 2026-11-26 (issue #96). Primer
> implementador real: `CrmDashboardHome` del paquete `crm` (superficie Hoy),
> que ya usaba este contrato como código local del host `crm-app`; el kit lo
> generaliza byte a byte.

### 3.12 Scopes de API (implementado)

Un módulo expone endpoints HTTP autenticados por **OAuth 2 Client Credentials** (Laravel Passport 13) y por tokens personales del anfitrión registrando sus scopes en el `boot()` de su `ServiceProvider` mediante `Luinuxscl\LnxOAuth\Scopes\ScopeRegistry`:

```php
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

public function boot(): void
{
    $this->app->make(ScopeRegistry::class)->register('crm', [
        'crm.contacts.read' => [
            'label' => 'Leer contactos',
            'permission' => 'crm.view_contact',
        ],
        'crm.companies.read' => [
            'label' => 'Leer empresas',
            'permission' => 'crm.view_company',
        ],
    ]);
}
```

**Reglas:**

- Cada scope debe empezar con el prefijo del paquete (`<paquete>.`) y cumplir el formato `^[a-z0-9_]+(\.[a-z0-9_]+)+$`.
- Cada entrada declara `label` (texto o clave de traducción) y `permission` (permiso equivalente para personas cuando se autentican con token personal).
- Un mismo scope no puede ser registrado por dos paquetes distintos.
- Los scopes se sincronizan con Passport (`Passport::tokensCan(...)`) en `booted`.
- Las rutas se protegen con el middleware `lnx.api:<scope>` (uno o más scopes separados por coma).
- Los controladores recuperan la identidad resuelta con `ApiIdentity::fromRequest($request)` (`type`, `id`, `name`, `scopes`, `user`, `isClient()`): el módulo decide qué ve un cliente OAuth (el CRM le da lectura de toda la instancia y reserva las escrituras a personas); una persona autenticada por token personal ya superó `$user->can($permission)`.

### 3.13 Eventos y manejadores de webhooks (implementado)

Un módulo emite eventos salientes y procesa eventos entrantes firmados según **Standard Webhooks v1** (`luinuxscl/lnx-webhooks`), desacoplando emisor y receptor.

**Declarar y emitir eventos salientes.** En el `boot()` del `ServiceProvider`, registra el catálogo en `WebhookEventRegistry`:

```php
use Luinuxscl\LnxWebhooks\Events\WebhookEventRegistry;

public function boot(WebhookEventRegistry $events): void
{
    $events->register('crm', [
        'contact.created' => [
            'label' => 'Contacto creado',
            'description' => 'Se emite al registrar un contacto nuevo.',
        ],
    ]);
}
```

Para emitir un evento desde una acción o servicio del módulo:

```php
use Luinuxscl\LnxWebhooks\Support\WebhookActor;
use Luinuxscl\LnxWebhooks\Webhooks;

app(Webhooks::class)->dispatch(
    type: 'contact.created',
    data: ['id' => 42, 'name' => 'Ana Pérez'],
    actor: WebhookActor::user($user->id, $user->name),
);
```

**Recibir eventos entrantes.** Implementa `Luinuxscl\LnxWebhooks\Handlers\WebhookHandler` y registra el manejador en `WebhookHandlerRegistry::on(string $package, string $type, string $handlerClass)` durante `boot()`:

```php
use Luinuxscl\LnxWebhooks\Handlers\ReceivedWebhook;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandler;
use Luinuxscl\LnxWebhooks\Handlers\WebhookHandlerRegistry;

final class SyncContactHandler implements WebhookHandler
{
    public function handle(ReceivedWebhook $webhook): void
    {
        // $webhook->source, $webhook->messageId, $webhook->type,
        // $webhook->timestamp, $webhook->actor, $webhook->data, $webhook->changes
    }
}

public function boot(WebhookHandlerRegistry $handlers): void
{
    $handlers->on('crm', 'contact.created', SyncContactHandler::class);
}
```

**Reglas:**

- Cada tipo sigue el formato `recurso.accion` (por ejemplo `contact.created`) (`^[a-z0-9_]+(\.[a-z0-9_]+)+$`) y pertenece a un único paquete.
- `Webhooks::dispatch()` crea las entregas en `webhook_deliveries` y encola `DeliverWebhook` dentro de `DB::afterCommit()`.
- Las recepciones en `POST /webhooks/in/{slug}` verifican la firma HMAC-SHA256, deduplican por `[source_id, message_id]` y encolan `ProcessWebhookReceipt`.

### 3.14 Canal de contacto (implementado)

El kit no asume que exista soporte. Quien ofrezca un canal de contacto (un módulo o la app) lo registra en `App\Support\Contact\ContactRegistry` con `register(string $source, array $channel)`. Hay un solo canal activo: **gana el último registro**, así la app puede sustituir al del módulo.

```php
$this->app->make(ContactRegistry::class)->register('support', [
    'label' => 'Contact support',          // clave de traducción
    'icon' => 'lifebuoy',                  // ícono Flux
    'event' => 'support-open',             // o 'url' => fn (): string => ..., nunca ambos
    'component' => 'support.panel',        // opcional: Livewire que monta el layout
    'requests_url' => fn (): string => route('support.index', ['mine' => 1]), // opcional: «Mis solicitudes»
]);
```

Una declaración inválida lanza `InvalidArgumentException`. Con `event`, los botones despachan ese evento de navegador (con `{help_topic}` desde una guía); con `url`, enlazan a ella. Lo consumen el menú lateral, el centro de ayuda y la tarjeta de cuenta; **sin canal no se muestra nada**.

### 3.15 Indicadores del centro de operación (implementado)

Un módulo añade indicadores al centro de operación de root en `App\Support\Dashboard\IndicatorRegistry`:

```php
$this->app->make(IndicatorRegistry::class)->register('support', [
    'tickets' => [
        'order' => 30,
        'resolve' => fn (User $actor): ?array => [
            'label' => __('Open tickets'),
            'value' => '3',
            'description' => __('No open tickets.'),
            'tone' => 'muted',             // o 'warning'
            'href' => route('support.index'),
        ],
    ],
]);
```

`resolve` devuelve `null` para no mostrar el indicador; los cinco campos son cadenas. Se ordenan por `order` junto a los del kit (usuarios 10, roles 20, consumo de IA 40). Registrar dos veces el mismo origen reemplaza sus indicadores. Una declaración o un resultado inválidos lanzan `InvalidArgumentException`. Las consultas deben ser agregadas: se ejecutan en cada render.

## 4. Escritura por MCP (implementado)

### 4.1 Principios

El servidor MCP de lnx es **de solo lectura por defecto**. Un módulo puede declarar operaciones de escritura, pero **la escritura es una capacidad explícita, acotada y auditable**, nunca un efecto colateral de estar instalado.

1. **Apagado por defecto.** `MCP_SERVER_ALLOW_WRITES=false`. Mientras esté apagado, ninguna herramienta de escritura se registra ni se anuncia.
2. **Habilitación del operador.** Encender la escritura es una decisión de despliegue, no del paquete.
3. **Declaración explícita por paquete.** El paquete registra cada herramienta de escritura; nada se expone por estar en `vendor/`.
4. **Permisos por operación.** Un token de lectura no puede invocar una herramienta de escritura, aunque la conozca (depende del punto 1 del contrato).
5. **Seguro por diseño, no por confianza.** Las reglas protegen aunque el agente se equivoque o alucine.

### 4.2 Cómo declara un paquete una escritura

```php
use App\Mcp\Attributes\WritesData;
use App\Mcp\Tools\WriteTool;

#[WritesData(
    resource:   'document',
    operation:  'create',
    permission: 'luz.manage_patient',
    idempotent: true,
)]
class UploadDocumentTool extends WriteTool
{
    protected function authorize(User $user): bool
    {
        return $user->can('luz.manage_patient');
    }

    protected function perform(Request $request): Response
    {
        // Delega SIEMPRE en la acción de dominio compartida.
        // Nunca escribe directo contra el modelo.
    }
}
```

- **`WriteTool`** es la base hermana de `ReadOnlyTool` (esa ya hace autorizar → ejecutar → auditar en un `handle()` final). `WriteTool` agrega idempotencia y auditoría con diff.
- **Registro**: el provider del paquete registra sus herramientas en `App\Mcp\McpToolRegistry` (`app(McpToolRegistry::class)->register('luz', [UploadDocumentTool::class])`); `LnxServer` las fusiona en `createContext()` y ya no mantiene una lista fija de ellas.
- **Clasificación obligatoria**: una herramienta que escribe **debe** declarar `#[WritesData]`. No declararlo es un error detectable (`InvalidArgumentException` al ejecutar y en el comando `mcp:verify-writes`), no un descuido silencioso.

### 4.3 Requisitos que el kit provee (no cada módulo)

| Requisito | Qué significa |
| --- | --- |
| **Idempotencia** | Toda escritura acepta una clave de idempotencia; repetir la llamada no duplica datos. Reintentar es seguro. |
| **Auditoría con diff** | Se registra campo, valor anterior, valor nuevo y actor, además del contexto estructural que ya se guarda. |
| **Permisos por operación** | Cada herramienta declara el permiso que exige; el descubrimiento solo la muestra a quien puede invocarla. |
| **Límite de frecuencia** | Reutiliza el límite por token existente, con un valor propio para escrituras. |
| **Revocación individual** | Los tokens son por agente y revocables, como los actuales. |

**Nota sobre el diff y datos sensibles.** En un dominio clínico el diff contiene valores de salud. Se guardan en la misma base que el dato (no salen del servidor), con la retención que defina el operador (`MCP_SERVER_AUDIT_RETENTION_DAYS`, purgado por `mcp:prune-invocations`), y **nunca** en logs de aplicación. El detalle puede apagarse con `MCP_SERVER_AUDIT_DIFF=false`.

### 4.4 Prohibiciones del estándar

1. **Sin borrado.** No existe operación de borrado por MCP. Se crea, se actualiza y, a lo sumo, se archiva.
2. **Sin sobrescritura de historial.** Un cambio crea un registro nuevo y marca el anterior como reemplazado.
3. **Sin escritura fuera de una acción de dominio.** La lógica no se duplica en la herramienta.
4. **Sin escritura por MCP sin declaración explícita** ni con el interruptor global apagado.
5. **Sin herramientas cuyo efecto dependa de texto libre no validado.**

### 4.5 Configuración

| Variable | Por defecto | Para qué |
| --- | --- | --- |
| `MCP_SERVER_ALLOW_WRITES` | `false` | Habilita el registro de herramientas de escritura |
| `MCP_SERVER_WRITE_RATE_LIMIT` | `30` | Límite por minuto para escrituras |
| `MCP_SERVER_AUDIT_DIFF` | `true` | Guarda el detalle de campos modificados |

### 4.6 Criterios de aceptación

- Con `MCP_SERVER_ALLOW_WRITES=false`, una herramienta de escritura no aparece en el descubrimiento ni responde (`404`/no registrada).
- Un token sin el permiso declarado **no ve** la herramienta y, si la invoca, la invocación queda auditada como `denied`.
- Repetir una escritura con la misma clave de idempotencia **no** crea un segundo registro.
- Toda escritura exitosa deja una entrada de auditoría con el diff (campo, antes, después, actor).
- Una herramienta que escribe sin declararse **falla la verificación** del kit.

## 5. Cómo se valida

Cada punto del contrato se valida con un módulo real. Los puntos implementados se validan con **Luz**, el primer módulo; el punto 10 (contribuciones al agente) se valida con el **CRM**. Un punto que ningún módulo real use no entra. Al cerrar la etapa: `CONTRATO-MODULO.md`, el ROADMAP y el CHANGELOG del kit quedan actualizados, y [`references/packages.md`](.ai/skills/implement-feature/references/packages.md) de la skill del kit refleja el contrato vigente. La referencia ya existe y resume las capacidades declarables; se actualiza con cada punto que se cierre.

## 6. Versionado

Este documento describe el contrato **vigente** del kit. Los cambios de comportamiento (no las correcciones de redacción) se registran en `.ai/CHANGELOG.md` y, si afectan a los módulos instalados, en la guía de actualización del kit.
