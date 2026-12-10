# Migración del CRM a lnx-webhooks y lnx-oauth — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. En este proyecto la ejecución se delega con la skill `delegar` (un brief por tarea) y Claude revisa cada diff; se fusiona solo con CI en verde.

**Goal:** El módulo `luinuxscl/crm` deja su implementación propia de webhooks y de autenticación de API y usa los paquetes `lnx-webhooks` (v0.1.0) y `lnx-oauth` (v0.1.0); las apps pueden leer el CRM con un cliente OAuth; sale como `0.36.0`, y `crm-app` (su cáscara y host de pruebas) lo adopta.

**Architecture:** El CRM sigue decidiendo *qué* se emite y *cómo* se serializa (sus `JsonResource`), pero la entrega, la firma, las tablas, la pantalla y la recepción pasan al paquete de webhooks. La API conserva sus rutas; la autenticación pasa al middleware `lnx.api`: las lecturas aceptan clientes OAuth con scope (sin filtro por dueño) y personas con token personal (con sus policies de siempre); las escrituras siguen solo para personas. `crm-app` aporta la implementación de `PersonalTokenResolver` y los repositorios VCS de los paquetes.

**Tech Stack:** Laravel 13, PHP 8.5, Livewire 4, Pest; `luinuxscl/lnx-webhooks ^0.1`, `luinuxscl/lnx-oauth ^0.1` (Passport 13).

**Spec:** `docs/superpowers/specs/2026-12-09-oauth-y-webhooks-design.md` (repo lnx), §5.3 y §7. Etapa 4 del §6. El kit (andamio, UPGRADE, contrato) y la adopción en Admin con prueba de humo en producción tienen plan propio.

## Global Constraints

- Repos: `~/Code/crm` (`luinuxscl/crm`, rama `develop`, AGPL) y `~/Code/crm-app` (`luinuxscl/crm-app`, rama `develop`). PRs a `develop`. Las pruebas del CRM corren dentro de `crm-app` (testsuite «CRM module», que lee `vendor/luinuxscl/crm/tests/Feature`).
- Versión: el CRM sale como **`0.36.0`** (cambio incompatible en `0.x`). Admin (`like-innovacion-app`) fija `^0.35` y **no** se toca en este plan.
- Sin compatibilidad hacia atrás para la firma `X-LikeCRM-*` (nadie la consume: spec §3).
- Catálogo de eventos sin cambios de nombres: los 18 del ADR 0013 (sin `webhook.ping`, que es del paquete), registrados bajo la clave `crm`.
- `data` de cada evento sigue saliendo de los `JsonResource` de la API (`ContactResource`, `CompanyResource`, `OpportunityResource`, `MeetingResource`); `actor` = `WebhookActor::user(id, name)` o `null`; `changes` como hoy.
- Scopes del CRM, solo lectura: `crm.contacts.read` → permiso `crm.view_contact`; `crm.companies.read` → `crm.view_company`; `crm.opportunities.read` → `crm.view_opportunity`.
- Un cliente OAuth con scope lee **todos** los registros de ese tipo (sin `accessibleTo`), y nunca escribe: toda ruta de escritura responde **403** a un cliente.
- Se eliminan: `crm.manage_webhooks`, `CRM_WEBHOOKS_ENABLED`, `CRM_WEBHOOKS_ALLOW_PRIVATE`, `CRM_WEBHOOKS_RETENTION_DAYS`, `CRM_API_RATE_LIMIT_PER_MINUTE`, el limitador `crm-api`, `AuthenticateCrmApiToken`, y todo `src/Webhooks/*`, `DeliverCrmWebhook`, `PruneCrmWebhookDeliveries`, `CrmWebhookEndpoint`, `CrmWebhookDelivery`, `CrmWebhookEvent`, `CrmWebhookDeliveryStatus`, sus factories, policy, pantalla `Webhooks/Index` y tests propios. Sus reemplazos: `WEBHOOKS_*` y `LNX_API_RATE_LIMIT` de los paquetes. `CRM_API_ENABLED` se mantiene.
- Cada tarea termina con la suite del CRM en verde (`bin/test-host.sh`) y un commit.

## Review Focus

