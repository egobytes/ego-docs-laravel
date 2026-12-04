<?php

namespace EgoBytes\EgoDocs;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;

/**
 * Lo que un sistema Laravel necesita para mostrar el asistente de EGO docs.
 *
 * En el layout:
 *
 *   @egodocs                  el widget del guard de la página actual
 *   @egodocs('mechanics')     el de un guard en particular
 *
 * Y, si el sistema tiene roles, una vez en AppServiceProvider::boot():
 *
 *   EgoDocs::identificarCon(fn ($usuario, string $guard) => [
 *       'sub' => $usuario->id,
 *       'nombre' => $usuario->name,
 *       'roles' => $usuario->getRoleNames()->all(),
 *   ]);
 */
class EgoDocs
{
    /** El widget de un sistema que tiene uno solo. */
    public const CUALQUIERA = '*';

    /** Los valores que entiende el widget para cada opción de presentación. */
    public const MODOS = ['flotante', 'lateral'];

    public const LANZADORES = ['visible', 'oculto'];

    public const TEMAS = ['claro', 'oscuro', 'sistema'];

    /** Los colores que se pueden cambiar en cada tema del widget. */
    public const COLORES = ['fondo', 'superficie', 'suave', 'texto', 'texto_suave', 'borde', 'campo', 'primario', 'error'];

    public const ANCHO_MINIMO = 320;

    public const ANCHO_MAXIMO = 640;

    /** @var (Closure(Authenticatable, string): array<string, mixed>)|null */
    protected static ?Closure $identidad = null;

    /** @var array<string, Closure(): array<int, array<string, mixed>>> */
    protected static array $accesos = [];

    /**
     * Qué se dice de cada persona. Solo lo necesario: `sub` (obligatorio),
     * `nombre`, `roles` y `locale`. Los roles deciden qué documentación y
     * qué accesos ve. Recibe también el guard, porque en cada área el usuario
     * puede ser de un modelo distinto.
     *
     * @param  Closure(Authenticatable, string): array<string, mixed>  $identidad
     */
    public static function identificarCon(Closure $identidad): void
    {
        static::$identidad = $identidad;
    }

    /**
     * Las pantallas de un área, calculadas cuando se sincroniza. Es la forma
     * de sacarlas del menú del propio sistema en vez de copiarlas en config.
     *
     * @param  Closure(): array<int, array<string, mixed>>  $accesos
     */
    public static function accesosCon(string $guard, Closure $accesos): void
    {
        static::$accesos[$guard] = $accesos;
    }

    /** Vuelve a como estaba al arrancar. Para las pruebas. */
    public static function olvidar(): void
    {
        static::$identidad = null;
        static::$accesos = [];
    }

    /**
     * Los widgets configurados, por guard.
     *
     * @return array<string, array{clave: string, secreto: ?string, modo?: ?string, lanzador?: ?string, ancho?: int|string|null, desplazar?: bool|string|null}>
     */
    public static function widgets(): array
    {
        return array_filter((array) config('ego-docs.widgets'), fn ($widget) => filled($widget['clave'] ?? null));
    }

    /**
     * El widget que corresponde a un guard: el suyo o, si el sistema tiene uno
     * solo, ese. Sin guard, el de la petición actual (el que fijó `auth:...`).
     *
     * @return array{guard: string, clave: string, secreto: ?string}|null
     */
    public static function widget(?string $guard = null): ?array
    {
        $guard ??= auth()->getDefaultDriver();
        $widgets = static::widgets();
        $elegido = $widgets[$guard] ?? null;

        if ($elegido) {
            return ['guard' => $guard, ...$elegido];
        }

        return isset($widgets[self::CUALQUIERA]) ? ['guard' => $guard, ...$widgets[self::CUALQUIERA]] : null;
    }

    /**
     * Las pantallas de un guard: las registradas con `accesosCon()` o, si no,
     * las de la configuración.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function accesos(string $guard): array
    {
        if (isset(static::$accesos[$guard])) {
            return (static::$accesos[$guard])();
        }

        $configurados = (array) config('ego-docs.accesos');

        // Una lista sin guard es la del widget único.
        if (array_is_list($configurados)) {
            return $guard === self::CUALQUIERA ? $configurados : [];
        }

        return (array) ($configurados[$guard] ?? []);
    }

    /**
     * El token firmado de quien tiene sesión en ese guard, o nulo si no hay
     * nadie, no hay widget o falta el secreto.
     */
    public static function token(?Authenticatable $usuario = null, ?string $guard = null): ?string
    {
        $widget = static::widget($guard);
        $usuario ??= $widget ? auth($widget['guard'])->user() : null;

        if (! $widget || ! $usuario || blank($widget['secreto'])) {
            return null;
        }

        $datos = static::$identidad
            ? (static::$identidad)($usuario, $widget['guard'])
            : ['sub' => $usuario->getAuthIdentifier(), 'nombre' => $usuario->name ?? null];

        $ahora = time();

        return Firmador::firmar([
            ...$datos,
            'sub' => (string) ($datos['sub'] ?? $usuario->getAuthIdentifier()),
            'iat' => $ahora,
            'exp' => $ahora + (int) config('ego-docs.vigencia', 3600),
            // Ata el token a ese widget: no sirve en otro.
            'aud' => $widget['clave'],
        ], (string) $widget['secreto']);
    }

