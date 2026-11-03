<?php

namespace App\Support;

use DateTimeInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Helper\EncodingHelper;
use OpenSpout\Reader\CSV\Options as OpcionesCsv;
use OpenSpout\Reader\CSV\Reader as LectorCsv;
use OpenSpout\Reader\XLSX\Options as OpcionesXlsx;
use OpenSpout\Reader\XLSX\Reader as LectorXlsx;

/**
 * Lee un CSV o un Excel (XLSX) de importación y devuelve sus filas como arreglos asociativos por cabecera, con las
 * mismas reglas que el sistema anterior:
 *  - la primera fila son las cabeceras, normalizadas (`HOJA DE RUTA O MEMORANDUM` → `HOJA_DE_RUTA_O_MEMORANDUM`,
 *    `MONTO BS.` → `MONTO_BS`, `AÑO` → `ANO`);
 *  - en un CSV se detectan solos el separador (`;`, `,`, tabulador o `|`) y la codificación (UTF-8, o Windows-1252
 *    como guarda Excel en español): el usuario no elige nada ({@see self::detectarDelimitador()});
 *  - las filas vacías se saltan y la lectura se detiene tras 20 vacías seguidas;
 *  - las fechas de Excel llegan como texto `Y-m-d H:i:s`.
 * A diferencia del anterior, una fila con menos celdas que cabeceras se completa con vacíos en lugar de fallar.
 */
class LectorTabular
{
    private const FILAS_VACIAS_PARA_CORTAR = 20;

    /** Candidatos a separador, en orden de preferencia ante un empate exacto. */
    private const SEPARADORES = [';', ',', "\t", '|'];

    private const BYTES_MUESTRA = 65536;

    private const LINEAS_MUESTRA = 50;

    /**
     * Cada hoja trae `numeros`: el número de fila del archivo de cada elemento de `filas` (para avisar errores en la
     * fila que el usuario ve en Excel) y, en un CSV, el `separador` detectado.
     *
     * @return list<array{cabeceras: list<string>, filas: list<array<string, mixed>>, numeros: list<int>, separador?: string}>
     */
    public static function leer(string $ruta, string $extension, bool $todasLasHojas = false): array
    {
        $esCsv = strtolower($extension) === 'csv';
        $separador = null;

        if ($esCsv) {
            $muestra = self::muestra($ruta);
            $opciones = new OpcionesCsv;
            $opciones->FIELD_DELIMITER = $separador = self::detectarDelimitador($muestra);
            $opciones->ENCODING = mb_check_encoding($muestra, 'UTF-8') ? EncodingHelper::ENCODING_UTF8 : 'Windows-1252';
            // Las vacías se saltan aquí (no en el lector), para conocer el número real de cada fila.
            $opciones->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $lector = new LectorCsv($opciones);
        } else {
            $opciones = new OpcionesXlsx;
            $opciones->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $lector = new LectorXlsx($opciones);
        }

        // Una fecha de Excel no tiene zona horaria, pero OpenSpout la arma desde 1899-12-30 en la zona por defecto, y en
        // America/La_Paz de 1899 regía la hora local antigua (−4:32:36): las horas saldrían corridas 32 minutos.
        $zonaHoraria = date_default_timezone_get();
        if (! $esCsv) {
            date_default_timezone_set('UTC');
        }

        $lector->open($ruta);
        $hojas = [];

        try {
            foreach ($lector->getSheetIterator() as $hoja) {
                $hojas[] = self::leerHoja($hoja->getRowIterator()) + ($separador === null ? [] : ['separador' => $separador]);

                if ($esCsv || ! $todasLasHojas) {
                    break;
                }
            }
        } finally {
            $lector->close();
            date_default_timezone_set($zonaHoraria);
        }

        return $hojas;
    }

    /**
     * Normalización de cabeceras del sistema anterior (`convertirCabeceras`). Quita además un BOM suelto.
     */
    public static function normalizarCabecera(mixed $celda): string
    {
        $texto = str_replace("\u{FEFF}", '', (string) $celda);

        return str_replace([' ', '.', 'Ñ'], ['_', '', 'N'], (string) convertirMayusculas(eliminarEspaciosMultiples($texto)));
    }

