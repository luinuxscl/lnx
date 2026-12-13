# ADR 0003 — Roles dinámicos sobre permisos declarados en código

- **Estado:** aceptado (2026-12-10).
- **Fecha:** 2026-12-10.
- **Ámbito:** kit `lnx`, módulos que declaran permisos (`crm`, `catalog`, `billing`) y apps derivadas (`like-innovacion-app`, `crm-app`).
- **Modifica:** `CONTRATO-MODULO.md` §3.1 (permisos propios) y §3.8 (visibilidad de la ayuda), y la regla de autorización de `.ai/rules/general.md`.

## Contexto

La autorización ya corre sobre `spatie/laravel-permission`, pero solo se usa como un sistema de tres niveles fijos:

1. **Roles cerrados en un enum.** `App\Enums\Role` define `root` y `admin`; un usuario sin rol es un «user» implícito. Cada usuario tiene un único rol (`User::primaryRole()`, `syncRoles([$role])` en la edición de usuarios).
2. **Permisos granulares sin forma de repartirlos.** Los módulos declaran permisos en `PermissionRegistry` (`crm` 12, `catalog` 4, `billing` 2), pero `SyncPermissions` los concede todos a `admin` y no existe interfaz para asignarlos a otro rol. El resultado práctico: root lo puede todo, admin todo lo de los módulos, user nada.
3. **El núcleo autoriza por rol.** Unas 115 referencias a `hasRole`/`Role::` en policies, componentes Livewire, exportaciones y diagnóstico. `.ai/rules/general.md` lo fija como regla («por roles, no por permisos granulares»), en contradicción con §3.1 del contrato de módulo.
4. **Superficies que dependen del nombre del rol.** La navegación (`NavigationAudience` root/admin/user), la ayuda (`roles => ['admin']`), `KnowledgeAudience` y los techos de modo de Sam (`SamModeCeiling` por rol; este último ya lista los roles de Spatie).
5. **Acceso por registro ya resuelto aparte.** `record_access`, `AccessControlled::scopeAccessibleTo()` y `RecordAccessRegistry` deciden *qué filas* ve una identidad; son ortogonales a *qué puede hacer*.

Consecuencia concreta: el CRM implementa un modo *Portfolio* (sin `crm.view_all` se ve solo la cartera propia), pero **no hay manera de configurar a un vendedor** que tenga `crm.view_contact` y `crm.manage_contact` sin `crm.view_all`. La granularidad está construida y no es usable.

## Decisión

### 1. Los permisos se declaran en código; los roles se definen en datos

- Un permiso solo existe si un paquete (o el kit) lo declara en `PermissionRegistry`. **No se crean permisos desde la interfaz**: un permiso que ningún `can()` comprueba no protege nada.
- Los roles son conjuntos de permisos que root crea, edita y elimina desde la interfaz.
- `PermissionRegistry::register()` acepta metadata por permiso para la interfaz: clave de traducción de etiqueta y descripción, y grupo. La forma actual (lista de nombres) sigue aceptándose y deriva la etiqueta del nombre, para no romper paquetes publicados.

### 2. Roles de sistema y roles personalizados

- **`root`** sigue en el enum, omite gates y policies vía `Gate::before`, no se asigna desde la interfaz y no se edita.
- **`admin`** pasa a ser **rol de sistema protegido**: no se elimina ni se renombra, y `permissions:sync` le sigue concediendo cada permiso nuevo. Sus permisos no se editan desde la interfaz en esta etapa.
- **Roles personalizados** (columna de marca en `roles`, p. ej. `is_system`): creados por root, no reciben nada automáticamente; `permissions:sync` no los toca.
- `App\Enums\Role` conserva solo los roles de sistema. El código no debe nombrar roles personalizados.

### 3. El código comprueba permisos, no roles

- El núcleo declara sus propios permisos con la fuente `lnx` (por ejemplo `lnx.view_users`, `lnx.manage_users`, `lnx.invite_users`, `lnx.manage_knowledge`), y las policies y componentes que hoy piden `hasAnyRole([Root, Admin])` pasan a `can(...)`.
- **Excepción deliberada: infraestructura de root.** Settings, paquetes, editor de navegación y de ayuda, modo mantenimiento, diagnóstico de setup, actividad administrativa y correo saliente siguen siendo solo de root. No se granularizan: son la consola del operador, no funciones de negocio.
- Los módulos dejan de comprobar `hasRole(Root)` a mano (el CRM lo hace en `CrmAccess` e `InteractsWithCrmRecords`); `Gate::before` ya cubre a root. Donde el chequeo es un *scope* de consulta (sin pasar por el Gate), se mantiene un helper del kit (`$user->isRoot()`) en vez de nombrar el rol.