    /**
     * La etiqueta <script> del widget, con la identidad de quien tiene sesión.
     * Vacía si para ese guard no hay widget: el login, por ejemplo.
     */
    public static function script(?string $guard = null): HtmlString
    {
        $url = rtrim((string) config('ego-docs.url'), '/');
        $widget = static::widget($guard);

        if ($url === '' || ! $widget) {
            return new HtmlString('');
        }

        $token = static::token(null, $widget['guard']);

        $atributos = array_filter([
            'src' => "{$url}/widget/egodocs.js",
            'data-clave' => $widget['clave'],
            'data-token' => $token,
            'data-idioma' => app()->getLocale(),
            // Con sesión, dónde pedir otro token cuando este venza.
            'data-renovar' => $token && Route::has('egodocs.token')
                ? route('egodocs.token', ['guard' => $widget['guard']], false)
                : null,
            ...static::presentacion($widget),
        ], fn ($valor) => $valor !== null && $valor !== '');

        $html = collect($atributos)->map(fn ($valor, $nombre) => $nombre.'="'.e($valor).'"')->implode(' ');

        return new HtmlString("<script {$html} defer></script>");
    }

    /**
     * Cómo se muestra el widget: tarjeta flotante o panel lateral, con o sin
     * el botón redondo, si corre el contenido del sistema, con qué tema y
     * colores y si un clic afuera lo cierra. Solo salen las
     * opciones que el widget tiene configuradas, para no cambiar el HTML de
     * quien no las usa. Un valor que el widget no entiende no se imprime.
     *
     * @param  array<string, mixed>  $widget
     * @return array<string, string|null>
     */
    protected static function presentacion(array $widget): array
    {
        $modo = $widget['modo'] ?? null;
        $lanzador = $widget['lanzador'] ?? null;
        $ancho = $widget['ancho'] ?? null;
        $desplazar = $widget['desplazar'] ?? null;
        $tema = $widget['tema'] ?? null;
        $cerrarFuera = $widget['cerrar_fuera'] ?? null;
        $colores = (array) ($widget['colores'] ?? []);
        $atajo = $widget['atajo'] ?? null;
        $separacion = $widget['separacion'] ?? null;
        $fuente = $widget['fuente'] ?? null;
        $radio = $widget['radio'] ?? null;
        $recordar = $widget['recordar'] ?? null;

        return [
            'data-modo' => in_array($modo, self::MODOS, true) ? $modo : null,
            'data-lanzador' => in_array($lanzador, self::LANZADORES, true) ? $lanzador : null,
            'data-ancho' => is_numeric($ancho)
                ? (string) min(self::ANCHO_MAXIMO, max(self::ANCHO_MINIMO, (int) $ancho))
                : null,
            'data-desplazar' => static::esSi($desplazar) ? 'si' : null,
            'data-cerrar-fuera' => static::esSi($cerrarFuera) ? 'si' : null,
            'data-tema' => in_array($tema, self::TEMAS, true) ? $tema : null,
            'data-colores-oscuro' => static::paleta($colores['oscuro'] ?? null),
            'data-colores-claro' => static::paleta($colores['claro'] ?? null),
            'data-atajo' => is_string($atajo) && preg_match('/^[a-z0-9+\/?.,;\[\]-]{1,30}$/', strtolower(trim($atajo))) ? strtolower(trim($atajo)) : null,
            'data-separacion' => static::separacion($separacion),
            'data-fuente' => is_string($fuente) && preg_match('/^[\w\s,\'"-]{1,200}$/u', trim($fuente)) ? trim($fuente) : null,
            'data-radio' => is_numeric($radio) ? (string) min(32, max(0, (int) $radio)) : null,
            // Solo cuando se pide no recordar: recordar es lo de siempre.
            'data-recordar' => $recordar !== null && $recordar !== '' && ! static::esSi($recordar) ? 'no' : null,
        ];
    }

    /** `true`, `'true'`, `'1'` o `'si'`: lo que se escribe en el .env o en config. */
    protected static function esSi(mixed $valor): bool
    {
        return filter_var($valor, FILTER_VALIDATE_BOOL) || $valor === 'si';
    }

    /**
     * Los colores de un tema, como los lee el widget: un arreglo
     * (`['fondo' => '#000']`) o el texto del .env (`fondo: #000; texto: #eee`).
     * Se descarta lo que no es un nombre conocido o no parece un color; el
     * widget, además, valida cada color en el navegador.
     */
    protected static function paleta(mixed $colores): ?string
    {
        if (is_string($colores)) {
            $colores = collect(explode(';', $colores))
                ->map(fn (string $par) => array_map('trim', explode(':', $par, 2)))
                ->filter(fn (array $par) => count($par) === 2 && $par[0] !== '' && $par[1] !== '')
                ->mapWithKeys(fn (array $par) => [$par[0] => $par[1]])
                ->all();
        }

        if (! is_array($colores)) {
            return null;
        }

        $validos = array_filter(
            $colores,
            fn ($color, $nombre) => in_array($nombre, self::COLORES, true)
                && is_string($color)
                && preg_match('/^[#a-zA-Z0-9(),.%\/\s-]{1,60}$/', trim($color)),
            ARRAY_FILTER_USE_BOTH,
        );

        return $validos ? json_encode(array_map('trim', $validos), JSON_UNESCAPED_SLASHES) : null;
    }

    /** `[24, 96]`, `'24,96'` o `24` (las dos iguales), en px de 0 a 400. */
    protected static function separacion(mixed $valor): ?string
    {
        $numeros = is_array($valor) ? array_values($valor) : explode(',', (string) $valor);
        $numeros = array_map(fn ($n) => is_numeric(trim((string) $n)) ? min(400, max(0, (int) $n)) : null, $numeros);

        if ($valor === null || $valor === '' || ! $numeros || in_array(null, $numeros, true) || count($numeros) > 2) {
            return null;
        }

        return implode(',', [$numeros[0], $numeros[1] ?? $numeros[0]]);
    }
}
