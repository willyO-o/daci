<?php

namespace App\Support\Evidencias;

use App\Models\Caso;
use App\Models\Division;
use App\Models\Evidencia;
use App\Models\TipoArticulo;
use App\Support\Casos\MigradorCasos;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Importación masiva de evidencias (D-040) desde una hoja ya leída por `LectorTabular`: UNA FILA POR ARTÍCULO; las
 * filas con el mismo CÓDIGO (o, sin código, el mismo N.° de acta y fecha, o la misma fecha, lugar, CUD y funcionario)
 * forman una sola evidencia.
 *
 * Es «todo o nada»: primero se revisan TODAS las filas y, si alguna tiene un error, no se guarda nada y se devuelven
 * todos los errores con su número de fila (el usuario corrige el archivo y lo vuelve a subir sin duplicar). Si todo
 * está bien, cada evidencia se guarda con `GuardadoEvidencia` (las mismas reglas que el formulario) en una sola
 * transacción. Los datos que el formulario vaciaría en silencio (un IMEI en un MATERIAL) aquí son un error, para no
 * perder lo que el usuario escribió.
 */
final class ImportacionEvidencias
{
    public const MAX_FILAS = 3000;

    public const MAX_ERRORES = 300;

    /**
     * Columna => cabeceras aceptadas (comparadas sin tildes, signos ni espacios: «N.° de acta» = `N_DE_ACTA`).
     *
     * @var array<string, list<string>>
     */
    public const COLUMNAS = [
        'codigo' => ['CODIGO', 'CODIGO_INTERNO', 'CODIGO_EVIDENCIA'],
        'cud' => ['CUD', 'CASO', 'CUD_CASO', 'CODIGO_CASO'],
        'fecha' => ['FECHA', 'FECHA_HORA', 'FECHA_Y_HORA', 'FECHA_PROCEDIMIENTO', 'FECHA_DEL_PROCEDIMIENTO'],
        'hora' => ['HORA'],
        'lugar' => ['LUGAR'],
        'detalle_lugar' => ['DETALLE_LUGAR', 'DETALLE_DEL_LUGAR'],
        'division' => ['DIVISION', 'UNIDAD_DIVISION', 'UNIDAD_O_DIVISION'],
        'funcionario' => ['FUNCIONARIO_RESPONSABLE', 'FUNCIONARIO', 'RESPONSABLE'],
        'numero_acta' => ['NUMERO_ACTA', 'NUMERO_DE_ACTA', 'NRO_ACTA', 'NRO_DE_ACTA', 'N_ACTA', 'N_DE_ACTA', 'ACTA'],
        'observaciones_evidencia' => ['OBSERVACIONES_EVIDENCIA', 'OBSERVACIONES_PROCEDIMIENTO', 'OBSERVACIONES_DEL_PROCEDIMIENTO'],
        'tipo' => ['TIPO', 'TIPO_ARTICULO', 'TIPO_DE_ARTICULO'],
        'descripcion' => ['DESCRIPCION'],
        'marca' => ['MARCA'],
        'modelo' => ['MODELO'],
        'color' => ['COLOR'],
        'imei_1' => ['IMEI_1', 'IMEI1', 'IMEI'],
        'imei_2' => ['IMEI_2', 'IMEI2'],
        'numero_serie' => ['NUMERO_SERIE', 'NUMERO_DE_SERIE', 'NRO_SERIE', 'NRO_DE_SERIE', 'N_SERIE', 'N_DE_SERIE', 'SERIE'],
        'cantidad' => ['CANTIDAD'],
        'unidad_medida' => ['UNIDAD_MEDIDA', 'UNIDAD_DE_MEDIDA', 'UNIDAD'],
        'estado_fisico' => ['ESTADO_FISICO'],
        'observaciones' => ['OBSERVACIONES', 'OBSERVACIONES_ARTICULO', 'OBSERVACIONES_DEL_ARTICULO'],
    ];

