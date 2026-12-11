<?php

namespace Tests\Feature\Telefonos;

use App\Models\Imei;
use App\Models\Persona;
use App\Models\Telefono;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TelefonosImeisTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_numero_celular_no_se_repite(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.crear']));
        Telefono::create(['numero_celular' => '71234567']);

        $this->post(route('telefonos.store'), ['numero_celular' => '71234567'])
            ->assertSessionHasErrors(['numero_celular' => 'Este número ya está registrado.']);
    }

    public function test_un_numero_escrito_con_otro_formato_cuenta_como_repetido(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.crear']));
        Telefono::create(['numero_celular' => '71234567']);

        $this->post(route('telefonos.store'), ['numero_celular' => '+591 7123-4567'])
            ->assertSessionHasErrors(['numero_celular' => 'Este número ya está registrado como 71234567.']);
        $this->post(route('telefonos.store'), ['numero_celular' => '7123 4568'])->assertSessionHasNoErrors();

        $this->assertSame(2, Telefono::count());
    }

    public function test_el_numero_de_un_telefono_eliminado_no_se_vuelve_a_registrar(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.crear']));
        Telefono::create(['numero_celular' => '71234567'])->delete();

        $this->post(route('telefonos.store'), ['numero_celular' => '71234567'])
            ->assertSessionHasErrors(['numero_celular' => 'Este número ya está registrado en un teléfono eliminado (71234567).']);

        $this->assertSame(1, Telefono::withTrashed()->count());
    }

    public function test_editar_sin_cambiar_el_numero_no_choca_con_repetidos_antiguos(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.editar']));
        $antiguo = Telefono::create(['numero_celular' => '70000010']);
        Telefono::create(['numero_celular' => '70000010']);
        $otro = Telefono::create(['numero_celular' => '70000011']);

        $this->put(route('telefonos.update', $antiguo), ['numero_celular' => '7000-0010', 'empresa' => 'ENTEL'])->assertSessionHasNoErrors();
        $this->put(route('telefonos.update', $otro), ['numero_celular' => '70000010'])
            ->assertSessionHasErrors(['numero_celular' => 'Este número ya está registrado como 7000-0010.']);

        $this->assertSame('ENTEL', $antiguo->fresh()->empresa);
        $this->assertSame('70000011', $otro->fresh()->numero_celular);
    }

    public function test_elimina_varios_telefonos_seleccionados(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.eliminar']));
        $uno = Telefono::create(['numero_celular' => '70000020']);
        $dos = Telefono::create(['numero_celular' => '7000 0020']);
        $queda = Telefono::create(['numero_celular' => '70000021']);

        $this->post(route('telefonos.destroy-many'), ['ids' => [$uno->id, $dos->id]])
            ->assertSessionHas('success', 'Se eliminaron 2 teléfonos.');

        $this->assertSoftDeleted($uno);
        $this->assertSoftDeleted($dos);
        $this->assertNotSoftDeleted($queda);
    }

    public function test_eliminar_varios_no_hace_nada_si_alguno_ya_fue_eliminado_o_falta_permiso(): void
    {
        $vigente = Telefono::create(['numero_celular' => '70000020']);
        $eliminado = Telefono::create(['numero_celular' => '70000021']);
        $eliminado->delete();

        $this->actingAs($this->usuarioConPermisos(['telefonos.listar']))
            ->post(route('telefonos.destroy-many'), ['ids' => [$vigente->id]])
            ->assertForbidden();

        $this->actingAs($this->usuarioConPermisos(['telefonos.eliminar']))
            ->post(route('telefonos.destroy-many'), ['ids' => [$vigente->id, $eliminado->id]])
            ->assertSessionHasErrors('ids.1');

        $this->assertNotSoftDeleted($vigente);
    }

    public function test_buscar_por_numero_encuentra_el_mismo_numero_escrito_distinto(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.listar']));
        Telefono::create(['numero_celular' => '71234567']);
        Telefono::create(['numero_celular' => '7123 4567']);
        Telefono::create(['numero_celular' => '70000001']);

        $this->get(route('telefonos.index', ['filtro' => 'numero', 'search' => '71234567']))
            ->assertInertia(fn (Assert $pagina) => $pagina->where('telefonos.total', 2));
    }

    public function test_busca_telefonos_por_imei(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.listar']));
        $conImei = Telefono::create(['numero_celular' => '70000001']);
        Telefono::create(['numero_celular' => '70000002']);
        Imei::create(['imei' => '356938035643809'])->telefonos()->attach($conImei);

        $this->get(route('telefonos.index', ['search' => '3569380', 'filtro' => 'imei']))
            ->assertInertia(fn (Assert $pagina) => $pagina->where('telefonos.total', 1)->where('telefonos.data.0.numero_celular', '70000001'));
    }

    public function test_vincular_persona_exige_permiso_de_editar(): void
    {
        $this->actingAs($this->usuarioConPermisos(['telefonos.listar']));
        $telefono = Telefono::create(['numero_celular' => '70000003']);
        $persona = Persona::factory()->create();

        $this->post(route('telefonos.vincular-persona', $telefono), ['persona_id' => $persona->id])->assertForbidden();
        $this->assertNull($telefono->fresh()->persona_id);
    }

    public function test_un_imei_se_vincula_a_varios_telefonos(): void
    {
        $this->actingAs($this->usuarioConPermisos(['imeis.crear']));
        $uno = Telefono::create(['numero_celular' => '70000004']);
        $dos = Telefono::create(['numero_celular' => '70000005']);

        $this->post(route('imeis.store'), ['imei' => '490154203237518', 'telefono_id' => [$uno->id, $dos->id]])
            ->assertSessionHas('success', 'IMEI registrado correctamente.');

        $this->assertEqualsCanonicalizing([$uno->id, $dos->id], Imei::where('imei', '490154203237518')->firstOrFail()->telefonos->pluck('id')->all());
    }

    public function test_el_buscador_de_telefonos_esta_acotado(): void
    {
        $this->actingAs($this->usuarioConPermisos(['imeis.crear']));
        foreach (range(1, 35) as $indice) {
            Telefono::create(['numero_celular' => '7100'.str_pad((string) $indice, 4, '0', STR_PAD_LEFT)]);
        }

        $this->getJson(route('imeis.telefonos-search', ['q' => '7100']))->assertOk()->assertJsonCount(30);
    }
}
