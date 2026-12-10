# Despliegue de las apps lnx

Las apps derivadas se despliegan en Coolify (VPS propio) como contenedores Docker.

## Modelo vigente: build en GitHub, Coolify solo hace pull

```
push a main  ->  GitHub Actions  ->  ghcr.io/luinuxscl/<app>:<sha> y :latest
                                  ->  webhook de deploy de Coolify
                                  ->  Coolify hace pull + rolling update
```

El build **no** corre en el VPS. Eso saca la compilación de los mismos 6 vCPU que
sirven producción y deja el deploy en un pull.

### Números medidos

Deploy de `luz` con el modelo anterior (construyendo en Coolify, commit `aa0e111`):
**414 s**. Desglose:

| Paso | Tiempo |
|---|---|
| `install-php-extensions` (intl, bcmath, gd) | 248 s |
| `npm ci` | 51 s |
| `composer install` / `update` | 15 s |
| build de Vite | 15 s |
| exportar la imagen | 23 s |
| rolling update (healthcheck + apagar el contenedor viejo) | 57 s |

Con el modelo nuevo, el mismo deploy: **63 s** (build en GitHub aparte, ~3 min la
primera vez y ~1 min con la caché de GitHub).

### rukatv-editorial (main) y su staging (develop)

Un mismo repo alimenta **dos** recursos de Coolify: `main` -> `editorial.rukatv.cl`
(tag `latest`) y `develop` -> `staging.editorial.rukatv.cl` (tag `staging`). El
workflow resuelve tag y recurso segun la rama.

| App | Antes | Ahora |
|---|---|---|
| `luz` | 414 s | 63 s |
| `rukatv-editorial` | 286-472 s | 45-58 s |
| `rukatv-editorial-staging` | 319-416 s | 55 s |

Con `stop_grace_period=10` (antes 30) el deploy baja otros ~30 s.

## Cómo agregar una app

1. **Workflow**: una app creada con `scripts/new-project.sh` ya lo trae puesto
   (`.github/workflows/publish.yml`, con `<OWNER>/<APP>` y `<scope>` resueltos). En
   una app existente, copiar `templates/docker-publish.yml` a
   `.github/workflows/publish.yml` y reemplazar `<OWNER>/<APP>` y `<scope>`.
2. **Secretos del repo** (Settings → Secrets and variables → Actions):
   - `COMPOSER_AUTH`: JSON `{"github-oauth":{"github.com":"<token>"}}`, para bajar
     los paquetes privados (el módulo y `lnx-ui`) durante el build.
   - `COOLIFY_TOKEN`: token de la API de Coolify, para disparar el deploy.
3. **Variables del repo**: `COOLIFY_URL` (`https://vps.luinuxscl.com`) y
   `COOLIFY_UUID` (el UUID del recurso en Coolify).
4. **Credenciales de GHCR en Coolify** (una vez por servidor): Servers →
   Docker Registries → Multi-server login → provider *GitHub Container Registry*,
   registry `ghcr.io`, usuario de GitHub y un **token clásico con `read:packages`**.
   Sin esto Coolify no puede bajar las imágenes privadas.
5. **Recurso en Coolify**: debe ser de tipo *Docker Image*
   (`build_pack = dockerimage`, `docker_registry_image_name = ghcr.io/luinuxscl/<app>`,
   `docker_registry_image_tag = latest`) y con el auto-deploy por git **apagado**
   (el deploy lo dispara el workflow). En ese modo Coolify usa
   `docker compose up --pull always`, así que siempre trae la imagen nueva.

## Restricciones y trampas conocidas

- **El workflow no puede vivir en el kit y ser reusable.** GitHub no permite llamar
  a un workflow reusable alojado en otro repositorio **privado** del mismo usuario;
  la excepción es dentro de la misma organización. Verificado: al llamarlo desde
  `luz-app` la API responde `workflow was not found`. Por eso cada app tiene su
  copia, y la plantilla vive en `templates/docker-publish.yml`.
- **Coolify no convierte un recurso existente en *Docker Image*.** Su selector de
  "Build strategy" solo ofrece railpack, nixpacks, static, dockerfile y compose.
  Tampoco la API (`PATCH /applications/{uuid}` rechaza `build_pack=dockerimage`).
  El cambio hay que hacerlo sobre la base de datos del recurso:
  `update applications set build_pack='dockerimage', docker_registry_image_name='ghcr.io/luinuxscl/<app>', docker_registry_image_tag='latest' where uuid='<uuid>';`
  más `is_auto_deploy_enabled=false` en `application_settings`.
- **`docker/base/` y `.github/workflows/base-image.yml` son del kit, no de la app.**
  Ese workflow publica `ghcr.io/luinuxscl/lnx-php:8.5` con nombre fijo, y el
  `GITHUB_TOKEN` de una app no puede escribir en el paquete de otro repositorio: en
  una app derivada cada push dejaría un run rojo. `scripts/new-project.sh` los
  elimina al crear la app.