1. **Endpoints existentes en producción:** la migración copia cada fila de `crm_webhook_endpoints` (URL, eventos, activo) a `webhook_endpoints` con secreto nuevo **antes** de borrar las tablas viejas; correr la migración dos veces o sobre una base sin endpoints no falla. Prueba en Task 2.
2. **Cliente OAuth en el detalle de una empresa:** `GET companies/{id}` con un cliente debe traer todos los contactos de la empresa, no solo los «accesibles» de un usuario inexistente, y no debe romper con `user()` nulo. Prueba en Task 3.
3. **Cliente con solo `crm.contacts.read` en la búsqueda:** `GET search` devuelve contactos y deja `companies` y `opportunities` vacíos, sin 403. Prueba en Task 3.
4. **Cliente intentando escribir:** `POST contacts`, `PATCH companies/{id}`, `write-drafts/{id}/confirm` → 403 sin crear borradores. Prueba en Task 3.
5. **Persona con token personal sin cambios de comportamiento:** las pruebas actuales de `CrmApiTest`, `CrmApiWriteDraftTest` y `CrmApiOpportunityTaskDraftTest` pasan sin modificar sus aserciones (solo la preparación del token si hace falta). Prueba en Task 3.

---

### Task 0: Host de pruebas local del CRM

**Files:**
- Create: `~/Code/crm/bin/test-host.sh`
- Modify: `~/Code/crm/README.md` (sección de pruebas), `~/Code/crm/.gitignore` si hace falta

**Interfaces:**
- Produces: `bash bin/test-host.sh [-- args de pest]` en `~/Code/crm`, con host en `${CRM_HOST_DIR:-$HOME/.cache/crm-host}`: clon local de `~/Code/crm-app` (rama `develop`), `composer config repositories.crm path <checkout del crm>` y `composer require luinuxscl/crm:@dev`, `.env` de pruebas, y al final `vendor/bin/pint --test` sobre el CRM y `php artisan test --compact --testsuite "CRM module" "$@"`. Modelo: `~/Code/lnx-webhooks/bin/test-host.sh`.

- [ ] **Step 1:** Escribir el script; reinstala el enlace si apunta a otro checkout (como lnx-webhooks).
- [ ] **Step 2:** `bash bin/test-host.sh` → la suite actual del CRM pasa completa (anotar el número de pruebas).
- [ ] **Step 3:** Commit `chore: host de pruebas local del CRM`.

### Task 1: crm-app adopta los paquetes y el resolvedor de tokens personales

**Files (repo `~/Code/crm-app`):**
- Modify: `composer.json` / `composer.lock` (repositorios VCS `https://github.com/luinuxscl/lnx-webhooks.git` y `https://github.com/luinuxscl/lnx-oauth.git`; `require` `luinuxscl/lnx-webhooks:^0.1`, `luinuxscl/lnx-oauth:^0.1`), `.env.example` (`WEBHOOKS_ENABLED`, `LNX_API_RATE_LIMIT`, `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY` vacíos con comentario), `app/Providers/AppServiceProvider.php`, `.github/workflows/tests.yml` (paso `php artisan passport:keys --force` antes de las pruebas)
- Create: `app/Support/Api/McpPersonalTokenResolver.php`, `tests/Feature/McpPersonalTokenResolverTest.php`

**Interfaces:**
- Consumes: `Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver`.
- Produces: `McpPersonalTokenResolver::resolve(string $plainTextToken): ?Authenticatable` con `App\Actions\ResolveMcpToken`: `null` si no existe, no está activo o el usuario está suspendido; si es válido, actualiza `last_used_at` del token (como hacía `AuthenticateCrmApiToken`) y devuelve el usuario. Enlazado en `AppServiceProvider::register()`.

- [ ] **Step 1: Tests que fallan:** token válido → usuario y `last_used_at` actualizado; revocado, vencido, inexistente o usuario suspendido → `null`; el contenedor resuelve `PersonalTokenResolver` a esta clase.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar. **Step 4:** `php artisan test --compact` en crm-app → PASS (todas las suites, con el CRM aún en 0.35).
- [ ] **Step 5:** Commit `feat: paquetes lnx-webhooks y lnx-oauth y resolvedor de tokens personales`; PR en crm-app; fusionar con CI verde.

### Task 2: Webhooks del CRM sobre lnx-webhooks