    public const OBLIGATORIAS = ['fecha', 'lugar', 'tipo'];

    /** Datos de la evidencia que deben coincidir en todas las filas de la misma evidencia. */
    private const DE_LA_EVIDENCIA = ['codigo', 'cud', 'fecha', 'lugar', 'detalle_lugar', 'division', 'funcionario', 'numero_acta', 'observaciones_evidencia'];

    /** Largos máximos (los del formulario). */
    private const LARGOS = [
        'codigo' => 50, 'lugar' => 255, 'detalle_lugar' => 2000, 'funcionario' => 200, 'numero_acta' => 100,
        'observaciones_evidencia' => 5000, 'descripcion' => 500, 'marca' => 100, 'modelo' => 100, 'color' => 50,
        'numero_serie' => 100, 'unidad_medida' => 30, 'observaciones' => 2000, 'cud' => 255,
    ];

    /** Nombre de cada columna en los mensajes. */
    private const ETIQUETAS = [
        'codigo' => 'CÓDIGO', 'cud' => 'CUD', 'fecha' => 'FECHA', 'hora' => 'HORA', 'lugar' => 'LUGAR',
        'detalle_lugar' => 'DETALLE LUGAR', 'division' => 'DIVISIÓN', 'funcionario' => 'FUNCIONARIO RESPONSABLE',
        'numero_acta' => 'N.° DE ACTA', 'observaciones_evidencia' => 'OBSERVACIONES EVIDENCIA', 'tipo' => 'TIPO',
        'descripcion' => 'DESCRIPCIÓN', 'marca' => 'MARCA', 'modelo' => 'MODELO', 'color' => 'COLOR', 'imei_1' => 'IMEI 1',
        'imei_2' => 'IMEI 2', 'numero_serie' => 'N.° DE SERIE', 'cantidad' => 'CANTIDAD', 'unidad_medida' => 'UNIDAD',
        'estado_fisico' => 'ESTADO FÍSICO', 'observaciones' => 'OBSERVACIONES',
    ];

    /** @var array<string, int> tipo (clave sin tildes) => id */
    private array $tipos = [];

    /** @var array<int, string> id del tipo => grupo */
    private array $grupos = [];

    /** @var array<string, int> división (clave sin tildes) => id */
    private array $divisiones = [];

    public function __construct(private readonly GuardadoEvidencia $guardado) {}

