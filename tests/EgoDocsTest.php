<?php

namespace EgoBytes\EgoDocs\Tests;

use EgoBytes\EgoDocs\EgoDocs;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Blade;

class EgoDocsTest extends TestCase
{
    protected function usuario(array $datos = []): GenericUser
    {
        return new GenericUser(['id' => 15, 'name' => 'Ana', ...$datos]);
    }

    /** Lo que deja el middleware `auth:{guard}` en una ruta protegida. */
    protected function enArea(string $guard, ?GenericUser $usuario = null): void
    {
        $this->actingAs($usuario ?? $this->usuario(), $guard);
        auth()->shouldUse($guard);
    }

    public function test_cada_area_muestra_el_widget_de_su_guard(): void
    {
        $this->enArea('admin');
        $enAdmin = Blade::render('@egodocs');

        $this->enArea('mechanics');
        $enMecanicos = Blade::render('@egodocs');

        $this->assertStringContainsString('data-clave="pk_admin"', $enAdmin);
        $this->assertStringContainsString('data-clave="pk_mecanicos"', $enMecanicos);

        // Cada token, firmado con el secreto de su widget y atado a él.
        $this->assertSame('pk_admin', $this->verificar($this->tokenDe($enAdmin), self::SECRETO_ADMIN)['aud']);
        $this->assertSame('pk_mecanicos', $this->verificar($this->tokenDe($enMecanicos), self::SECRETO_MECANICOS)['aud']);
    }

    public function test_el_script_tiene_la_forma_esperada(): void
    {
        $this->enArea('admin');
        app()->setLocale('es');

        $html = Blade::render('@egodocs');

        $this->assertMatchesRegularExpression(
            '#^<script src="https://docs\.ejemplo\.com/widget/egodocs\.js" data-clave="pk_admin" data-token="[^"]+" data-idioma="es" data-renovar="/egodocs/token\?guard=admin" defer></script>$#',
            $html,
        );
    }

    public function test_un_guard_sin_widget_no_imprime_nada(): void
    {
        // El login, la tienda: el guard por defecto no tiene bot.
        auth()->shouldUse('web');

        $this->assertSame('', Blade::render('@egodocs'));
    }

    public function test_el_guard_se_puede_fijar_en_la_directiva(): void
    {
        auth()->shouldUse('admin');

        $this->assertStringContainsString('data-clave="pk_mecanicos"', Blade::render("@egodocs('mechanics')"));
    }

    public function test_un_solo_widget_sale_en_cualquier_guard(): void
    {
        config(['ego-docs.widgets' => ['*' => ['clave' => 'pk_unico', 'secreto' => 'sk_unico']]]);

        auth()->shouldUse('web');
        $this->assertStringContainsString('data-clave="pk_unico"', Blade::render('@egodocs'));

        $this->enArea('mechanics');
        $this->assertSame('15', $this->verificar($this->tokenDe(Blade::render('@egodocs')), 'sk_unico')['sub']);
    }

    public function test_sin_sesion_va_sin_token(): void
    {
        auth()->shouldUse('admin');

        $html = Blade::render('@egodocs');

        $this->assertStringContainsString('data-clave="pk_admin"', $html);
        $this->assertNull($this->tokenDe($html));
    }

    public function test_sin_url_o_sin_widgets_no_imprime_nada(): void
    {
        $this->enArea('admin');

        config(['ego-docs.url' => null]);
        $this->assertSame('', Blade::render('@egodocs'));

        config(['ego-docs.url' => 'https://docs.ejemplo.com', 'ego-docs.widgets' => []]);
        $this->assertSame('', Blade::render('@egodocs'));
    }

    public function test_lo_que_viene_del_usuario_va_escapado(): void
    {
        config(['ego-docs.widgets.admin.clave' => 'pk_"><script>']);
        $this->enArea('admin', $this->usuario(['name' => '"><b>Ana</b>']));

        $html = Blade::render('@egodocs');

        $this->assertStringNotContainsString('"><script>', $html);
        $this->assertStringContainsString('data-clave="pk_&quot;&gt;&lt;script&gt;"', $html);
    }

    public function test_por_defecto_manda_el_id_y_el_nombre(): void
    {
        $this->enArea('admin');

        $datos = $this->verificar(EgoDocs::token(), self::SECRETO_ADMIN);

        $this->assertSame('15', $datos['sub']);
        $this->assertSame('Ana', $datos['nombre']);
        $this->assertArrayNotHasKey('roles', $datos);
    }

