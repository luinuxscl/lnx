# Plan: soporte como módulo

Diseño: `../specs/2026-12-13-support-modulo-design.md` · Fecha: 2026-12-13

Claude orquesta y revisa el diff y las pruebas. Implementan `antigravity`, `glm` u `opencode`, un
trabajador por tarea, en su propio worktree. Ninguno hace push, despliega ni cambia dependencias
fuera de lo pedido. Cada tarea termina en rama y PR contra `develop`.

Orden: A1 y A2 en paralelo → C1 → B1 → B2 → D1 → D2.

El paquete se prueba contra la rama de C1: con soporte todavía en el kit habría rutas, gate y
registros duplicados. C1 se fusiona en `develop` solo cuando `v0.1.0` esté publicado. El paquete copia
el código desde el último commit anterior a C1.

## A1. Kit: canal de contacto (`lnx`)

- Crear `app/Support/Contact/ContactRegistry.php` y registrarlo como singleton.
- Consumirlo en el sidebar (componente y entrada «Contactar»), el centro de ayuda y `AccountWidget`.
- De forma transitoria, el kit registra su propio canal `lnx` con `support.panel`.
- `CONTRATO-MODULO.md` §3.14 y CHANGELOG.
- Pruebas: registro inválido lanza; con canal se ve botón, pestaña y tarjeta; sin canal, nada.
- Aceptación: `php artisan test`, Pint y PHPStan en verde.

## A2. Kit: registro de indicadores (`lnx`)

- Crear `app/Support/Dashboard/IndicatorRegistry.php`; `Operations::indicators()` lo lee y ordena.
- El kit registra de forma transitoria el indicador de tickets (orden 30).
- `CONTRATO-MODULO.md` §3.15 y CHANGELOG.
- Pruebas: orden, `resolve` que devuelve `null`, centro de operación con y sin indicador extra.
- Aceptación: igual que A1; `OperationsCenterTest` sin perder casos.

## C1. Kit: quitar soporte (`lnx`)

- Borrar el código movido y los registros transitorios de A1 y A2.
- Condicionar con `Schema::hasTable` las claves foráneas de las migraciones de la antigua mensajería.
- Hacer dinámicas las pestañas de ayuda: sin canal, `?tab=support` cae en guías.
- Reescribir `lnx.faq.privacy` sin soporte; quitar `support` de `TextAssistant::ACTIONS` y `prompt()`.
- Adaptar `HeaderControls`, `Dashboard`, `HelpCenter`, `HelpContent`, `HelpContext`, `PageHeader`,
  `OperationsCenter`, `RootMenuLayout` y `NavigationMenu` (tests).
- Quitar las referencias listadas en «Qué pierde el kit» y adaptar pruebas.
- `docs/UPGRADE.md`: con módulo (`composer require` + borrar archivos + `migrate` +
  `permissions:sync` + `help:sync` + `navigation:sync`) y sin módulo (contar tickets, borrar archivos,
  conservar tablas). CHANGELOG; la versión la decide el mantenedor (es un cambio incompatible).
- Pruebas: los riesgos 1 y 2 del diseño.
- Aceptación: `migrate:fresh --seed` en PostgreSQL y suite completa en SQLite y PostgreSQL;
  `git grep -E 'SupportTicket|TicketService' -- app routes database` sin resultados.

## B1. Crear el paquete (repo `luinuxscl/support`)

Lo crea Claude (repo público, MIT), con la estructura de `lnx-webhooks`: `composer.json`,
`bin/test-host.sh`, `pint.json`, CI. El trabajador recibe el repo ya creado.

- Mover el código según el diseño a `Luinuxscl\Support\`.
- `support.manage`, notificaciones, ayuda, canal de contacto, indicador, agente de IA y menú.
- Traducciones es/en propias (PHP y JSON).
- Aceptación: `composer test` en SQLite y PostgreSQL contra la rama de C1.

## B2. Migración de datos (paquete)

- La migración de tipos de notificación y slugs; idempotente.
- Pruebas: con datos antiguos sembrados, ejecutar dos veces; `down` no requerido.
- Aceptación: `composer test`. Luego se publica `v0.1.0`.

## D1. `crm-app`: instalar el módulo

- Portar el kit, `composer require luinuxscl/support:^0.1`, pasos de `UPGRADE.md`.
- Aceptación: suite en verde y prueba sobre una copia de la base con tickets (riesgo 3).
- Desplegar es una pregunta aparte.

## D2. Admin (`like-innovacion-app`): portar sin módulo

- Antes: contar `support_tickets` en producción y confirmar con el mantenedor.
- Portar el kit; no borrar tablas.
- Aceptación: suite en verde; menú, ayuda y centro de operación sin rastro de soporte.
- Desplegar es una pregunta aparte.