    /**
     * @param  array{cabeceras: list<string>, filas: list<array<string, mixed>>, numeros?: list<int>}  $hoja
     * @return array{evidencias: int, articulos: int, errores: list<array{fila: int, nombre: string, error: string}>, ignoradas: list<string>, filas_con_error: int}
     *                                                                                                                                                               (`errores`, como mucho MAX_ERRORES; `filas_con_error`, todas)
     *
     * @throws ValidationException si al archivo le faltan columnas o tiene demasiadas filas (nada se revisa)
     */
    public function importar(array $hoja): array
    {
        [$mapa, $ignoradas] = $this->mapearCabeceras($hoja['cabeceras']);
        $filas = $hoja['filas'];

        if ($filas === []) {
            throw ValidationException::withMessages(['archivo' => 'El archivo no tiene filas con datos debajo de la cabecera.']);
        }
        if (count($filas) > self::MAX_FILAS) {
            throw ValidationException::withMessages(['archivo' => 'El archivo tiene '.count($filas).' filas: se pueden importar hasta '.self::MAX_FILAS.' por vez. Divídalo en varios archivos.']);
        }

        $this->cargarCatalogos();

        $grupos = [];
        /** @var array<int, array{nombre: string, mensajes: list<string>}> fila => sus errores */
        $errores = [];
        $anotar = function (int $fila, string $nombre, array $mensajes) use (&$errores) {
            if ($mensajes !== []) {
                $errores[$fila] ??= ['nombre' => $nombre, 'mensajes' => []];
                array_push($errores[$fila]['mensajes'], ...$mensajes);
            }
        };
        $imeis = [];

        foreach ($filas as $indice => $celdas) {
            $numero = $hoja['numeros'][$indice] ?? $indice + 2;
            $valores = [];
            foreach ($mapa as $columna => $cabecera) {
                $valores[$columna] = $celdas[$cabecera] ?? null;
            }

            $mensajes = [];
            $fila = $this->leerFila($valores, $mensajes);
            $evidencia = $fila['evidencia'];

            // Un IMEI repetido dentro del mismo archivo es casi siempre un error de copia.
            foreach (['imei_1', 'imei_2'] as $campo) {
                $imei = $fila['articulo'][$campo];
                if ($imei !== null) {
                    if (isset($imeis[$imei])) {
                        $mensajes[] = "El IMEI {$imei} ya está en la fila {$imeis[$imei]}.";
                    } else {
                        $imeis[$imei] = $numero;
                    }
                }
            }

            // Sin código, la fecha y el lugar de la fila deciden a qué evidencia pertenece: son obligatorios en cada
            // fila. Con código basta con que los tenga una de sus filas (se revisa al final).
            $sinClave = $evidencia['codigo'] === null && $fila['fecha_invalida'];
            if ($evidencia['codigo'] === null) {
                foreach (['fecha' => 'Falta la FECHA.', 'lugar' => 'Falta el LUGAR.'] as $campo => $falta) {
                    if ($evidencia[$campo] === null && ! ($campo === 'fecha' && $fila['fecha_invalida'])) {
                        $mensajes[] = $falta;
                        $sinClave = true;
                    }
                }
            }

            if (! $sinClave) {
                $clave = $this->claveDeEvidencia($evidencia);

                if (! isset($grupos[$clave])) {
                    $grupos[$clave] = ['fila' => $numero, 'nombre' => $this->nombreFila($valores), 'evidencia' => $evidencia, 'articulos' => [], 'fecha_invalida' => false];
                    $conflicto = [];
                } else {
                    $conflicto = $this->compararConLaEvidencia($evidencia, $grupos[$clave]);
                    $mensajes = [...$mensajes, ...$conflicto];
                }

                if ($conflicto === []) {
                    // Un dato de la evidencia que sólo trae esta fila (las anteriores lo dejaron vacío) se conserva.
                    foreach (self::DE_LA_EVIDENCIA as $campo) {
                        $grupos[$clave]['evidencia'][$campo] ??= $evidencia[$campo];
                    }
                }
                $grupos[$clave]['fecha_invalida'] = $grupos[$clave]['fecha_invalida'] || $fila['fecha_invalida'];

                if ($mensajes === []) {
                    $grupos[$clave]['articulos'][] = $fila['articulo'];
                }
            }

            $anotar($numero, $this->nombreFila($valores), $mensajes);
        }

        // Datos obligatorios de cada evidencia con código (sumando todas sus filas).
        foreach ($grupos as $grupo) {
            $faltan = array_filter([
                $grupo['evidencia']['fecha'] === null && ! $grupo['fecha_invalida'] ? 'la FECHA' : null,
                $grupo['evidencia']['lugar'] === null ? 'el LUGAR' : null,
            ]);
            if ($faltan !== []) {
                $anotar($grupo['fila'], $grupo['nombre'], ['Falta '.implode(' y ', $faltan).' de la evidencia '.$grupo['evidencia']['codigo'].' (ninguna de sus filas lo tiene).']);
            }
        }

        if ($errores === []) {
            foreach ($this->revisarContraLaBase($grupos) as $error) {
                $anotar($error['fila'], $error['nombre'], [$error['error']]);
            }
        }

        if ($errores !== []) {
            ksort($errores);
            $lista = [];
            foreach (array_slice($errores, 0, self::MAX_ERRORES, true) as $numero => $error) {
                $lista[] = ['fila' => $numero, 'nombre' => $error['nombre'], 'error' => implode(' ', $error['mensajes'])];
            }

            return ['evidencias' => 0, 'articulos' => 0, 'errores' => $lista, 'ignoradas' => $ignoradas, 'filas_con_error' => count($errores)];
        }

        $articulos = DB::transaction(function () use ($grupos) {
            $total = 0;
            foreach ($grupos as $grupo) {
                $this->guardado->guardar($this->datosParaGuardar($grupo), []);
                $total += count($grupo['articulos']);
            }

            return $total;
        });

        return ['evidencias' => count($grupos), 'articulos' => $articulos, 'errores' => [], 'ignoradas' => $ignoradas, 'filas_con_error' => 0];
    }

