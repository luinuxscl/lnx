# lnx-webhooks Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. En este proyecto la ejecución se delega con la skill `delegar` (un brief por tarea) y Claude revisa cada diff.

**Goal:** Paquete Composer `luinuxscl/lnx-webhooks` que cualquier app del kit lnx instala para enviar y recibir webhooks firmados con Standard Webhooks, con eventos y manejadores declarados por los módulos.

**Architecture:** El paquete generaliza el código de webhooks de salida del CRM (`~/Code/crm`: `src/Webhooks/*`, `src/Jobs/DeliverCrmWebhook.php`, `src/Models/CrmWebhook*.php`, `src/Livewire/Webhooks/Index.php`, ADR 0013) quitándole todo lo específico del CRM, cambia la firma al estándar y agrega la recepción. Se prueba instalándolo en un checkout del kit, igual que `luinuxscl/billing` (`~/Code/billing/bin/test-host.sh`).

**Tech Stack:** Laravel 13, PHP 8.5, Livewire 4, Flux UI + lnx-ui, Pest, Pint, Larastan nivel 7, SQLite y PostgreSQL 17.

**Spec:** `docs/superpowers/specs/2026-12-09-oauth-y-webhooks-design.md` (repo lnx). Este plan cubre las etapas 1 y 2 del §6. `lnx-oauth`, la migración del CRM y el kit/apps tienen planes propios, que se escriben al cerrar este.

## Global Constraints

