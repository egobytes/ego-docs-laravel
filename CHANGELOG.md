# Cambios

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y las versiones, [SemVer](https://semver.org/lang/es/).

## [1.4.0] - 2026-12-04

- Opción `colores` por widget: los colores de cada tema (`oscuro`, `claro`), solo los que cambian, que `@egodocs` pasa como `data-colores-oscuro` y `data-colores-claro`. Con un solo widget, `EGODOCS_COLORES_OSCURO` y `EGODOCS_COLORES_CLARO`.
- Opciones `atajo` (`mod+k` abre y cierra), `separacion` (px del botón flotante al borde), `fuente` (`heredar` usa la del sistema), `radio` (redondeo de las esquinas) y `recordar` (`false` no guarda la conversación ni si quedó abierto). Con un solo widget, `EGODOCS_ATAJO`, `EGODOCS_SEPARACION`, `EGODOCS_FUENTE`, `EGODOCS_RADIO` y `EGODOCS_RECORDAR`.

## [1.3.0] - 2026-12-04

- Opción `tema` por widget (`claro` | `oscuro` | `sistema`), que `@egodocs` pasa como `data-tema`; con un solo widget, `EGODOCS_TEMA`. Con `sistema`, el widget copia el tema claro u oscuro del sistema y lo sigue cuando cambia.
- Opción `cerrar_fuera` (`EGODOCS_CERRAR_FUERA`): un clic fuera del widget lo cierra. Por defecto sigue sin cerrarse.

## [1.2.0] - 2026-12-04

- Botón propio y panel lateral. Cada widget acepta `modo` (`flotante` | `lateral`), `lanzador` (`visible` | `oculto`), `ancho` (de 320 a 640 px) y `desplazar`, y `@egodocs` los pasa al script como `data-modo`, `data-lanzador`, `data-ancho` y `data-desplazar`. Con un solo widget: `EGODOCS_MODO`, `EGODOCS_LANZADOR`, `EGODOCS_ANCHO` y `EGODOCS_DESPLAZAR`.
- Solo se imprimen las opciones definidas y válidas: quien no las usa recibe el mismo HTML que antes. El ancho fuera de rango se ajusta al límite.
- Requiere el widget de EGO docs con soporte para panel lateral (`EgoDocs.alternar()`, `EgoDocs.listo`, eventos `egodocs:estado`).

## [1.1.0] - 2026-11-22

- Renovación del token sin recargar la página. La ruta `GET /egodocs/token?guard=…` (grupo `web`) firma un token nuevo para quien tiene sesión en ese guard, y `@egodocs` agrega `data-renovar` al script. El widget la usa cuando EGO docs rechaza un token vencido y repite la pregunta: en Inertia o Livewire, una pestaña abierta más de una hora ya no falla.
- `EGODOCS_RUTA_TOKEN` cambia la dirección; vacía, la ruta no se registra.

## [1.0.1] - 2026-11-18

- Se deja de declarar compatibilidad con Laravel 11: ya no tiene soporte y todas sus versiones tienen avisos de seguridad, así que Composer no las instala. Ahora: Laravel 12 (PHP 8.2+) y 13 (PHP 8.3+).
- Las pruebas automáticas corren con PHP 8.2 · Laravel 12, PHP 8.3 · Laravel 13 y PHP 8.4 · Laravel 13.

## [1.0.0] - 2026-11-18

Primera versión pública.

- `@egodocs` imprime el script del widget con el token de quien tiene sesión.
- Un widget o uno por guard: `@egodocs` elige el del guard de la página y `@egodocs('guard')` lo fija.
- `EgoDocs::identificarCon()` define qué se dice de cada persona (id, nombre, roles, idioma), por guard.
- `EgoDocs::accesosCon()` registra las pantallas de un área desde el menú del propio sistema.
- `php artisan egodocs:accesos` sincroniza el catálogo de cada widget, con `--guard` y `--simular`.
- Laravel 11, 12 y 13; PHP 8.2 o superior.
