<?php

namespace App\Support\Telefonos;

use App\Models\ImeiTelefono;
use App\Models\Telefono;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as Consulta;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Teléfonos repetidos que ya existen en la base (D-040, `PROPUESTA-TELEFONOS-DUPLICADOS.md`).
 *
 * Un **grupo** son las filas vigentes con el mismo número (según {@see Telefono::normalizarNumero()}) y el mismo caso
 * (`id_caso` o, si no tiene, el texto heredado `caso`). Según sus datos, el grupo es:
 *
 *  - SIN_CONFLICTO: ningún campo tiene dos valores distintos (copias de un CSV importado varias veces, o filas que
 *    sólo se completan entre sí). Se pueden unir sin perder nada, de a una o todas juntas.
 *  - CON_CONFLICTO: algún campo dice cosas distintas; el administrador elige o corrige el valor de cada uno.
 *  - VARIOS_CASOS: el mismo número en casos distintos. **No se unen** (`telefono` tiene un solo caso por fila: unirlas
 *    quitaría el número de los otros casos); sólo se muestran.
 *
 * Unir conserva la fila más antigua con los valores elegidos, le pasa los IMEI de las demás y elimina las demás de forma
 * recuperable (`deleted_at`). Todo queda en la Auditoría de cambios.
 */
final class TelefonosRepetidos
{
    public const SIN_CONFLICTO = 'sin_conflicto';

    public const CON_CONFLICTO = 'con_conflicto';

    public const VARIOS_CASOS = 'varios_casos';

    public const TIPOS = [self::SIN_CONFLICTO, self::CON_CONFLICTO, self::VARIOS_CASOS];

    /** Grupos que une cada pulsación de «Unir todas» (el resto queda para la siguiente: no pasa el tiempo máximo de PHP). */
    public const LOTE = 200;

    /**
     * Datos que se comparan entre las filas de un grupo (el número y el caso son los que forman el grupo).
     *
     * @var list<string>
     */
    public const CAMPOS = ['persona_caso', 'empresa', 'respuesta_requerimiento', 'persona_id', 'informacion', 'callapp', 'truecall', 'uninet'];

    /** El caso de una fila en SQL; su par en PHP es {@see claveCaso()}. */
    private const SQL_CLAVE_CASO = "COALESCE(CONCAT('#', id_caso), UPPER(NULLIF(TRIM(caso), '')), '')";

    /**
     * Grupos de un tipo, paginables. Cada grupo trae `id` (su registro más antiguo, con el que se abre), `numero`,
     * `repetidos` (cuántos registros tiene) y, según el tipo, `caso` y `campos_en_conflicto` o `casos` (códigos
     * separados por `||`).
     */
    public function grupos(string $tipo, string $busqueda = ''): Consulta
    {
        $grupos = DB::query()->fromSub($this->filasComparables($busqueda), 'filas');

        if ($tipo === self::VARIOS_CASOS) {
            return $grupos
                ->selectRaw("MIN(id) AS id, numero, COUNT(*) AS repetidos, GROUP_CONCAT(DISTINCT COALESCE(NULLIF(TRIM(caso), ''), 'SIN CASO') ORDER BY caso SEPARATOR '||') AS casos")
                ->groupBy('numero')
                ->havingRaw('COUNT(DISTINCT clave_caso) > 1')
                ->orderBy('numero');
        }

        $conflictos = implode(' + ', array_map(
            fn (string $campo) => $campo === 'persona_id'
                ? '(COUNT(DISTINCT persona_id) > 1)'
                : "(COUNT(DISTINCT NULLIF(TRIM({$campo}), '')) > 1)",
            self::CAMPOS,
        ));

        return $grupos
            ->selectRaw("MIN(id) AS id, numero, MAX(caso) AS caso, COUNT(*) AS repetidos, {$conflictos} AS campos_en_conflicto")
            ->groupBy('numero', 'clave_caso')
            ->havingRaw('COUNT(*) > 1')
            ->havingRaw($tipo === self::SIN_CONFLICTO ? 'campos_en_conflicto = 0' : 'campos_en_conflicto > 0')
            ->orderBy('numero');
    }

    /**
     * Cuántos grupos y registros repetidos hay de cada tipo (sin la búsqueda).
     *
     * @return array<string, array{grupos: int, repetidos: int}>
     */
    public function resumen(): array
    {
        return collect(self::TIPOS)->mapWithKeys(fn (string $tipo) => [$tipo => $this->contar($tipo)])->all();
    }

    /**
     * @return array{grupos: int, repetidos: int}
     */
    private function contar(string $tipo): array
    {
        $total = DB::query()->fromSub($this->grupos($tipo), 'grupos')
            ->selectRaw('COUNT(*) AS grupos, COALESCE(SUM(repetidos), 0) AS repetidos')
            ->first();

        return ['grupos' => (int) $total->grupos, 'repetidos' => (int) $total->repetidos];
    }

    /**
     * Las filas vigentes del grupo de `$telefono` (mismo número y mismo caso), de la más antigua a la más nueva.
     *
     * @return Collection<int, Telefono>
     */
    public function grupoDe(Telefono $telefono): Collection
    {
        return Telefono::query()
            ->conNumero($telefono->numero_celular)
            ->whereRaw(self::SQL_CLAVE_CASO.' = ?', [$this->claveCaso($telefono)])
            ->orderBy('id')
            ->get();
    }