    /**
     * Columnas reconocidas para la pantalla (nombre sugerido de cada una).
     *
     * @return list<string>
     */
    public static function cabecerasSugeridas(): array
    {
        return array_values(array_intersect_key(self::ETIQUETAS, self::COLUMNAS));
    }

    /**
     * Comparación de nombres sin mayúsculas, tildes, signos ni espacios dobles: «Teléfono  celular» = `TELEFONO_CELULAR`.
     */
    public static function clave(mixed $texto): string
    {
        $limpio = Str::upper(Str::ascii(str_replace(['°', 'º'], '', (string) $texto)));

        return trim((string) preg_replace('/[^A-Z0-9]+/', '_', $limpio), '_');
    }

    /**
     * @param  list<string>  $cabeceras
     * @return array{0: array<string, string>, 1: list<string>} columna => cabecera del archivo, y las no reconocidas
     */
    private function mapearCabeceras(array $cabeceras): array
    {
        $alias = [];
        foreach (self::COLUMNAS as $columna => $nombres) {
            foreach ($nombres as $nombre) {
                $alias[$nombre] = $columna;
            }
        }

        $mapa = [];
        $ignoradas = [];
        foreach ($cabeceras as $cabecera) {
            $columna = $alias[self::clave($cabecera)] ?? null;

            if ($columna === null || isset($mapa[$columna])) {
                if (trim($cabecera) !== '') {
                    $ignoradas[] = $cabecera;
                }

                continue;
            }
            $mapa[$columna] = $cabecera;
        }

        $faltan = array_diff(self::OBLIGATORIAS, array_keys($mapa));
        if ($faltan !== []) {
            $nombres = implode(', ', array_map(fn ($c) => self::ETIQUETAS[$c], $faltan));
            $leidas = $cabeceras === [] ? 'ninguna' : implode(', ', array_filter($cabeceras));

            throw ValidationException::withMessages(['archivo' => "Faltan columnas obligatorias: {$nombres}. Columnas encontradas en el archivo: {$leidas}. Use la plantilla."]);
        }

        return [$mapa, $ignoradas];
    }

    private function cargarCatalogos(): void
    {
        foreach (TipoArticulo::query()->where('estado', 'ACTIVO')->get(['id', 'nombre', 'grupo']) as $tipo) {
            $this->tipos[self::clave($tipo->nombre)] = $tipo->id;
            $this->grupos[$tipo->id] = $tipo->grupo;
        }

        foreach (Division::query()->get(['id', 'division']) as $division) {
            $this->divisiones[self::clave($division->division)] ??= $division->id;
        }
    }

