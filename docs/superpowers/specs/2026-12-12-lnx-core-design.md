# Diseño — `lnx-core`: la base como paquete

- **Estado:** aprobado por Luis (2026-12-12)
- **Fecha:** 2026-12-12
- **Autor:** Claude (Opus 5.5), a partir de la conversación con Luis
- **Issue:** [lnx#99](https://github.com/luinuxscl/lnx/issues/99)
- **Afecta a:** paquete nuevo `luinuxscl/lnx-core`, kit `lnx` y las apps `crm-app` y `like-innovacion`

## 1. Intención

`lnx` es una plantilla: cada app copia su código al nacer. Un cambio de la base hay que portarlo a
mano a cada una, y nada impide cambiar la base solo en una app. El porte del ADR 0005 a `crm-app`
(2026-12-11) tuvo 16 archivos en conflicto.

Luis quiere que **un cambio de la base se publique una vez y llegue a todas las apps sin copiarlo**,
y que eso alcance a toda la base, por partes, empezando por el marco (header, menú y layouts).

Medición del 2026-12-12 sobre los 590 archivos de código del kit:

| App | Iguales | Distintos | Ausentes |
|---|---|---|---|
| like-innovacion | 582 | 8 | 0 |
| crm-app | 521 | 69 | 0 |
| luz-app | 187 | 138 | 265 |

## 2. Objetivos, no objetivos y anti-objetivos

**Objetivos**

- Un paquete Composer público (MIT), `luinuxscl/lnx-core`, dueño del código de la base.
- Entrega 1: el marco. `lnx`, `crm-app` y `like-innovacion` borran su copia y lo consumen.
- Los módulos y las apps añaden controles al header y al layout sin editarlo.
- Una app puede tener una excepción, pero declarada y con motivo.
- Que actualizar sea subir una versión, con un PR que pase el CI de la app.

**No objetivos**

- Mover en la entrega 1 el dashboard, usuarios, ajustes, IA, ayuda o notificaciones (§8).
- Poner al día `luz-app`. Primero tiene que alcanzar la versión actual del kit; es otro trabajo.
- Extraer `support`. Será un módulo opcional con su propio diseño; este le deja el punto de enganche.
- El buscador global de [lnx#100](https://github.com/luinuxscl/lnx/issues/100). `crm-app` conserva el suyo.
- Desplegar sin intervención: publicar cada app sigue siendo una decisión de Luis.

**Anti-objetivos (sería un fracaso aunque funcione)**

- Que el paquete dependa de clases `App\` del anfitrión.
- Dos copias vivas del marco, una en el paquete y otra en una app sin declarar.
- Que una app cambie de aspecto o pierda la configuración de su menú al adoptarlo.

## 3. Restricciones

- **`User` se queda en cada app.** Los módulos lo usan 290 veces y es el punto natural de extensión.
- Los módulos no usan las clases de navegación del kit, solo la macro `->menu([...])` de las rutas y
  la vista `layouts.app` (17 usos en `crm`, 7 en `luz`). Ambas deben seguir funcionando igual.
- Las apps ya ejecutaron las migraciones de navegación y tienen menús guardados en producción.
- `lnx-core` es MIT: no puede depender de `crm` ni de `sam` (AGPL).

## 4. Enfoques

1. **Un solo paquete que crece por partes. Elegido por Luis (2026-12-12).** Un cambio se publica una
   vez y las excepciones quedan a la vista. Cuesta mover código con cuidado.
2. **Varios paquetes pequeños** (menú, usuarios, IA). Cada app instala lo que usa, pero son piezas que
   todas usan y que dependen entre sí: un cambio como el ADR 0005 obligaría a coordinar versiones.
3. **Seguir copiando, con historial de git compartido.** Lo más rápido, pero mantiene los conflictos y
   no impide cambiar la base en una sola app.

Criterio para lo que venga: lo que usan **todas** las apps va en `lnx-core`; lo **opcional**, en un
módulo aparte.

## 5. Entrega 1: el marco

### 5.1 Qué se mueve

Espacio de nombres: `Luinuxscl\LnxCore`.

| Pieza | Hoy en el kit |
|---|---|
| Layouts | `views/layouts/**` (app, sidebar, header, auth) |
| Parciales | `views/partials/head`, `navigation-sidebar*` |
| Componentes | `root-view`, `app-logo` |
| Navegación | `Support/Navigation/**`, `Actions/NavigationSync`, `Actions/ApplyRootMenuLayout`, `Models/Navigation*`, `Enums/Navigation*`, `Rules/ExistsNavigationIcon`, comando `navigation:sync`, fábricas |
| Gestor de menú | `Livewire/Navigation/Index` y su vista |
| Macro de rutas | `NavigationServiceProvider` (`->menu([...])`) |
| Migraciones | las de `navigation_*`, con **el mismo nombre de archivo** |
| Configuración, traducciones y pruebas | `config/navigation.php`, sus claves de `lang` y unas 1.470 líneas de pruebas |

`RootMenuLayout` conoce pantallas que aún viven en la app solo por su nombre de ruta; una ruta que no
exista se omite del menú, como hoy.

Se quedan en la app: `User`, `Setting`, `app.css` con los colores, `NavigationSeeder` (decide el menú
inicial de `admin` y `user`), el menú de usuario, el avatar y el aviso de contraseña de desarrollo.

### 5.2 Vistas: la app gana

El paquete registra sus vistas como ubicación de reserva. Comprobado el 2026-12-12 en el kit:
`layouts.x`, `layouts::x` y `<x-layouts::x>` encuentran la vista del paquete, y para los dos primeros
la de la app tiene prioridad si existe. El plan empieza por fijar las tres formas con pruebas,
incluida la prioridad en `<x-layouts::x>`, que falta comprobar.

Los módulos siguen usando `layouts.app` sin cambios.

### 5.3 Puntos de extensión

Un registro, `ShellRegistry`, recibe contribuciones de módulos y apps:

```php
app(ShellRegistry::class)->add(
    slot: ShellSlot::HeaderActions,
    key: 'crm-app.demo',
    view: 'partials.demo-trigger',      // o livewire: 'support.panel'
    order: 20,
    visible: fn (ShellUser $user): bool => (bool) config('demo.enabled'),
);
```

| Punto | Dónde se pinta | Primer uso |
|---|---|---|
| `HeaderStart` | tras las migas | buscador de `crm-app` |
| `HeaderActions` | derecha del header | contraseña de desarrollo, demo, ayuda, campana, Sam |
| `MobileActions` | header móvil | los mismos, en versión compacta |
| `UserMenu` | pie del menú lateral y header móvil | menú de la cuenta, que registra la app |
| `ContentBefore` | sobre el contenido | aviso de demo |
| `BodyEnd` | final de la página | buscador, panel de soporte, superficie de Sam |

El paquete solo pinta por sí mismo las migas, el menú y el cambio de tema. El
resto lo registra quien sea dueño de la pieza; mientras siga en el kit, la app. Así, cuando `support`
salga, registrará su panel sin tocar el layout.

Reglas: claves únicas (repetir una lanza una excepción), orden estable por `order` y `key`, y una
contribución no visible no se renderiza ni ejecuta consultas.

### 5.4 Contratos con la app

- `ShellUser`, que implementa `User`: `isRoot()` y `navigationAudience()`. El resto (`can`,
  `hasAnyRole`, nombre) sale de Laravel y Spatie.
- `SiteIdentity`, que implementa `Setting`: título, lema, descripción, pie, logos, favicon, acento y
  analítica. El layout la recibe por la variable `$site`, que sigue compartiendo la app.
- Evento `NavigationChanged` (acción, recurso, antes y después). La app lo escucha y lo guarda en la
  actividad administrativa, que ya usa nombres cortos (`navigation_group`), no clases: el historial
  no cambia.

### 5.5 Qué mejoras de `crm-app` suben a la base

| Diferencia | Destino |
|---|---|
| Grupos del menú como sección siempre visible (`display`) | Base; por defecto, desplegable como hoy |
| Ítem activo en pantallas hijas y prioridad de la coincidencia exacta | Base |
| Título que repite su único ítem, pintado plano | Base |
| Reconocimiento de sus menús antiguos | Base |
| Respeto a «reducir movimiento» | Base |
| Buscador global y demo | `crm-app`, por puntos de extensión |
| Color verde azulado y tipografía de títulos | `crm-app`, en su `app.css` |
| Crédito «Coded with … Like Innovación» | Configurable: activo en el kit, apagado en `crm-app` |

### 5.6 Migraciones y datos

Laravel identifica las migraciones por nombre de archivo. Al conservarlo, las apps existentes las dan
por ejecutadas y una instalación nueva las corre una vez. La de `display`, que hoy solo existe en
`crm-app`, se ejecutará en `like-innovacion` y en el kit con «desplegable» por defecto. Las
migraciones propias del CRM se quedan en `crm-app`. Se sube la versión de la caché del menú.

### 5.7 Excepciones a la vista

`php artisan lnx:overrides` lista las vistas de la app que reemplazan a una de `lnx-core`. Cada una
debe figurar en `config/lnx-core.php` con su motivo. Con `--check`, el comando falla si hay alguna sin
declarar, o declarada y ya inexistente; se añade al `ci:check` de cada app. Esta comprobación es la
que impide volver a cambiar la base desde una sola app.

La regla «lo de la base se cambia en `lnx-core`» se añade a `.ai/rules/general.md`, que el kit ya
distribuye a las apps.

## 6. Cómo llega un cambio

1. El cambio se hace en `lnx-core`; su CI corre las pruebas del paquete dentro del kit, como ya hacen
   `lnx-oauth` y `lnx-webhooks`.
2. Se publica una versión SemVer. Quitar o cambiar un punto de extensión, un contrato o el nombre de
   una vista es una versión mayor.
3. Dependabot abre un PR en cada app, con revisión diaria y sin espera para `luinuxscl/lnx-*`.
   `crm-app` ajusta su configuración; `like-innovacion`, que hoy no lo tiene para Composer, la añade.
4. Con el CI en verde se fusiona. Publicar en producción sigue siendo un paso aparte.

`app.css` de cada app añade las vistas del paquete a las rutas que lee Tailwind.

## 7. Adopción y verificación

Orden: `lnx-core` v0.1.0 → kit → `like-innovacion` (8 diferencias, la más simple) → `crm-app`. Cada
paso es un PR y no empieza hasta que el anterior esté en verde.

En cada app:

- Se borra la copia local; `lnx:overrides --check` termina limpio.
- Pasan su suite completa, Pint, PHPStan y el build.
- El menú resuelto para root, administración y un usuario es **idéntico** antes y después, comparado
  sobre una copia de su base de datos. La única diferencia admitida son las mejoras de §5.5.
- Capturas antes y después de las mismas pantallas: claro, oscuro, móvil y menú colapsado.
- Vuelta atrás: revertir el PR. No hay cambios destructivos de datos.

**Se cumple la issue cuando** un cambio de prueba en el header, publicado una vez en `lnx-core`, llega
a las tres (`lnx`, `crm-app` y `like-innovacion`) solo subiendo la versión.

## 8. Entregas siguientes

Cada una con su plan, en este orden por la cantidad de diferencias que elimina:

1. Dashboard y sus widgets.
2. Administración de IA; sube de `crm-app` la configuración desde la pantalla.
3. Usuarios, invitaciones y roles.
4. Ajustes, apariencia y puesta en marcha.
5. Ayuda, notificaciones, correos y actividad.

Al final, `lnx` queda como plantilla delgada: arranque, `User`, configuración, estilos y pruebas.

## 9. Decisiones tomadas por Claude, a revisar

- El nombre `lnx-core` y que el repositorio sea público, como el resto de la base.
- `like-innovacion` antes que `crm-app`, por tener menos diferencias.
- El reparto de §5.5, en especial que las secciones siempre visibles suban a la base.
- El crédito del pie, configurable y apagado en `crm-app` para no cambiar lo que hoy se ve.
- Que el CI falle ante una excepción no declarada, en lugar de solo avisar.

## 10. A criterio de quien construye

Organización interna del paquete, firma exacta de los métodos, textos de los mensajes y la forma de
comparar los menús y las capturas.
