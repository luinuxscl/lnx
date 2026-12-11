# Registro de cambios de lnx

Todas las releases notables del kit **lnx** se documentan en este archivo. El detalle de los cambios del kit para agentes (`.ai/`) vive en [`.ai/CHANGELOG.md`](.ai/CHANGELOG.md).

El kit sigue [SemVer](https://semver.org/lang/es/) y cada release se publica con una etiqueta anotada `vX.Y.Z` sobre `main`. La versión vigente se declara en `.ai/kit-manifest.json` como `lnx_version` y se copia a cada proyecto creado con `scripts/new-project.sh`.

## [Sin publicar]

### Añadido
- **Centro de operación del root y header ([#124](https://github.com/luinuxscl/lnx/issues/124), ADR 0005 corte 1):** para `root`, `dashboard` muestra `App\Livewire\Dashboard\Operations` en lugar de la portada de negocio y las secciones anteriores: salud del sistema (`BuildSystemHealth`: chequeos de `DiagnoseSetup`, servidor MCP informativo y contraseña de desarrollo crítica), indicadores clicables (usuarios, roles, tickets, consumo de IA), solicitudes de IA de 14 días, paquetes, actividad administrativa y correos enviados. Nueva `DashboardSection::Operations` para widgets de paquetes y `DashboardRegistry::resolvedFor()`. Se retira `RootToolsWidget`. En el header sale el icono de Correos enviados y el banner `dev-credentials-warning` pasa a la pastilla `dev-credentials-pill` (enlaza a Seguridad). `admin` y `user` no cambian.
- **Gestión delegada de roles ([#120](https://github.com/luinuxscl/lnx/issues/120), ADR 0004 corte 2):** el kit declara `lnx.manage_roles`; quien lo tiene (sin ser root) crea, edita, elimina y restaura roles personalizados y de plantilla en `/admin/roles`, pero solo con permisos que él mismo tiene y solo sobre roles cuyos permisos ya son un subconjunto de los suyos (`App\Support\Roles\RoleManagementPolicy`, validado en las acciones `CreateRole`, `UpdateRole`, `DeleteRole` y `RestoreRoleTemplate`), y no puede editar ni eliminar el rol que él mismo tiene asignado. La ruta pasa de `role:root` a `can:lnx.manage_roles` y la entrada «Roles» del menú se muestra a cualquier identidad con el permiso. Los roles de sistema siguen sin editarse y los techos de modo de Sam siguen siendo solo de root.
- **Plantillas de rol declaradas por paquetes ([#119](https://github.com/luinuxscl/lnx/issues/119), ADR 0004 corte 1):** `RoleTemplateRegistry` permite a paquetes y a la app declarar plantillas de rol con clave prefijada, claves de traducción y permisos multifuente. `permissions:sync` las materializa y mantiene según su estado (`RoleTemplateState`: `auto`, `edited`, `retired` en `retired_role_templates`), informando diferencias, conflictos, permisos desconocidos y plantillas desligadas, y registrando cada cambio en Actividad administrativa. `UpdateRole` detecta desvíos respecto a la declaración (protegiendo etiqueta y descripción); `DeleteRole` retira la plantilla; `RestoreRoleTemplate` y `/admin/roles` permiten restaurar plantillas editadas o retiradas (`role_restored`). Migración `add_template_to_roles_table` y `CONTRATO-MODULO.md` §3.1 actualizado.
- **Ayuda visible por permiso ([#113](https://github.com/luinuxscl/lnx/issues/113), ADR 0003 corte 3):** `HelpRegistry` acepta `permissions` (string o lista) junto a `roles` (obsoleto salvo `root`); `HelpRegistry::visible()` usa `isRoot()` y `$user->can()` (sin excepción si el permiso no existe); `help:sync` avisa de roles obsoletos y permisos no declarados; `help_entries.permissions` persiste overrides y el editor `/admin/help` permite editar permisos agrupados desde `PermissionRegistry`; las guías y FAQs del núcleo pasan a permisos `lnx.*`.
- **Núcleo autorizado por permisos ([#112](https://github.com/luinuxscl/lnx/issues/112), ADR 0003 corte 2):** el kit declara `lnx.view_users`, `lnx.manage_users`, `lnx.invite_users`, `lnx.manage_knowledge` y `lnx.configure_chat` (con metadata), que `admin` recibe por `permissions:sync`; usuarios, invitaciones, conocimiento y configuración del chat los comprueban en lugar del rol, así que un rol personalizado puede recibir esas capacidades. Gestionar a un usuario exige además poder asignar su rol (nadie no-root gestiona a quien tiene más permisos). Nuevo `User::isRoot()` para la consola de root. `permissions:sync` informa permisos huérfanos y `--prune` los elimina. La entrada «Usuarios» del menú se muestra a cualquier identidad con `lnx.view_users`. Prueba de arquitectura contra `hasRole`/`hasAnyRole` fuera de su lista permitida.
- **Roles dinámicos ([#111](https://github.com/luinuxscl/lnx/issues/111), ADR 0003 corte 1):** pantalla `/admin/roles` (solo root) para crear, editar y eliminar roles personalizados a partir de los permisos declarados, agrupados por módulo. `root` y `admin` quedan como roles de sistema (`is_system`) de solo lectura. `PermissionRegistry::register()` acepta metadata por permiso (`label`, `description`, `group`) y expone `definitions()`; la forma corta sigue válida. `AssignableRoles` aplica en servidor la regla de asignación (nunca `root`; quien no es root solo asigna roles cuyos permisos ya tiene) en edición y alta de usuarios e invitaciones. Filtro, listado y exportación de usuarios muestran roles personalizados. Cambios de rol auditados (`role_created`, `role_updated`, `role_deleted`). Migración `add_metadata_to_roles_table`. `CONTRATO-MODULO.md` §3.1 reescrito.

### Corregido
- **`navigation:sync` duplicaba entradas automáticas ya colocadas fuera de la región principal** (p. ej. en la región inferior del menú de root); ahora reconoce la entrada en cualquier región.

## [2.2.0] - 2026-12-10

### Añadido

- **Paquetes `luinuxscl/lnx-oauth` (`^0.1`, Laravel Passport 13) y `luinuxscl/lnx-webhooks` (`^0.1`, Standard Webhooks v1)** incorporados de fábrica en `composer.json`, con configuración en `.env.example`, generación de llaves en CI y guía de despliegue en `DEPLOY.md`.
- **`App\Support\Api\McpPersonalTokenResolver`** enlazado a `Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver` en `AppServiceProvider`, para autenticar tokens personales MCP existentes en rutas protegidas con `lnx.api`.
- **Contrato de módulo §3.12 (Scopes de API) y §3.13 (Eventos y manejadores de webhooks)** documentados en `CONTRATO-MODULO.md`, junto con la guía de actualización en `docs/UPGRADE.md`.

### Seguridad

- **Dependencias con avisos actualizadas.** `laravel/framework`, componentes de Symfony, `web-auth/webauthn-lib` y `spomky-labs/*` quedan sin avisos en `composer audit`. `vite-plus` sube de 0.3.0 a 1.9.0 y `npm audit` queda en cero. **Al actualizar un proyecto derivado:** `vite` pasa a ser un alias de `@voidzero-dev/vite-plus-core` con `overrides` en `package.json`. Tres comandos de consola se ajustan a los tipos de la nueva versión de Symfony.

### Corregido

- **El pie de las apps desplegadas ya no muestra `0.0.0-dev`.** La imagen no lleva `.git`, así que `app:version` no podía resolver nada durante el build. El workflow de publicación calcula `git describe --tags --always` y lo pasa como `APP_VERSION`; el `Dockerfile` lo deja como variable de entorno.
- **`php artisan migrate --seed` ya no falla cuando un módulo declara permisos nuevos.** El `DatabaseSeeder` corre bajo `WithoutModelEvents`, así que al materializarlos `SyncPermissions` creaba cada permiso sin disparar el evento `saved` que limpia la caché de Spatie: la colección que esa misma acción había leído antes de crearlos quedaba obsoleta y `givePermissionTo` terminaba en `PermissionDoesNotExist`. La acción ahora olvida la caché justo antes de resolver el rol admin. Con prueba de regresión que registra un permiso nuevo, deja la caché cargada y ejecuta la acción dentro de `Model::withoutEvents`.
- **Los correos que renderizan las plantillas de Laravel salen en español.** `lang/es.json` incorporaba las cadenas de la interfaz pero faltaban las de las plantillas de correo del framework: «Hello!», «Whoops!», «Regards,», «All rights reserved.» y el texto del subcopy de «If you're having trouble clicking…» (clave exacta de `Illuminate/Notifications`, incluido su salto de línea). Con prueba que renderiza una `MailMessage` con botón en locale es y comprueba que greeting, salutation, subcopy y pie salen traducidos.

## [2.1.1] - 2026-12-06

### Corregido

- **`/admin/sam` ya no repite el error de la confirmación** bajo la casilla que permite subir el techo.

## [2.1.0] - 2026-12-05

### Añadido

- **Sam: techo editable y parada de emergencia (#97).** `/admin/sam` (solo `root`) edita el techo global, el tope de propuestas por turno y el de borradores por hora; la base de datos manda sobre el `.env`, subir el techo exige confirmación y cada cambio queda auditado. `php artisan sam:panic` y su botón bajan el techo a `read_only` y rechazan los borradores pendientes de cada módulo.

### Cambiado

- **El techo por defecto pasa de `read_only` a `draft`** y el kit requiere `luinuxscl/lnx-sam` `^0.3`. Los pasos para proyectos derivados están en [`docs/UPGRADE.md`](docs/UPGRADE.md).

## [2.0.0] - 2026-11-26

### Añadido

- **Dashboard: superficie propia de inicio (dashboard home) (#96).** Un paquete registra un home en `App\Support\Dashboard\DashboardHomeRegistry` (interfaz `DashboardHome`: `source`, `priority`, `visible`, `livewireComponent`) y `/dashboard` renderiza su componente Livewire en lugar de la bienvenida y las secciones `Sam`/`Stats`, conservando el kit la sección `Access`; sin home visible el dashboard genérico queda intacto. El registry elige la visible de mayor prioridad (desempate por `source`), ignora invisibles y reemplaza por `source`. El contrato se documenta en `CONTRATO-MODULO.md` §3.11; primer implementador real: `CrmDashboardHome` del paquete `crm` (superficie Hoy), generalizado byte a byte desde la implementación local de `crm-app`.

- **Sam: cola de aprobaciones y descarte de borradores.** `SamProposalPresenter` gana `pendingFor(User, int $limit = 5)` y `SamRuntime::pendingProposals()` agrega los borradores pendientes de todos los módulos para la sección permanente del dashboard. `SamProposal` añade `reviewUrl`, `canReject` y `rejectUrl`: el módulo dueño del borrador declara la acción terminal y la superficie solo publica un formulario hacia esa URL. `WidgetItem` gana `prompt` para que un atajo abra el panel con la petición puesta.
- **Dashboard: contrato de widgets y host genérico (#93).** `App\Support\Dashboard\*`: `DashboardRegistry`, `DashboardWidget`, `Widget`, `DashboardSection`, `WidgetType` y DTOs tipados (`StatData`, `StatsData`, `SeriesData`, `ListData`, `ApprovalsData`, `ActionData`, `TimelineData`, `TextData`, `WidgetItem`, `ApprovalItem`). El dashboard deja de tener datos cableados: el host recoge los widgets registrados por los paquetes, comprueba `visible()` antes de `resolve()` y pinta secciones fijas `Sam`/`Stats`/`Access`. El kit registra `lnx.users`, `lnx.root_tools` y `lnx.account`; la presentación vive en `x-lnx-ui::widget` (lnx-ui v1.27.0). El contrato se documenta en `CONTRATO-MODULO.md` §3.10.
- **Sam: contexto de fila y señales deterministas.** `SamContributor` gana `rowContext(User, resource, id, filters)` —el navegador solo nombra el recurso y el id; el módulo resuelve etiqueta, filtros y permiso, y responde `null` fuera de alcance— y `signals(User, SamContext)`, que devuelve `SamSignal` (`name`, `value`, `evidence`). `SamContext` transporta `signals` y `SamRuntime::contextForRow()` los adjunta también al contexto de ruta; el prompt avisa de que están calculadas y no se inventan. `SamSignal` nuevo en el paquete `luinuxscl/lnx-sam`.
- **Sam: saldo del proveedor con mensaje propio.** `SamRuntime` mapea `Laravel\Ai\Exceptions\InsufficientCreditsException` a `credits` en lugar de `failed`, para que el panel distinga «se agotó el saldo de la cuenta del proveedor» de un fallo genérico; el paquete `sam` traduce `errors.credits` y la vista cae en el mensaje genérico cuando la clave no existe.
- **Sam: conversaciones múltiples por perfil (#88).** `SamRuntime` deja de tener un hilo único por actor: `conversations()`, `startConversation()`, `findForActor()`, `messages(User, ?AiConversation)` y `send()` con conversación seleccionada; `deleteConversation()` y `forgetAll()` borran hilos del actor y auditan solo conteos en `mcp_tool_invocations` (`sam_conversations`, `action: delete_conversation|forget_all`), sin guardar nunca el contenido. `ai_messages` gana `context` con el `SamContext` saneado del turno y el título se deriva del primer mensaje de forma determinista (`SamTitle`, `SAM_TITLE_CHARS`, sin modelo). `sam:prune-conversations` purga además conversaciones vacías más antiguas que la retención. La conversación única existente se conserva con su historial.
- **Sam: runtime y contrato de agente de plataforma (#84).** Paquete `luinuxscl/lnx-sam` (`Luinuxscl\LnxSam\*`): `SamRegistry` (contributors, perfil y superficie), `SamContributor`, `SamProfile`, DTOs (`SamContext`, `SamProposal`, `SamProposalResult`, `SamProposalPresenter`), `SamRuntime`, `SamInstructions`, `SamAgent`, `SamTurn` y `SamRedactor`. El runtime compone instrucciones, resuelve solo lecturas y propuestas (bases `SamReadTool`/`SamProposeTool`), aplica la cuota `sam.turn`, persiste `ai_conversations.profile = sam` y `ai_messages.correlation_id`, audita en `mcp_tool_invocations` con correlación, redacta la frase `CONFIRM …` y delega la confirmación en el módulo. Incluye el hook de superficie en el layout (`SAM_ENABLED`, permiso y componente registrado), `config/lnx_sam.php`, `.env.example` y el comando `sam:prune-conversations`. La identidad y el panel quedan en el paquete `luinuxscl/sam` (#85). El kit consume el paquete en lugar de alojar el runtime.

### Cambiado

- **El runtime de Sam se distribuye como paquete (`luinuxscl/lnx-sam`, MIT).** El kit deja de publicar `App\Ai\Sam` y los comandos de introspección en el andamio: los aporta el paquete, que se descubre solo. **Cambio incompatible para proyectos derivados:** hay que requerir el paquete, borrar la copia local del runtime y reapuntar los imports a `Luinuxscl\LnxSam\*`; los alias de compatibilidad no cubren declaraciones de tipo ni claves del contenedor. La migración paso a paso está en [`docs/UPGRADE.md`](docs/UPGRADE.md) y la decisión en [`docs/adr/0002-capacidades-y-empaquetado-del-runtime.md`](docs/adr/0002-capacidades-y-empaquetado-del-runtime.md).
- **Una llamada rechazada se audita como rechazo.** `SamToolDenied` lleva el motivo (`forbidden`, `out_of_scope`, `validation`, `failed`); `SamReadTool` y `SamProposeTool` registran `denied` con esa razón y devuelven al modelo el mensaje del módulo, en vez de un éxito sin payload.
- **El dashboard pasa a un host de widgets.** Los paneles de admin y root se declaran como widgets (`lnx.users`, `lnx.root_tools`) y la cuenta como `lnx.account`; la vista `resources/views/livewire/dashboard.blade.php` ya no contiene cifras ni tarjetas cableadas. La suite del kit cubre registry, host y permisos.
- **`/chat` deja de ser una superficie de usuario (#85).** La ruta sale de la navegación y redirige a `dashboard?sam=open`, donde el panel global del paquete `luinuxscl/sam` se abre si `SAM_ENABLED` y el actor tiene `sam.use`. Se retiran la tarjeta del dashboard y la entrada del `NavigationSeeder`; en instalaciones existentes, `navigation:sync` oculta el ítem huérfano. El componente, el servicio y las conversaciones heredadas se conservan hasta la limpieza mayor. Este cambio es incompatible: la próxima release del kit debe ser MAJOR.

### Corregido

- **`types:check` sin errores.** El atributo `#[Url]` de la página de notificaciones no tenía import: PHP lo resolvía a `App\Livewire\Notifications\Url`, que no existe, Livewire lo ignoraba y el filtro `?status=unread` de la URL no hidrata la propiedad; se añade `use Livewire\Attributes\Url;` con prueba de regresión por query string. En `AppVersion::normalize` la lectura del sufijo `-dirty` pasa a ser explícita (`?? ''`), cerrando los dos avisos de phpstan.
- **Iconografía Lucide con `variant="solid"` lanzaba un 500 (#96).** Los 131 overrides de `resources/views/flux/icon/` rechazaban solid con excepción, y las vistas que lo piden sobre un icono pisado al heroicon nativo (estrella activada del correo, check de tokens MCP, páginas de paquetes y seguridad) fallaban al renderizar (10 pruebas del kit en rojo). El stub degrada `solid` a `outline` rellenando con `currentColor`; se añade `grip-vertical` al set.
- **Estado vacío de los widgets y atajos de Sam.** `x-lnx-ui::widget` (lnx-ui v1.27.1) ignora los comentarios que Livewire inyecta alrededor de cada directiva antes de decidir si el slot está vacío, así que los widgets muestran su mensaje de vacío en vez de una tarjeta en blanco. Un widget `Action` cuyos elementos traen `prompt` se pinta como tarjeta con botones apilados a ancho completo: los atajos del agente dejan de truncarse en una columna estrecha.
- **Endurecimiento del runtime de Sam.** Las bases `SamReadTool`/`SamProposeTool` re-comprueban `SAM_ENABLED` (denegación auditada como `disabled`), el runtime rechaza nombres de herramienta duplicados entre módulos (`duplicate_name`) y la redacción de `CONFIRM …` exige un token de 6 o más caracteres para evitar falsos positivos.

## [1.0.0] - 2026-11-01

Primera release bajo el esquema SemVer del kit completo.

### Añadido

- **Esquema de versionado `vX.Y.Z`:** `lnx_version` en `.ai/kit-manifest.json`, etiquetas anotadas sobre `main` y reglas MAJOR/MINOR/PATCH documentadas en el README.
- **Comprobación de versión en proyectos derivados:** `python3 scripts/update-agent-kit.py --source-kit <lnx> --check-version` compara el `lnx_version` del proyecto con el del clon y devuelve código 1 si está desactualizado o sin versión registrada.

### Cambiado

- **Vista inicial (landing):** pasa a una composición de una sola pantalla, sin header, selector de idioma ni control de tema; incluye halo del color de acento, franja compacta del stack y footer del kit.
- **Apariencia por defecto:** la primera visita arranca en modo claro (`Appearance::defaultColorScheme()` y semilla en `partials/head.blade.php`), sin romper la opción **System** de los ajustes de cuenta.
- **Sin `class="dark"` fijo** en `welcome` ni en los layouts: el modo guardado se aplica desde el `<head>` antes de pintar.