    /**
     * Valida y normaliza una fila. Los errores se agregan a `$mensajes`.
     *
     * @param  array<string, mixed>  $valores
     * @param  list<string>  $mensajes
     * @return array{evidencia: array<string, mixed>, articulo: array<string, mixed>, fecha_invalida: bool}
     */
    private function leerFila(array $valores, array &$mensajes): array
    {
        $texto = fn (string $columna) => $this->texto($valores[$columna] ?? null);

        foreach (self::LARGOS as $columna => $largo) {
            $valor = $texto($columna);
            if ($valor !== null && mb_strlen($valor) > $largo) {
                $mensajes[] = self::ETIQUETAS[$columna]." tiene más de {$largo} caracteres.";
            }
        }

        // ---- Evidencia
        // La falta de FECHA o LUGAR se revisa en `importar()`: con código, puede venir en otra fila de la evidencia.
        $fecha = $this->fechaHora($valores['fecha'] ?? null, $valores['hora'] ?? null);
        $fechaInvalida = $fecha === false;
        if ($fechaInvalida) {
            $mensajes[] = 'FECHA no válida: use dd/mm/aaaa (y la hora hh:mm, si la tiene).';
            $fecha = null;
        } elseif ($fecha?->isFuture()) {
            $mensajes[] = 'La FECHA no puede ser posterior a este momento.';
        }

        $cud = $texto('cud');
        if ($cud !== null && MigradorCasos::normalizar($cud) === null) {
            $mensajes[] = "El CUD «{$cud}» no es válido.";
        }

        $idDivision = null;
        if (($division = $texto('division')) !== null) {
            $idDivision = $this->divisiones[self::clave($division)] ?? null;
            if ($idDivision === null) {
                $mensajes[] = "La DIVISIÓN «{$division}» no existe: escríbala como figura en el sistema.";
            }
        }

        $evidencia = [
            'codigo' => $this->mayuscula($texto('codigo')),
            'cud' => $cud === null ? null : MigradorCasos::normalizar($cud),
            'fecha' => $fecha?->format('Y-m-d H:i'),
            'lugar' => $this->mayuscula($texto('lugar')),
            'detalle_lugar' => $texto('detalle_lugar'),
            'division' => $idDivision,
            'funcionario' => $this->mayuscula($texto('funcionario')),
            'numero_acta' => $this->mayuscula($texto('numero_acta')),
            'observaciones_evidencia' => $texto('observaciones_evidencia'),
        ];

        // ---- Artículo
        $idTipo = null;
        $grupo = null;
        if (($tipo = $texto('tipo')) === null) {
            $mensajes[] = 'Falta el TIPO de artículo.';
        } else {
            $idTipo = $this->tipos[self::clave($tipo)] ?? null;
            $grupo = $this->grupos[$idTipo] ?? null;
            if ($idTipo === null) {
                $mensajes[] = "El TIPO «{$tipo}» no existe o está inactivo (vea «Tipos de Artículo»).";
            }
        }

        $articulo = [
            'tipo_articulo_id' => $idTipo,
            'descripcion' => $this->mayuscula($texto('descripcion')),
            'marca' => $this->mayuscula($texto('marca')),
            'modelo' => $this->mayuscula($texto('modelo')),
            'color' => $this->mayuscula($texto('color')),
            'imei_1' => $this->imei($valores['imei_1'] ?? null, 'IMEI 1', $mensajes),
            'imei_2' => $this->imei($valores['imei_2'] ?? null, 'IMEI 2', $mensajes),
            'numero_serie' => $this->mayuscula($texto('numero_serie')),
            'cantidad' => $this->cantidad($valores['cantidad'] ?? null, $mensajes),
            'unidad_medida' => $this->mayuscula($texto('unidad_medida')),
            'estado_fisico' => $this->mayuscula($texto('estado_fisico')),
            'observaciones' => $texto('observaciones'),
        ];

        if ($articulo['imei_1'] !== null && $articulo['imei_1'] === $articulo['imei_2']) {
            $mensajes[] = 'El IMEI 2 no puede ser igual al IMEI 1.';
        }
        if ($articulo['estado_fisico'] !== null && ! in_array($articulo['estado_fisico'], ReglasEvidencia::ESTADOS_FISICOS, true)) {
            $mensajes[] = 'ESTADO FÍSICO debe ser '.implode(', ', ReglasEvidencia::ESTADOS_FISICOS).'.';
        }

        if ($grupo !== null) {
            $propios = ReglasEvidencia::GRUPOS[$grupo]['campos'] ?? [];
            // La cantidad 1 es el valor por omisión: no cuenta como dato escrito de más.
            $sobran = array_filter(
                ReglasEvidencia::CAMPOS_DE_GRUPO,
                fn ($campo) => ! in_array($campo, $propios, true) && $articulo[$campo] !== null && ! ($campo === 'cantidad' && (float) $articulo[$campo] === 1.0),
            );
            if ($sobran !== []) {
                $mensajes[] = "El tipo «{$tipo}» no usa ".implode(', ', array_map(fn ($c) => self::ETIQUETAS[$c], $sobran)).': deje esas celdas vacías o cambie el tipo.';
            }
            if (in_array($grupo, ReglasEvidencia::DESCRIPCION_OBLIGATORIA, true) && $articulo['descripcion'] === null) {
                $mensajes[] = "Falta la DESCRIPCIÓN (obligatoria para «{$tipo}»).";
            }
        }

        return ['evidencia' => $evidencia, 'articulo' => $articulo, 'fecha_invalida' => $fechaInvalida];
    }