- **El Dockerfile debe declarar `ARG COMPOSER_AUTH`** en la etapa que corre Composer.
  Si el workflow pasa el build arg pero el Dockerfile no lo declara, se ignora en
  silencio y el build falla con `404` al bajar `luinuxscl/lnx-ui`.
- **`if: ${{ secrets.X != '' }}` en un paso invalida el workflow completo.** GitHub
  lo rechaza al cargarlo: el run aparece en 0 s, sin jobs y con conclusion `failure`.
  Eso tuvo muertos los `tests.yml` de las apps derivadas desde el primer dia. El
  secreto se pasa por `env:` y se evalua en shell.
- **`stop_grace_period`** es un entero en segundos y se cambia por API
  (`PATCH /applications/{uuid}` con `{"stop_grace_period": 10}`). Los contenedores
  no responden al SIGTERM, asi que hoy se comen el timeout completo.

- **La imagen base compartida `ghcr.io/luinuxscl/lnx-php:8.5` es pública** (desde el
  18/10/2026; se construye desde `docker/base/Dockerfile` con `base-image.yml`). Las
  apps hacen `FROM ghcr.io/luinuxscl/lnx-php:8.5 AS base` y **no** declaran
  `install-php-extensions`: la base ya trae `intl`, `bcmath` y `gd` (`pdo_pgsql` viene
  de serversideup). Verificado en la imagen publicada: PHP 8.5.11 con las cuatro
  extensiones cargadas y pull anónimo funcionando (la condición real de un runner).
  La visibilidad **no** se cambia por API (`PATCH /user/packages/container/<pkg>` →
  404): es un clic en los ajustes del paquete.
- **`docker/base/Dockerfile` no debe construirse en cada app**: el workflow del kit lo
  publica una vez, y `new-project.sh` borra `docker/` y `base-image.yml` de la app
  derivada (ese workflow empujaría a `ghcr.io/luinuxscl/lnx-php` con el token de la
  app, que no puede).

## Rollback de un deploy

Cada build publica `:<sha>` ademas del tag movil (`latest` o `staging`), asi que
volver atras es apuntar el recurso al sha anterior y desplegar:

```bash
# 1. sha disponibles
gh api /user/packages/container/<app>/versions --jq '.[].metadata.container.tags'

# 2. apuntar el recurso al sha anterior
curl -X PATCH https://vps.luinuxscl.com/api/v1/applications/<uuid> \
  -H "Authorization: Bearer <token>" -H "Content-Type: application/json" \
  -d '{"docker_registry_image_tag":"<sha>"}'

# 3. desplegar
curl -X POST "https://vps.luinuxscl.com/api/v1/deploy?uuid=<uuid>&force=false" \
  -H "Authorization: Bearer <token>"
```

Probado el 18/10 en `rukatv-editorial-staging`: bajo al sha `c44958ed` (deploy
50 s, contenedor healthy) y se restauro al tag `staging` (46 s). **Despues de un
rollback hay que devolver el tag movil**, o el proximo push no llegara solo.

## Respaldos

`/root/.hermes/backups/coolify-apps-<fecha>.json` guarda la configuracion y las
variables de entorno de todos los recursos de Coolify, por si hay que rehacer un
recurso o comparar antes/despues de un cambio.

## Llaves de Passport (API OAuth) y webhooks

Cada aplicación usa un par de llaves RSA propio para Passport (nunca compartido entre apps ni versionado en git).

1. Genera el par en un directorio temporal para no dejar archivos en el repositorio local:

   ```bash
   mkdir -p /tmp/passport-keys && php -r '
   $res = openssl_pkey_new(["private_key_bits" => 4096, "private_key_type" => OPENSSL_KEYTYPE_RSA]);
   openssl_pkey_export($res, $priv);
   file_put_contents("/tmp/passport-keys/oauth-private.key", $priv);
   file_put_contents("/tmp/passport-keys/oauth-public.key", openssl_pkey_get_details($res)["key"]);
   '
   ```

   También puedes generarlas con `php artisan passport:keys` en una copia temporal y copiar su contenido.

2. En Coolify, carga `PASSPORT_PRIVATE_KEY` y `PASSPORT_PUBLIC_KEY` como variables multilínea (solo runtime, tanto en producción como en preview/staging) y borra `/tmp/passport-keys`.

3. Variables de entorno de API y webhooks en Coolify:
   - `LNX_API_RATE_LIMIT=60` (peticiones por minuto por identidad en `lnx.api`).
   - `WEBHOOKS_ENABLED=true` (en producción si la app emite webhooks; por defecto `false`).
   - `WEBHOOKS_ALLOW_PRIVATE=false` (mantener en `false` salvo destinos en red privada).
   - `WEBHOOKS_RETENTION_DAYS=30`.

4. Tanto las entregas salientes (`DeliverWebhook`) como el procesamiento de recepciones entrantes (`ProcessWebhookReceipt`) se ejecutan en cola: la app necesita un **queue worker** activo en Coolify para que los webhooks funcionen.
