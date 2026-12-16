<?php

namespace App\Support\Antecedentes;

use App\Models\Division;
use App\Models\Pais;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Filtrar por» del listado y la consulta de Registro Criminal y de Faltas y Contravenciones (las dos tablas tienen las
 * mismas columnas). Es la ÚNICA lista blanca de filtros: la pantalla la recibe con {@see paraVista()} y el servidor sólo
 * aplica los que están aquí.
 *
 * El valor buscado llega siempre en `search`, legible, porque así queda en la Auditoría de consultas:
 * - texto: una parte del dato; cada espacio vale por cualquier texto intermedio.
 * - opción: el valor exacto de la lista (nacionalidad, género, estado civil, división).
 * - edad: «desde-hasta» en años («18-30», «40-» o «-25»).
 * - fecha: dd-mm-aaaa.
 * - número: sólo dígitos.
 */
final class BuscadorRegistros
{
    public const TEXTO = 'texto';

    public const OPCION = 'opcion';

    public const EDAD = 'edad';

    public const FECHA = 'fecha';

    public const NUMERO = 'numero';

    /** Caracteres mínimos de una búsqueda de texto en la consulta (los demás tipos se validan por su formato). */
    public const MINIMO_CONSULTA = 4;

    /**
     * Valores heredados (`ci`, `nombres`, `celular`, …) sin cambios: la Auditoría de consultas ya los tiene guardados.
     *
     * @var array<string, array{etiqueta: string, grupo: string, tipo: string, ejemplo?: string, ayuda?: string}>
     */
    private const FILTROS = [
        'ci' => ['etiqueta' => 'C.I.', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'nombres' => ['etiqueta' => 'Nombre completo', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'apellidos' => ['etiqueta' => 'Apellidos', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'alias' => ['etiqueta' => 'Alias', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'nombre_supuesto' => ['etiqueta' => 'Nombre Supuesto', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'nacimiento' => ['etiqueta' => 'F. de Nacimiento', 'grupo' => 'Persona', 'tipo' => self::FECHA],
        'edad' => [
            'etiqueta' => 'Edad (rango)', 'grupo' => 'Persona', 'tipo' => self::EDAD,
            'ayuda' => 'Edad actual según la fecha de nacimiento; si la persona no la tiene, la edad aproximada del registro.',
        ],
        'nacionalidad' => ['etiqueta' => 'Nacionalidad', 'grupo' => 'Persona', 'tipo' => self::OPCION],
        'genero' => ['etiqueta' => 'Género', 'grupo' => 'Persona', 'tipo' => self::OPCION],
        'estado_civil' => ['etiqueta' => 'Estado civil', 'grupo' => 'Persona', 'tipo' => self::OPCION],
        'ocupacion' => ['etiqueta' => 'Ocupación', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'lugar_nacimiento' => ['etiqueta' => 'Lugar de nacimiento', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'domicilio' => ['etiqueta' => 'Domicilio', 'grupo' => 'Persona', 'tipo' => self::TEXTO],
        'celular' => ['etiqueta' => 'Telefono/Celular', 'grupo' => 'Persona', 'tipo' => self::TEXTO],

        'padres' => ['etiqueta' => 'Padre o madre', 'grupo' => 'Familia', 'tipo' => self::TEXTO, 'ejemplo' => 'Nombre del padre o de la madre...'],
        'padre' => ['etiqueta' => 'Padre', 'grupo' => 'Familia', 'tipo' => self::TEXTO],
        'madre' => ['etiqueta' => 'Madre', 'grupo' => 'Familia', 'tipo' => self::TEXTO],
        'conyuge' => ['etiqueta' => 'Cónyuge', 'grupo' => 'Familia', 'tipo' => self::TEXTO],
        'hijos' => ['etiqueta' => 'Hijos', 'grupo' => 'Familia', 'tipo' => self::TEXTO],

        'nro_registro' => ['etiqueta' => 'Nro. de registro', 'grupo' => 'Registro', 'tipo' => self::NUMERO, 'ejemplo' => 'Número...'],
        'cud' => ['etiqueta' => 'CUD', 'grupo' => 'Registro', 'tipo' => self::TEXTO],
        'division' => ['etiqueta' => 'División', 'grupo' => 'Registro', 'tipo' => self::OPCION],
        'especialidad' => ['etiqueta' => 'Especialidad / delito', 'grupo' => 'Registro', 'tipo' => self::TEXTO],
        'modus_operandi' => ['etiqueta' => 'Modus operandi', 'grupo' => 'Registro', 'tipo' => self::TEXTO],
        'zonas_opera' => ['etiqueta' => 'Zonas de operación', 'grupo' => 'Registro', 'tipo' => self::TEXTO],
        'caracteristicas_particulares' => ['etiqueta' => 'Características particulares', 'grupo' => 'Registro', 'tipo' => self::TEXTO],
        'rasgos' => ['etiqueta' => 'Rasgos', 'grupo' => 'Registro', 'tipo' => self::TEXTO],
        'observaciones' => ['etiqueta' => 'Observaciones', 'grupo' => 'Registro', 'tipo' => self::TEXTO],
    ];

    /** Etiquetas de `persona.genero` y `persona.estado_civil` (mismas que `Utils/formato.js`). */
    private const GENEROS = ['MASCULINO' => 'Masculino', 'FEMENINO' => 'Femenino'];

    private const ESTADOS_CIVILES = [
        'SOLTERO' => 'Soltero/a', 'CASADO' => 'Casado/a', 'DIVORCIADO' => 'Divorciado/a', 'VIUDO' => 'Viudo/a', 'CONYUGUE' => 'Cónyuge',
    ];

    /**
     * Filtros agrupados como los muestra el combo, con las opciones de los que son una lista.
     *
     * @return list<array{grupo: string, filtros: list<array{valor: string, etiqueta: string, tipo: string, ejemplo?: string, ayuda?: string, opciones?: list<array{valor: string, etiqueta: string}>}>}>
     */
    public function paraVista(): array
    {
        $grupos = [];

        foreach (self::FILTROS as $valor => $filtro) {
            $grupos[$filtro['grupo']][] = [
                'valor' => $valor,
                ...array_diff_key($filtro, ['grupo' => true]),
                ...($filtro['tipo'] === self::OPCION ? ['opciones' => $this->opciones($valor)] : []),
            ];
        }

        return array_map(fn (string $grupo, array $filtros) => ['grupo' => $grupo, 'filtros' => $filtros], array_keys($grupos), $grupos);
    }

    /**
     * Si la consulta puede hacerse: filtro conocido y valor completo (4 caracteres en los de texto).
     */
    public function esConsultable(?string $filtro, ?string $texto): bool
    {
        $tipo = self::FILTROS[$filtro ?? '']['tipo'] ?? null;
        $texto = trim((string) $texto);

        return match ($tipo) {
            self::TEXTO => mb_strlen($texto) >= self::MINIMO_CONSULTA,
            self::OPCION => $texto !== '',
            self::EDAD => self::rangoEdad($texto) !== null,
            self::FECHA => self::fecha($texto) !== null,
            self::NUMERO => ctype_digit($texto),
            default => false,
        };
    }

    /**
     * Aplica el filtro a una consulta de `registro_criminal` o `falta_contravencion`. Sin filtro (o con uno que no
     * existe) busca en los datos principales, como el listado del sistema anterior.
     */
    public function aplicar(Builder $consulta, ?string $filtro, string $texto): void
    {
        $texto = trim($texto);
        $como = '%'.str_replace(' ', '%', $texto).'%';
        $persona = fn (string $columna) => fn (Builder $p) => $p->where($columna, 'like', $como);

        $consulta->where(function (Builder $q) use ($filtro, $texto, $como, $persona) {
            match ($filtro) {
                'nombres' => $q->whereHas('persona', fn (Builder $p) => $p->whereRaw("CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, '')) LIKE ?", [$como])),
                'apellidos' => $q->whereHas('persona', $persona('apellidos')),
                // El alias, el cónyuge y el domicilio están en el registro y en la persona: se buscan en ambos.
                'alias' => $q->where('alias', 'like', $como)->orWhereHas('persona', $persona('alias')),
                'conyuge' => $q->where('nombre_conyuge', 'like', $como)->orWhereHas('persona', $persona('nombre_conyuge')),
                'domicilio' => $q->where('domicilio', 'like', $como)->orWhereHas('persona', $persona('domicilio')),
                'ci' => $q->whereHas('persona', $persona('ci')),
                // El celular está en el registro y en los teléfonos de la persona.
                'celular' => $q->where('telefono', 'like', $como)->orWhereHas('persona.telefonos', fn (Builder $t) => $t->where('numero_celular', 'like', $como)),
                'padre', 'madre', 'ocupacion', 'lugar_nacimiento' => $q->whereHas('persona', $persona($filtro)),
                'padres' => $q->whereHas('persona', fn (Builder $p) => $p->where('padre', 'like', $como)->orWhere('madre', 'like', $como)),
                'cud', 'nombre_supuesto', 'hijos', 'especialidad', 'modus_operandi', 'zonas_opera',
                'caracteristicas_particulares', 'rasgos', 'observaciones' => $q->where($filtro, 'like', $como),
                'nacionalidad' => $q->whereHas('persona.pais', fn (Builder $p) => $p->where('pais', $texto)),
                'genero', 'estado_civil' => $q->whereHas('persona', fn (Builder $p) => $p->where($filtro, $texto)),
                'division' => $q->whereHas('division', fn (Builder $d) => $d->where('division', $texto)),
                'nro_registro' => ctype_digit($texto) ? $q->where('nro_registro', (int) $texto) : $q->whereRaw('1 = 0'),
                'edad' => $this->porEdad($q, self::rangoEdad($texto)),
                // dd-mm-aaaa; con otro formato no hay resultados (como antes).
                'nacimiento' => ($fecha = self::fecha($texto))
                    ? $q->whereHas('persona', fn (Builder $p) => $p->whereDate('fecha_nacimiento', $fecha))
                    : $q->whereRaw('1 = 0'),
                default => $q->whereHas('persona', fn (Builder $p) => $p->whereRaw("CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, '')) LIKE ?", [$como])
                    ->orWhere('ci', 'like', $como)
                    ->orWhere('alias', 'like', $como)
                    ->orWhere('telefono', 'like', $como))
                    ->orWhere('alias', 'like', $como)
                    ->orWhere('nombre_supuesto', 'like', $como),
            };
        });
    }

    /**
     * «18-30», «40-» o «-25» → [desde, hasta] en años (se ordenan si vienen al revés); null si no es un rango.
     *
     * @return array{0: ?int, 1: ?int}|null
     */
    public static function rangoEdad(string $texto): ?array
    {
        if (! preg_match('/^\s*(\d{1,3})?\s*-\s*(\d{1,3})?\s*$/', $texto, $partes)) {
            return null;
        }

        $desde = ($partes[1] ?? '') !== '' ? (int) $partes[1] : null;
        $hasta = ($partes[2] ?? '') !== '' ? (int) $partes[2] : null;

        if ($desde === null && $hasta === null) {
            return null;
        }

        return ($desde !== null && $hasta !== null && $desde > $hasta) ? [$hasta, $desde] : [$desde, $hasta];
    }

    /**
     * Edad actual por la fecha de nacimiento. Si la persona no la tiene se usa la edad aproximada del registro (texto
     * libre heredado: «28», «33 AÑOS»; se toma el número del principio).
     *
     * @param  array{0: ?int, 1: ?int}|null  $rango
     */
    private function porEdad(Builder $consulta, ?array $rango): void
    {
        if ($rango === null) {
            $consulta->whereRaw('1 = 0');

            return;
        }

        [$desde, $hasta] = $rango;
        $hoy = Carbon::today();

        $consulta
            ->whereHas('persona', fn (Builder $p) => $p->whereNotNull('fecha_nacimiento')
                ->when($desde !== null, fn (Builder $p) => $p->whereDate('fecha_nacimiento', '<=', $hoy->copy()->subYearsNoOverflow($desde)))
                ->when($hasta !== null, fn (Builder $p) => $p->whereDate('fecha_nacimiento', '>', $hoy->copy()->subYearsNoOverflow($hasta + 1))))
            ->orWhere(fn (Builder $sinFecha) => $sinFecha
                ->whereHas('persona', fn (Builder $p) => $p->whereNull('fecha_nacimiento'))
                ->whereRaw("edad_aproximada REGEXP '^[[:space:]]*[0-9]+'")
                ->when($desde !== null, fn (Builder $r) => $r->whereRaw('CAST(TRIM(edad_aproximada) AS UNSIGNED) >= ?', [$desde]))
                ->when($hasta !== null, fn (Builder $r) => $r->whereRaw('CAST(TRIM(edad_aproximada) AS UNSIGNED) <= ?', [$hasta])));
    }

    /**
     * «dd-mm-aaaa» → «aaaa-mm-dd»; null si no es una fecha válida.
     */
    private static function fecha(string $texto): ?string
    {
        if (! preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $texto, $partes) || ! checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3])) {
            return null;
        }

        return "{$partes[3]}-{$partes[2]}-{$partes[1]}";
    }

    /**
     * @return list<array{valor: string, etiqueta: string}>
     */
    private function opciones(string $filtro): array
    {
        $lista = fn (iterable $valores) => collect($valores)->filter(fn ($etiqueta) => filled($etiqueta))
            ->map(fn ($etiqueta, $valor) => ['valor' => (string) $valor, 'etiqueta' => (string) $etiqueta])->values()->all();

        return match ($filtro) {
            'nacionalidad' => $lista(Pais::query()->orderBy('pais')->pluck('pais', 'pais')),
            'division' => $lista(Division::query()->orderBy('division')->pluck('division', 'division')),
            'genero' => $lista(self::GENEROS),
            'estado_civil' => $lista(self::ESTADOS_CIVILES),
            default => [],
        };
    }
}