    /**
     * Las filas de una misma evidencia: el código, o el acta y la fecha, o la fecha, el lugar, el CUD y el funcionario.
     *
     * @param  array<string, mixed>  $evidencia
     */
    private function claveDeEvidencia(array $evidencia): string
    {
        if ($evidencia['codigo'] !== null) {
            return 'C|'.self::clave($evidencia['codigo']);
        }
        if ($evidencia['numero_acta'] !== null) {
            return 'A|'.self::clave($evidencia['numero_acta']).'|'.$evidencia['fecha'];
        }

        return 'P|'.$evidencia['fecha'].'|'.self::clave($evidencia['lugar']).'|'.self::clave($evidencia['cud']).'|'.self::clave($evidencia['funcionario']);
    }

    /**
     * Una fila de una evidencia ya empezada no puede contradecir sus datos (se avisa en lugar de elegir uno).
     *
     * @param  array<string, mixed>  $evidencia
     * @param  array{fila: int, evidencia: array<string, mixed>}  $grupo
     * @return list<string>
     */
    private function compararConLaEvidencia(array $evidencia, array $grupo): array
    {
        $distintos = array_filter(self::DE_LA_EVIDENCIA, fn ($campo) => $evidencia[$campo] !== null
            && $grupo['evidencia'][$campo] !== null
            && (string) $evidencia[$campo] !== (string) $grupo['evidencia'][$campo]);

        if (count($grupo['articulos'] ?? []) >= 100) {
            return ["La evidencia que empieza en la fila {$grupo['fila']} ya tiene 100 artículos (el máximo)."];
        }

        return $distintos === [] ? [] : [
            'Esta fila es de la evidencia que empieza en la fila '.$grupo['fila'].', pero tiene otro dato en: '
            .implode(', ', array_map(fn ($c) => self::ETIQUETAS[$c], $distintos)).'. Deje esas celdas iguales (o vacías).',
        ];
    }

    /**
     * Lo que no se puede saber sin la base: un código que ya existe o una evidencia que parece ya importada.
     *
     * @param  array<string, array{fila: int, evidencia: array<string, mixed>, articulos: list<array<string, mixed>>}>  $grupos
     * @return list<array{fila: int, nombre: string, error: string}>
     */
    private function revisarContraLaBase(array $grupos): array
    {
        $errores = [];
        $codigos = collect($grupos)->pluck('evidencia.codigo')->filter()->values();
        // El índice único cuenta también las eliminadas.
        $existentes = $codigos->isEmpty() ? collect() : Evidencia::withTrashed()->whereIn('codigo', $codigos)->pluck('codigo')->map(fn ($c) => self::clave($c))->flip();

        foreach ($grupos as $grupo) {
            $e = $grupo['evidencia'];
            $error = null;

            if ($e['codigo'] !== null && $existentes->has(self::clave($e['codigo']))) {
                $error = "Ya existe una evidencia con el código {$e['codigo']}.";
            } elseif ($e['codigo'] === null && $this->yaImportada($e)) {
                $error = 'Ya existe una evidencia con '.($e['numero_acta'] !== null ? "el acta {$e['numero_acta']}" : "el lugar {$e['lugar']}").' y la misma fecha y hora: parece ya importada.';
            }

            if ($error !== null) {
                $errores[] = ['fila' => $grupo['fila'], 'nombre' => $e['codigo'] ?? $e['numero_acta'] ?? $e['lugar'], 'error' => $error];
            }
        }

        return $errores;
    }

