# Kit, Admin y despliegue de OAuth y webhooks — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. Código delegado con la skill `delegar`; las tareas de infraestructura (repos, Coolify, despliegue, prueba de humo) las hace Claude avisando a Luis en cada paso. Se fusiona solo con CI en verde.

**Goal:** Cerrar el paso 1 de la hoja de ruta: el kit `lnx` trae `lnx-webhooks` y `lnx-oauth` de fábrica, Admin (`like-innovacion-app`) y `crm-app` corren `crm 0.36` en producción con llaves de Passport, y una prueba de humo en Admin demuestra OAuth y webhooks reales.

**Architecture:** Los paquetes pasan a públicos (MIT, como `lnx-sam`) para que el kit público los requiera. El kit aporta el resolvedor de tokens personales (`McpPersonalTokenResolver`, el mismo de `crm-app`), documenta los puntos nuevos del contrato de módulo y publica `v2.2.0`. Admin adopta lo mismo y sube a `crm ^0.36`. En Coolify, cada app recibe su propio par de llaves de Passport como secreto de solo ejecución; Admin activa la API del CRM para la prueba.

**Tech Stack:** Laravel 13, Passport 13, Coolify (imagen GHCR + workflow `publish`), `gh`, n8n (receptor externo de la prueba).

**Spec:** `docs/superpowers/specs/2026-12-09-oauth-y-webhooks-design.md` (§5.4, §6 etapa 5, §7). Planes previos: `2026-12-09-lnx-webhooks.md`, `2026-12-10-lnx-oauth.md`, `2026-12-10-crm-a-lnx-webhooks-y-oauth.md`.

## Global Constraints

- Decisiones de Luis (2026-12-10): `lnx-webhooks` y `lnx-oauth` **públicos**; prueba de humo **en Admin** con `CRM_API_ENABLED=true`, cliente OAuth y fuente creados por Luis en la UI (es `root`).
- Ningún secreto (llaves de Passport, secretos de cliente o de fuente) se imprime, se escribe en notas, commits o registros, ni pasa por la conversación: viven en Coolify o en archivos locales con permisos `600` que los comandos leen sin mostrarlos.
- Llaves de Passport: un par **distinto por app**, generado con `php artisan passport:keys` en un directorio temporal y borrado al terminar; en Coolify como `PASSPORT_PRIVATE_KEY` y `PASSPORT_PUBLIC_KEY`, `is_multiline=true`, `is_runtime=true`, `is_buildtime=false`, en producción y en preview.
- Despliegue según la práctica del proyecto: `git push origin develop:main`, esperar el workflow `publish`, que despliega en Coolify; nunca desplegar a mano antes de que termine. Verificar en el registro que las migraciones nuevas quedaron `DONE` y que `/up` responde 200.
- Versión del kit: `v2.2.0` (MINOR: funcionalidad nueva retrocompatible) en `.ai/kit-manifest.json` (`lnx_version`), `CHANGELOG.md` y etiqueta anotada.

## Review Focus

1. **Llave multilínea mal guardada:** si Coolify guarda la PEM sin saltos de línea, Passport falla al emitir el primer token, no al arrancar. La prueba de humo pide un token en cada app desplegada antes de dar el despliegue por bueno (Task 4 y 5).
2. **Cola sin worker en producción:** las entregas de webhooks y el procesamiento de recepciones van en cola; si Admin no tiene worker, la prueba queda `pending`/`received`. Se comprueba la configuración de cola de Admin antes de la prueba y se reporta (Task 5).
3. **Endpoints de webhooks del CRM ya existentes en producción:** la migración les pone secreto nuevo; se lista cuántos se migraron en cada app y se avisa a Luis (Task 4).
4. **Derivadas del kit con `composer.lock` viejo:** el UPGRADE debe funcionar sobre una app que ya tiene `lnx-sam` y no tiene los paquetes; se prueba en Admin siguiendo el UPGRADE al pie de la letra (Task 3).
5. **Variable vieja en crm-app:** `CRM_API_RATE_LIMIT_PER_MINUTE` deja de leerse; se reemplaza por `LNX_API_RATE_LIMIT` en producción y preview antes de desplegar (Task 4).

