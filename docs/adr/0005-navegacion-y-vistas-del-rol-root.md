# ADR 0005 — Navegación y vistas del rol root

- **Estado:** aceptado (2026-12-10).
- **Fecha:** 2026-12-10.
- **Ámbito:** kit `lnx`, paquete `lnx-ui` y apps derivadas (`like-innovacion-app`, `crm-app`).
- **Prototipo aprobado:** canvas «Reestructura de vistas root» (Claude, privado de Luis).

## Contexto

El rol `root` es técnico: configura la app, administra el acceso y opera la plataforma. Su interfaz actual no lo refleja:

1. **El menú no tiene estructura.** La región principal la ocupan los módulos de negocio (CRM, Catálogo) y toda la administración cae en un único grupo inferior, «Developer Mode», con 15 ítems mezclados. «Centro de ayuda» aparece dos veces y «Sam» designa dos cosas distintas.
2. **Hay vistas sin entrada.** Roles, Invitaciones y Consumo de IA no están en el menú, y «Correos enviados» solo es un icono del header.
3. **Se desperdicia el espacio.** Configuraciones relacionadas viven en páginas sueltas a media anchura (IA, Uso de IA y Sam; Ajustes, Checklist y Navegación), y el aviso de credenciales de desarrollo se repite como banner en cada página.
4. **El dashboard muestra lo que no le toca.** Para root, el dashboard enseña la portada de negocio del CRM y termina en una grilla de 11 accesos que duplica el menú.

## Decisión

### 1. El menú de root empieza por la plataforma

Orden de la región principal para la audiencia `root`:

| Sección | Ítems |
|---|---|
| (sin título) | Centro de operación (`dashboard`) |
| Acceso | Personas y acceso (`admin.users.index`), Soporte (`support.index`) |
| Plataforma | Configuración (`admin.settings.edit`), Asistentes y límites (`admin.ai.index`), Registros (`admin.activity.index`) |
| Herramientas de IA | Conocimiento (`knowledge.index`), Documentos (`documents.index`) |
| Desarrollo | Paquetes (`admin.packages.index`) |
| Módulos | Un grupo por módulo instalado (CRM, Catálogo, Cobros…), colapsado por defecto |

La región inferior conserva solo «Centro de ayuda» y el menú de usuario. Los menús de `admin` y `user` **no cambian** con este ADR.

Las secciones del kit se pintan como encabezados fijos (no desplegables); los grupos de módulos, como grupos desplegables bajo el encabezado «Módulos».

### 2. Nueva región `modules`, solo para root

- `NavigationRegion` gana el caso `modules`, que el sidebar pinta entre `main` y `bottom`.
- Para la audiencia `root`, la región `main` la **cura el kit** (como hoy `bottom`) y `NavigationSync` coloca lo autopublicado por los paquetes en `modules` en lugar de `main`. Las demás audiencias siguen igual.
- Root puede seguir reordenando, ocultando y moviendo desde el gestor de navegación; sus cambios se respetan como hasta ahora (`source = root` u `overridden`).

### 3. Actualización de instalaciones existentes

- El seeder conoce la versión del layout curado de root. Si el layout guardado coincide con el anterior sin cambios de root (el grupo «Developer Mode» con su lista por defecto, sin ítems editados ni añadidos), lo sustituye por el nuevo.
- Si root lo había personalizado, no lo toca: `navigation:sync` informa la diferencia y el gestor de navegación ofrece «Restaurar el menú recomendado».
- Las rutas no cambian: enlaces guardados, permisos y tests de rutas siguen valiendo.

### 4. Vistas fusionadas con pestañas enlazadas a rutas

Cada fusión es una sola entrada de menú; las rutas actuales se conservan y cada una es una pestaña. Cambiar de pestaña es navegar (`wire:navigate`), así que no se cargan componentes ocultos.

| Vista (entrada de menú) | Pestañas → rutas actuales |
|---|---|
| Personas y acceso | Usuarios `admin.users.index` · Invitaciones `admin.users.invitations` · Roles `admin.roles.index` |
| Registros | Actividad `admin.activity.index` · Correos enviados `admin.emails.index` |
| Asistentes y límites | Proveedor y modelos `admin.ai.index` · Consumo `admin.ai.usage` · Sam `admin.sam.index` |
| Configuración | General `admin.settings.edit` · Puesta en marcha `admin.setup.index` · Navegación `admin.navigation.index` · Centro de ayuda `admin.help.index` (navegación lateral interna) |
| Paquetes | Instalados `admin.packages.index` · Componentes UI `admin.packages.lnx-ui` |

- El componente es nuevo en `lnx-ui`: `x-lnx-ui::page-tabs` (variante horizontal bajo el `page-header` y variante vertical para Configuración). Cada pestaña recibe `label`, `href`, `current` y `badge` opcional y se muestra solo si el actor puede abrir su ruta.
- Las páginas fusionadas usan todo el ancho; las secciones de configuración se ordenan en dos columnas donde proceda.
- «Datos» del CRM (importar y exportar) deja de ser ítem de menú y pasa a ser acción dentro de Contactos y Empresas. Es un cambio del paquete `crm`, fuera del kit: se propone allí.

### 5. Centro de operación (dashboard de root)

- Para root, `dashboard` muestra el **Centro de operación** del kit y no la portada de negocio (`DashboardHomeRegistry`), que sigue valiendo para `admin` y `user`.
- Contenido: salud del sistema (chequeos de puesta en marcha de `DiagnoseSetup`, servidor MCP y contraseña de desarrollo, cada uno con estado, detalle y acción); indicadores de usuarios activos e invitaciones, roles, tickets abiertos y consumo de IA frente a la cuota; solicitudes de IA de los últimos 14 días; paquetes con actualización; actividad administrativa reciente; y correos enviados con fallidos.
- Los paquetes pueden aportar widgets al Centro de operación con una nueva sección del registro de widgets (`DashboardSection::Operations`).
- Se retira la grilla de accesos de root (`RootToolsWidget`): el menú ya cumple esa función.

### 6. Header

- Sale el icono de «Correos enviados» (vive en Registros).
- El aviso de credenciales de desarrollo deja de ser un banner en cada página: queda como una pastilla en el header que enlaza a Seguridad y como chequeo crítico en la salud del sistema.

## Alternativas descartadas

- **Ocultar los módulos de negocio a root.** Root necesita entrar a ellos para soporte y verificación; basta con quitarles protagonismo.
- **Fusionar con pestañas en una sola ruta Livewire.** Cargaría componentes que no se ven, rompería enlaces guardados y mezclaría permisos distintos en un mismo componente.
- **Reescribir el menú de root en cada despliegue.** Pisaría las personalizaciones de root; se reemplaza solo un layout intacto.

## Consecuencias

- Las apps derivadas reciben el nuevo menú de root al actualizar el kit, salvo donde root lo haya personalizado.
- Los paquetes no cambian sus etiquetas de ruta: el kit decide la región para root.
- Los tests de navegación y del seeder se actualizan para la región `modules` y el layout curado de root.

## Plan por cortes

1. **C0 (`lnx-ui`):** `x-lnx-ui::page-tabs` (horizontal y vertical), ejemplo en la galería y release.
2. **C1 (`lnx`):** Centro de operación y cambios del header.
3. **C2 (`lnx`, tras la issue #120):** región `modules`, layout curado de root y actualización de instalaciones.
4. **C3 (`lnx`, tras C0 y C2):** las cinco vistas fusionadas con `page-tabs`.
5. **C4:** portar a las apps derivadas.
