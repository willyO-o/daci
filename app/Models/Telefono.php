<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Telefono extends Model implements AuditableContract
{
    use Auditable;
    use SoftDeletes;

    /**
     * Caracteres que no cuentan al comparar números (deben poder quitarse con `REPLACE` en la base).
     *
     * @var list<string>
     */
    private const SEPARADORES = [' ', '-', '.', '(', ')'];

    /**
     * Validación de los datos del teléfono que no son el número ni el caso (formulario y unión de repetidos).
     *
     * @var array<string, list<string>>
     */
    public const REGLAS_DATOS = [
        'persona_caso' => ['nullable', 'string', 'max:255'],
        'empresa' => ['nullable', 'string', 'max:150'],
        'respuesta_requerimiento' => ['nullable', 'string', 'max:255'],
        'persona_id' => ['nullable', 'exists:persona,id'],
        'informacion' => ['nullable', 'string', 'max:255'],
        'callapp' => ['nullable', 'string', 'max:150'],
        'truecall' => ['nullable', 'string', 'max:150'],
        'uninet' => ['nullable', 'string', 'max:150'],
    ];

    protected $table = 'telefono';

    protected $fillable = [
        'numero_celular',
        'persona_caso',
        'caso',
        'empresa',
        'respuesta_requerimiento',
        'persona_id',
        'informacion',
        'callapp',
        'truecall',
        'uninet',
        'id_caso',
    ];

    /**
     * Relación con Persona
     */
    public function persona()
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /**
     * Un Teléfono tiene muchos IMEIs
     */
    public function imeis()
    {
        return $this->belongsToMany(Imei::class, 'imei_telefono', 'telefono_id', 'imei_id');
    }

    /**
     * Caso o CUD (`id_caso`, D-037). Nulo si la fila no tiene caso. No se llama `caso()` porque `telefono` ya tiene esa columna.
     */
    public function casoVinculado()
    {
        return $this->belongsTo(Caso::class, 'id_caso');
    }

    /**
     * Forma comparable de un número: sin espacios, guiones, puntos ni paréntesis, y sin el código de país de Bolivia
     * (`+591`, `00591` o `591` delante de 7 u 8 dígitos). Sólo sirve para comparar: el número se guarda como se escribió.
     */
    public static function normalizarNumero(?string $numero): string
    {
        $limpio = str_replace(self::SEPARADORES, '', trim((string) $numero));

        return (string) preg_replace('/^(?:\+|00)?591(?=\d{7,8}$)/', '', $limpio);
    }

    /**
     * {@see normalizarNumero()} escrita en SQL, para que la base compare y agrupe igual que PHP sin cambiar lo guardado.
     * Sólo usa funciones que tienen MariaDB y MySQL (sin referencias de `REGEXP_REPLACE`).
     */
    public static function sqlNumeroNormalizado(): string
    {
        $limpio = 'TRIM(numero_celular)';
        foreach (self::SEPARADORES as $separador) {
            $limpio = "REPLACE({$limpio}, '{$separador}', '')";
        }

        return "(CASE WHEN {$limpio} REGEXP '^([+]|00)?591[0-9]{7,8}$' "
            ."THEN RIGHT({$limpio}, CHAR_LENGTH({$limpio}) - LOCATE('591', {$limpio}) - 2) ELSE {$limpio} END)";
    }

    /**
     * Teléfonos con el mismo número que `$numero` según {@see normalizarNumero()}, aunque estén escritos distinto
     * («7123 4567», «+591 71234567»).
     */
    public function scopeConNumero(Builder $consulta, string $numero): Builder
    {
        return $consulta->whereRaw(static::sqlNumeroNormalizado().' = ?', [static::normalizarNumero($numero)]);
    }

    /**
     * El teléfono ya registrado con ese número, incluidos los eliminados (se prefiere uno vigente y el más antiguo).
     */
    public static function buscarPorNumero(string $numero, ?int $exceptoId = null): ?self
    {
        return static::withTrashed()
            ->conNumero($numero)
            ->when($exceptoId, fn (Builder $consulta) => $consulta->whereKeyNot($exceptoId))
            ->orderByRaw('deleted_at IS NOT NULL')
            ->orderBy('id')
            ->first();
    }

    /**
     * Todos los números registrados (incluidos los eliminados) por su forma normalizada, para que una importación
     * compare en memoria en lugar de consultar fila por fila. Si un número está repetido, gana el vigente más antiguo.
     *
     * @return array<string, array{id: int, eliminado: bool}>
     */
    public static function indicePorNumero(): array
    {
        $indice = [];

        foreach (static::withTrashed()->orderBy('id')->toBase()->get(['id', 'numero_celular', 'deleted_at']) as $fila) {
            $clave = static::normalizarNumero($fila->numero_celular);
            $eliminado = $fila->deleted_at !== null;

            if (! isset($indice[$clave]) || ($indice[$clave]['eliminado'] && ! $eliminado)) {
                $indice[$clave] = ['id' => (int) $fila->id, 'eliminado' => $eliminado];
            }
        }

        return $indice;
    }

    /**
     * Deja el número a nombre de la persona (formularios de Registro criminal y Antecedentes): si ya existe lo
     * reutiliza en lugar de duplicarlo; si fue eliminado no lo recrea ni lo restaura.
     */
    public static function vincularAPersona(Persona $persona, string $numero): void
    {
        $telefono = static::buscarPorNumero($numero);

        if ($telefono === null) {
            static::create(['numero_celular' => $numero, 'persona_id' => $persona->id]);

            return;
        }

        if (! $telefono->trashed() && (int) $telefono->persona_id !== (int) $persona->id) {
            $telefono->update(['persona_id' => $persona->id]);
        }
    }
}
