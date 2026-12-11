<?php

namespace App\Http\Controllers;

use App\Models\AuditarConsultas;
use App\Models\Caso;
use App\Models\Telefono;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TelefonoController extends Controller
{
    public function index(Request $request): Response
    {
        $telefonos = Telefono::query()
            ->with(['persona:id,nombres,apellidos,ci', 'imeis:imei.id,imei', 'casoVinculado:id,codigo'])
            ->when($request->filled('search'), fn (Builder $q) => $this->buscar($q, $request->input('filtro'), (string) $request->input('search')))
            ->orderByDesc('id')
            ->paginate($this->tamanoPagina($request))
            ->withQueryString();

        $this->auditarBusqueda($request, 'listado_telefonos', ['tipo_filtro' => $request->input('filtro'), 'busqueda' => $request->input('search')], $telefonos->total());

        return Inertia::render('Telefonos/Index', [
            'telefonos' => $telefonos,
            'filtros' => $request->only(['search', 'filtro']),
        ]);
    }

    /**
     * «Registrar Teléfono» como página propia: sólo el formulario, sin el listado (permiso `telefonos.crear`).
     */
    public function create(): Response
    {
        return Inertia::render('Telefonos/Registrar');
    }

    public function store(Request $request): RedirectResponse
    {
        Telefono::create([...$this->validar($request), ...Caso::columnas($request->input('id_caso'), 'caso')]);

        return back()->with('success', 'Teléfono registrado correctamente.');
    }

    public function show(Request $request, Telefono $telefono): JsonResponse
    {
        AuditarConsultas::registrarAcceso($request->input('identificador'), $telefono, 'detalle_telefono');

        return response()->json($telefono->load(['persona:id,nombres,apellidos,ci', 'imeis:imei.id,imei', 'casoVinculado:id,codigo']));
    }

    public function update(Request $request, Telefono $telefono): RedirectResponse
    {
        $telefono->update([...$this->validar($request, $telefono), ...Caso::columnas($request->input('id_caso'), 'caso', $telefono)]);

        return back()->with('success', 'Teléfono actualizado correctamente.');
    }

    public function destroy(Telefono $telefono): RedirectResponse
    {
        $telefono->delete();

        return back()->with('success', 'Teléfono eliminado correctamente.');
    }

    /**
     * Elimina varios teléfonos a la vez (selección del listado, hasta una página). Igual que eliminar uno: queda
     * `deleted_at` y cada uno en la Auditoría de cambios. Todo o nada.
     */
    public function destroyMany(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer', 'distinct', Rule::exists('telefono', 'id')->whereNull('deleted_at')],
        ], [
            'ids.required' => 'Seleccione al menos un teléfono.',
            'ids.max' => 'Puede eliminar hasta 100 teléfonos a la vez.',
            'ids.*.exists' => 'Alguno de los teléfonos seleccionados ya fue eliminado: actualice el listado.',
        ]);

        $eliminados = DB::transaction(fn () => Telefono::query()->whereKey($datos['ids'])->lockForUpdate()->get()
            ->each(fn (Telefono $telefono) => $telefono->delete())
            ->count());

        return back()->with('success', $eliminados === 1 ? 'Se eliminó 1 teléfono.' : "Se eliminaron {$eliminados} teléfonos.");
    }

    public function vincularPersona(Request $request, Telefono $telefono): RedirectResponse
    {
        $datos = $request->validate(['persona_id' => ['required', 'exists:persona,id']], ['persona_id.required' => 'Seleccione una persona.']);

        $telefono->update($datos);

        return back()->with('success', 'Persona vinculada correctamente.');
    }

    /**
     * Buscador de teléfonos para vincular IMEIs (máximo 30 resultados).
     */
    public function searchTelefonos(Request $request): JsonResponse
    {
        $texto = str_replace('%', ' ', (string) $request->input('q', ''));

        $telefonos = Telefono::query()
            ->select(['id', 'numero_celular', 'persona_id'])
            ->with('persona:id,nombres,apellidos')
            ->when($texto !== '', fn (Builder $q) => $q->where(function (Builder $q2) use ($texto) {
                $q2->where('numero_celular', 'like', "%{$texto}%")
                    ->orWhereHas('persona', fn (Builder $p) => $p->whereRaw("CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, '')) LIKE ?", ["%{$texto}%"]));
            }))
            ->orderBy('numero_celular')
            ->limit(30)
            ->get()
            ->map(fn (Telefono $telefono) => [
                'id' => $telefono->id,
                'text' => $telefono->numero_celular.($telefono->persona ? ' - '.$telefono->persona->nombres.' '.$telefono->persona->apellidos : ''),
            ]);

        return response()->json($telefonos);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?Telefono $telefono = null): array
    {
        return $request->validate([
            'numero_celular' => ['required', 'string', 'max:25', $this->reglaNumeroNoRepetido($telefono)],
            'id_caso' => Caso::reglaId(),
            ...Telefono::REGLAS_DATOS,
        ], [
            'id_caso.exists' => 'El caso elegido ya no existe.',
        ], [
            'numero_celular' => 'número celular',
        ]) + array_fill_keys(['numero_celular', ...array_keys(Telefono::REGLAS_DATOS)], null);
    }

    /**
     * El número no puede estar ya registrado, aunque se haya escrito distinto («7123 4567», «+591 71234567»). Al editar
     * sólo se verifica si el número cambió, para no bloquear filas antiguas que ya estaban repetidas.
     */
    private function reglaNumeroNoRepetido(?Telefono $telefono): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($telefono): void {
            if (! is_string($valor) || blank($valor)) {
                return;
            }

            if ($telefono && Telefono::normalizarNumero($telefono->numero_celular) === Telefono::normalizarNumero($valor)) {
                return;
            }

            $existente = Telefono::buscarPorNumero($valor, $telefono?->id);

            if ($existente === null) {
                return;
            }

            if ($existente->trashed()) {
                $fallar("Este número ya está registrado en un teléfono eliminado ({$existente->numero_celular}).");

                return;
            }

            $fallar($existente->numero_celular === trim($valor)
                ? 'Este número ya está registrado.'
                : "Este número ya está registrado como {$existente->numero_celular}.");
        };
    }

    /**
     * Por número: lo escrito tal cual y, además, el número sin espacios, guiones ni `+591`, para que «71234567» también
     * encuentre «7123 4567» (así «Ver repetidos» muestra todos los registros del número).
     */
    private function buscarNumero(Builder $consulta, string $como, string $texto): Builder
    {
        $normalizado = str_replace(['%', '_'], '', Telefono::normalizarNumero($texto));

        return $consulta->where('numero_celular', 'like', $como)
            ->when($normalizado !== '', fn (Builder $q) => $q->orWhereRaw(Telefono::sqlNumeroNormalizado().' LIKE ?', ["%{$normalizado}%"]));
    }

    private function buscar(Builder $consulta, ?string $filtro, string $texto): void
    {
        $como = '%'.str_replace('%', ' ', $texto).'%';

        $consulta->where(function (Builder $q) use ($filtro, $como, $texto) {
            match ($filtro) {
                'numero' => $this->buscarNumero($q, $como, $texto),
                'imei' => $q->whereHas('imeis', fn (Builder $i) => $i->where('imei', 'like', $como)),
                'ci_persona' => $q->whereHas('persona', fn (Builder $p) => $p->where('ci', 'like', $como)),
                'nombre_persona' => $q->whereHas('persona', fn (Builder $p) => $p->whereRaw("CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, '')) LIKE ?", [$como])),
                'callap' => $q->where('callapp', 'like', $como),
                'truecall' => $q->where('truecall', 'like', $como),
                'uninet' => $q->where('uninet', 'like', $como),
                'respuesta_requerimiento' => $q->where('respuesta_requerimiento', 'like', $como),
                default => $q->where('numero_celular', 'like', $como)
                    ->orWhere('caso', 'like', $como)
                    ->orWhere('persona_caso', 'like', $como)
                    ->orWhereHas('persona', fn (Builder $p) => $p->where('ci', 'like', $como)
                        ->orWhereRaw("CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, '')) LIKE ?", [$como])),
            };
        });
    }
}
