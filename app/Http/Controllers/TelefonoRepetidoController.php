<?php

namespace App\Http\Controllers;

use App\Models\AuditarConsultas;
use App\Models\Telefono;
use App\Support\Telefonos\TelefonosRepetidos;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mantenimiento › Teléfonos repetidos (`telefonos.unir`, D-040): el administrador compara los registros repetidos de un
 * número en un mismo caso y las une, eligiendo o corrigiendo cada dato. Las copias sin datos en conflicto se pueden
 * unir todas juntas. El mismo número en casos distintos sólo se muestra.
 */
class TelefonoRepetidoController extends Controller
{
    public function index(Request $request, TelefonosRepetidos $repetidos): Response
    {
        $tipo = in_array($request->input('tipo'), TelefonosRepetidos::TIPOS, true) ? $request->input('tipo') : TelefonosRepetidos::SIN_CONFLICTO;
        $texto = trim((string) $request->input('search', ''));

        $grupos = $repetidos->grupos($tipo, $texto)
            ->paginate($this->tamanoPagina($request))
            ->withQueryString()
            ->through(function (object $grupo) use ($tipo) {
                if ($tipo === TelefonosRepetidos::VARIOS_CASOS) {
                    $grupo->casos = explode('||', (string) $grupo->casos);
                }

                return $grupo;
            });

        $this->auditarBusqueda($request, 'listado_telefonos_repetidos', ['tipo_filtro' => $tipo, 'busqueda' => $texto], $grupos->total());

        return Inertia::render('Telefonos/Repetidos', [
            'grupos' => $grupos,
            'filtros' => ['tipo' => $tipo, 'search' => $texto],
            'totales' => $repetidos->resumen(),
            'lote' => TelefonosRepetidos::LOTE,
        ]);
    }

    /**
     * Los registros del grupo de `$telefono`, lado a lado, con los campos en conflicto y los valores sugeridos.
     */
    public function show(Request $request, Telefono $telefono, TelefonosRepetidos $repetidos): JsonResponse
    {
        AuditarConsultas::registrarAcceso($request->input('identificador'), $telefono, 'detalle_telefono');

        $filas = $repetidos->grupoDe($telefono)->load(['persona:id,nombres,apellidos,ci', 'imeis:imei.id,imei', 'casoVinculado:id,codigo']);

        return response()->json([
            'registros' => $filas,
            'conflictos' => $repetidos->conflictos($filas),
            'valores' => $repetidos->valoresSugeridos($filas),
        ]);
    }

    public function unir(Request $request, Telefono $telefono, TelefonosRepetidos $repetidos): RedirectResponse
    {
        $filas = $repetidos->grupoDe($telefono);

        $datos = $request->validate([
            'registros' => ['required', 'array'],
            'registros.*' => ['integer'],
            'numero_celular' => ['required', 'string', 'max:25', $this->reglaMismoNumero($telefono)],
            ...Telefono::REGLAS_DATOS,
            // La persona vinculada se elige entre las de los registros (o ninguna): no se vincula a alguien nuevo aquí.
            'persona_id' => ['nullable', Rule::in($filas->pluck('persona_id')->filter()->all())],
        ], [
            'persona_id.in' => 'Elija una de las personas vinculadas a estos registros.',
        ], [
            'numero_celular' => 'número celular',
        ]);

        $vistas = collect($datos['registros'])->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($filas->count() < 2) {
            return back()->with('error', 'Este número ya no está repetido en este caso.');
        }

        if ($vistas !== $filas->modelKeys()) {
            return back()->with('error', 'El grupo cambió mientras lo revisaba: vuelva a abrirlo.');
        }

        $principal = $repetidos->unir($filas, $datos + array_fill_keys(TelefonosRepetidos::CAMPOS, null));

        return back()->with('success', 'Se unieron '.$filas->count()." registros repetidos en el teléfono {$principal->numero_celular}.");
    }

    public function unirSinConflicto(TelefonosRepetidos $repetidos): RedirectResponse
    {
        $resultado = $repetidos->unirSinConflicto();

        if ($resultado['grupos'] === 0) {
            return back()->with('message', $resultado['revisar'] > 0
                ? "No se unió ningún grupo: {$resultado['revisar']} necesitan revisarse uno por uno."
                : 'No hay copias para unir.');
        }

        $mensaje = "Se unieron {$resultado['grupos']} grupos ({$resultado['eliminados']} repetidos eliminados de forma recuperable).";

        if ($resultado['pendientes'] > 0) {
            $mensaje .= " Quedan {$resultado['pendientes']}: vuelva a pulsar «Unir todas».";
        }

        if ($resultado['revisar'] > 0) {
            $mensaje .= " {$resultado['revisar']} necesitan revisarse uno por uno.";
        }

        return back()->with('success', $mensaje);
    }

    /**
     * El número final puede cambiar de formato («7123-4567» → «71234567») pero no ser otro número.
     */
    private function reglaMismoNumero(Telefono $telefono): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($telefono): void {
            if (is_string($valor) && Telefono::normalizarNumero($valor) !== Telefono::normalizarNumero($telefono->numero_celular)) {
                $fallar('El número final debe ser el mismo del grupo (sólo puede cambiar cómo está escrito).');
            }
        };
    }
}
