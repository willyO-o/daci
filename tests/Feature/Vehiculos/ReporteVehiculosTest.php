<?php

namespace Tests\Feature\Vehiculos;

use App\Models\AuditarConsultas;
use App\Models\Cargio;
use App\Models\Caso;
use App\Models\EstacionServicio;
use App\Models\InspeccionTecnica;
use App\Models\Persona;
use App\Models\Vehiculo;
use App\Models\VehiculoCaso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Reporte de vehículos (D-042): columnas de la importación + CUD, vinculaciones por tipo y resumen de carguíos e
 * inspecciones; auditado como exportación.
 */
class ReporteVehiculosTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array<string, string>> filas del CSV por cabecera
     */
    private function leerCsv(string $contenido): array
    {
        $lineas = array_values(array_filter(preg_split('/\r\n|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $contenido)), fn ($l) => $l !== ''));
        $cabeceras = str_getcsv(array_shift($lineas));

        return array_map(fn ($linea) => array_combine($cabeceras, str_getcsv($linea)), $lineas);
    }

    public function test_exporta_vehiculos_con_sus_personas_carguios_e_inspecciones(): void
    {
        $this->actingAs($this->usuarioConPermisos(['reportes.exportar']));
        $caso = Caso::create(['codigo' => '201102012600756']);
        $vehiculo = Vehiculo::create(['placa' => '1234ABC', 'descripcion' => 'VAGONETA BLANCA', 'responsable' => 'SGTO. PEREZ', 'caso_relacionado' => 'CASO 1', 'id_caso' => $caso->id]);
        [$ana, $juan, $luis, $eva] = [
            Persona::factory()->create(['nombres' => 'ANA', 'apellidos' => 'QUISPE', 'ci' => '111']),
            Persona::factory()->create(['nombres' => 'JUAN', 'apellidos' => 'MAMANI', 'ci' => '222']),
            Persona::factory()->create(['nombres' => 'LUIS', 'apellidos' => 'ROJAS', 'ci' => '333']),
            Persona::factory()->create(['nombres' => 'EVA', 'apellidos' => 'CRUZ', 'ci' => null]),
        ];
        VehiculoCaso::create(['vehiculo_id' => $vehiculo->id, 'persona_id' => $ana->id, 'tipo' => 'RUAT']);
        VehiculoCaso::create(['vehiculo_id' => $vehiculo->id, 'persona_id' => $juan->id, 'tipo' => 'ruat']);
        VehiculoCaso::create(['vehiculo_id' => $vehiculo->id, 'persona_id' => $luis->id, 'tipo' => 'ANH']);
        VehiculoCaso::create(['vehiculo_id' => $vehiculo->id, 'persona_id' => $eva->id, 'tipo' => 'PROPIETARIO']);
        $estacion = EstacionServicio::create(['eess' => 'LA CIMA', 'nit' => '1020']);
        Cargio::create(['vehiculo_id' => $vehiculo->id, 'estacion_servicio_id' => $estacion->id, 'producto' => 'GASOLINA', 'fecha_venta' => '2026-02-25 10:20:00']);
        Cargio::create(['vehiculo_id' => $vehiculo->id, 'estacion_servicio_id' => $estacion->id, 'producto' => 'GASOLINA', 'fecha_venta' => '2026-03-01 08:00:00']);
        InspeccionTecnica::create(['vehiculo_id' => $vehiculo->id, 'anio' => '2025']);
        Vehiculo::create(['placa' => '9999ZZZ']);
        Vehiculo::create(['placa' => 'BORRADO'])->delete();

        $this->get(route('reportes.index'))->assertInertia(fn (Assert $p) => $p->where('reportes.4.tipo', 'vehiculos')->where('reportes.4.total', 2));

        $filas = $this->leerCsv($this->get(route('reportes.exportar', ['tipo' => 'vehiculos']))->assertOk()->streamedContent());

        $this->assertCount(2, $filas, 'El vehículo eliminado no se exporta.');
        $this->assertSame(
            ['Nro.', 'PLACA', 'CARACTERISTICAS', 'RESPONSABLE', 'CASO RELACIONADO', 'CUD', 'RUAT', 'CI RUAT', 'BSISA', 'CI BSISA', 'SOAT', 'CI SOAT', 'ANH', 'CI ANH', 'ITB', 'CI ITB', 'OTRAS VINCULACIONES', 'CARGUIOS', 'ULTIMO CARGUIO', 'INSPECCIONES', 'ULTIMA INSPECCION', 'FECHA REGISTRO'],
            array_keys($filas[0]),
        );

        $fila = collect($filas)->firstWhere('PLACA', '1234ABC');
        $this->assertSame(['VAGONETA BLANCA', 'CASO 1', '201102012600756'], [$fila['CARACTERISTICAS'], $fila['CASO RELACIONADO'], $fila['CUD']]);
        $this->assertSame(['ANA QUISPE / JUAN MAMANI', '111 / 222'], [$fila['RUAT'], $fila['CI RUAT']], 'Varias personas del mismo tipo, sin importar mayúsculas.');
        $this->assertSame(['LUIS ROJAS', '333', '', ''], [$fila['ANH'], $fila['CI ANH'], $fila['SOAT'], $fila['CI SOAT']]);
        $this->assertSame('PROPIETARIO: EVA CRUZ', $fila['OTRAS VINCULACIONES']);
        $this->assertSame(['2', '01/03/2026 08:00', '1', '2025'], [$fila['CARGUIOS'], $fila['ULTIMO CARGUIO'], $fila['INSPECCIONES'], $fila['ULTIMA INSPECCION']]);

        $sinDatos = collect($filas)->firstWhere('PLACA', '9999ZZZ');
        $this->assertSame(['0', '', '0', ''], [$sinDatos['CARGUIOS'], $sinDatos['ULTIMO CARGUIO'], $sinDatos['INSPECCIONES'], $sinDatos['ULTIMA INSPECCION']]);

        $auditoria = AuditarConsultas::sole();
        $this->assertSame(['exportar_reporte', ['reporte' => 'vehiculos'], 2], [$auditoria->modulo, $auditoria->criterios_consulta, (int) $auditoria->cantidad_resultados]);
    }

    public function test_sin_permiso_no_exporta(): void
    {
        $this->actingAs($this->usuarioConPermisos(['vehiculos.listar']));

        $this->get(route('reportes.exportar', ['tipo' => 'vehiculos']))->assertForbidden();
    }
}
