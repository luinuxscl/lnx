# Diseño — OAuth entre apps y webhooks firmados como paquetes de la base

- **Estado:** borrador revisado, pendiente de aprobación de Luis (2026-12-09)
- **Autor:** Claude (Opus 5.5), a partir de la conversación con Luis
- **Paso 1** de la hoja de ruta de apps (vault: `Proyectos/like-innovacion/hoja-de-ruta-apps.md`)
- **Afecta a:** paquetes nuevos `luinuxscl/lnx-oauth` y `luinuxscl/lnx-webhooks`, módulo `luinuxscl/crm`,
  kit `lnx` (andamio y UPGRADE) y las apps derivadas (`like-innovacion-app`, `crm-app`).

## 1. Intención

Las apps de Like Innovación van a separarse por público: Admin (solo Luis), un portal de clientes
aparte y un sitio sin tienda. Para que se comuniquen hacen falta dos cosas que hoy solo existen,
parcialmente, dentro del módulo CRM:

1. **Identidad de servicio:** que una app llame a la API de otra con permisos propios y acotados,
   sin hacerse pasar por un usuario.
2. **Avisos entre apps:** que una app anuncie un hecho (p. ej. `customer.created`) sin saber quién
   escucha, y que otra lo reciba con garantía de autenticidad.

Luis decidió invertir ahora en el estándar definitivo en vez de una solución intermedia («si
decidimos rehacer algo, se hace completo, no con parches»; completo dentro de su alcance). Por eso
se usa **OAuth 2 (client credentials) con Laravel Passport** desde el inicio y el formato
**Standard Webhooks**, y ambas piezas se entregan como **paquetes Composer** que cualquier app y
módulo pueden instalar.

## 2. Objetivos, no objetivos y anti-objetivos

**Objetivos**

- Paquete `lnx-oauth`: servidor OAuth con client credentials, scopes declarados por los módulos,
  pantalla para administrar clientes, autorización de rutas de API que acepta tanto clientes de
  servicio como los tokens personales existentes, y un cliente HTTP que obtiene y cachea el token
  para llamar a otra app.
- Paquete `lnx-webhooks`: catálogo de eventos declarado por los módulos, envío firmado con
  reintentos e historial (lo que hoy hace el CRM, generalizado), y **recepción** verificada con
  entrega al módulo que espera el evento.
- El CRM deja su implementación propia de webhooks y de autenticación de API y usa los paquetes.
- El kit trae ambos paquetes de fábrica en proyectos nuevos; las apps existentes los adoptan con
  una entrada en `docs/UPGRADE.md`.

**No objetivos (decididos, quedan fuera)**

- **Inicio de sesión único (SSO) para personas.** Se decide en el paso 5 (portal), cuando se sepa
  cómo son las cuentas de clientes; la pregunta abierta es quién es el proveedor de identidad.
  Este diseño no debe impedirlo: activar después el flujo authorization code + PKCE de Passport
  no debe obligar a cambiar nada de lo construido aquí.
- Reemplazar los tokens personales (`McpToken`) del kit: siguen siendo la credencial de personas
  y agentes (MCP, Sam, scripts). OAuth es para apps.
- MCP remoto con OAuth (`laravel/mcp` lo soporta con Passport): queda habilitado, no se activa.
- Suscripción automática entre apps: por ahora se configura a mano (endpoint en la app emisora,
  fuente en la receptora, mismo secreto).
- El webhook de entrada de WhatsApp del CRM: usa el formato de Meta y se queda en el CRM.
- Firmas asimétricas (`v1a`, Ed25519) de Standard Webhooks: solo `v1` (HMAC-SHA256).
- Garantía de orden de entrega (el consumidor ordena por `timestamp`, como hoy).

**Anti-objetivos (sería un fracaso aunque funcione)**

