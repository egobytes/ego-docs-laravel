<?php

return [

    /* Dónde está EGO docs. */
    'url' => env('EGODOCS_URL'),

    /*
     * Los widgets de este sistema: clave pública y secreto de firma de cada
     * uno, tal como los muestra la página del widget en el panel de EGO docs.
     *
     * Un sistema con un solo widget usa EGODOCS_CLAVE y EGODOCS_SECRETO, y
     * ese widget sale en cualquier parte (`*`).
     *
     * Un sistema con varias áreas (un panel administrativo y una app de
     * mecánicos, con manuales distintos) declara un widget por guard. El
     * script elige solo el del guard de la página que se está viendo:
     *
     *   'admin' => ['clave' => env('EGODOCS_ADMIN_CLAVE'), 'secreto' => env('EGODOCS_ADMIN_SECRETO')],
     *   'mechanics' => ['clave' => env('EGODOCS_MECHANICS_CLAVE'), 'secreto' => env('EGODOCS_MECHANICS_SECRETO')],
     *
     * El secreto es privado: vive solo aquí, en el servidor. Nunca en el
     * HTML, en JavaScript ni en el repositorio.
     *
     * Cada widget puede decir además cómo se muestra (todas opcionales; sin
     * ellas, el botón redondo y la tarjeta flotante de siempre):
     *
     *   'admin' => [
     *       'clave' => env('EGODOCS_ADMIN_CLAVE'),
     *       'secreto' => env('EGODOCS_ADMIN_SECRETO'),
     *       'modo' => 'lateral',       // flotante | lateral (panel a todo lo alto)
     *       'lanzador' => 'oculto',    // visible | oculto (lo abre un botón del sistema)
     *       'ancho' => 420,            // del panel lateral, de 320 a 640 px
     *       'desplazar' => true,       // deja --egodocs-ancho en <html> para correr el contenido
     *       'tema' => 'sistema',       // claro | oscuro | sistema (copia el del sistema); si no, el del panel
     *       'cerrar_fuera' => true,    // un clic fuera del widget lo cierra (por defecto no)
     *   ],
     *
     * Con un solo widget, las mismas opciones van en EGODOCS_MODO,
     * EGODOCS_LANZADOR, EGODOCS_ANCHO, EGODOCS_DESPLAZAR, EGODOCS_TEMA y
     * EGODOCS_CERRAR_FUERA.
     */
    'widgets' => array_filter([
        '*' => [
            'clave' => env('EGODOCS_CLAVE'),
            'secreto' => env('EGODOCS_SECRETO'),
            // Las de presentación solo si están definidas.
            ...array_filter([
                'modo' => env('EGODOCS_MODO'),
                'lanzador' => env('EGODOCS_LANZADOR'),
                'ancho' => env('EGODOCS_ANCHO'),
                'desplazar' => env('EGODOCS_DESPLAZAR'),
                'tema' => env('EGODOCS_TEMA'),
                'cerrar_fuera' => env('EGODOCS_CERRAR_FUERA'),
            ], fn ($valor) => $valor !== null),
        ],
    ], fn (array $widget) => filled($widget['clave'] ?? null)),

    /*
     * Cuánto vale el token de identidad, en segundos. Se firma uno nuevo en
     * cada carga de página, así que puede ser corto. EGO docs rechaza tokens
     * que venzan a más de 24 horas.
     */
    'vigencia' => (int) env('EGODOCS_VIGENCIA', 3600),

    /*
     * La dirección, dentro de este sistema, donde el widget pide un token
     * nuevo cuando el suyo vence (una pestaña abierta más de una hora sin
     * recargar). Usa la sesión del sistema. Vacía, no se registra.
     */
    'ruta_token' => env('EGODOCS_RUTA_TOKEN', 'egodocs/token'),

    /*
     * Las pantallas a las que el bot puede llevar a una persona, por guard.
     * Se mandan a EGO docs con `php artisan egodocs:accesos`.
     *
     * Si el sistema ya tiene un catálogo de pantallas (el menú), conviene
     * registrarlas desde ahí con `EgoDocs::accesosCon()` en vez de copiarlas
     * aquí: así no se desactualizan.
     *
     * Si la clave es el nombre de una ruta sin parámetros, la ruta se toma de
     * ahí y `ruta` se puede omitir. `titulo` y `descripcion` aceptan un texto
     * o uno por idioma. `roles` vacío = todos.
     *
     *   'admin' => [
     *       [
     *           'clave' => 'facturas.crear',
     *           'titulo' => ['es' => 'Nueva factura', 'en' => 'New invoice'],
     *           'descripcion' => 'Emitir una factura electrónica.',
     *           'roles' => ['facturador', 'admin'],
     *       ],
     *   ],
     *
     * Con un solo widget, la lista puede ir directo, sin el guard.
     */
    'accesos' => [],

];