    public function test_la_identidad_se_define_por_guard(): void
    {
        EgoDocs::identificarCon(fn ($usuario, string $guard) => [
            'sub' => $usuario->id,
            'roles' => $guard === 'admin' ? ['Sales Representative'] : [],
            'locale' => 'en',
        ]);

        $this->enArea('admin');
        $admin = $this->verificar(EgoDocs::token(), self::SECRETO_ADMIN);

        $this->enArea('mechanics');
        $mecanico = $this->verificar(EgoDocs::token(), self::SECRETO_MECANICOS);

        $this->assertSame(['Sales Representative'], $admin['roles']);
        $this->assertSame([], $mecanico['roles']);
        $this->assertSame('en', $admin['locale']);
    }

    public function test_el_token_vence_segun_la_vigencia(): void
    {
        config(['ego-docs.vigencia' => 600]);
        $this->enArea('admin');

        $datos = $this->verificar(EgoDocs::token(), self::SECRETO_ADMIN);

        $this->assertEqualsWithDelta(time(), $datos['iat'], 5);
        $this->assertSame(600, $datos['exp'] - $datos['iat']);
    }

    public function test_sin_secreto_no_hay_token(): void
    {
        config(['ego-docs.widgets.admin.secreto' => null]);
        $this->enArea('admin');

        $this->assertNull(EgoDocs::token());
        $this->assertStringContainsString('data-clave="pk_admin"', Blade::render('@egodocs'));
    }

    public function test_los_accesos_registrados_le_ganan_a_la_configuracion(): void
    {
        config(['ego-docs.accesos' => ['admin' => [['clave' => 'de.config', 'ruta' => '/c', 'titulo' => 'C']]]]);

        $this->assertSame('de.config', EgoDocs::accesos('admin')[0]['clave']);

        EgoDocs::accesosCon('admin', fn () => [['clave' => 'del.menu', 'ruta' => '/m', 'titulo' => 'M']]);

        $this->assertSame('del.menu', EgoDocs::accesos('admin')[0]['clave']);
        $this->assertSame([], EgoDocs::accesos('mechanics'));
    }

    public function test_una_lista_sin_guard_es_la_del_widget_unico(): void
    {
        config(['ego-docs.accesos' => [['clave' => 'unica', 'ruta' => '/u', 'titulo' => 'U']]]);

        $this->assertSame('unica', EgoDocs::accesos(EgoDocs::CUALQUIERA)[0]['clave']);
        $this->assertSame([], EgoDocs::accesos('admin'));
    }

    public function test_la_configuracion_publicada_lee_las_variables_de_siempre(): void
    {
        putenv('EGODOCS_CLAVE=pk_env');
        putenv('EGODOCS_SECRETO=sk_env');

        try {
            $config = require __DIR__.'/../config/ego-docs.php';
        } finally {
            putenv('EGODOCS_CLAVE');
            putenv('EGODOCS_SECRETO');
        }

        $this->assertSame(['*' => ['clave' => 'pk_env', 'secreto' => 'sk_env']], $config['widgets']);
    }

    public function test_sin_variables_no_queda_ningun_widget(): void
    {
        $config = require __DIR__.'/../config/ego-docs.php';

        $this->assertSame([], $config['widgets']);
    }

    public function test_las_opciones_de_presentacion_salen_cuando_estan_configuradas(): void
    {
        config(['ego-docs.widgets.admin' => [
            ...config('ego-docs.widgets.admin'),
            'modo' => 'lateral',
            'lanzador' => 'oculto',
            'ancho' => 480,
            'desplazar' => true,
            'tema' => 'sistema',
            'cerrar_fuera' => true,
        ]]);
        $this->enArea('admin');

        $html = Blade::render('@egodocs');

        $this->assertStringContainsString('data-modo="lateral" data-lanzador="oculto" data-ancho="480" data-desplazar="si" data-cerrar-fuera="si" data-tema="sistema" defer></script>', $html);
    }

    public function test_sin_opciones_de_presentacion_el_script_queda_igual(): void
    {
        $this->enArea('admin');

        $html = Blade::render('@egodocs');

        foreach (['data-modo', 'data-lanzador', 'data-ancho', 'data-desplazar', 'data-tema', 'data-cerrar-fuera'] as $atributo) {
            $this->assertStringNotContainsString($atributo, $html);
        }
    }