- Que un módulo tenga que depender de clases `App\` del anfitrión para usar OAuth o webhooks.
- Un formato de firma o de token propio donde existe un estándar.
- Mantener en paralelo el código viejo del CRM y el nuevo (dos caminos para lo mismo).
- Que un secreto de cliente OAuth o de webhook quede visible después de crearlo, en logs o en git.

## 3. Restricciones y contexto

- Stack: Laravel 13, PHP 8.5, Livewire 4, Flux UI + `lnx-ui`, Pest, Pint, Larastan nivel 7,
  SQLite en desarrollo y PostgreSQL 17 en producción (los paquetes prueban en ambos, como billing).
- **lnx es una plantilla**: el código de `app/` se copia al crear un proyecto y sus cambios
  posteriores se pasan a mano. Por eso esto va en paquetes (precedente: `lnx-sam`, ADR 0002 del kit).
- Patrón de declaración de módulos: registros en el `boot()` del provider con prefijo obligatorio
  del paquete y `InvalidArgumentException` ante un nombre sin prefijo (`CONTRATO-MODULO.md` §3.1,
  §3.2). Los permisos se declaran con `PermissionRegistry`.
- Despliegue: Coolify con imagen de GHCR; migraciones y seeders corren al arrancar el contenedor.
  Las llaves de Passport viven como variables de entorno secretas de Coolify, nunca en git.
- Hoy **nadie consume** los webhooks del CRM en producción (n8n: solo un flujo de prueba inactivo;
  sin entregas en los registros de crm.likeplatform.cl). Se migra sin compatibilidad hacia atrás.
- El CRM hoy: `CrmWebhookEndpoint`, `CrmWebhookDelivery`, `CrmWebhookEmitter`, `CrmWebhookUrlGuard`
  (SSRF), job `DeliverCrmWebhook`, listener `EnqueueCrmWebhookDeliveries`, comando de poda,
  pantalla `Webhooks/Index`, enum `CrmWebhookEvent`, ADR 0013 del CRM. La API `api/v1/crm` se
  autentica con `AuthenticateCrmApiToken`, que resuelve un `McpToken` y actúa como su usuario.

## 4. Enfoques considerados

**Ubicación**

| Opción | Resultado |
| --- | --- |
| Dos paquetes: `lnx-oauth` y `lnx-webhooks` | **Elegida por Luis.** Cumple la regla de separación: una app puede querer webhooks sin servidor OAuth (p. ej. Luz enviando a n8n). Se actualizan con Composer en todas las apps. |
| Un paquete `lnx-connect` | Obliga a instalar Passport en apps que solo quieren webhooks. |
| En `app/` del kit | Cada app copia el código a mano y el CRM queda atado a clases `App\`. |

**Identidad de servicio**

| Opción | Resultado |
| --- | --- |
| A. Usuario técnico con token personal | Descartada: mezcla personas y apps, permisos de usuario en vez de scopes. |
| B1. Llaves de servicio propias | Descartada: habría que rehacerla al llegar OAuth/SSO (modelo, middleware, clientes remotos, reemisión de secretos). |
| **B2. OAuth client credentials con Passport** | **Elegida.** Estándar, tokens que vencen, scopes, revocación por cliente; base para SSO y MCP remoto. Cuesta tablas, llaves por app y un cliente HTTP con caché. |

**Webhooks**

| Opción | Resultado |
| --- | --- |
| **A. Generalizar el código del CRM y agregar recepción, con firma Standard Webhooks** | **Elegida.** Ya resuelve reintentos, historial, desactivación, SSRF y pantalla. |
| B. Paquetes de Spatie (`laravel-webhook-server`/`-client`) | Sin Standard Webhooks, sin historial de envíos, sin pantalla ni SSRF: habría que escribir casi lo mismo. |
| C. Servicio externo (Svix, Hook0) | Otra dependencia que operar o pagar; no se justifica con este volumen. |

**Mensajería entre apps:** órdenes y consultas («dame el catálogo», «vincula este cliente») son
llamadas de API con token OAuth; avisos («se creó un cliente») son webhooks firmados.

## 5. Diseño decidido

### 5.1 `luinuxscl/lnx-oauth`

- **Servidor.** Instala y configura Laravel Passport (versión compatible con Laravel 13) con el
  grant **client credentials** habilitado. Los demás grants quedan desactivados pero sin
  impedimento para activar authorization code + PKCE después (SSO).
- **Scopes declarados por módulos.** Registro en el `boot()` del provider, con prefijo del paquete:

  ```php
  app(ScopeRegistry::class)->register('crm', [
      'crm.contacts.read' => ['label' => 'Leer contactos', 'permission' => 'crm.view_contact'],
      'crm.contacts.write' => ['label' => 'Crear y editar contactos', 'permission' => 'crm.manage_contact'],
  ]);
  ```

  El registro alimenta `Passport::tokensCan()`. `permission` es el permiso equivalente cuando quien
  llama es una persona (ver 5.1, autorización).
- **Autorización de rutas.** Un middleware del paquete, p. ej. `lnx.api:crm.contacts.read`, acepta
  dos credenciales Bearer:
  1. **Token de cliente OAuth** (JWT de Passport): válido, no revocado y con el scope pedido.
  2. **Token personal del anfitrión** (`McpToken`): se resuelve a su usuario, que debe tener el
     permiso equivalente del scope. Para no depender de `App\`, el paquete define un contrato
     (p. ej. `PersonalTokenResolver`) que el anfitrión implementa con su `ResolveMcpToken`; el kit
     trae esa implementación en proyectos nuevos y el UPGRADE la indica a los existentes.
  La identidad resultante queda disponible en la petición de forma uniforme (cliente o usuario),
  con limitación de tasa por identidad.
- **Administración de clientes.** Pantalla Livewire (lnx-ui) para crear un cliente (nombre, scopes
  permitidos), mostrar el secreto **una sola vez**, revocarlo y ver último uso. Permiso del paquete
  (p. ej. `lnx-oauth.manage_clients`), que el anfitrión asigna solo a `root`. Comando artisan
  equivalente para crear clientes sin pantalla.
- **Cliente HTTP saliente.** Las conexiones a otras apps se declaran por configuración/entorno
  (nombre, URL base, `client_id`, secreto, scopes). Un servicio, p. ej. `OAuthHttp::connection('admin')`,
  devuelve un `PendingRequest` de Laravel con el token ya puesto; pide el token al endpoint de la
  otra app, lo cachea hasta poco antes de vencer y reintenta una vez ante un `401`.
- **Llaves.** Las llaves de firma de Passport se cargan desde variables de entorno en producción;
  `DEPLOY.md` documenta cómo generarlas y guardarlas en Coolify.

### 5.2 `luinuxscl/lnx-webhooks`

- **Catálogo de eventos.** Registro en el `boot()` bajo la clave del paquete que declara (el nombre
  del evento no lleva prefijo de paquete, para conservar los nombres públicos): el CRM registra `contact.created`, `opportunity.stage_changed`, etc. bajo su
  clave `crm`. Cada evento lleva etiqueta y descripción (la pantalla los muestra para suscribirse).
  Un nombre de evento duplicado entre paquetes es un error detectable.
- **Emisión.** Una API del paquete para emitir un evento después del commit:
  tipo, `data` (array ya serializado por el módulo), `actor` opcional y `changes` opcional.
  Se encola **una entrega por endpoint activo suscrito**; sin endpoints o con la bandera apagada no
  se encola nada, y nunca bloquea ni hace fallar el flujo de escritura.
- **Formato del cuerpo** (estructura recomendada por Standard Webhooks más los campos del CRM):

  ```json
  {
    "type": "opportunity.stage_changed",
    "timestamp": "2026-12-09T18:30:00-03:00",
    "version": 1,
    "actor": { "id": 7, "name": "Luis" },
    "data": { "...": "ficha serializada" },
    "changes": { "stage_id": { "from": 3, "to": 4 } }
  }
  ```

- **Firma Standard Webhooks `v1`.** Cabeceras `webhook-id` (id único de la entrega, estable entre
  reintentos), `webhook-timestamp` (unix) y `webhook-signature` (`v1,<base64 HMAC-SHA256>` sobre
  `id.timestamp.cuerpo`). Secreto con prefijo `whsec_`, guardado cifrado y mostrado solo a quien
  administra webhooks.
- **Entrega.** Lo que ya define el ADR 0013 del CRM, sin cambios de comportamiento: cola, `tries 3`,
  `backoff [30, 120]`, timeout 10 s, éxito 2xx, `410` desactiva, desactivación tras 20 fallos
  consecutivos, historial de entregas con estado, intentos, código, error truncado y duración,
  reintento manual, «Enviar prueba» (`webhook.ping`), poda de entregas antiguas (30 días,
  configurable) y protección SSRF al guardar y antes de cada envío (solo `https`, `http` solo en
  `local`, sin IPs privadas salvo bandera explícita).
- **Recepción (nuevo).**
  - **Fuentes**: quién me envía avisos. Nombre/slug, secreto (`whsec_`, cifrado), eventos aceptados,
    activa o no.
  - **Ruta** `POST /webhooks/in/{fuente}` (fuera de CSRF y de la sesión web).
  - Verifica la firma con el secreto de la fuente, rechaza timestamps fuera de ±5 minutos y eventos
    no aceptados, y descarta repetidos por `webhook-id` (respuesta 2xx idempotente).
  - Guarda el aviso recibido, responde de inmediato y lo procesa en cola.
  - **Manejadores declarados por módulos**: registro en el `boot()` que asocia un tipo de evento a
    una clase manejadora del módulo. Un aviso sin manejador queda guardado como «sin manejador».
  - Historial de recepciones con estado (recibido, procesado, fallido), reintento manual y poda.
- **Pantallas.** Una zona de webhooks con dos pestañas: **Salida** (endpoints) y **Entrada**
  (fuentes), cada una con su historial. Permiso del paquete (p. ej. `lnx-webhooks.manage`) que el
  anfitrión asigna solo a `admin`/`root`. La pantalla advierte que los webhooks son de instancia
  (envían todos los registros sin filtrar por dueño).
- **Verificación de firma.** Usar la librería oficial de Standard Webhooks para PHP si está
  mantenida y es compatible con PHP 8.5; si no, implementación propia corta. En ambos casos, pruebas
  con los vectores de prueba publicados por el estándar.

### 5.3 Migración del CRM

- El CRM requiere `lnx-webhooks` y `lnx-oauth`, declara su catálogo (los mismos eventos del ADR
  0013) y sus scopes de API, y emite por el paquete desde los mismos puntos de hoy
  (`CrmRecordChanged`, eventos de reunión). `data` sigue saliendo de los `JsonResource` de la API.
- Se eliminan del CRM: modelos, job, listener, guard SSRF, emisor, comando de poda, pantalla,
  enum de eventos, factories y pruebas de webhooks propios, y `AuthenticateCrmApiToken`
  (reemplazado por el middleware de `lnx-oauth`). La pantalla de Integraciones enlaza a la del paquete.
- Una migración del CRM copia los endpoints de `crm_webhook_endpoints` a la tabla del paquete con
  **secretos nuevos** (nadie los consume) y elimina `crm_webhook_endpoints` y
  `crm_webhook_deliveries`. El historial de entregas viejo no se migra.
- La bandera `CRM_WEBHOOKS_ENABLED` y el permiso `crm.manage_webhooks` se reemplazan por los del
  paquete. `docs/webhooks.md` del CRM pasa a describir el formato estándar. Nuevo ADR del CRM que
  reemplaza (supersede) partes 4 a 8 del ADR 0013.
- Salto de versión mayor del CRM (cambio incompatible de firma y de API de módulo).
- **Clientes OAuth en la API del CRM: solo lectura** (decidido por Luis, 2026-12-09). El CRM declara
  solo scopes de lectura; un cliente con scope lee todos los registros de ese tipo, sin filtro por
  dueño (como los webhooks, que ya son de instancia). Las escrituras, con su flujo de borrador y
  confirmación, siguen siendo solo para personas con token personal. La escritura de servicio se
  diseñará cuando exista un consumidor real. Las policies por registro siguen igual para personas;
  para clientes, la autorización de lectura es el scope.
- **Actor en el formato de webhooks.** El campo `actor` del paquete distingue el tipo:
  `{"type": "user", "id": 7, "name": "Luis"}` o `{"type": "client", "id": "...", "name": "Portal"}`,
  y `null` en cambios de sistema. En el CRM, como los clientes no escriben, siempre es `user` o `null`.

### 5.4 Kit y apps

- El andamio de proyectos nuevos (`scripts/new-project.sh`) instala ambos paquetes, la
  implementación de `PersonalTokenResolver` y los traits de Passport en `User`.
- `docs/UPGRADE.md` del kit: entrada con los pasos manuales para apps existentes (requerir paquetes,
  traits, resolvedor, variables de entorno, llaves en Coolify, migraciones).
- `CONTRATO-MODULO.md`: dos puntos nuevos (scopes de API y eventos/manejadores de webhooks).
- Apps a actualizar en este paso: `like-innovacion-app` (Admin) y `crm-app`. Las demás apps
  derivadas adoptan cuando lo necesiten.

## 6. Orden de entrega propuesto

1. `lnx-webhooks`: envío generalizado + firma estándar (con pruebas de vectores).
2. `lnx-webhooks`: recepción.
3. `lnx-oauth`: servidor, scopes, middleware dual, pantalla, cliente HTTP.
4. CRM migrado a ambos paquetes (versión mayor).
5. Kit (andamio, UPGRADE, contrato) y adopción en Admin y `crm-app`, con despliegue verificado.

Cada etapa es un PR con CI en SQLite y PostgreSQL, como billing.

## 7. Precisiones tras la revisión del constructor (calls de Claude, a confirmar por Luis)

- **Alcance del anti-objetivo `App\`.** Lectura acotada: un módulo no debe necesitar clases `App\`
  *para usar* OAuth o webhooks (por eso el contrato `PersonalTokenResolver`). Los paquetes nuevos
  sí pueden usar lo que ya usan todos los paquetes del ecosistema: `PermissionRegistry`, el modelo
  `User` del anfitrión y sus layouts. Mover eso a un paquete base no es parte de este paso.
- **Permiso de clientes OAuth solo para `root`.** `permissions:sync` concede a `admin` todo permiso
  registrado, así que la pantalla de clientes no registra permiso: se protege con el rol `root`
  (que ya pasa por `Gate::before`).
- **Versión del CRM.** Está en `0.35.x`; el cambio incompatible sale como `0.36.0` (en `0.x` el
  salto menor es el incompatible).
- **Verificación de la etapa 5.** No hay todavía un consumidor real entre apps (el portal y el
  módulo `customers` llegan en pasos posteriores). Se verifica en producción con una prueba de humo
  entre `crm-app` y Admin: (1) un cliente OAuth creado en Admin que `crm-app` usa para una lectura
  con scope, y (2) un `webhook.ping` enviado desde `crm-app` a una fuente configurada en Admin,
  recibido y verificado. Además, cada paquete tiene una prueba de punta a punta dentro de su host de
  pruebas (enviar → recibir → manejador).

- **Repos y secretos** (decidido por Luis, 2026-12-09): Claude crea los repos privados
  `luinuxscl/lnx-oauth` y `luinuxscl/lnx-webhooks` (instalación por VCS, como billing) y carga las
  llaves de Passport como secretos en Coolify para Admin y `crm-app`, avisando a Luis en cada paso.
  Las llaves nunca pasan por notas, commits ni registros.

## 8. Lo que queda al constructor

- Nombres exactos de clases, tablas, rutas, comandos y configuración, siguiendo las convenciones
  de lnx y de los paquetes existentes (`lnx-sam`, `billing`).
- Librería oficial de Standard Webhooks vs implementación propia (criterio en 5.2).
- Estructura del host de pruebas de cada paquete (modelo: `bin/test-host.sh` de billing).
- Duración de los tokens de cliente (sugerido: 1 hora) y margen de renovación de la caché.