    /**
     * Separador de un CSV a partir de sus primeras líneas (`$muestra`). Cuenta cada candidato FUERA de las comillas (el
     * `;` de `"calle 1; zona sur"` no cuenta) y elige el que aparece en la cabecera y se repite igual en el resto de las
     * filas; a igual constancia, el que da más columnas. Así un CSV con `;` y decimales con coma (`12,5`) se lee con
     * `;`, y uno con `,` y textos con `;` sueltos, con `,`. Sin ningún candidato (una sola columna), `,`.
     */
    public static function detectarDelimitador(string $muestra): string
    {
        $registros = self::registrosSinComillas($muestra);

        if ($registros === []) {
            return ',';
        }

        $cabecera = array_shift($registros);
        $mejor = null;

        foreach (self::SEPARADORES as $candidato) {
            $columnas = substr_count($cabecera, $candidato);

            if ($columnas === 0) {
                continue;
            }

            $iguales = count(array_filter($registros, fn (string $registro) => substr_count($registro, $candidato) === $columnas));
            $puntaje = [$registros === [] ? 1.0 : $iguales / count($registros), $columnas];

            if ($mejor === null || $puntaje > $mejor['puntaje']) {
                $mejor = ['separador' => $candidato, 'puntaje' => $puntaje];
            }
        }

        return $mejor['separador'] ?? ',';
    }

    /**
     * @param  iterable<int, Row>  $filas
     * @return array{cabeceras: list<string>, filas: list<array<string, mixed>>, numeros: list<int>}
     */
    private static function leerHoja(iterable $filas): array
    {
        $cabeceras = [];
        $datos = [];
        $numeros = [];
        $numero = 0;
        $vaciasSeguidas = 0;

        foreach ($filas as $fila) {
            $numero++;
            $celdas = array_map(self::valor(...), $fila->toArray());
            $vacia = array_filter($celdas, fn ($celda) => $celda !== null && trim((string) $celda) !== '') === [];

            // La cabecera es la primera fila con algo escrito.
            if ($cabeceras === []) {
                if (! $vacia) {
                    $cabeceras = array_map(self::normalizarCabecera(...), $celdas);
                }

                continue;
            }

            if ($vacia) {
                if (++$vaciasSeguidas > self::FILAS_VACIAS_PARA_CORTAR) {
                    break;
                }

                continue;
            }

            $vaciasSeguidas = 0;
            $celdas = array_slice(array_pad($celdas, count($cabeceras), null), 0, count($cabeceras));
            $datos[] = array_combine($cabeceras, $celdas);
            $numeros[] = $numero;
        }

        return ['cabeceras' => $cabeceras, 'filas' => $datos, 'numeros' => $numeros];
    }

    private static function valor(mixed $celda): mixed
    {
        if ($celda instanceof DateTimeInterface) {
            return $celda->format('Y-m-d H:i:s');
        }

        return is_string($celda) ? trim($celda) : $celda;
    }

    /**
     * Primeros bytes del archivo, sin el BOM y cortados en el último salto de línea (la última línea de una muestra
     * cortada puede estar incompleta y partir una letra de varios bytes, lo que haría creer que no es UTF-8).
     */
    private static function muestra(string $ruta): string
    {
        $archivo = @fopen($ruta, 'rb');

        if (! $archivo) {
            return '';
        }

        $muestra = (string) fread($archivo, self::BYTES_MUESTRA);
        $cortada = strlen($muestra) === self::BYTES_MUESTRA && ! feof($archivo) && fgetc($archivo) !== false;
        fclose($archivo);

        if (str_starts_with($muestra, EncodingHelper::BOM_UTF8)) {
            $muestra = substr($muestra, strlen(EncodingHelper::BOM_UTF8));
        }

        $ultimoSalto = max((int) strrpos($muestra, "\n"), (int) strrpos($muestra, "\r"));

        return $cortada && $ultimoSalto > 0 ? substr($muestra, 0, $ultimoSalto) : $muestra;
    }

    /**
     * Las líneas lógicas de la muestra (un salto de línea entre comillas no corta la fila), sin el texto entre comillas
     * y sin las vacías.
     *
     * @return list<string>
     */
    private static function registrosSinComillas(string $muestra): array
    {
        $registros = [];
        $actual = '';
        $entreComillas = false;
        $largo = strlen($muestra);

        for ($i = 0; $i < $largo && count($registros) < self::LINEAS_MUESTRA; $i++) {
            $caracter = $muestra[$i];

            if ($caracter === '"') {
                // `""` dentro de comillas es una comilla escrita: cambia dos veces y queda igual.
                $entreComillas = ! $entreComillas;
            } elseif ($entreComillas) {
                continue;
            } elseif ($caracter === "\n" || $caracter === "\r") {
                if (trim($actual) !== '') {
                    $registros[] = $actual;
                }
                $actual = '';
            } else {
                $actual .= $caracter;
            }
        }

        if (trim($actual) !== '' && count($registros) < self::LINEAS_MUESTRA) {
            $registros[] = $actual;
        }

        return $registros;
    }
}
