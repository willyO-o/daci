<?php

namespace Tests\Feature\RegistroCriminal;

use App\Models\AuditarConsultas;
use App\Models\Division;
use App\Models\Persona;
use App\Models\RegistroCriminal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Reconocimiento por fotografía: galería filtrada con «Filtrar por» + sexo, edad y «sólo con fotografía», y la
 * constancia del reconocimiento en la Auditoría de consultas.
 */
class ReconocimientoFotograficoTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $this->division = Division::create(['division' => 'DIVISION ROBOS']);
    }

    private function usuario(): User
    {
        return $this->usuarioConPermisos(['registro_criminal.reconocimiento']);
    }

    /**
     * @param  array<string, mixed>  $registro
     * @param  array<string, mixed>  $persona
     * @param  list<string>  $fotos  tipos de foto (FRONTAL, LATERAL)
     */
    private function registro(array $registro = [], array $persona = [], array $fotos = ['FRONTAL', 'LATERAL']): RegistroCriminal
    {
        $creado = RegistroCriminal::create([
            'fecha_registro' => '2026-01-10',
            'id_persona' => Persona::factory()->create($persona)->id,
            'id_division' => $this->division->id,
            ...$registro,
        ]);

        foreach ($fotos as $tipo) {
            $creado->fotos()->create(['tipo' => $tipo, 'ruta_archivo' => 'registro-criminal/'.strtolower($tipo).'_'.$creado->id.'.webp', 'id_usuario' => auth()->id()]);
        }

        return $creado;
    }

    /**
     * @param  array<string, mixed>  $parametros
     */
    private function buscar(array $parametros = []): TestResponse
    {
        return $this->getJson(route('registro-criminal.reconocimiento', $parametros));
    }

    /**
     * @param  list<int>  $ids
     */
    private function assertEncontrados(TestResponse $respuesta, array $ids): void
    {
        $respuesta->assertOk();
        $this->assertEqualsCanonicalizing($ids, array_column($respuesta->json('datos'), 'id'));
    }

    public function test_la_pantalla_carga_con_los_filtros_y_pide_su_permiso(): void
    {
        $this->actingAs($this->usuario())
            ->get(route('registro-criminal.reconocimiento'))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('RegistroCriminal/Reconocimiento')
                ->has('filtrosBusqueda', 3)
                ->where('tamanos', [5, 10, 20]));

        $this->actingAs($this->usuarioConPermisos(['registro_criminal.listar']))
            ->get(route('registro-criminal.reconocimiento'))
            ->assertForbidden();
    }

    public function test_por_defecto_solo_muestra_registros_con_fotografia(): void
    {
        $this->actingAs($this->usuario());
        $conFoto = $this->registro(fotos: ['LATERAL']);
        $sinFoto = $this->registro(fotos: []);

        $this->assertEncontrados($this->buscar(), [$conFoto->id]);
        $this->assertEncontrados($this->buscar(['con_fotos' => 0]), [$conFoto->id, $sinFoto->id]);
    }

    public function test_combina_filtrar_por_con_sexo_y_rango_de_edad(): void
    {
        $this->actingAs($this->usuario());
        $this->travelTo('2026-06-15');
        $buscado = $this->registro(['modus_operandi' => 'LANCERO EN MINIBUSES'], ['genero' => 'MASCULINO', 'fecha_nacimiento' => '1996-01-01']);
        $this->registro(['modus_operandi' => 'LANCERO EN MINIBUSES'], ['genero' => 'FEMENINO', 'fecha_nacimiento' => '1996-01-01']);
        $this->registro(['modus_operandi' => 'LANCERO EN MINIBUSES'], ['genero' => 'MASCULINO', 'fecha_nacimiento' => '1960-01-01']);
        $this->registro(['modus_operandi' => 'CUENTERO'], ['genero' => 'MASCULINO', 'fecha_nacimiento' => '1996-01-01']);

        $this->assertEncontrados($this->buscar([
            'filtro' => 'modus_operandi',
            'search' => 'LANCERO',
            'genero' => 'MASCULINO',
            'edad' => '26-35',
        ]), [$buscado->id]);
    }

    public function test_cada_fila_trae_sus_dos_fotos_y_todos_los_delitos_de_la_persona(): void
    {
        $this->actingAs($this->usuario());
        $registro = $this->registro(['especialidad' => 'ROBO AGRAVADO']);
        RegistroCriminal::create([
            'fecha_registro' => '2025-03-01', 'id_persona' => $registro->id_persona, 'id_division' => $this->division->id, 'especialidad' => 'HURTO',
        ]);

        $fila = collect($this->buscar()->assertOk()->json('datos'))->firstWhere('id', $registro->id);

        $this->assertSame("registro-criminal/frontal_{$registro->id}.webp", $fila['foto_frente']);
        $this->assertSame("registro-criminal/lateral_{$registro->id}.webp", $fila['foto_perfil']);
        $this->assertEqualsCanonicalizing(['ROBO AGRAVADO', 'HURTO'], $fila['delitos']);
    }

    public function test_pagina_con_el_tamano_elegido(): void
    {
        $this->actingAs($this->usuario());
        foreach (range(1, 6) as $ignorado) {
            $this->registro();
        }

        $this->buscar(['por_pagina' => 5, 'page' => 2])
            ->assertOk()
            ->assertJsonPath('total', 6)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('from', 6)
            ->assertJsonCount(1, 'datos');

        $this->buscar(['por_pagina' => 500])->assertUnprocessable()->assertJsonValidationErrors('por_pagina');
    }

    public function test_rechaza_un_rango_de_edad_o_un_sexo_invalidos(): void
    {
        $this->actingAs($this->usuario());

        $this->buscar(['edad' => 'veinte'])->assertUnprocessable()->assertJsonValidationErrors('edad');
        $this->buscar(['genero' => 'OTRO'])->assertUnprocessable()->assertJsonValidationErrors('genero');
    }

    public function test_audita_solo_la_busqueda_nueva_con_sus_criterios(): void
    {
        $this->actingAs($this->usuario());
        $this->registro(['alias' => 'EL ZURDO'], ['genero' => 'MASCULINO']);

        $this->buscar(['filtro' => 'alias', 'search' => 'ZURDO', 'genero' => 'MASCULINO', 'edad' => '18-', 'nuevo_filtro' => 1, 'identificador' => 'rf-1'])->assertOk();
        $this->buscar(['filtro' => 'alias', 'search' => 'ZURDO', 'genero' => 'MASCULINO', 'edad' => '18-', 'page' => 2, 'identificador' => 'rf-1'])->assertOk();

        $auditoria = AuditarConsultas::where('modulo', 'reconocimiento_fotografico')->sole();
        $this->assertSame('rf-1', $auditoria->identificador);
        $this->assertSame('alias', $auditoria->criterios_consulta['tipo_filtro']);
        $this->assertSame('ZURDO', $auditoria->criterios_consulta['busqueda']);
        $this->assertSame('MASCULINO', $auditoria->criterios_consulta['genero']);
        $this->assertSame('18-', $auditoria->criterios_consulta['edad']);
        $this->assertSame('Sí', $auditoria->criterios_consulta['solo_con_fotos']);
    }

    public function test_registra_el_reconocimiento_en_la_auditoria(): void
    {
        $usuario = $this->usuario();
        $this->actingAs($usuario);
        $registro = $this->registro(persona: ['nombres' => 'JUAN CARLOS', 'apellidos' => 'MAMANI QUISPE', 'ci' => '6327481']);

        $this->postJson(route('registro-criminal.reconocimiento.registrar', $registro), [
            'reconocido_por' => 'MARIA LOPEZ',
            'cud' => 'LPZ-123/2026',
            'observaciones' => 'Lo reconoce sin dudar por la cicatriz.',
            'identificador' => 'rf-1',
        ])
            ->assertOk();

        $constancia = AuditarConsultas::where('modulo', 'reconocimiento_registrado')->sole();
        $this->assertSame($usuario->id, $constancia->user_id);
        $this->assertNull($constancia->identificador);
        $this->assertSame($registro->id, $constancia->ids_accedidos[0]['id']);
        $this->assertSame([
            'registro' => 'RegistroCriminal',
            'id' => $registro->id,
            'nro_registro' => $registro->nro_registro,
            'persona' => 'JUAN CARLOS MAMANI QUISPE',
            'ci' => '6327481',
            'reconocido_por' => 'MARIA LOPEZ',
            'cud' => 'LPZ-123/2026',
            'observaciones' => 'Lo reconoce sin dudar por la cicatriz.',
            'consulta' => 'rf-1',
        ], $constancia->criterios_consulta);
    }

    public function test_registrar_un_reconocimiento_pide_el_permiso_y_valida_los_datos(): void
    {
        $this->actingAs($this->usuario());
        $registro = $this->registro();

        $this->actingAs($this->usuarioConPermisos(['registro_criminal.ver']))
            ->postJson(route('registro-criminal.reconocimiento.registrar', $registro))
            ->assertForbidden();

        $this->actingAs($this->usuario())
            ->postJson(route('registro-criminal.reconocimiento.registrar', $registro), ['observaciones' => str_repeat('A', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('observaciones');

        $this->assertSame(0, AuditarConsultas::where('modulo', 'reconocimiento_registrado')->count());
    }
}