    public function test_un_valor_que_el_widget_no_entiende_no_se_imprime(): void
    {
        config(['ego-docs.widgets.admin' => [
            ...config('ego-docs.widgets.admin'),
            'modo' => 'otro',
            'lanzador' => 'invisible',
            'ancho' => 'ancho',
            'desplazar' => false,
            'tema' => 'rosado',
            'cerrar_fuera' => false,
        ]]);
        $this->enArea('admin');

        $html = Blade::render('@egodocs');

        foreach (['data-modo', 'data-lanzador', 'data-ancho', 'data-desplazar', 'data-tema', 'data-cerrar-fuera'] as $atributo) {
            $this->assertStringNotContainsString($atributo, $html);
        }
    }

    public function test_el_ancho_se_ajusta_a_lo_que_admite_el_widget(): void
    {
        config(['ego-docs.widgets.admin.ancho' => 9999]);
        $this->enArea('admin');
        $ancho = Blade::render('@egodocs');

        config(['ego-docs.widgets.admin.ancho' => '100']);
        $angosto = Blade::render('@egodocs');

        $this->assertStringContainsString('data-ancho="640"', $ancho);
        $this->assertStringContainsString('data-ancho="320"', $angosto);
    }

    public function test_con_un_solo_widget_las_opciones_salen_del_env(): void
    {
        $variables = ['EGODOCS_CLAVE=pk_env', 'EGODOCS_SECRETO=sk_env', 'EGODOCS_MODO=lateral', 'EGODOCS_DESPLAZAR=true'];
        array_map('putenv', $variables);

        try {
            $config = require __DIR__.'/../config/ego-docs.php';
        } finally {
            foreach ($variables as $variable) {
                putenv(strtok($variable, '='));
            }
        }

        $this->assertSame(['*' => ['clave' => 'pk_env', 'secreto' => 'sk_env', 'modo' => 'lateral', 'desplazar' => true]], $config['widgets']);
    }

    public function test_los_colores_de_cada_tema_salen_como_json(): void
    {
        config(['ego-docs.widgets.admin.colores' => [
            'oscuro' => ['fondo' => '#000000', 'superficie' => 'rgb(10, 10, 10)', 'inventado' => '#fff', 'texto' => 'red;}body{x:y'],
            'claro' => 'fondo: #fafafa; texto: #111111',
        ]]);
        $this->enArea('admin');

        $html = Blade::render('@egodocs');

        $this->assertStringContainsString('data-colores-oscuro="{&quot;fondo&quot;:&quot;#000000&quot;,&quot;superficie&quot;:&quot;rgb(10, 10, 10)&quot;}"', $html);
        $this->assertStringContainsString('data-colores-claro="{&quot;fondo&quot;:&quot;#fafafa&quot;,&quot;texto&quot;:&quot;#111111&quot;}"', $html);
    }

    public function test_sin_colores_validos_no_sale_el_atributo(): void
    {
        config(['ego-docs.widgets.admin.colores' => ['oscuro' => ['inventado' => '#fff'], 'claro' => '']]);
        $this->enArea('admin');

        $html = Blade::render('@egodocs');

        $this->assertStringNotContainsString('data-colores', $html);
    }

    public function test_atajo_separacion_fuente_radio_y_recordar(): void
    {
        config(['ego-docs.widgets.admin' => [
            ...config('ego-docs.widgets.admin'),
            'atajo' => 'Mod+K',
            'separacion' => [24, 9999],
            'fuente' => 'heredar',
            'radio' => 50,
            'recordar' => false,
        ]]);
        $this->enArea('admin');

        $html = Blade::render('@egodocs');

        $this->assertStringContainsString('data-atajo="mod+k" data-separacion="24,400" data-fuente="heredar" data-radio="32" data-recordar="no" defer></script>', $html);
    }

    public function test_recordar_es_lo_de_siempre_y_lo_invalido_no_sale(): void
    {
        config(['ego-docs.widgets.admin' => [
            ...config('ego-docs.widgets.admin'),
            'atajo' => 'ctrl+<script>',
            'separacion' => 'a,b',
            'fuente' => 'Inter; } body {',
            'radio' => 'redondo',
            'recordar' => true,
        ]]);
        $this->enArea('admin');

        $html = Blade::render('@egodocs');

        foreach (['data-atajo', 'data-separacion', 'data-fuente', 'data-radio', 'data-recordar'] as $atributo) {
            $this->assertStringNotContainsString($atributo, $html);
        }
    }

    public function test_la_separacion_acepta_texto_del_env(): void
    {
        config(['ego-docs.widgets.admin.separacion' => '20']);
        $this->enArea('admin');

        $this->assertStringContainsString('data-separacion="20,20"', Blade::render('@egodocs'));
    }
}
