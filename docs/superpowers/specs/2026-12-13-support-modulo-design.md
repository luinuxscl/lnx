# Soporte como módulo (`luinuxscl/support`)

Fecha: 2026-12-13 · Estado: aprobado por el mantenedor · Autor: Claude Sonnet 5.5

## Objetivo

No toda app necesita tickets (CONTRATO-MODULO §1). `support` sale del kit como paquete Composer
público (MIT). El kit conserva solo dos puntos de enganche: **contacto** e **indicadores**.

## Decisiones

- Paquete `luinuxscl/support`, namespace `Luinuxscl\Support\`, público, MIT, como `lnx-webhooks`.
- La app Admin (`like-innovacion-app`) **no** lo instala. `crm-app` sí.
- Mismas tablas, mismas migraciones (mismo nombre de archivo) y mismos nombres de ruta.
- Fuera de alcance: derivar tickets al portal de un proveedor (el canal admite URL; no se usa aún).

## Puntos de enganche del kit

### Contacto: `App\Support\Contact\ContactRegistry`

Singleton. `register(string $source, array $channel): void` y `current(): ?array`. Si registran
varios, gana el último (la app puede sustituir al módulo).

| Clave | Obligatoria | Uso |
|---|---|---|
| `label` | sí | clave de traducción del botón («Contactar soporte») |
| `icon` | sí | ícono Flux |
| `event` | una de `event` / `url` | evento de navegador que abre el panel; detalle `{help_topic?}` |
| `url` | una de `event` / `url` | `Closure(): string`; canal externo |
| `component` | no | componente Livewire que el layout monta (el panel) |
| `requests_url` | no | `Closure(): string`; «Mis solicitudes» |

Declaración inválida → `InvalidArgumentException`. Sin canal no se muestra nada.

Consumidores en el kit:

- `layouts/app/sidebar.blade.php`: monta `component`; entrada **nueva** «Contactar» en la región
  inferior, junto a la ayuda.
- `livewire/help/index`: botones de contacto y pestaña `support` (conserva la clave `?tab=support`);
  sin canal, la pestaña y los avisos desaparecen.
- `AccountWidget`: el elemento «Support» usa `requests_url`; sin ella no aparece.

### Indicadores: `App\Support\Dashboard\IndicatorRegistry`

`register(string $source, array<string, array{order:int, resolve:Closure(User): ?array}> $indicators)`.
`resolve` devuelve `{label, value, description, tone, href}` o `null`. El centro de operación ordena
por `order`: usuarios 10, roles 20, **soporte 30**, IA 40. Sin el módulo quedan tres.

Ambos se documentan en `CONTRATO-MODULO.md` (§3.14 y §3.15).

## Qué pasa al paquete

Modelos, `TicketService`, controlador de adjuntos, Livewire (`Index`, `Panel`, `Show`) y sus vistas,
eventos, notificación, factory, cinco migraciones, rutas, traducciones, guías de ayuda y pruebas.

Cambios al moverlo:

- **Atención por permiso:** `support.manage` (PermissionRegistry) reemplaza a `STAFF_ROLES`. `admin`
  lo recibe con `permissions:sync`; `root` pasa por `Gate::before`. Los avisos al equipo van a quienes
  tengan el permiso y a `root`.
- **Menú:** la ruta `support.index` declara `->menu()` como hoy, con `can => support.manage` en lugar
  de `roles`.
- **Notificaciones:** se declaran en `NotificationTypeRegistry` (mensaje, URL y ayuda), sin la clave
  `permission`: el callable `url` comprueba con `auth()->user()` que sea el autor del ticket o quien
  atiende y, si no, devuelve `null`. El registro no cambia.
- **Ayuda:** `lnx.feedback-support`, `lnx.faq.contact-support` y `lnx.faq.request-status` pasan a
  `support.feedback`, `support.faq.contact-support` y `support.faq.request-status`.
  `lnx.faq.privacy` se queda en el kit, sin la parte de soporte y en el grupo `ai`; el módulo añade
  `support.faq.privacy` con lo relativo a tickets e imágenes.
- **Asistente de IA:** hoy es la acción `support` de `TextAssistant`, con la aplicación
  `text_assistant`. El módulo trae su propio agente y llama a `AiGateway` con
  `application: 'text_assistant'` (conserva cuota e historial). El kit quita `support` de
  `TextAssistant::ACTIONS` y su instrucción en `prompt()`. El gate `use-support-assistant` pasa al módulo.
- **Breadcrumbs:** las vistas del módulo los declaran; el kit quita `support.` de `SECTIONS`.

## Qué pierde el kit

Todo lo anterior, más: el indicador de tickets en `Dashboard/Operations`, el código específico en
`Notifications/Index` (`supportLink` y los `match`), `support.index` en `RootMenuLayout::KIT_ROUTES`,
`mainGroups()` y `NavigationSeeder`.

Las migraciones de la antigua mensajería (`2026_10_04_193235_create_internal_messaging_tables` y el
`down()` de `2026_10_14_120000_drop_internal_messaging_tables`) se quedan en el kit y crean la clave
foránea a `support_tickets` / `support_messages` solo si la tabla existe (`Schema::hasTable`); la
columna se mantiene. Sin esto, una instalación nueva sin el módulo falla al migrar.

`RootMenuLayout::legacyRouteLists()` **no cambia**: describe layouts antiguos para detectarlos.

## Datos existentes

Migración del paquete, idempotente, con fecha nueva:

1. `notifications.type`: `App\Notifications\SupportTicketUpdated` → clase del paquete.
2. `help_entries.slug` y `support_tickets.help_topic`: slugs antiguos → nuevos (conserva las
   ediciones de root), y `help_entries.source` de `lnx` a `support`. Después, `help:sync`.

Las cinco migraciones originales conservan su nombre de archivo, así que Laravel las da por
ejecutadas en instalaciones existentes. Los adjuntos (`local`, `support/{id}`) no se mueven.

**Apps que no instalan el módulo** (Admin): no se borran tablas. Antes de desplegar se cuentan las
filas de `support_tickets` en producción; si hay datos, se exportan y lo confirma el mantenedor.

## Riesgos que deben probarse

1. `navigation:sync` con una base ya sembrada: la entrada de soporte no se duplica ni se mueve.
2. Base sembrada sin el módulo: la entrada huérfana no se muestra ni rompe el menú.
3. Actualización sobre datos reales: tickets, mensajes, adjuntos y notificaciones siguen abriendo.
4. `permissions:sync` es obligatorio antes de usar el módulo (consultar por un permiso inexistente
   lanza excepción).
