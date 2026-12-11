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
     * Teléfonos con el mismo número que `$numero` según {@see normalizarNumero()}, aunque estén escritos distinto
     * («7123 4567», «+591 71234567»). La comparación la hace la base, sin cambiar lo guardado.
     */
    public function scopeConNumero(Builder $consulta, string $numero): Builder
    {
        $normalizado = static::normalizarNumero($numero);
        $variantes = preg_match('/^\d{7,8}$/', $normalizado) === 1
            ? [$normalizado, '591'.$normalizado, '+591'.$normalizado, '00591'.$normalizado]
            : [$normalizado];

        $columna = 'numero_celular';
        foreach (self::SEPARADORES as $separador) {
            $columna = "REPLACE({$columna}, '{$separador}', '')";
        }

        return $consulta->whereRaw("{$columna} IN (".implode(', ', array_fill(0, count($variantes), '?')).')', $variantes);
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