    /**
     * @param  array<string, mixed>  $evidencia
     */
    private function yaImportada(array $evidencia): bool
    {
        return Evidencia::query()
            ->where('fecha_hora', $evidencia['fecha'].':00')
            ->when(
                $evidencia['numero_acta'] !== null,
                fn ($q) => $q->where('numero_acta', $evidencia['numero_acta']),
                fn ($q) => $q->where('lugar', $evidencia['lugar']),
            )
            ->exists();
    }

    /**
     * Los datos con la forma que espera `GuardadoEvidencia::guardar` (la misma del formulario).
     *
     * @param  array{evidencia: array<string, mixed>, articulos: list<array<string, mixed>>}  $grupo
     * @return array<string, mixed>
     */
    private function datosParaGuardar(array $grupo): array
    {
        $e = $grupo['evidencia'];

        return [
            'codigo' => $e['codigo'],
            'id_caso' => Caso::resolver($e['cud']),
            'id_division' => $e['division'],
            'fecha_hora' => $e['fecha'],
            'lugar' => $e['lugar'],
            'detalle_lugar' => $e['detalle_lugar'],
            'funcionario_responsable' => $e['funcionario'],
            'numero_acta' => $e['numero_acta'],
            'observaciones' => $e['observaciones_evidencia'],
            'estado' => 'REGISTRADA',
            'articulos' => $grupo['articulos'],
        ];
    }

    /**
     * Fecha y hora del procedimiento. Acepta la fecha de Excel, `dd/mm/aaaa` (también con `-` o `.`, y año de dos
     * cifras), `aaaa-mm-dd`, con hora `hh:mm[:ss]` en la misma celda o en la columna HORA. Día primero (como en
     * Bolivia); una fecha imposible (31/02) no se acomoda: es un error.
     *
     * @return Carbon|false|null null si está vacía, false si no se entiende
     */
    private function fechaHora(mixed $fecha, mixed $hora): Carbon|false|null
    {
        $fecha = $this->texto($fecha);

        if ($fecha === null) {
            return null;
        }

        // Número de serie de Excel (días desde 1899-12-30), si la celda no tenía formato de fecha.
        if (is_numeric($fecha) && (float) $fecha > 20000 && (float) $fecha < 80000) {
            // En UTC: en America/La_Paz de 1899 regía la hora local antigua y la hora saldría corrida 32 minutos.
            $enUtc = Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->addSeconds((int) round((float) $fecha * 86400));
            $resultado = Carbon::parse($enUtc->format('Y-m-d H:i:s'));
        } else {
            $resultado = $this->conFormato(str_replace(['.', '-'], '/', $fecha), [
                'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y', 'd/m/y H:i', 'd/m/y', 'Y/m/d H:i:s', 'Y/m/d H:i', 'Y/m/d',
            ]);
        }

        if ($resultado === null) {
            return false;
        }

        $hora = $this->texto($hora);
        if ($hora !== null) {
            // En Excel la hora llega como fecha `1899-12-30 hh:mm:ss` o como fracción del día.
            if (is_numeric($hora) && (float) $hora >= 0 && (float) $hora < 1) {
                $segundos = (int) round((float) $hora * 86400);
            } else {
                $soloHora = preg_match('/(\d{1,2}):(\d{2})(?::(\d{2}))?\s*$/', $hora, $partes) === 1 ? $partes : null;
                if ($soloHora === null || (int) $partes[1] > 23 || (int) $partes[2] > 59) {
                    return false;
                }
                $segundos = (int) $partes[1] * 3600 + (int) $partes[2] * 60;
            }
            $resultado = $resultado->copy()->startOfDay()->addSeconds($segundos);
        }

        return $resultado->second(0);
    }