---

### Task 0: Paquetes públicos (Claude)

- [ ] **Step 1:** Revisar que `luinuxscl/lnx-webhooks` y `luinuxscl/lnx-oauth` no contengan secretos en su historial (`git log -p | grep -iE "secret|password|token|BEGIN .*PRIVATE"` sin coincidencias reales).
- [ ] **Step 2:** `gh repo edit luinuxscl/<repo> --visibility public --accept-visibility-change-consequences` para ambos; confirmar con `gh repo view --json visibility`.

### Task 1: El kit trae los paquetes y el resolvedor

**Files (repo `~/Code/lnx`):**
- Modify: `composer.json`/`composer.lock` (repos VCS y `require` `luinuxscl/lnx-webhooks:^0.1`, `luinuxscl/lnx-oauth:^0.1`), `app/Providers/AppServiceProvider.php` (binding), `.env.example` (`WEBHOOKS_ENABLED`, `WEBHOOKS_ALLOW_PRIVATE`, `WEBHOOKS_RETENTION_DAYS`, `LNX_API_RATE_LIMIT`, `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY` comentadas), `.github/workflows/tests.yml` (`php artisan passport:keys --force` antes de las pruebas), `DEPLOY.md` (llaves de Passport en Coolify), `CONTRATO-MODULO.md` (puntos 11 «Scopes de API» con `ScopeRegistry` y 12 «Eventos y manejadores de webhooks» con `WebhookEventRegistry`/`WebhookHandlerRegistry`, con ejemplos reales de los README), `docs/UPGRADE.md` (entrada `2.2.0`: pasos manuales para derivadas), `CHANGELOG.md`, `.ai/kit-manifest.json`
- Create: `app/Support/Api/McpPersonalTokenResolver.php` (idéntico al de `~/Code/crm-app`), `tests/Feature/McpPersonalTokenResolverTest.php` (los 4 casos de `crm-app`)
- Reference: `~/Code/crm-app` (PR #31), `~/Code/crm/UPGRADE.md`, README de ambos paquetes.

- [ ] **Step 1:** Tests del resolvedor (FAIL) → implementar y enlazar → `php artisan test --compact` PASS (suite completa del kit).
- [ ] **Step 2:** Documentación y versión. Comprobar que `scripts/new-project.sh` no necesita cambios (copia `composer.json` del kit); si genera algo propio de dependencias, ajustarlo.
- [ ] **Step 3:** PR a `develop`, CI verde, fusionar; Claude publica `main`, etiqueta `v2.2.0` y release.

### Task 2: Admin sube a crm 0.36 con los paquetes

**Files (repo `~/Code/like-innovacion`):**
- Modify: `composer.json`/`composer.lock` (`luinuxscl/crm:^0.36`, repos VCS y `require` de ambos paquetes), `app/Providers/AppServiceProvider.php`, `.env.example`, `.github/workflows/*` donde corran pruebas (`passport:keys`), y cualquier referencia a webhooks o API viejas del CRM (hoy no hay ninguna).
- Create: `app/Support/Api/McpPersonalTokenResolver.php` y su test, siguiendo `docs/UPGRADE.md` del kit (entrada 2.2.0) y `UPGRADE.md` del CRM (0.36.0) **al pie de la letra**; anotar cualquier paso que falte o sobre en esos documentos y corregirlos en sus repos. *(Review Focus 4)*

- [ ] **Step 1:** Tests del resolvedor (FAIL) → implementar → suite completa de Admin PASS (incluye `CrmBillingPartiesTest`).
- [ ] **Step 2:** PR a `develop`, CI verde, fusionar. No se despliega todavía.

### Task 3: Configuración de producción (Claude, avisando a Luis)

- [ ] **Step 1:** Generar dos pares de llaves (uno por app) en un directorio temporal con `php artisan passport:keys --force` sobre una copia desechable; cargarlos en Coolify (Admin `eqove7fcqrcpdof4uj1xbnc0`, crm-app `gawjr2wzxwcvaiuvi7ddmfdt`) como dice Global Constraints, leyéndolos del archivo dentro del mismo comando que llama a la API de Coolify (sin mostrarlos); borrar el directorio.
- [ ] **Step 2:** crm-app: crear `LNX_API_RATE_LIMIT` con el valor actual de `CRM_API_RATE_LIMIT_PER_MINUTE` y borrar la vieja (producción y preview). *(Review Focus 5)*
- [ ] **Step 3:** Admin: crear `CRM_API_ENABLED=true` (producción). `WEBHOOKS_ENABLED` queda apagado (el `ping` no lo necesita).
- [ ] **Step 4:** Confirmar con `env_vars list` (enmascarado) que las claves existen; avisar a Luis.

### Task 4: Despliegue de crm-app y Admin (Claude)

- [ ] **Step 1:** crm-app: `git push origin develop:main`; esperar `publish`; en el registro, migraciones de Passport, `lnx-webhooks` y `2026_12_11_100001_move_crm_webhook_endpoints_to_lnx_webhooks` en `DONE`; `/up` 200; contar endpoints migrados (`webhook_endpoints` con descripción «Migrado desde el CRM») si hay forma de consultarlo, si no, preguntarlo a Luis. *(Review Focus 3)*
- [ ] **Step 2:** Pedir un token a `https://crm.likeplatform.cl/oauth/token` con un cliente inexistente → `401 invalid_client` (prueba que Passport responde con las llaves cargadas sin crear nada en la demo). *(Review Focus 1)*
- [ ] **Step 3:** Admin: igual que el Step 1 en `https://app.like.cl`.

### Task 5: Prueba de humo en Admin (Claude + Luis)

- [ ] **Step 1:** Comprobar la cola de Admin (`QUEUE_CONNECTION` y si hay worker o `sync`) y reportarlo antes de seguir. *(Review Focus 2)*
- [ ] **Step 2 (Luis):** en `https://app.like.cl/api-clients` crear el cliente «Prueba de humo» con `crm.contacts.read`; guardar `client_id` y secreto en `~/.config/lnx-smoke/admin-client.env` (permisos `600`, variables `CLIENT_ID` y `CLIENT_SECRET`).
- [ ] **Step 3 (Claude):** con ese archivo (sin mostrarlo): token → `GET /api/v1/crm/contacts` → 200; `GET /api/v1/crm/companies` → 403 (sin scope); `POST /api/v1/crm/contacts` → 403 (cliente no escribe).
- [ ] **Step 4 (Luis):** en `/webhooks/sources` crear la fuente `smoke` que acepte `webhook.ping`; guardar su secreto en `~/.config/lnx-smoke/admin-source.env` (`SOURCE_SECRET`).
- [ ] **Step 5 (Claude):** enviar un `webhook.ping` firmado a `https://app.like.cl/webhooks/in/smoke` → 200; reenviar el mismo `webhook-id` → 200 sin duplicar; firma alterada → 401. Luis confirma en la UI una recepción («sin manejador» es lo esperado).
- [ ] **Step 6:** Envío real: Claude crea en n8n un flujo «Prueba de humo lnx-webhooks» con disparador webhook y lo activa; Luis crea en `/webhooks` un endpoint con esa URL y pulsa «Enviar prueba»; Claude confirma la ejecución en n8n (cabeceras `webhook-*` presentes) y Luis ve la entrega `succeeded`.
- [ ] **Step 7: Limpieza:** Luis revoca el cliente y borra fuente y endpoint; Claude desactiva el flujo de n8n, borra `~/.config/lnx-smoke/` y pregunta a Luis si deja `CRM_API_ENABLED=true` en Admin o lo apaga.

### Task 6: Cierre del paso 1

- [ ] **Step 1:** Vault: `hoja-de-ruta-apps` (paso 1 hecho, con enlaces a las versiones y PRs), decisión de visibilidad de los paquetes y resultado de la prueba; `git pull --ff-only` antes y `commit` + `push` después.
- [ ] **Step 2:** Ofrecer el paso 2 de la hoja de ruta (`support` sale de `lnx`).
