<?php

namespace Tests\Feature\Telefonos;

use App\Models\Imei;
use App\Models\Persona;
use App\Models\Telefono;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TelefonosRepetidosTest extends TestCase
{
    use RefreshDatabase;

    private function telefono(string $numero, string $caso, array $datos = []): Telefono
    {
        return Telefono::create(['numero_celular' => $numero, 'caso' => $caso, ...$datos]);
    }

    /**
     * @return array<string, mixed>
     */
    private function valores(Telefono $telefono, array $cambios = []): array
    {
        return [
            'numero_celular' => $telefono->numero_celular,
            'persona_caso' => null, 'empresa' => null, 'respuesta_requerimiento' => null, 'persona_id' => null,
            'informacion' => null, 'callapp' => null, 'truecall' => null, 'uninet' => null,
            ...$cambios,
        ];
    }

    public function test_clasifica_los_repetidos_aunque_el_numero_este_escrito_distinto(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.unir']));
        // Copias: sólo se completan entre sí.
        $this->telefono('71234567', 'CASO A', ['empresa' => 'ENTEL']);
        $this->telefono('7123 4567', 'caso a ', ['callapp' => 'JUAN']);
        // Mismo caso, datos distintos.
        $this->telefono('70000001', 'CASO B', ['persona_caso' => 'RESPUESTA IMEI']);
        $this->telefono('70000001', 'CASO B', ['persona_caso' => 'RECIBE CREDITO']);
        // Mismo número en dos casos.
        $this->telefono('70000002', 'CASO C');
        $this->telefono('70000002', 'CASO D');

        $this->get(route('telefonos.repetidos.index'))
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('Telefonos/Repetidos')
                ->where('totales.sin_conflicto', ['grupos' => 1, 'repetidos' => 2])
                ->where('totales.con_conflicto', ['grupos' => 1, 'repetidos' => 2])
                ->where('totales.varios_casos', ['grupos' => 1, 'repetidos' => 2])
                ->where('grupos.data.0.numero', '71234567'));

        $this->get(route('telefonos.repetidos.index', ['tipo' => 'con_conflicto']))
            ->assertInertia(fn (Assert $pagina) => $pagina->where('grupos.total', 1)->where('grupos.data.0.campos_en_conflicto', 1));

        $this->get(route('telefonos.repetidos.index', ['tipo' => 'varios_casos', 'search' => '7000-0002']))
            ->assertInertia(fn (Assert $pagina) => $pagina->where('grupos.total', 1)->where('grupos.data.0.casos', ['CASO C', 'CASO D']));
    }

    public function test_el_detalle_compara_los_registros_del_mismo_caso(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.unir']));
        $antigua = $this->telefono('70000001', 'CASO B', ['persona_caso' => 'RESPUESTA IMEI']);
        $nueva = $this->telefono('70000001', 'CASO B', ['persona_caso' => 'RECIBE CREDITO', 'empresa' => 'TIGO']);
        $this->telefono('70000001', 'OTRO CASO');

        $this->getJson(route('telefonos.repetidos.show', $nueva))
            ->assertOk()
            ->assertJsonPath('registros.*.id', [$antigua->id, $nueva->id])
            ->assertJsonPath('conflictos', ['persona_caso'])
            ->assertJsonPath('valores.persona_caso', 'RESPUESTA IMEI')
            ->assertJsonPath('valores.empresa', 'TIGO');
    }

    public function test_une_un_grupo_con_los_valores_elegidos_y_pasa_los_imei(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.unir']));
        $persona = Persona::factory()->create();
        $antigua = $this->telefono('70000001', 'CASO B', ['persona_caso' => 'RESPUESTA IMEI']);
        $nueva = $this->telefono('7000-0001', 'CASO B', ['persona_caso' => 'RECIBE CREDITO', 'persona_id' => $persona->id]);
        $compartido = Imei::create(['imei' => '356938035643809']);
        $antigua->imeis()->attach($compartido);
        $nueva->imeis()->attach([$compartido->id, Imei::create(['imei' => '490154203237518'])->id]);

        $this->post(route('telefonos.repetidos.unir', $antigua), [
            'registros' => [$nueva->id, $antigua->id],
            ...$this->valores($antigua, ['persona_caso' => 'RECIBE CREDITO DE 72558706', 'persona_id' => $persona->id]),
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Se unieron 2 registros repetidos en el teléfono 70000001.');

        $antigua->refresh();
        $this->assertSame('RECIBE CREDITO DE 72558706', $antigua->persona_caso);
        $this->assertSame($persona->id, $antigua->persona_id);
        $this->assertEqualsCanonicalizing(['356938035643809', '490154203237518'], $antigua->imeis()->pluck('imei')->all());
        $this->assertSoftDeleted($nueva);
    }

    public function test_no_une_si_el_grupo_cambio_o_los_valores_no_son_del_grupo(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.unir']));
        $antigua = $this->telefono('70000001', 'CASO B', ['persona_caso' => 'A']);
        $nueva = $this->telefono('70000001', 'CASO B', ['persona_caso' => 'B']);
        $ajena = Persona::factory()->create();

        $this->post(route('telefonos.repetidos.unir', $antigua), ['registros' => [$antigua->id, $nueva->id], ...$this->valores($antigua, ['numero_celular' => '79999999', 'persona_id' => $ajena->id])])
            ->assertSessionHasErrors(['numero_celular', 'persona_id']);

        // Llegó otro registro al grupo después de abrirlo: hay que volver a revisarlo.
        $this->telefono('70000001', 'CASO B');
        $this->post(route('telefonos.repetidos.unir', $antigua), ['registros' => [$antigua->id, $nueva->id], ...$this->valores($antigua)])
            ->assertSessionHas('error', 'El grupo cambió mientras lo revisaba: vuelva a abrirlo.');

        $this->assertSame(3, Telefono::count());
        $this->assertSame('A', $antigua->fresh()->persona_caso);
    }

    public function test_unir_todas_une_solo_las_copias_sin_conflicto(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.unir']));
        $copia = $this->telefono('71234567', 'CASO A', ['empresa' => 'ENTEL']);
        $this->telefono('71234567', 'CASO A', ['callapp' => 'JUAN']);
        $this->telefono('71234567', 'CASO A');
        $this->telefono('70000001', 'CASO B', ['persona_caso' => 'A']);
        $this->telefono('70000001', 'CASO B', ['persona_caso' => 'B']);
        $this->telefono('70000002', 'CASO C');
        $this->telefono('70000002', 'CASO D');

        $this->post(route('telefonos.repetidos.unir-sin-conflicto'))
            ->assertSessionHas('success', 'Se unieron 1 grupos (2 repetidos eliminados de forma recuperable).');

        $copia->refresh();
        $this->assertSame(['ENTEL', 'JUAN'], [$copia->empresa, $copia->callapp]);
        $this->assertSame(1, Telefono::where('numero_celular', '71234567')->count());
        $this->assertSame(2, Telefono::where('numero_celular', '70000001')->count());
        $this->assertSame(2, Telefono::where('numero_celular', '70000002')->count());
    }

    public function test_el_mismo_numero_en_otro_caso_no_se_une(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.unir']));
        $uno = $this->telefono('70000002', 'CASO C');
        $otro = $this->telefono('70000002', 'CASO D');

        $this->post(route('telefonos.repetidos.unir', $uno), ['registros' => [$uno->id, $otro->id], ...$this->valores($uno)])
            ->assertSessionHas('error', 'Este número ya no está repetido en este caso.');

        $this->assertSame(2, Telefono::count());
    }

    public function test_exige_el_permiso_de_unir(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.listar', 'telefonos.editar']));
        $telefono = $this->telefono('70000001', 'CASO B');

        $this->get(route('telefonos.repetidos.index'))->assertForbidden();
        $this->getJson(route('telefonos.repetidos.show', $telefono))->assertForbidden();
        $this->post(route('telefonos.repetidos.unir-sin-conflicto'))->assertForbidden();
    }
}
