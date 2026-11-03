<?php

namespace Tests\Feature\Evidencias;

use App\Models\AuditarConsultas;
use App\Models\Caso;
use App\Models\Evidencia;
use App\Models\EvidenciaArchivo;
use App\Models\EvidenciaArticulo;
use App\Models\Rol;
use App\Models\TipoArticulo;
use App\Support\Acceso\CatalogoPermisos;
use App\Support\AccesosConsultados;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Consulta de evidencias (D-041): permiso sólo del administrador, búsqueda de artículos por filtro en el servidor y
 * auditoría de cada búsqueda nueva y de cada detalle abierto.
 */
class ConsultaEvidenciasTest extends TestCase
{
    use RefreshDatabase;

    private const IMEI = '356938035643809';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function tipo(string $grupo): int
    {
        return TipoArticulo::where('grupo', $grupo)->orderBy('id')->firstOrFail()->id;
    }

    /**
     * Dos evidencias: EVD-1 (CUD, un celular con foto y comprobante y un material) y EVD-2 (otra mochila).
     */
    private function registrarEvidencias(): void
    {
        $this->actingAs($this->usuarioConPermisos(['evidencias.crear', 'evidencias.ver', 'evidencias.recojo']));
        $caso = Caso::create(['codigo' => '201102012600756']);

        $this->post(route('evidencias.store'), [
            'codigo' => 'EVD-1', 'id_caso' => $caso->id, 'fecha_hora' => now()->subDay()->format('Y-m-d\TH:i'), 'lugar' => 'zona sur',
            'funcionario_responsable' => 'sgto. perez', 'estado' => 'REGISTRADA',
            'articulos' => [
                [
                    'tipo_articulo_id' => $this->tipo('CELULAR'), 'marca' => 'samsung', 'modelo' => 'a12', 'color' => 'negro', 'imei_1' => self::IMEI,
                    'fotos' => [UploadedFile::fake()->image('cel.jpg', 20, 20)],
                    'comprobantes' => [UploadedFile::fake()->create('factura.pdf', 10, 'application/pdf')],
                ],
                ['tipo_articulo_id' => $this->tipo('MATERIAL'), 'descripcion' => 'cable de cobre', 'cantidad' => 3, 'unidad_medida' => 'kg'],
            ],
        ])->assertSessionHasNoErrors();

        $this->post(route('evidencias.store'), [
            'codigo' => 'EVD-2', 'fecha_hora' => now()->subDay()->format('Y-m-d\TH:i'), 'lugar' => 'centro', 'estado' => 'REGISTRADA',
            'articulos' => [['tipo_articulo_id' => $this->tipo('OTRO'), 'descripcion' => 'mochila negra']],
        ])->assertSessionHasNoErrors();

        // La mochila la recogió su dueña.
        $mochila = EvidenciaArticulo::where('descripcion', 'MOCHILA NEGRA')->sole();
        $this->post(route('evidencias.recojo.store', $mochila), ['fecha' => now()->toDateString(), 'nombre' => 'ana quispe', 'ci' => '7654321'])->assertSessionHas('success');
    }

    /**
     * @return list<int> ids de los artículos encontrados
     */
    private function consultar(array $parametros): array
    {
        return collect($this->getJson(route('consultas.evidencias', $parametros))->assertOk()->json('datos'))->pluck('id')->all();
    }

    public function test_el_permiso_es_solo_del_administrador(): void
    {
        $this->artisan('acceso:sincronizar');
        Permission::where('name', 'consultas.evidencias')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(PermisosSeeder::class);

        foreach (Rol::with('permissions')->get() as $rol) {
            $esperado = in_array($rol->name, [CatalogoPermisos::ROL_SUPERADMIN, CatalogoPermisos::ROL_ADMINISTRADOR], true);
            $this->assertSame($esperado, $rol->permissions->contains('name', 'consultas.evidencias'), "Rol {$rol->name}");
        }
    }

    public function test_sin_permiso_no_consulta(): void
    {
        $this->registrarEvidencias();
        $articulo = EvidenciaArticulo::firstOrFail();
        $this->actingAs($this->usuarioConPermisos(['evidencias.listar']));

        $this->get(route('consultas.evidencias'))->assertForbidden();
        $this->getJson(route('consultas.evidencias', ['filtro' => 'todos', 'search' => 'samsung']))->assertForbidden();
        $this->getJson(route('consultas.evidencias.show', $articulo))->assertForbidden();
    }