**Files (repo `~/Code/crm`):**
- Modify: `composer.json` (`require` `luinuxscl/lnx-webhooks: ^0.1`, `luinuxscl/lnx-oauth: ^0.1`), `src/CrmServiceProvider.php` (declarar catálogo, `simulateWhen`, listener, quitar permiso/policy/comando/componente/limitador de webhooks), `config/crm.php` (quitar bloque `webhooks`), `routes/web.php` (quitar ruta de la pantalla de webhooks), `src/Livewire/Integrations/Index.php` y su vista (enlace a `route('lnx-webhooks.endpoints')`, visible si el usuario `can('lnx-webhooks.manage')`), `lang/{es,en}` (quitar claves de la pantalla vieja)
- Create: `src/Webhooks/CrmWebhookCatalog.php`, `src/Listeners/EmitCrmWebhooks.php`, `database/migrations/2026_12_11_100001_move_crm_webhook_endpoints_to_lnx_webhooks.php`, `tests/Feature/CrmWebhookEmissionTest.php`, `tests/Feature/CrmWebhookEndpointsMigrationTest.php`
- Delete: los archivos de webhooks listados en Global Constraints y `tests/Feature/CrmWebhookDeliveryTest.php`, `CrmWebhookModelsTest.php`, `CrmWebhooksScreenTest.php` (sus casos de emisión se portan a `CrmWebhookEmissionTest`); la parte de webhooks de `CrmSimulatedOutboundTest.php` pasa a comprobar `simulateWhen`.
- Reference: `src/Webhooks/CrmWebhookEmitter.php` (`catalogEvents()`, `serialize()`, `emitRecordEvent()`, `emitMeeting()`), `src/Listeners/EnqueueCrmWebhookDeliveries.php`, `~/Code/lnx-webhooks/README.md`.

**Interfaces:**
- Consumes: `WebhookEventRegistry::register()`, `Webhooks::dispatch()`, `Webhooks::simulateWhen()`, `WebhookActor::user()`, modelos `WebhookEndpoint`/`WebhookDelivery` del paquete.
- Produces:
  - `CrmWebhookCatalog::EVENTS` (array tipo → `['label' => clave de traducción]`) con los 18 eventos; `CrmWebhookCatalog::eventsFor(CrmEvent $event): list<string>` (lógica de `catalogEvents()`, incluido `opportunity.stage_changed` derivado); `CrmWebhookCatalog::serialize(Model $subject): ?array` (lógica de `serialize()`).
  - Listener `EmitCrmWebhooks` para `CrmRecordChanged` y los cuatro eventos de reunión → `Webhooks::dispatch(...)` una vez por tipo.
  - Provider: `app(WebhookEventRegistry::class)->register('crm', CrmWebhookCatalog::EVENTS)` y `app(Webhooks::class)->simulateWhen(fn () => CrmOutbound::simulated())`.
  - Migración: si existe `crm_webhook_endpoints`, inserta cada fila en `webhook_endpoints` (`url`, `events`, `is_active`, `consecutive_failures` 0, `created_by`, `description` `'Migrado desde el CRM'`, secreto nuevo de `StandardWebhookSigner::generateSecret()` cifrado con `Crypt::encryptString`), luego elimina `crm_webhook_deliveries` y `crm_webhook_endpoints`. `down()` no restaura (documentado).

- [ ] **Step 1: Tests que fallan:** portar de `CrmWebhookDeliveryTest.php` los casos de emisión (por tipo de cambio de contacto; solo endpoints suscritos; bandera apagada; empresa y oportunidad con `stage_changed`; sin `stage_changed` si no cambia la etapa; reuniones; sin etiquetas/canales/correo; reversión de la escritura; la escritura no se rompe si falla la entrega) afirmando sobre `WebhookDelivery` del paquete y su `payload` (`type`, `actor.type = user`, `data` del resource). Migración: endpoints viejos quedan en la tabla nueva con secreto `whsec_` nuevo y las tablas viejas no existen; sin tabla vieja no falla. *(Review Focus 1)*
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar y borrar lo viejo. **Step 4:** `bash bin/test-host.sh` → PASS (con crm-app ya en la versión de Task 1).
- [ ] **Step 5:** Commit `feat!: webhooks del CRM sobre lnx-webhooks (Standard Webhooks)`.

### Task 3: API del CRM sobre lnx-oauth

**Files (repo `~/Code/crm`):**
- Modify: `routes/api.php`, `src/CrmServiceProvider.php` (scopes; quitar limitador `crm-api`), `config/crm.php` (quitar `api.rate_limit_per_minute`), `src/Http/Controllers/Api/V1/{ApiController,ContactController,CompanyController,SearchController}.php`, `src/Actions/{ListContacts,ListCompanies,ShowContact,ShowCompany,SearchCrm}.php`
- Create: `src/Http/Middleware/EnsureCrmApiPerson.php`, `tests/Feature/CrmApiClientTest.php`
- Delete: `src/Http/Middleware/AuthenticateCrmApiToken.php`
- Modify tests: `CrmApiTest.php`, `CrmApiWriteDraftTest.php`, `CrmApiOpportunityTaskDraftTest.php` solo en la preparación (si el token se crea distinto); las aserciones no cambian. *(Review Focus 5)*

