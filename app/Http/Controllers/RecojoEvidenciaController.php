<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistrarRecojoRequest;
use App\Models\EvidenciaArticulo;
use App\Support\Evidencias\GuardadoEvidencia;
use Illuminate\Http\RedirectResponse;

/**
 * Recojo de un artículo por el ciudadano (`evidencias.recojo`, D-038): se busca el artículo (listado de evidencias por
 * IMEI o serie) y, desde su detalle, se registra quién lo recogió. No se registra dos veces ni en una evidencia anulada.
 */
class RecojoEvidenciaController extends Controller
{
    public function store(RegistrarRecojoRequest $request, EvidenciaArticulo $articulo, GuardadoEvidencia $guardado): RedirectResponse
    {
        if (! $articulo->evidencia) {
            return back()->with('error', 'La evidencia de este artículo fue eliminada.');
        }
        if ($articulo->evidencia->estado === 'ANULADA') {
            return back()->with('error', 'La evidencia está anulada: no se registran recojos.');
        }
        if ($articulo->recogido) {
            return back()->with('error', 'El recojo de este artículo ya fue registrado.');
        }

        $guardado->registrarRecojo($articulo, $request->validated(), $request->file('acta'));

        return back()->with('success', 'Recojo registrado: el artículo figura como entregado al ciudadano.');
    }
}