    public function test_busca_articulos_por_cada_filtro(): void
    {
        $this->registrarEvidencias();
        $this->actingAs($this->usuarioConPermisos(['consultas.evidencias']));
        $celular = EvidenciaArticulo::where('imei_1', self::IMEI)->sole()->id;
        $cable = EvidenciaArticulo::where('descripcion', 'CABLE DE COBRE')->sole()->id;
        $mochila = EvidenciaArticulo::where('descripcion', 'MOCHILA NEGRA')->sole()->id;

        $this->get(route('consultas.evidencias'))->assertInertia(fn (Assert $p) => $p->component('Consultas/Evidencias')->where('filtros.imei', 'IMEI o número de serie'));

        $this->assertSame([$celular], $this->consultar(['filtro' => 'imei', 'search' => '5643-809']), 'Parte del IMEI, con guiones.');
        $this->assertEqualsCanonicalizing([$celular, $cable], $this->consultar(['filtro' => 'cud', 'search' => '2600756']));
        $this->assertEqualsCanonicalizing([$celular, $cable], $this->consultar(['filtro' => 'codigo', 'search' => 'evd-1']));
        $this->assertSame([$celular], $this->consultar(['filtro' => 'articulo', 'search' => 'samsung negro']), 'Varias palabras.');
        $this->assertSame([$mochila], $this->consultar(['filtro' => 'recojo', 'search' => '7654321']));
        $this->assertEqualsCanonicalizing([$celular, $mochila], $this->consultar(['filtro' => 'todos', 'search' => 'negr']));
        $this->assertSame([$celular], $this->consultar(['filtro' => 'todos', 'search' => 'negr', 'recojo' => 'POR_ENTREGAR']));
        $this->assertSame([$mochila], $this->consultar(['filtro' => 'todos', 'search' => 'negr', 'recojo' => 'RECOGIDO']));

        // Menos de 4 caracteres, un filtro desconocido o un comodín no buscan (ni devuelven todo).
        $this->assertSame([], $this->consultar(['filtro' => 'todos', 'search' => 'neg']));
        $this->assertSame([], $this->consultar(['filtro' => 'otro', 'search' => 'samsung']));
        $this->assertSame([], $this->consultar(['filtro' => 'todos', 'search' => '%%%%']));

        // Una evidencia eliminada no aparece.
        Evidencia::where('codigo', 'EVD-1')->sole()->delete();
        $this->assertSame([], $this->consultar(['filtro' => 'imei', 'search' => self::IMEI]));
    }

    public function test_audita_cada_busqueda_nueva_y_cada_detalle_abierto(): void
    {
        $this->registrarEvidencias();
        $usuario = $this->usuarioConPermisos(['consultas.evidencias']);
        $this->actingAs($usuario);
        $celular = EvidenciaArticulo::where('imei_1', self::IMEI)->sole();
        AuditarConsultas::query()->delete();

        $this->consultar(['filtro' => 'imei', 'search' => '5643809', 'recojo' => 'POR_ENTREGAR', 'nuevo_filtro' => 1, 'identificador' => 'consulta-1']);
        // Pedir la página siguiente de la misma búsqueda no se audita otra vez.
        $this->consultar(['filtro' => 'imei', 'search' => '5643809', 'recojo' => 'POR_ENTREGAR', 'page' => 2, 'identificador' => 'consulta-1']);

        $auditoria = AuditarConsultas::sole();
        $this->assertSame(['consulta_evidencias', $usuario->id, 1, 'consulta-1'], [$auditoria->modulo, (int) $auditoria->user_id, (int) $auditoria->cantidad_resultados, $auditoria->identificador]);
        $this->assertSame(['imei', '5643809', 'POR_ENTREGAR'], [$auditoria->criterios_consulta['tipo_filtro'], $auditoria->criterios_consulta['busqueda'], $auditoria->criterios_consulta['estado_recojo']]);

        // El detalle abierto desde la consulta se suma a ella…
        $this->getJson(route('consultas.evidencias.show', ['articulo' => $celular, 'identificador' => 'consulta-1']))
            ->assertOk()
            ->assertJsonPath('articulo.imei_1', self::IMEI)
            ->assertJsonPath('evidencia.codigo', 'EVD-1')
            ->assertJsonPath('evidencia.caso.codigo', '201102012600756')
            ->assertJsonPath('archivos.ocultos', 1);
        $accesos = $auditoria->fresh()->ids_accedidos;
        $this->assertSame([$celular->id, EvidenciaArticulo::class], [$accesos[0]['id'], $accesos[0]['modulo']]);
        $this->assertStringContainsString('IMEI '.self::IMEI.' — evidencia EVD-1', AccesosConsultados::resolver($accesos)[0]['descripcion']);

        // …y sin consulta, queda como acceso propio.
        $this->getJson(route('consultas.evidencias.show', $celular))->assertOk();
        $this->assertSame(1, AuditarConsultas::where('modulo', 'detalle_articulo_evidencia')->count());
    }

    public function test_quien_consulta_ve_las_fotos_pero_no_los_documentos_internos(): void
    {
        $this->registrarEvidencias();
        $this->actingAs($this->usuarioConPermisos(['consultas.evidencias']));
        $foto = EvidenciaArchivo::where('tipo', 'FOTO_ARTICULO')->sole();
        $comprobante = EvidenciaArchivo::where('tipo', 'COMPROBANTE')->sole();

        $datos = $this->getJson(route('consultas.evidencias', ['filtro' => 'imei', 'search' => self::IMEI]))->json('datos.0');
        $this->assertSame($foto->url, $datos['foto']);

        $this->get(route('evidencias.archivos.show', $foto))->assertOk();
        $this->get(route('evidencias.archivos.show', $comprobante))->assertForbidden();
    }
}
