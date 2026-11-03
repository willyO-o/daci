<?php

namespace Tests\Feature\Evidencias;

use App\Models\Caso;
use App\Models\Division;
use App\Models\Evidencia;
use App\Models\EvidenciaArticulo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Importación masiva de evidencias (D-040): una fila por artículo, agrupadas por código; separador automático; «todo o
 * nada» con los errores por fila; sin duplicar una evidencia ya importada.
 */
class ImportacionEvidenciasTest extends TestCase
{
    use RefreshDatabase;

    private const CABECERA = ['CODIGO', 'CUD', 'FECHA', 'HORA', 'LUGAR', 'DIVISION', 'FUNCIONARIO RESPONSABLE', 'N° DE ACTA', 'TIPO', 'DESCRIPCION', 'MARCA', 'MODELO', 'IMEI 1', 'CANTIDAD', 'UNIDAD MEDIDA', 'ESTADO FISICO'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->usuarioConPermisos(['importar.evidencias']));
    }

    /**
     * @param  list<list<string>>  $filas
     */
    private function csv(array $filas, string $separador = ';'): UploadedFile
    {
        $salida = fopen('php://temp', 'w+');
        foreach ([self::CABECERA, ...$filas] as $fila) {
            fputcsv($salida, $fila, $separador);
        }
        rewind($salida);

        return UploadedFile::fake()->createWithContent('evidencias.csv', stream_get_contents($salida));
    }

    private function importar(UploadedFile $archivo)
    {
        return $this->postJson(route('evidencias.importar.store'), ['archivo' => $archivo]);
    }

    /**
     * @return list<list<string>>
     */
    private function filasValidas(): array
    {
        $fecha = now()->subDays(2)->format('d/m/Y');

        return [
            ['EVD-1', '201102012600756', $fecha, '14:30', 'zona sur, calle 21', 'propiedades', 'sgto. perez', 'A-15', 'telefono celular', '', 'samsung', 'a12', '35-693803-564380-9', '', '', 'bueno'],
            ['EVD-1', '', '', '', '', '', '', '', 'Material', 'cable de cobre', '', '', '', '12,5', 'kg', ''],
            ['EVD-2', '', $fecha, '', 'centro', '', '', '', 'OTRO', 'mochila "negra"; con cierre', '', '', '', '', '', ''],
        ];
    }

    public function test_importa_evidencias_agrupando_los_articulos_por_codigo(): void
    {
        Division::create(['division' => 'PROPIEDADES']);

        $this->importar($this->csv($this->filasValidas()))
            ->assertOk()
            ->assertJsonPath('importadas', 3)
            ->assertJsonPath('success', 'Se importaron 2 evidencia(s) con 3 artículo(s).')
            ->assertJsonPath('avisos.0', 'Separador detectado: punto y coma (;).');

        $evidencia = Evidencia::where('codigo', 'EVD-1')->with('articulos', 'caso', 'division')->sole();
        $this->assertSame(['ZONA SUR, CALLE 21', 'SGTO. PEREZ', 'A-15', 'PROPIEDADES', '201102012600756'], [$evidencia->lugar, $evidencia->funcionario_responsable, $evidencia->numero_acta, $evidencia->division->division, $evidencia->caso->codigo]);
        $this->assertSame(now()->subDays(2)->format('Y-m-d').' 14:30', $evidencia->fecha_hora->format('Y-m-d H:i'));

        [$celular, $material] = $evidencia->articulos->sortBy('id')->values()->all();
        $this->assertSame(['356938035643809', 'SAMSUNG', 'BUENO', 'NO_PUBLICAR'], [$celular->imei_1, $celular->marca, $celular->estado_fisico, $celular->estado_publicacion]);
        $this->assertSame(['CABLE DE COBRE', '12.50', 'KG'], [$material->descripcion, $material->cantidad, $material->unidad_medida]);

        $otra = Evidencia::where('codigo', 'EVD-2')->with('articulos')->sole();
        $this->assertSame('', $otra->funcionario_responsable);
        $this->assertSame('MOCHILA "NEGRA"; CON CIERRE', $otra->articulos->sole()->descripcion);
    }

    public function test_el_mismo_archivo_con_comas_se_lee_igual(): void
    {
        Division::create(['division' => 'PROPIEDADES']);

        $this->importar($this->csv($this->filasValidas(), ','))
            ->assertOk()
            ->assertJsonPath('importadas', 3)
            ->assertJsonPath('avisos.0', 'Separador detectado: coma (,).');

        $this->assertSame('12.50', EvidenciaArticulo::where('unidad_medida', 'KG')->sole()->cantidad, 'El «12,5» entre comillas no corta la fila.');
    }

    public function test_una_fila_con_error_no_importa_nada_y_avisa_cada_fila(): void
    {
        $fecha = now()->subDay()->format('d/m/Y');
        $archivo = $this->csv([
            ['E1', '', $fecha, '', 'CENTRO', '', '', '', 'OTRO', 'MOCHILA', '', '', '', '', '', ''],
            ['E2', '', now()->addDays(3)->format('d/m/Y'), '', 'CENTRO', '', '', '', 'TELÉFONO CELULAR', '', '', '', '123', '', '', ''],
            ['', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
            ['E3', '', '31/02/2026', '', '', '', '', '', 'NAVE ESPACIAL', '', '', '', '', '', '', ''],
            ['E4', '', $fecha, '', 'CENTRO', 'NO EXISTE', '', '', 'MATERIAL', '', 'MARCA X', '', '', 'diez', '', 'NUEVO'],
            ['E5', '', $fecha, '', 'CENTRO', '', '', '', 'TELÉFONO CELULAR', '', '', '', '3,56938E+14', '', '', ''],
        ]);

        $respuesta = $this->importar($archivo)->assertUnprocessable()->assertJsonPath('importadas', 0);

        $errores = collect($respuesta->json('errores'))->keyBy('fila');
        $this->assertSame([3, 5, 6, 7], $errores->keys()->all(), 'La fila vacía (4) cuenta para el número de fila.');
        $this->assertStringContainsString('posterior a este momento', $errores[3]['error']);
        $this->assertStringContainsString('IMEI 1 debe tener entre 14 y 16 dígitos', $errores[3]['error']);
        $this->assertStringContainsString('FECHA no válida', $errores[5]['error']);
        $this->assertStringContainsString('Falta el LUGAR', $errores[5]['error']);
        $this->assertStringContainsString('«NAVE ESPACIAL» no existe', $errores[5]['error']);
        $this->assertStringContainsString('DIVISIÓN «NO EXISTE»', $errores[6]['error']);
        $this->assertStringContainsString('no usa MARCA', $errores[6]['error']);
        $this->assertStringContainsString('CANTIDAD no es un número', $errores[6]['error']);
        $this->assertStringContainsString('ESTADO FÍSICO', $errores[6]['error']);
        $this->assertStringContainsString('Falta la DESCRIPCIÓN', $errores[6]['error']);
        $this->assertStringContainsString('notación científica', $errores[7]['error']);

        $this->assertSame(0, Evidencia::count(), 'La fila E1 era correcta, pero no se guarda nada.');
    }

    public function test_no_duplica_una_evidencia_ya_importada_ni_mezcla_datos_de_la_misma_evidencia(): void
    {
        $fecha = now()->subDay()->format('d/m/Y');
        $filas = [['E1', '', $fecha, '10:00', 'CENTRO', '', '', '', 'OTRO', 'MOCHILA', '', '', '', '', '', '']];

        $this->importar($this->csv($filas))->assertOk();
        $this->importar($this->csv($filas))->assertUnprocessable()->assertJsonPath('errores.0.error', 'Ya existe una evidencia con el código E1.');

        // Sin código: la misma fecha, hora y lugar ya registrados.
        $filas[0][0] = '';
        $this->importar($this->csv($filas))->assertUnprocessable()->assertJsonPath('errores.0.fila', 2);

        // Dos filas del mismo código con otro lugar, y un IMEI repetido en el archivo.
        $this->importar($this->csv([
            ['E9', '', $fecha, '', 'CENTRO', '', '', '', 'TELÉFONO CELULAR', '', '', '', '356938035643809', '', '', ''],
            ['E9', '', '', '', 'ZONA SUR', '', '', '', 'TELÉFONO CELULAR', '', '', '', '356938035643809', '', '', ''],
        ]))->assertUnprocessable()
            ->assertJsonPath('errores.0.fila', 3)
            ->assertJsonPath('errores.0.error', fn (string $error) => str_contains($error, 'ya está en la fila 2') && str_contains($error, 'otro dato en: LUGAR'));

        $this->assertSame(1, Evidencia::count());
    }

    public function test_sin_columnas_obligatorias_o_sin_permiso_no_importa(): void
    {
        $archivo = UploadedFile::fake()->createWithContent('e.csv', "CODIGO;MARCA\nE1;SAMSUNG\n");
        $this->importar($archivo)->assertUnprocessable()->assertJsonValidationErrors(['archivo' => 'Faltan columnas obligatorias: FECHA, LUGAR, TIPO']);

        $this->actingAs($this->usuarioConPermisos(['evidencias.crear']));
        $this->importar($this->csv($this->filasValidas()))->assertForbidden();
        $this->get(route('evidencias.importar.index'))->assertForbidden();
        $this->assertSame(0, Evidencia::count());
    }

    public function test_la_plantilla_descargada_se_importa_tal_cual(): void
    {
        $plantilla = $this->get(route('evidencias.importar.plantilla'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFCODIGO;CUD;FECHA", $plantilla);

        $this->importar(UploadedFile::fake()->createWithContent('plantilla_evidencias.csv', $plantilla))
            ->assertOk()
            ->assertJsonPath('success', 'Se importaron 1 evidencia(s) con 2 artículo(s).');
    }

    public function test_importa_un_excel_con_fechas_e_imei_como_numeros(): void
    {
        // Se escribe en UTC, como Excel (sin zona horaria): el escritor de OpenSpout tiene el mismo desfase que el lector.
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $fecha = now()->subDay()->format('Y-m-d');
        $zona = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $escritor = new Writer;
        $escritor->openToFile($ruta);
        $escritor->addRow(Row::fromValues(['CÓDIGO', 'Fecha y hora', 'Lugar', 'Tipo de artículo', 'IMEI']));
        $escritor->addRow(Row::fromValues(['X-1', new \DateTimeImmutable("{$fecha} 08:15:00"), 'Centro', 'Teléfono celular', 356938035643809]));
        $escritor->close();
        date_default_timezone_set($zona);

        $this->importar(new UploadedFile($ruta, 'evidencias.xlsx', null, null, true))->assertOk()->assertJsonPath('importadas', 1);

        $evidencia = Evidencia::with('articulos')->sole();
        $this->assertSame("{$fecha} 08:15", $evidencia->fecha_hora->format('Y-m-d H:i'));
        $this->assertSame('356938035643809', $evidencia->articulos->sole()->imei_1);
        $this->assertSame(0, Caso::count());
        @unlink($ruta);
    }
}
