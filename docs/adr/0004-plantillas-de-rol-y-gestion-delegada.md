# ADR 0004 — Plantillas de rol declaradas por paquetes y gestión delegada de roles

- **Estado:** propuesto (2026-12-10).
- **Fecha:** 2026-12-10.
- **Ámbito:** kit `lnx`, módulos que declaran permisos (`crm`, `catalog`, `billing`, `sam`) y apps derivadas (`like-innovacion-app`, `crm-app`).
- **Modifica:** [ADR 0003](0003-roles-dinamicos-y-permisos-declarados.md) §2 (los paquetes no nombran roles) y §5 (solo root crea roles). `CONTRATO-MODULO.md` §3.1.

## Contexto

El ADR 0003 dejó tres piezas: permisos declarados en código, roles en datos y un núcleo que pregunta por permisos. Al llevarlo a `crm-app` aparecieron dos huecos de administración (no de rendimiento: Spatie cachea los permisos y `can()` cuesta lo mismo con 3 o 30 roles):

1. **Cada instalación arranca sin roles útiles.** El CRM sabe qué necesita un vendedor, un gerente o un lector, pero solo puede declarar permisos. Root tiene que reconstruir esos perfiles a mano en cada app.
2. **El atajo actual es rígido.** `crm-app` resolvió (1) con roles en su enum (`viewer`, `sales`, `manager`) y una matriz `FixedRolePermissions` que `permissions:sync` impone, revocando lo que sobra. Funciona, pero vive en una app concreta (las demás apps con CRM no la reciben) y deshace cualquier ajuste de root.
3. **Solo root crea roles.** En una organización, quien administra el negocio (admin) no puede armar un perfil nuevo sin pedírselo al operador de la plataforma.

## Decisión

### 1. Tres tipos de rol

| Tipo | Ejemplos | Quién lo define | Editable | Sync |
|---|---|---|---|---|
| **Sistema** | `root`, `admin` | El kit | No | `admin` recibe todo permiso declarado |
| **Plantilla** | `crm.sales`, `crm.manager` | Un paquete o la app | Sí, con «restaurar» | Mantiene la plantilla mientras no esté editada |
| **Personalizado** | «Cobranza norte» | Root o quien tenga `lnx.manage_roles` | Sí | No lo toca |

### 2. Plantillas de rol declaradas por paquetes

- Un paquete (o la propia app, con fuente `app`) declara plantillas en `RoleTemplateRegistry::register('<fuente>', [...])` desde el `boot()` de su provider: clave con el prefijo de la fuente (`crm.sales`), etiqueta y descripción como claves de traducción, y lista de permisos.
- Una plantilla **puede incluir permisos de otras fuentes** (`crm.sales` incluye `sam.use`): un perfil real cruza módulos. Si un permiso no está declarado en la instalación, `permissions:sync` avisa y lo omite; cuando aparezca, entra en la siguiente sincronización.
- El nombre del rol es la clave de la plantilla y no cambia (los techos de Sam lo usan).
- Estados, con el mismo modelo que la ayuda (§3.8): **auto** (intacta; `permissions:sync` la crea y la mantiene al día con la declaración, concediendo y retirando), **editada** (root o un gestor cambió sus permisos; el sync no la toca y solo informa la diferencia) y **retirada** (se eliminó; el sync no la recrea). Desde `/admin/roles` se puede **restaurar** una editada o retirada al valor de la plantilla.
- Eliminar una plantilla con usuarios sigue bloqueado (ADR 0003 §5). Si el paquete deja de declararla, el rol queda como personalizado y se informa.

### 3. Gestión delegada: `lnx.manage_roles`

- El kit declara `lnx.manage_roles`. Quien lo tiene crea, edita, elimina y restaura roles personalizados y de plantilla **solo con permisos que él mismo tiene**, y solo sobre roles cuyos permisos ya son un subconjunto de los suyos (la misma regla de asignación del ADR 0003 §5, aplicada a la definición).
- Los roles de sistema siguen sin editarse. Los techos de modo de Sam por rol siguen siendo solo de root.
- `admin` recibe `lnx.manage_roles` como cualquier permiso declarado; un rol personalizado puede recibirlo y queda acotado por la regla anterior, así que nadie se escala a sí mismo.

### 4. Se mantiene un rol por usuario

Con plantillas que cruzan módulos, un solo rol cubre los perfiles conocidos. Abrir varios roles por usuario exigiría decidir cómo se combinan los techos de Sam y complicaría la asignación; se revisará cuando un caso real no quepa en una plantilla.

### 5. Migración de los roles fijos de `crm-app`

`viewer`, `sales` y `manager` pasan a plantillas del CRM (`crm.viewer`, `crm.sales`, `crm.manager`). Una migración de `crm-app` renombra los roles existentes, sus filas de `SamModeCeiling` y conserva sus usuarios; después se retiran `FixedRolePermissions`, los casos del enum y el control de desvíos de `permissions:sync`. Todas las apps con el CRM reciben los perfiles.

## Alternativas descartadas

- **Roles de sistema por paquete (bloqueados):** cada paquete impone sus roles y nadie los ajusta. Con un rol por usuario, un perfil que cruza módulos (CRM + cobros + Sam) no cabe en un rol bloqueado de un solo paquete.
- **Varios roles por usuario:** resuelve la composición, pero obliga a definir la combinación de techos de Sam y la asignación; las plantillas multifuente cubren el caso hoy (§4).
- **Paquetes de permisos componibles (bundles):** el más flexible, pero añade un tercer concepto entre permiso y rol sin un caso que lo exija.
- **Mantener la matriz por app:** es lo que hace `crm-app`; no se comparte y revierte los ajustes.

## Consecuencias

- **Positivas:** perfiles útiles desde la instalación; los ajustes de root se respetan y se pueden deshacer; el negocio gestiona sus roles sin depender del operador; `crm-app` deja de divergir del kit.
- **Costos:** registro de plantillas, estados y restauración en `/admin/roles`; regla de subconjunto en la edición de roles; migración de `crm-app`; declarar plantillas en el CRM (y en los módulos que las necesiten).
- **Riesgos:** una plantilla auto que gana un permiso en una actualización del paquete amplía el acceso de sus usuarios sin intervención. Se acepta (es lo que el paquete define como el perfil) y se mitiga con el registro en Actividad administrativa de cada cambio aplicado por el sync y con la nota en el `UPGRADE.md` del paquete.

## Plan por cortes

1. **Plantillas en el kit.** `RoleTemplateRegistry`, columnas de origen y estado en `roles`, sincronización auto/editada/retirada en `permissions:sync`, restaurar en `/admin/roles`, auditoría, contrato §3.1.
2. **Gestión delegada.** Permiso `lnx.manage_roles`, regla de subconjunto en crear/editar/eliminar/restaurar, pruebas de escalada.
3. **CRM y `crm-app`.** Plantillas del CRM; port de `crm-app` a lnx `develop` con la migración de §5; `crm#91` y `crm#92`.