- Repo nuevo privado `luinuxscl/lnx-webhooks` en `~/Code/lnx-webhooks`, ramas `main` y `develop`, PRs a `develop`. Licencia **MIT** (infraestructura de la base, como `lnx-sam`).
- Namespace `Luinuxscl\LnxWebhooks\`, provider `Luinuxscl\LnxWebhooks\LnxWebhooksServiceProvider` autodescubierto, claves de vistas/traducciones `lnx-webhooks`.
- `require`: `php ^8.3`, `illuminate/contracts ^13.0`, `illuminate/support ^13.0`, `livewire/livewire ^4.1`. Sin otras dependencias (firma implementada en el paquete).
- Puede usar clases del anfitrión que ya usan todos los paquetes (`App\Support\Permissions\PermissionRegistry`, `App\Support\Packages\PackageRegistry`, `App\Models\User`, layouts y componentes lnx-ui). Nada más de `App\`.
- Permiso único `lnx-webhooks.manage` (registrado con `PermissionRegistry`, se concede a `admin`).
- Firma Standard Webhooks `v1`: cabeceras `webhook-id`, `webhook-timestamp`, `webhook-signature`; contenido firmado `"{id}.{timestamp}.{body}"`; HMAC-SHA256 con la clave = base64-decode de lo que sigue a `whsec_`; firma `v1,<base64>`. Tolerancia **300 s** hacia atrás y hacia adelante.
- Cuerpo enviado: `{"type", "timestamp" (ISO 8601), "version": 1, "actor", "data", "changes"}`. `actor` es `null` o `{"type": "user"|"client", "id", "name"}`.
- Entrega (sin cambios respecto al ADR 0013 del CRM): cola, `tries = 3`, `backoff = [30, 120]`, timeout HTTP 10 s, éxito 2xx, `410` desactiva el endpoint, desactivación tras **20** fallos consecutivos, `last_error` truncado a 1000 caracteres, solo `https` (`http` solo con `app.env = local`), sin IPs privadas/loopback/link-local salvo `allow_private`, validación al guardar y antes de cada envío.
- Config `config/lnx-webhooks.php`: `enabled` (`WEBHOOKS_ENABLED`, false), `allow_private` (`WEBHOOKS_ALLOW_PRIVATE`, false), `timeout` (10), `max_consecutive_failures` (20), `retention_days` (`WEBHOOKS_RETENTION_DAYS`, 30), `tolerance_seconds` (300).
- Textos de UI en español e inglés (`lang/es`, `lang/en`), como billing. Secretos con cast `encrypted`, nunca en logs ni en respuestas que no sean la pantalla de quien administra.
- Cada tarea termina con `composer test` en verde (Pint + Larastan 7 + Pest) y un commit.

## Review Focus

1. **Cuerpo crudo vs JSON re-codificado:** el receptor debe verificar sobre `$request->getContent()` sin tocar; un cuerpo con espacios, `á` o barras escapadas firmado por un tercero (n8n) debe verificar. Prueba en Task 6.
2. **Rotación de secreto con varias firmas:** `webhook-signature` puede traer varias firmas separadas por espacio (`v1,aaa v1,bbb`); basta con que una coincida. Prueba en Task 2.
3. **Timestamps en el borde:** 300 s exactos de diferencia se aceptan, 301 se rechazan, en ambos sentidos (reloj del emisor adelantado). Prueba en Task 2.
4. **Reentrega concurrente del mismo `webhook-id`:** dos peticiones iguales a la vez no deben ejecutar el manejador dos veces; la unicidad la garantiza un índice único y la segunda responde 2xx. Prueba en Task 6.
5. **Endpoint editado o rotado con entregas pendientes:** una entrega pendiente se firma con el secreto y la URL vigentes al momento de enviar, y si el endpoint se desactivó, la entrega se cierra como fallida sin enviar. Prueba en Task 4.

---

### Task 0: Repositorio y host de pruebas

**Files:**
- Create: `~/Code/lnx-webhooks/{composer.json,LICENSE,README.md,CHANGELOG.md,.gitignore,pint.json,bin/test-host.sh,.github/workflows/tests.yml,config/lnx-webhooks.php,src/LnxWebhooksServiceProvider.php,lang/es/webhooks.php,lang/en/webhooks.php,tests/Feature/ServiceProviderTest.php}`

**Interfaces:**
- Produces: `composer test [-- pest args]` en el paquete; host en `${WEBHOOKS_HOST_DIR:-$HOME/.cache/lnx-webhooks-host}` con `LNX_REF=${LNX_REF:-v2.1.1}`; tests del paquete copiados a `tests/Feature/LnxWebhooks` del host.

- [ ] **Step 1:** `gh repo create luinuxscl/lnx-webhooks --private`, clonar en `~/Code/lnx-webhooks`, crear `develop`. (Lo hace Claude, no el ejecutor.)
- [ ] **Step 2:** Copiar el esqueleto de `~/Code/billing` adaptando nombres: `composer.json` (sin `repositories`, sin catalog), `bin/test-host.sh` (sin catalog; `composer config repositories.lnx-webhooks path "$pkg"` + `composer require "luinuxscl/lnx-webhooks:@dev"`; phpstan sobre `$pkg/src`), `pint.json`, workflow con matriz sqlite/pgsql **sin** el paso de `PRIVATE_REPOS_TOKEN` (lnx es público y no hay dependencias privadas).
- [ ] **Step 3: Test que falla** — `tests/Feature/ServiceProviderTest.php`:

```php
it('registers the package', function () {
    expect(config('lnx-webhooks.enabled'))->toBeFalse()
        ->and(config('lnx-webhooks.tolerance_seconds'))->toBe(300)
        ->and(app(\App\Support\Permissions\PermissionRegistry::class)->all())->toContain('lnx-webhooks.manage');
});
```

(Ajustar el método de lectura de `PermissionRegistry` al que exista en el kit v2.1.1.)
- [ ] **Step 4:** Provider: `mergeConfigFrom`, registro del permiso, `PackageRegistry` (`name` `luinuxscl/lnx-webhooks`, label/descripción traducibles), `loadTranslationsFrom`, `loadViewsFrom`, `loadMigrationsFrom`, `loadRoutesFrom`.
- [ ] **Step 5:** `composer test` → PASS.
- [ ] **Step 6:** Commit `chore: esqueleto del paquete lnx-webhooks`.

### Task 1: Catálogo de eventos

**Files:**
- Create: `src/Events/WebhookEventRegistry.php`, `tests/Feature/WebhookEventRegistryTest.php`
- Modify: `src/LnxWebhooksServiceProvider.php` (singleton + registro de `webhook.ping` bajo la clave `lnx-webhooks`)

**Interfaces:**
- Produces:
  - `WebhookEventRegistry::register(string $package, array<string, array{label: string, description?: string}> $events): void`
  - `WebhookEventRegistry::has(string $type): bool`
  - `WebhookEventRegistry::all(): array<string, array{package: string, label: string, description: ?string}>` ordenado por tipo
  - `WebhookEventRegistry::subscribable(): array<...>` = `all()` sin `webhook.ping`

- [ ] **Step 1: Tests que fallan:**
  - `it('registers events under a package')` — tras `register('crm', ['contact.created' => ['label' => 'Contacto creado']])`, `has('contact.created')` es true y `all()['contact.created']['package']` es `'crm'`.
  - `it('rejects the same type from two packages')` — registrar `contact.created` desde `crm` y luego desde `otro` lanza `InvalidArgumentException`; re-registrar desde `crm` es idempotente.
  - `it('rejects malformed type names')` — `'Contact Created'`, `''`, `'contact'` lanzan `InvalidArgumentException` (formato `^[a-z0-9_]+(\.[a-z0-9_]+)+$`).
  - `it('ships webhook.ping but hides it from subscription')`.
- [ ] **Step 2:** `composer test -- --filter=WebhookEventRegistry` → FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** → PASS.
- [ ] **Step 5:** Commit `feat: catálogo de eventos declarado por módulos`.

### Task 2: Firma Standard Webhooks

**Files:**
- Create: `src/Signing/StandardWebhookSigner.php`, `src/Signing/InvalidWebhookSignature.php` (extends `RuntimeException`), `tests/Feature/StandardWebhookSignerTest.php`

**Interfaces:**
- Produces:
  - `StandardWebhookSigner::generateSecret(): string` → `'whsec_'.base64_encode(random_bytes(32))`
  - `StandardWebhookSigner::sign(string $secret, string $id, int $timestamp, string $body): string` → `'v1,'.base64(hmac)`
  - `StandardWebhookSigner::headers(string $secret, string $id, int $timestamp, string $body): array{'webhook-id': string, 'webhook-timestamp': string, 'webhook-signature': string}`
  - `StandardWebhookSigner::verify(string $secret, string $body, ?string $id, ?string $timestamp, ?string $signatureHeader, ?int $now = null): void` — lanza `InvalidWebhookSignature` con motivo (`missing_headers`, `timestamp_out_of_tolerance`, `signature_mismatch`, `invalid_secret`). Comparación con `hash_equals`.

- [ ] **Step 1: Tests que fallan** (vector oficial del estándar):

```php
$secret = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
$id = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
$ts = 1614265330;
$body = '{"test": 2432232314}';
it('matches the Standard Webhooks test vector', fn () =>
    expect(app(StandardWebhookSigner::class)->sign($secret, $id, $ts, $body))
        ->toBe('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE='));