**Interfaces:**
- Consumes: `ScopeRegistry::register()`, middleware `lnx.api`, `ApiIdentity::fromRequest()`.
- Produces:
  - Provider: `app(ScopeRegistry::class)->register('crm', ['crm.contacts.read' => ['label' => 'crm::crm.api.scopes.contacts_read', 'permission' => 'crm.view_contact'], 'crm.companies.read' => [..., 'crm.view_company'], 'crm.opportunities.read' => [..., 'crm.view_opportunity']])`.
  - Rutas (mismo prefijo, nombres y `EnsureCrmApiEnabled`): `GET contacts`, `GET contacts/{contact}` → `lnx.api:crm.contacts.read`; `GET companies`, `GET companies/{company}` → `lnx.api:crm.companies.read`; `GET search` → `lnx.api`; todas las demás (escrituras y `write-drafts/{draft}/confirm`) → `lnx.api` + `EnsureCrmApiPerson`.
  - `EnsureCrmApiPerson`: 403 `{"message":"Forbidden."}` si `ApiIdentity::fromRequest($request)?->isClient()`.
  - Acciones de lectura: método nuevo `forInstance(...)` junto al actual, sin `accessibleTo` (p. ej. `ListContacts::forInstance(array $filters): LengthAwarePaginator`, `ShowContact::forInstance(Contact $contact): Contact`, `ShowCompany::forInstance(Company $company): Company` cargando **todos** sus contactos, `SearchCrm::forInstance(string $term, int $limit): array`), compartiendo la consulta con el método existente mediante un constructor privado de query con actor opcional. Los métodos que reciben `User` no cambian.
  - Controladores: si la identidad es cliente → no `Gate::authorize`, usar `forInstance`; búsqueda de cliente: cada sección solo si su scope está en `ApiIdentity::$scopes` (sin scope de ninguna → 403); si es persona → exactamente el camino actual.

- [ ] **Step 1: Tests que fallan** (`CrmApiClientTest`, cliente creado con `ApiClients::create` y token pedido a `route('lnx-oauth.token')`):
  - lista y detalle de contactos y empresas de **otro dueño** visibles para el cliente con el scope; sin el scope → 403.
  - `it('lists every contact of a company for a client')`. *(Review Focus 2)*
  - `it('searches only the sections the client has scopes for')`. *(Review Focus 3)*
  - `it('forbids every write route to a client')` (crear, actualizar, archivar, restaurar contactos y empresas; oportunidades; tareas; confirmar borrador) → 403 y 0 borradores. *(Review Focus 4)*
  - `it('rejects requests when the API is disabled')` para clientes también.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar. **Step 4:** `bash bin/test-host.sh` → PASS, incluidas las pruebas de API existentes sin cambiar aserciones.
- [ ] **Step 5:** Commit `feat!: API del CRM sobre lnx-oauth con lectura para apps`.

### Task 4: Documentación, versión 0.36.0 y crm-app

**Files:**
- `~/Code/crm`: `docs/webhooks.md` (reescrito: catálogo del CRM, payload del paquete, cabeceras estándar, verificación → remitir al README de lnx-webhooks), documentación de la API (autenticación: token personal o cliente OAuth; scopes; lectura sin filtro por dueño para clientes; escrituras solo personas), `docs/adr/0021-webhooks-y-api-sobre-paquetes-de-la-base.md` (reemplaza los puntos 4 a 8 del ADR 0013; referencia al diseño del kit), `CHANGELOG.md` (`0.36.0` con sección **Breaking** y pasos de actualización para hosts: repos VCS, `require` de ambos paquetes, enlazar `PersonalTokenResolver`, llaves de Passport, variables renombradas, migraciones), `README.md`, `AGENTS.md` si menciona lo eliminado.
- `~/Code/crm-app`: tras etiquetar `v0.36.0` en el CRM, `composer update luinuxscl/crm` (sigue en `dev-develop`), suite completa verde, CHANGELOG de la app.

- [ ] **Step 1:** Escribir la documentación; `grep -rn "X-LikeCRM\|CRM_WEBHOOKS\|manage_webhooks\|AuthenticateCrmApiToken\|crm-api" ~/Code/crm --include=*.php --include=*.md` no devuelve nada fuera de CHANGELOG y ADRs históricos.
- [ ] **Step 2:** `bash bin/test-host.sh` → PASS. Commit `docs: webhooks y API sobre los paquetes de la base; 0.36.0`; PR; fusionar.
- [ ] **Step 3:** Claude publica `main` y la etiqueta `v0.36.0` del CRM (anotada) y la release.
- [ ] **Step 4:** crm-app: actualizar, suite completa verde en CI, PR y fusionar. **No** se despliega crm-app en este plan (el despliegue con llaves de Passport y la prueba de humo van en el plan del kit y las apps).
