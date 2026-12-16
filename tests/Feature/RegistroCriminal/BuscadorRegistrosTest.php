<?php

namespace Tests\Feature\RegistroCriminal;

use App\Models\Division;
use App\Models\FaltaContravencion;
use App\Models\Pais;
use App\Models\Persona;
use App\Models\RegistroCriminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * «Filtrar por» de Registro Criminal y Faltas y Contravenciones (`BuscadorRegistros`): filtros nuevos (texto, opción,
 * rango de edad) y la regla de la consulta (filtro conocido y valor completo).
 */
class BuscadorRegistrosTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $this->division = Division::create(['division' => 'DIVISION ROBOS']);
    }

    /**
     * @param  array<string, mixed>  $registro
     * @param  array<string, mixed>  $persona
     */
    private function registro(array $registro = [], array $persona = []): RegistroCriminal
    {
        return RegistroCriminal::create([
            'fecha_registro' => '2026-01-10',
            'id_persona' => Persona::factory()->create($persona)->id,
            'id_division' => $this->division->id,
            ...$registro,
        ]);
    }

    private function consultar(string $filtro, string $search): TestResponse
    {
        return $this->getJson(route('consultas.registro-criminal', ['filtro' => $filtro, 'search' => $search]));
    }

    /**
     * @param  list<int>  $ids
     */
    private function assertEncontrados(TestResponse $respuesta, array $ids): void
    {
        $respuesta->assertOk();
        $this->assertEqualsCanonicalizing($ids, array_column($respuesta->json('datos'), 'id'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function camposDeTextoDelRegistro(): array
    {
        return [
            'modus operandi' => ['modus_operandi', 'LANCERO EN MINIBUSES'],
            'zonas de operación' => ['zonas_opera', 'CEJA DE EL ALTO'],
            'características particulares' => ['caracteristicas_particulares', 'TATUAJE EN EL BRAZO'],
            'especialidad' => ['especialidad', 'MONRRERO'],
            'rasgos' => ['rasgos', 'CICATRIZ EN LA CEJA'],
        ];
    }

    #[DataProvider('camposDeTextoDelRegistro')]
    public function test_busca_por_una_parte_de_los_campos_de_texto_del_registro(string $campo, string $valor): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        $buscado = $this->registro([$campo => $valor]);
        $this->registro([$campo => 'OTRO DATO DISTINTO']);

        $this->assertEncontrados($this->consultar($campo, mb_substr($valor, 3, 9)), [$buscado->id]);
    }

    public function test_conyuge_y_domicilio_se_buscan_en_el_registro_y_en_la_persona(): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        $enRegistro = $this->registro(['nombre_conyuge' => 'ROSA QUISPE']);
        $enPersona = $this->registro([], ['nombre_conyuge' => 'ROSA QUISPE']);
        $this->registro(['nombre_conyuge' => 'ANA LOPEZ']);

        $this->assertEncontrados($this->consultar('conyuge', 'ROSA QUISPE'), [$enRegistro->id, $enPersona->id]);
    }

    public function test_padre_o_madre_busca_en_los_dos_y_padre_solo_en_el_padre(): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        $porPadre = $this->registro([], ['padre' => 'JUAN CONDORI']);
        $porMadre = $this->registro([], ['madre' => 'MARIA CONDORI']);
        $this->registro([], ['padre' => 'LUIS PEREZ', 'madre' => 'ELSA PEREZ']);

        $this->assertEncontrados($this->consultar('padres', 'CONDORI'), [$porPadre->id, $porMadre->id]);
        $this->assertEncontrados($this->consultar('padre', 'CONDORI'), [$porPadre->id]);
    }

    public function test_nacionalidad_division_y_genero_buscan_el_valor_exacto_de_la_lista(): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        $peru = Pais::create(['pais' => 'Perú', 'gentilicio' => 'peruano/a']);
        $bolivia = Pais::create(['pais' => 'Bolivia', 'gentilicio' => 'boliviano/a']);
        $peruano = $this->registro([], ['id_pais' => $peru->id, 'genero' => 'FEMENINO']);
        $boliviano = $this->registro([], ['id_pais' => $bolivia->id, 'genero' => 'MASCULINO']);
        $deOtraDivision = $this->registro(['id_division' => Division::create(['division' => 'DIVISION HOMICIDIOS'])->id], ['id_pais' => $bolivia->id, 'genero' => 'MASCULINO']);

        $this->assertEncontrados($this->consultar('nacionalidad', 'Perú'), [$peruano->id]);
        $this->assertEncontrados($this->consultar('genero', 'MASCULINO'), [$boliviano->id, $deOtraDivision->id]);
        $this->assertEncontrados($this->consultar('division', 'DIVISION HOMICIDIOS'), [$deOtraDivision->id]);
    }

    public function test_edad_por_rango_usa_la_fecha_de_nacimiento_y_sin_ella_la_edad_aproximada(): void
    {
        $this->travelTo('2026-06-15');
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        $cumpleTreintaHoy = $this->registro([], ['fecha_nacimiento' => '1996-06-15']);
        $cumpleTreintaYUnoManana = $this->registro([], ['fecha_nacimiento' => '1995-06-16']);
        $treintaYUno = $this->registro([], ['fecha_nacimiento' => '1995-06-15']);
        $diecisiete = $this->registro([], ['fecha_nacimiento' => '2008-06-16']);
        $aproximada = $this->registro(['edad_aproximada' => '25 AÑOS'], ['fecha_nacimiento' => null]);
        $this->registro(['edad_aproximada' => 'NO SE SABE'], ['fecha_nacimiento' => null]);
        // La fecha de nacimiento manda sobre la edad aproximada del registro.
        $nacidoEn1960 = $this->registro(['edad_aproximada' => '25'], ['fecha_nacimiento' => '1960-01-01']);

        $this->assertEncontrados($this->consultar('edad', '18-30'), [$cumpleTreintaHoy->id, $cumpleTreintaYUnoManana->id, $aproximada->id]);
        $this->assertEncontrados($this->consultar('edad', '30-18'), [$cumpleTreintaHoy->id, $cumpleTreintaYUnoManana->id, $aproximada->id]);
        $this->assertEncontrados($this->consultar('edad', '31-'), [$treintaYUno->id, $nacidoEn1960->id]);
        $this->assertEncontrados($this->consultar('edad', '-17'), [$diecisiete->id]);
    }

    public function test_los_filtros_anteriores_siguen_funcionando(): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        $buscado = $this->registro(['alias' => 'EL ZORRO', 'hijos' => 'CARLOS Y ANA'], ['ci' => '4455667', 'fecha_nacimiento' => '1990-03-21']);
        $this->registro(['alias' => 'EL PUMA'], ['ci' => '9988776']);

        $this->assertEncontrados($this->consultar('ci', '4455667'), [$buscado->id]);
        $this->assertEncontrados($this->consultar('alias', 'ZORRO'), [$buscado->id]);
        $this->assertEncontrados($this->consultar('hijos', 'CARLOS'), [$buscado->id]);
        $this->assertEncontrados($this->consultar('nacimiento', '21-03-1990'), [$buscado->id]);
    }

    public function test_la_consulta_exige_filtro_conocido_y_valor_completo(): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        $registro = $this->registro(['modus_operandi' => 'LANCERO', 'alias' => 'EL ZORRO']);

        // Texto con menos de 4 caracteres, un filtro que no existe, un rango o una fecha que no lo son: sin resultados.
        $this->consultar('modus_operandi', 'LAN')->assertJsonPath('total', 0);
        $this->consultar('inventado', 'ZORRO')->assertJsonPath('total', 0);
        $this->consultar('edad', 'treinta')->assertJsonPath('total', 0);
        $this->consultar('nacimiento', '31-02-1990')->assertJsonPath('total', 0);
        // Un número de registro sirve aunque tenga menos de 4 cifras.
        $this->assertEncontrados($this->consultar('nro_registro', (string) $registro->nro_registro), [$registro->id]);
    }

    public function test_el_listado_aplica_los_filtros_nuevos(): void
    {
        $this->actingAs($this->usuarioConPermisos(['registro_criminal.listar']));
        $buscado = $this->registro(['zonas_opera' => 'MUNAYPATA']);
        $this->registro(['zonas_opera' => 'VILLA FATIMA']);

        $this->assertEncontrados($this->getJson(route('registro-criminal.index', ['filtro' => 'zonas_opera', 'search' => 'MUNAY'])), [$buscado->id]);
    }

    public function test_faltas_y_contravenciones_usa_los_mismos_filtros_sobre_su_tabla(): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.faltas_contravenciones']));
        $this->registro(['modus_operandi' => 'LANCERO']);
        $falta = FaltaContravencion::create([
            'fecha_registro' => '2026-01-10',
            'id_persona' => Persona::factory()->create()->id,
            'id_division' => $this->division->id,
            'modus_operandi' => 'LANCERO',
        ]);

        $this->assertEncontrados(
            $this->getJson(route('consultas.faltas-contravenciones', ['filtro' => 'modus_operandi', 'search' => 'LANCERO'])),
            [$falta->id],
        );
    }

    public function test_las_pantallas_reciben_los_filtros_con_sus_opciones(): void
    {
        $this->actingAs($this->usuarioConPermisos(['consultas.registro_criminal']));
        Pais::create(['pais' => 'Bolivia', 'gentilicio' => 'boliviano/a']);

        $this->get(route('consultas.registro-criminal'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Consultas/RegistroCriminal')
                ->where('filtrosBusqueda.0.grupo', 'Persona')
                ->where('filtrosBusqueda', fn ($grupos) => collect($grupos)->flatMap(fn ($g) => $g['filtros'])
                    ->firstWhere('valor', 'nacionalidad')['opciones'] === [['valor' => 'Bolivia', 'etiqueta' => 'Bolivia']]));
    }
}