```

  - `it('verifies its own signature')`, `it('rejects a tampered body')`, `it('rejects missing headers')`.
  - `it('accepts any of several signatures')`: cabecera `"v1,AAAA v1,<correcta>"` verifica. *(Review Focus 2)*
  - `it('accepts 300 seconds of skew and rejects 301 in both directions')` con `$now` explícito. *(Review Focus 3)*
  - `it('generates whsec secrets of 32 bytes')`.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar. **Step 4:** → PASS (si el vector no coincide, revisar la decodificación de la clave antes que el test; el vector es del repo oficial `standard-webhooks/standard-webhooks`).
- [ ] **Step 5:** Commit `feat: firma y verificación Standard Webhooks v1`.

### Task 3: Endpoints, entregas y emisión

**Files:**
- Create: `database/migrations/2026_12_10_100001_create_webhook_endpoints_table.php`, `..._100002_create_webhook_deliveries_table.php`, `src/Models/WebhookEndpoint.php`, `src/Models/WebhookDelivery.php`, `src/Enums/DeliveryStatus.php`, `database/factories/WebhookEndpointFactory.php`, `database/factories/WebhookDeliveryFactory.php`, `src/Support/WebhookActor.php`, `src/Webhooks.php`, `tests/Feature/EmitWebhookTest.php`
- Reference: `~/Code/crm/database/migrations/2026_12_02_10000{1,2}_*.php`, `~/Code/crm/src/Models/CrmWebhook*.php`, `~/Code/crm/src/Webhooks/CrmWebhookEmitter.php`

**Interfaces:**
- Consumes: `WebhookEventRegistry::has()`, `StandardWebhookSigner::generateSecret()`.
- Produces:
  - Tablas `webhook_endpoints` (como `crm_webhook_endpoints` + `description` string nullable) y `webhook_deliveries` (como `crm_webhook_deliveries`, `event` → `type` string(100), FK `endpoint_id` → `webhook_endpoints`, índices con nombres `webhook_deliveries_*`).
  - `WebhookEndpoint` (casts `secret` encrypted, `events` array; `scopeActive`; `deliveries()`; `creator()`; al crear sin secreto genera uno con el signer).
  - `DeliveryStatus` enum: `Pending='pending'`, `Succeeded='succeeded'`, `Failed='failed'`.
  - `WebhookActor::user(int|string $id, string $name)`, `WebhookActor::client(string $id, string $name)`, `toArray(): array{type: string, id: int|string, name: string}`.
  - `Webhooks::dispatch(string $type, array $data, ?WebhookActor $actor = null, ?array $changes = null, ?CarbonInterface $occurredAt = null): void`
  - `Webhooks::ping(WebhookEndpoint $endpoint, WebhookActor $actor): WebhookDelivery`
  - `Webhooks::simulateWhen(Closure(): bool $callback): void` (para el modo demo del CRM, ADR 0020)
  - Job `DeliverWebhook` despachado con `->afterCommit()` (lo implementa Task 4; aquí basta la clase con `__construct(public readonly int $deliveryId)` y `handle()` vacío).

- [ ] **Step 1: Tests que fallan** (`Queue::fake()`):
  - `it('does nothing when disabled')` — `enabled=false` → 0 entregas, nada encolado.
  - `it('queues one delivery per subscribed active endpoint')` — 3 endpoints (suscrito activo, suscrito inactivo, no suscrito) → 1 entrega, `DeliverWebhook` encolado 1 vez.
  - `it('freezes the standard payload')` — `payload` = `['type' => 'contact.created', 'timestamp' => <iso>, 'version' => 1, 'actor' => ['type' => 'user', 'id' => 7, 'name' => 'Luis'], 'data' => [...], 'changes' => null]`; `uuid` presente.
  - `it('rejects unregistered types')` → `InvalidArgumentException`.
  - `it('does not queue when the surrounding transaction rolls back')`.
  - `it('pings an endpoint regardless of its subscriptions')` → entrega `type = webhook.ping`, `data = ['endpoint_id' => ..., 'message' => 'ping']`.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar portando de `CrmWebhookEmitter::queue()` sin la serialización de modelos (el módulo pasa `$data` ya serializado). **Step 4:** → PASS.
- [ ] **Step 5:** Commit `feat: endpoints, entregas y emisión de webhooks`.

### Task 4: Entrega firmada, protección SSRF y poda

**Files:**
- Create/Modify: `src/Jobs/DeliverWebhook.php`, `src/Security/WebhookUrlGuard.php`, `src/Security/WebhookUrlRejected.php`, `src/Console/PruneWebhooks.php`, `tests/Feature/DeliverWebhookTest.php`, `tests/Feature/WebhookUrlGuardTest.php`, `tests/Feature/PruneWebhooksTest.php`
- Reference: `~/Code/crm/src/Jobs/DeliverCrmWebhook.php`, `~/Code/crm/src/Webhooks/CrmWebhookUrlGuard.php`, `~/Code/crm/src/Console/Commands/PruneCrmWebhookDeliveries.php` y sus tests en `~/Code/crm/tests/Feature/CrmWebhookDeliveryTest.php`.

**Interfaces:**
- Consumes: modelos de Task 3, `StandardWebhookSigner::headers()`.
- Produces: `WebhookUrlGuard::ensure(string $url): array` (opciones curl fijadas a la IP resuelta, igual que el CRM); comando `webhooks:prune` (borra entregas, y desde Task 6 también recepciones, más viejas que `retention_days`), programado a diario por el provider vía `callAfterResolving(Schedule::class, ...)`.

- [ ] **Step 1: Tests que fallan:** portar los casos de `CrmWebhookDeliveryTest.php` (éxito 2xx, reintento, agotar intentos, 410, 20 fallos consecutivos, `ConnectionException`, URL rechazada, simulación) cambiando las aserciones de cabeceras a:

```php
Http::assertSent(fn ($r) =>
    $r->hasHeader('webhook-id', $delivery->uuid)
    && app(StandardWebhookSigner::class)->verifyRequestPasses($endpoint->secret, $r) // helper del test usando verify()
);
```

  y además `it('signs with the endpoint secret and url current at send time')` y `it('fails a pending delivery without sending when the endpoint was deactivated')`. *(Review Focus 5)*
  Guard: portar los casos de SSRF del CRM. Prune: entregas de 31 días se borran, de 29 no.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar portando; config desde `lnx-webhooks.*`; simulación vía el callback de `Webhooks::simulateWhen`. **Step 4:** → PASS.
- [ ] **Step 5:** Commit `feat: entrega firmada con reintentos, guarda SSRF y poda`.

### Task 5: Pantalla de salida

**Files:**
- Create: `src/Livewire/Endpoints/Index.php`, `resources/views/livewire/endpoints/index.blade.php`, `src/Policies/WebhookEndpointPolicy.php`, `routes/web.php`, `tests/Feature/EndpointsScreenTest.php`
- Reference: `~/Code/crm/src/Livewire/Webhooks/Index.php`, `~/Code/crm/resources/views/livewire/webhooks/index.blade.php`, `~/Code/crm/tests/Feature/CrmWebhooksScreenTest.php`, `~/Code/billing/routes/web.php` (patrón de rutas y menú).

**Interfaces:**
- Produces: rutas bajo `middleware(['web','auth','can:lnx-webhooks.manage'])->prefix('webhooks')->name('lnx-webhooks.')`: `lnx-webhooks.endpoints` (`/webhooks`, menú `icon: 'bolt'`, `audiences: ['root','admin']`). Componente registrado como `luinuxscl.lnx-webhooks.livewire.endpoints`.

- [ ] **Step 1: Tests que fallan:** portar `CrmWebhooksScreenTest.php` (lista, alta con selección de eventos desde `subscribable()`, edición, activar/desactivar, ver y rotar secreto, enviar prueba, log y reintento, 403 sin permiso, rechazo de URL privada al guardar), con los eventos tomados del registro en vez del enum del CRM. Añadir `it('shows the instance-wide warning when creating')`.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar portando y usando lnx-ui. **Step 4:** → PASS.
- [ ] **Step 5:** Commit `feat: pantalla de webhooks de salida`.

### Task 6: Fuentes y recepción

**Files:**
- Create: `database/migrations/2026_12_10_100003_create_webhook_sources_table.php`, `..._100004_create_webhook_receipts_table.php`, `src/Models/WebhookSource.php`, `src/Models/WebhookReceipt.php`, `src/Enums/ReceiptStatus.php`, factories, `src/Http/ReceiveWebhookController.php`, `src/Handlers/WebhookHandler.php` (interfaz), `src/Handlers/WebhookHandlerRegistry.php`, `src/Handlers/ReceivedWebhook.php`, `src/Jobs/ProcessWebhookReceipt.php`, `routes/inbound.php`, `tests/Feature/ReceiveWebhookTest.php`, `tests/Feature/ProcessWebhookReceiptTest.php`
- Modify: `src/Console/PruneWebhooks.php` (poda también recepciones)

**Interfaces:**
- Produces:
  - `webhook_sources`: `id`, `slug` (único), `name`, `secret` (text, encrypted), `events` (json), `is_active` (bool, true), `last_received_at` (nullable), timestamps.
  - `webhook_receipts`: `id`, `source_id` (FK cascade), `message_id` string, `type` string(100), `payload` json, `status` string(20), `attempts` uint, `last_error` text nullable, `processed_at` nullable, timestamps; **único** `[source_id, message_id]`.
  - `ReceiptStatus`: `Received`, `Processed`, `Failed`, `Unhandled`.
  - `interface WebhookHandler { public function handle(ReceivedWebhook $webhook): void; }`
  - `final readonly class ReceivedWebhook { string $source; string $messageId; string $type; CarbonImmutable $timestamp; ?array $actor; array $data; ?array $changes; }`
  - `WebhookHandlerRegistry::on(string $package, string $type, class-string<WebhookHandler> $handler): void`, `for(string $type): ?string`. Un tipo con dos manejadores de paquetes distintos → `InvalidArgumentException`.
  - Ruta `POST /webhooks/in/{source:slug}` nombre `lnx-webhooks.receive`, solo con `throttle:60,1` (sin `web`, sin CSRF, sin sesión).
  - Job `ProcessWebhookReceipt(int $receiptId)`: `tries 3`, `backoff [30,120]`.

- [ ] **Step 1: Tests que fallan** — `ReceiveWebhookTest`:
  - `it('accepts a valid signed webhook and queues processing')` → 200, 1 recepción `received`, job encolado, `last_received_at` actualizado.
  - `it('returns 404 for unknown or inactive sources')`.
  - `it('returns 401 for a bad signature or stale timestamp')`, sin crear recepción.
  - `it('returns 422 for a type the source does not accept')`, sin crear recepción.
  - `it('verifies against the raw body')` — cuerpo `{"type":"customer.created", "data":{"name":"Peñalolén \/ Ñuñoa"}}` con espacios irregulares, firmado tal cual. *(Review Focus 1)*
  - `it('acknowledges a repeated webhook-id without processing it twice')` — la segunda llamada responde 200 y sigue habiendo 1 recepción y 1 job; simular la carrera insertando la fila antes de la segunda llamada y comprobando que la violación de unicidad se traduce en 200. *(Review Focus 4)*
  - `ProcessWebhookReceiptTest`: con manejador registrado → `processed` y el manejador recibe un `ReceivedWebhook` con los campos del cuerpo; sin manejador → `unhandled`; manejador que lanza → reintento y al final `failed` con `last_error` truncado a 1000.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar (verificación con `StandardWebhookSigner::verify()` sobre `$request->getContent()`). **Step 4:** → PASS.
- [ ] **Step 5:** Commit `feat: recepción verificada de webhooks con manejadores por módulo`.

### Task 7: Pantalla de entrada y prueba de punta a punta

**Files:**
- Create: `src/Livewire/Sources/Index.php`, `resources/views/livewire/sources/index.blade.php`, `tests/Feature/SourcesScreenTest.php`, `tests/Feature/EndToEndTest.php`
- Modify: `routes/web.php` (ruta `lnx-webhooks.sources`, `/webhooks/sources`), vista de endpoints (pestañas Salida/Entrada)

**Interfaces:**
- Consumes: todo lo anterior.

- [ ] **Step 1: Tests que fallan:**
  - Pantalla: alta de fuente (slug, nombre, eventos libres validados con el formato de Task 1, secreto pegado con validación `^whsec_[A-Za-z0-9+/=]+$` o generado), activar/desactivar, rotar secreto, log de recepciones con reintento (vuelve a `received` y reencola), 403 sin permiso, muestra la URL completa que hay que darle al emisor.
  - `EndToEndTest`: `it('delivers from an endpoint to a source in the same app and runs the handler')` — fuente `self` y endpoint con la URL de `lnx-webhooks.receive` y el mismo secreto, `allow_private=true`; `Http::fake` reenvía la petición capturada al kernel (`$this->call('POST', ...)` con cabeceras y cuerpo crudos); un manejador de prueba registrado para `contact.created` se ejecuta una vez con los datos emitidos.
- [ ] **Step 2:** → FAIL. **Step 3:** Implementar. **Step 4:** → PASS.
- [ ] **Step 5:** Commit `feat: pantalla de webhooks de entrada y prueba de punta a punta`.

### Task 8: Documentación y versión

**Files:**
- Modify: `README.md`, `CHANGELOG.md`
- Reference: `~/Code/crm/docs/webhooks.md`

- [ ] **Step 1:** README: instalación (VCS + `composer require`), configuración, cómo declara eventos un módulo (`WebhookEventRegistry::register`), cómo emite (`Webhooks::dispatch`), cómo recibe (`WebhookHandlerRegistry::on` + interfaz), formato del cuerpo, cabeceras y verificación con ejemplos en curl, PHP y Node (adaptados de `docs/webhooks.md` del CRM al estándar), cómo conectar dos apps (endpoint en la emisora, fuente con el mismo secreto en la receptora).
- [ ] **Step 2:** `composer test` → PASS en local; CI verde en sqlite y pgsql.
- [ ] **Step 3:** Commit `docs: guía de lnx-webhooks`; PR a `develop`; tras revisar y fusionar, Claude publica `main` y la etiqueta `v0.1.0`.