### 4. Las audiencias se resuelven por permiso

- **Navegación:** cada entrada declara en su tag `menu` la clave `can` (permiso o lista, ya soportada por `MenuResolver`); el menú muestra la entrada si la identidad la cumple. Los módulos deben añadirla a sus rutas. `NavigationAudience` se mantiene solo para separar la consola de root del resto, no para distinguir admin de user.
- **Ayuda y conocimiento:** las entradas declaran `permission` (o lista de permisos, basta uno) en lugar de `roles`. Durante la transición se aceptan ambos; `roles => ['admin']` se traduce a «rol `admin`» y se marca como obsoleto.
- **Sam:** los techos por rol siguen como están; ya funcionan con roles creados dinámicamente.

### 5. Asignación y delegación

- Un usuario tiene **un rol** en esta etapa. Spatie admite varios y la unión de permisos es directa, pero la interfaz, la exportación, la notificación `RoleChanged` y `primaryRole()` suponen uno; abrirlo es una decisión posterior.
- **No se conceden permisos directos a usuarios.** Las excepciones individuales se resuelven por rol o, para registros concretos, con `record_access`. Así «quién puede qué» se lee mirando roles.
- Solo root crea, edita y elimina roles. Admin (con `lnx.manage_users`) puede asignar a otros usuarios **solo roles cuyos permisos sean un subconjunto de los suyos**; nunca `root`.
- Eliminar un rol con usuarios asignados exige reasignarlos antes.

### 6. Integridad

- Cada alta, edición, eliminación de rol y cambio de permisos de un rol se registra en Actividad administrativa con el antes y el después.
- Editar un rol limpia la caché de Spatie. Los permisos se resuelven en cada petición (web, API y MCP), así que un permiso retirado deja de valer en la siguiente petición. **No** se sube `auth_version`: eso cierra la sesión (`EnsureAccountAccess`) y es la herramienta de suspensión, no de un cambio de permisos. *(Precisado al planificar el corte 1, 2026-12-10.)*
- `permissions:sync` informa (y con `--prune` elimina) permisos en base de datos que ya ningún paquete declara.

## Alternativas descartadas

- **Mantener roles fijos y agregar más al enum** (`sales`, `billing`…): cada app derivada necesitaría editar el kit para tener sus roles; contradice que el kit es base común.
- **Todo dinámico, permisos incluidos:** permite crear permisos que el código no comprueba y abre la puerta a confundir configuración con autorización real.
- **Permisos directos a usuarios:** flexible, pero vuelve opaca la auditoría y duplica lo que ya resuelve `record_access`.
- **Otro paquete o motor de políticas (ABAC):** innecesario; Spatie ya está instalado y el acceso por registro está resuelto aparte.

## Consecuencias

- **Positivas:** se habilitan perfiles reales (ventas con cartera propia, cobranza, operaciones) sin tocar código; los módulos ganan sentido de su granularidad; una sola regla («el código pregunta por permisos») para kit y módulos.
- **Costos:** migrar el núcleo de `hasRole` a permisos `lnx.*` con sus pruebas; cambiar el contrato de navegación y ayuda con un periodo de compatibilidad; una pantalla nueva de roles para root.
- **Riesgos:** escalada de privilegios por asignación mal acotada (cubierto por §5), caché de permisos obsoleta (§6) y menús vacíos para roles nuevos si la navegación no se migra junto con los roles (por eso el corte 1 incluye el filtro de navegación por permiso).

## Plan por cortes

1. **Roles dinámicos.** Metadata de permisos en el registro, marca de rol de sistema, pantalla `/admin/roles` (solo root) con permisos agrupados por módulo, asignación con la regla de subconjunto, auditoría, invalidación por `auth_version`, y navegación filtrada por `permission`. Con este corte ya se puede configurar un rol de ventas en el CRM.
2. **Núcleo por permisos.** Permisos `lnx.*`, migración de policies y componentes de admin a `can()`, retirada de `hasRole(Root)` manual en los módulos, `permissions:sync --prune`.
3. **Ayuda y conocimiento por permiso.** `permission` en las declaraciones, compatibilidad con `roles` y retirada posterior.

## Cambios documentales al aceptarse

- `CONTRATO-MODULO.md` §3.1: metadata de permisos, `admin` como rol de sistema, roles personalizados sin concesión automática.
- `CONTRATO-MODULO.md` §3.8 y navegación: `permission` como criterio de visibilidad.
- `.ai/rules/general.md`: «el código comprueba permisos; solo la consola de root se protege por rol».
