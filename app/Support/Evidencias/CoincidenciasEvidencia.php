<?php

namespace App\Support\Evidencias;

use App\Models\EvidenciaArticulo;
use App\Models\Imei;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * IMEI o número de serie de unos artículos que también figuran en OTRA evidencia o en la tabla de IMEIs de las
 * investigaciones (sólo lectura). La usan el detalle de la evidencia y la Consulta de evidencias.
 */
final class CoincidenciasEvidencia
{
    /**
     * @param  Collection<int, EvidenciaArticulo>  $articulos  de la evidencia `$evidenciaId`
     * @return array<int, array{imeis: list<string>, otras: list<array{id: int, codigo: ?string}>}> id del artículo => coincidencias
     */
    public static function de(Collection $articulos, int $evidenciaId): array
    {
        $imeis = $articulos->flatMap(fn ($a) => [$a->imei_1, $a->imei_2])->filter()->unique()->values();
        $series = $articulos->pluck('numero_serie')->filter()->unique()->values();

        if ($imeis->isEmpty() && $series->isEmpty()) {
            return [];
        }

        $enInvestigacion = $imeis->isEmpty() ? collect() : Imei::query()->whereIn('imei', $imeis)->pluck('imei')->flip();
        $otros = EvidenciaArticulo::query()
            ->with('evidencia:id,codigo')
            ->where('evidencia_id', '<>', $evidenciaId)
            ->where(fn (Builder $q) => $q->whereIn('imei_1', $imeis)->orWhereIn('imei_2', $imeis)->orWhereIn('numero_serie', $series))
            ->whereHas('evidencia')
            ->limit(200)
            ->get(['id', 'evidencia_id', 'imei_1', 'imei_2', 'numero_serie']);

        $resultado = [];
        foreach ($articulos as $articulo) {
            $propios = array_filter([$articulo->imei_1, $articulo->imei_2]);
            $otras = $otros->filter(fn ($o) => array_intersect($propios, array_filter([$o->imei_1, $o->imei_2]))
                || ($articulo->numero_serie && $o->numero_serie === $articulo->numero_serie))
                ->map(fn ($o) => ['id' => $o->evidencia_id, 'codigo' => $o->evidencia?->codigo])
                ->unique('id')->values()->all();
            $investigacion = array_values(array_filter($propios, fn ($i) => $enInvestigacion->has($i)));

            if ($otras || $investigacion) {
                $resultado[$articulo->id] = ['imeis' => $investigacion, 'otras' => $otras];
            }
        }

        return $resultado;
    }
}