    /**
     * @param  list<string>  $formatos
     */
    private function conFormato(string $valor, array $formatos): ?Carbon
    {
        foreach ($formatos as $formato) {
            $fecha = DateTimeImmutable::createFromFormat('!'.$formato, $valor);
            $avisos = DateTimeImmutable::getLastErrors();

            $sinAvisos = $avisos === false || ($avisos['warning_count'] === 0 && $avisos['error_count'] === 0);

            // `Y` también acepta «26»: un año de dos cifras se deja para el formato `y`.
            if ($fecha !== false && $sinAvisos && (int) $fecha->format('Y') >= 1900) {
                return Carbon::instance($fecha);
            }
        }

        return null;
    }

    /**
     * IMEI sólo con dígitos (se aceptan espacios y guiones). Uno en notación científica (`3,56938E+14`, lo que hace
     * Excel con un número largo) perdió dígitos: se avisa en lugar de guardarlo mal.
     *
     * @param  list<string>  $mensajes
     */
    private function imei(mixed $valor, string $etiqueta, array &$mensajes): ?string
    {
        if (is_float($valor)) {
            $valor = $valor == floor($valor) && abs($valor) < 1e16 ? sprintf('%.0f', $valor) : (string) $valor;
        }

        $texto = $this->texto($valor);
        if ($texto === null) {
            return null;
        }

        if (preg_match('/\d[.,]?\d*E\+?\d+/i', $texto)) {
            $mensajes[] = "{$etiqueta} está en notación científica ({$texto}) y perdió dígitos: dé a la columna formato de texto en Excel y vuelva a escribirlo.";

            return null;
        }

        $digitos = preg_replace('/[\s\-.]+/', '', $texto);
        if (! preg_match('/^\d{14,16}$/', (string) $digitos)) {
            $mensajes[] = "{$etiqueta} debe tener entre 14 y 16 dígitos (se leyó «{$texto}»).";

            return null;
        }

        return $digitos;
    }

    /**
     * Cantidad con coma o punto decimal (`12,5`, `1.234,5`, `1,234.5`).
     *
     * @param  list<string>  $mensajes
     */
    private function cantidad(mixed $valor, array &$mensajes): ?string
    {
        if (is_int($valor) || is_float($valor)) {
            $numero = (float) $valor;
        } else {
            $texto = $this->texto($valor);
            if ($texto === null) {
                return null;
            }
            $texto = str_replace(' ', '', $texto);
            $decimal = max((int) strrpos($texto, ','), (int) strrpos($texto, '.'));
            $normal = $decimal > 0
                ? str_replace([',', '.'], '', substr($texto, 0, $decimal)).'.'.substr($texto, $decimal + 1)
                : $texto;

            if (! is_numeric($normal)) {
                $mensajes[] = "CANTIDAD no es un número («{$texto}»).";

                return null;
            }
            $numero = (float) $normal;
        }

        if ($numero < 0.01 || $numero > 99999999) {
            $mensajes[] = 'CANTIDAD debe ser mayor a 0 y menor a 100.000.000.';

            return null;
        }

        return number_format($numero, 2, '.', '');
    }

    /**
     * @param  array<string, mixed>  $valores
     */
    private function nombreFila(array $valores): string
    {
        $partes = array_filter([
            $this->texto($valores['tipo'] ?? null),
            $this->texto($valores['marca'] ?? null),
            $this->texto($valores['modelo'] ?? null) ?? $this->texto($valores['descripcion'] ?? null),
        ]);

        return Str::limit($partes === [] ? '—' : implode(' · ', $partes), 80);
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $limpio = trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', (string) $valor));

        return $limpio === '' ? null : $limpio;
    }

    private function mayuscula(?string $valor): ?string
    {
        return $valor === null ? null : mb_strtoupper($valor, 'UTF-8');
    }
}
