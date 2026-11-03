<?php

namespace Tests\Feature\Importar;

use App\Support\LectorTabular;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Detección automática del separador y la codificación de un CSV (el usuario no elige nada).
 */
class LectorTabularTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function muestras(): array
    {
        return [
            'punto y coma con decimales con coma' => ["CODIGO;CANTIDAD;LUGAR\nA;12,5;ZONA SUR\nB;3,25;CENTRO\n", ';'],
            'coma con punto y coma entre comillas' => ["CODIGO,LUGAR,TIPO\nA,\"CALLE 1; ZONA SUR\",MATERIAL\nB,\"X;Y;Z\",OTRO\n", ','],
            'coma con punto y coma sueltos en el texto' => ["CODIGO,DESCRIPCION\nA,CABLE; COBRE\nB,SIN DATOS\n", ','],
            'cabecera con comas entre comillas' => ["\"NOMBRE, APELLIDO\";CI\n\"PEREZ, JUAN\";123\n", ';'],
            'tabulador' => ["CODIGO\tLUGAR\nA\tZONA SUR\n", "\t"],
            'salto de línea entre comillas' => ["A;B\n\"línea 1\nlínea, 2, 3\";X\nC;D\n", ';'],
            'finales de línea de Windows' => ["A,B,C\r\n1,2,3\r\n", ','],
            'una sola columna' => ["CODIGO\nA\nB\n", ','],
            'vacío' => ['', ','],
        ];
    }

    #[DataProvider('muestras')]
    public function test_detecta_el_separador(string $muestra, string $esperado): void
    {
        $this->assertSame($esperado, LectorTabular::detectarDelimitador($muestra));
    }

    public function test_lee_un_csv_de_excel_en_espanol_con_bom_o_windows_1252_y_numera_las_filas(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'csv');

        // Excel en español: `;` y Windows-1252 (la ñ y las tildes no son UTF-8).
        file_put_contents($ruta, mb_convert_encoding("AÑO;DESCRIPCIÓN\n2026;CAÑERÍA\n;\n2025;OTRA\n", 'Windows-1252', 'UTF-8'));
        $hoja = LectorTabular::leer($ruta, 'csv')[0];
        $this->assertSame(['ANO', 'DESCRIPCIÓN'], $hoja['cabeceras']);
        $this->assertSame('CAÑERÍA', $hoja['filas'][0]['DESCRIPCIÓN']);
        $this->assertSame([2, 4], $hoja['numeros'], 'La fila vacía no se importa pero cuenta para el número de fila.');
        $this->assertSame(';', $hoja['separador']);

        // UTF-8 con BOM: la primera cabecera no arrastra el BOM.
        file_put_contents($ruta, "\xEF\xBB\xBFCODIGO,LUGAR\nA,ZONA SUR\n");
        $hoja = LectorTabular::leer($ruta, 'csv')[0];
        $this->assertSame(['CODIGO', 'LUGAR'], $hoja['cabeceras']);
        $this->assertSame(',', $hoja['separador']);

        unlink($ruta);
    }
}