    /**
     * Campos en los que las filas dicen cosas distintas. Se ignoran los vacíos, los espacios a los lados, las mayúsculas
     * y las tildes, igual que la colación de la base al armar los grupos.
     *
     * @param  Collection<int, Telefono>  $filas
     * @return list<string>
     */
    public function conflictos(Collection $filas): array
    {
        return array_values(array_filter(
            self::CAMPOS,
            fn (string $campo) => $filas
                ->map(fn (Telefono $fila) => Str::upper(Str::ascii(trim((string) $fila->getAttribute($campo)))))
                ->reject(fn (string $valor) => $valor === '')
                ->unique()
                ->count() > 1,
        ));
    }

    /**
     * Lo que queda si nadie elige otra cosa: el número como está en la fila más antigua y, en cada campo, el primer valor
     * no vacío empezando por esa fila.
     *
     * @param  Collection<int, Telefono>  $filas
     * @return array<string, mixed>
     */
    public function valoresSugeridos(Collection $filas): array
    {
        $valores = ['numero_celular' => $filas->first()->numero_celular];

        foreach (self::CAMPOS as $campo) {
            $valores[$campo] = $filas->map(fn (Telefono $fila) => $fila->getAttribute($campo))
                ->first(fn (mixed $valor) => trim((string) $valor) !== '');
        }

        return $valores;
    }

    /**
     * Une el grupo en su fila más antigua con `$valores` (número y {@see CAMPOS}), le pasa los IMEI de las demás y
     * elimina las demás de forma recuperable. Todo o nada.
     *
     * @param  Collection<int, Telefono>  $filas
     * @param  array<string, mixed>  $valores
     *
     * @throws ValidationException si alguna fila fue eliminada mientras tanto
     */
    public function unir(Collection $filas, array $valores): Telefono
    {
        return DB::transaction(function () use ($filas, $valores) {
            $vigentes = Telefono::query()->whereKey($filas->modelKeys())->orderBy('id')->lockForUpdate()->get();

            if ($vigentes->count() !== $filas->count()) {
                throw ValidationException::withMessages(['registros' => 'Algún registro del grupo fue eliminado mientras se revisaba: vuelva a abrir el grupo.']);
            }

            $principal = $vigentes->first();
            $otras = $vigentes->slice(1);

            $principal->update(Arr::only($valores, ['numero_celular', ...self::CAMPOS]));

            // Los vínculos de las filas eliminadas se conservan (si se restauran, vuelven con sus IMEI).
            $vinculados = ImeiTelefono::query()->where('telefono_id', $principal->id)->pluck('imei_id');
            ImeiTelefono::query()->whereIn('telefono_id', $otras->modelKeys())->pluck('imei_id')
                ->unique()
                ->diff($vinculados)
                ->each(fn (int $imeiId) => ImeiTelefono::create(['telefono_id' => $principal->id, 'imei_id' => $imeiId]));

            $otras->each(fn (Telefono $fila) => $fila->delete());

            return $principal;
        });
    }

    /**
     * Une hasta {@see LOTE} grupos SIN_CONFLICTO. Un grupo en el que PHP sí ve diferencias (p. ej. la base consideró
     * iguales dos textos que no lo son) no se toca: queda para revisarlo a mano.
     *
     * @return array{grupos: int, eliminados: int, revisar: int, pendientes: int}
     */
    public function unirSinConflicto(): array
    {
        $resultado = ['grupos' => 0, 'eliminados' => 0, 'revisar' => 0, 'pendientes' => 0];

        foreach ($this->grupos(self::SIN_CONFLICTO)->get()->pluck('id') as $id) {
            if ($resultado['grupos'] >= self::LOTE) {
                break;
            }

            $telefono = Telefono::find($id);
            $filas = $telefono ? $this->grupoDe($telefono) : null;

            if ($filas === null || $filas->count() < 2) {
                continue;
            }

            if ($this->conflictos($filas) !== []) {
                $resultado['revisar']++;

                continue;
            }

            $this->unir($filas, $this->valoresSugeridos($filas));
            $resultado['grupos']++;
            $resultado['eliminados'] += $filas->count() - 1;
        }

        $resultado['pendientes'] = max(0, $this->contar(self::SIN_CONFLICTO)['grupos'] - $resultado['revisar']);

        return $resultado;
    }

    /**
     * Filas vigentes con su número normalizado y su caso, lo que necesita {@see grupos()} para agrupar. La búsqueda
     * también se normaliza: «7123 4567» encuentra «71234567».
     *
     * @return Builder<Telefono>
     */
    private function filasComparables(string $busqueda): Builder
    {
        $numero = str_replace(['%', '_'], '', Telefono::normalizarNumero($busqueda));

        return Telefono::query()
            ->select(['id', 'caso', ...self::CAMPOS])
            ->selectRaw(Telefono::sqlNumeroNormalizado().' AS numero')
            ->selectRaw(self::SQL_CLAVE_CASO.' AS clave_caso')
            ->when($numero !== '', fn (Builder $consulta) => $consulta->whereRaw(Telefono::sqlNumeroNormalizado().' LIKE ?', ["%{$numero}%"]));
    }

    private function claveCaso(Telefono $telefono): string
    {
        if ($telefono->id_caso !== null) {
            return '#'.$telefono->id_caso;
        }

        return mb_strtoupper(trim((string) $telefono->caso));
    }
}
