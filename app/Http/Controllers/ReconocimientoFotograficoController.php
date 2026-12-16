<?php

namespace App\Http\Controllers;

use App\Models\AuditarConsultas;
use App\Models\RegistroCriminal;
use App\Support\Antecedentes\BuscadorRegistros;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reconocimiento por fotografía (EREBOR › Registro Criminal): galería de los registros con sus fotos frontal y de
 * perfil, filtrada con el mismo «Filtrar por» de Registro Criminal ({@see BuscadorRegistros}) más sexo, rango de edad
 * y «sólo con fotografía». Quien reconoce compara las fotos y el funcionario deja constancia del reconocimiento.
 *
 * No hay tabla propia (el esquema no se modifica): cada búsqueda y cada reconocimiento quedan en la Auditoría de
 * consultas (`reconocimiento_fotografico` y `reconocimiento_registrado`).
 */
class ReconocimientoFotograficoController extends Controller
{
    /** Filas por página que ofrece «Mostrar». */
    public const TAMANOS = [5, 10, 20];

    private const TAMANO_INICIAL = 10;

    public function __construct(private readonly BuscadorRegistros $buscador) {}

    public function index(Request $request): JsonResponse|Response
    {
        if (! $request->wantsJson()) {
            return Inertia::render('RegistroCriminal/Reconocimiento', [
                'filtrosBusqueda' => $this->buscador->paraVista(),
                'tamanos' => self::TAMANOS,
            ]);
        }

        $criterios = $request->validate([
            'filtro' => ['nullable', 'string', 'max:40'],
            'search' => ['nullable', 'string', 'max:150'],
            'genero' => ['nullable', Rule::in(['MASCULINO', 'FEMENINO'])],
            'edad' => ['nullable', 'string', 'max:9', function (string $atributo, mixed $valor, Closure $fallar) {
                if (BuscadorRegistros::rangoEdad((string) $valor) === null) {
                    $fallar('El rango de edad no es válido.');
                }
            }],
            'con_fotos' => ['nullable', 'boolean'],
            'por_pagina' => ['nullable', 'integer', Rule::in(self::TAMANOS)],
        ]);
        $soloConFotos = $request->boolean('con_fotos', true);

        $pagina = RegistroCriminal::query()
            ->with([
                'persona.pais:id,gentilicio',
                'persona.registroCriminal:id,id_persona,especialidad',
                'division:id,division',
                'fotos:id,id_registro_criminal,tipo,ruta_archivo',
            ])
            ->whereHas('persona')
            ->when($soloConFotos, fn (Builder $q) => $q->whereHas('fotos'))
            ->when(filled($criterios['search'] ?? null), fn (Builder $q) => $this->buscador->aplicar($q, $criterios['filtro'] ?? null, $criterios['search']))
            ->when(filled($criterios['genero'] ?? null), fn (Builder $q) => $this->buscador->aplicar($q, 'genero', $criterios['genero']))
            ->when(filled($criterios['edad'] ?? null), fn (Builder $q) => $this->buscador->aplicar($q, 'edad', $criterios['edad']))
            ->orderByDesc('registro_criminal.created_at')
            ->orderByDesc('registro_criminal.id')
            ->paginate($criterios['por_pagina'] ?? self::TAMANO_INICIAL);

        // Cambiar de página o de tamaño no es una búsqueda nueva: sólo la primera se audita.
        if ($request->boolean('nuevo_filtro')) {
            $request->merge(['cantidad_resultados' => $pagina->total()]);
            AuditarConsultas::registrar($request->user(), 'reconocimiento_fotografico', $request, [
                'genero' => $criterios['genero'] ?? null,
                'edad' => $criterios['edad'] ?? null,
                'solo_con_fotos' => $soloConFotos ? 'Sí' : 'No',
            ]);
        }

        return response()->json([
            'datos' => collect($pagina->items())->map(fn (RegistroCriminal $registro) => $this->sospechoso($registro))->values(),
            'current_page' => $pagina->currentPage(),
            'last_page' => $pagina->lastPage(),
            'per_page' => $pagina->perPage(),
            'from' => $pagina->firstItem(),
            'to' => $pagina->lastItem(),
            'total' => $pagina->total(),
        ]);
    }

    /**
     * Deja constancia de que el registro fue reconocido, con quién lo reconoció, el caso y las observaciones. Se suma a
     * la búsqueda de la que salió (`identificador`).
     */
    public function registrar(Request $request, RegistroCriminal $registroCriminal): JsonResponse
    {
        $datos = $request->validate([
            'reconocido_por' => ['nullable', 'string', 'max:150'],
            'cud' => ['nullable', 'string', 'max:60'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'identificador' => ['nullable', 'string', 'max:64'],
        ]);

        AuditarConsultas::registrarReconocimiento($request->user(), $registroCriminal, $datos);

        return response()->json(['success' => 'Reconocimiento registrado.']);
    }

    /**
     * Lo que muestra la fila y el panel de fotos: datos de identificación y señas particulares.
     *
     * @return array<string, mixed>
     */
    private function sospechoso(RegistroCriminal $registro): array
    {
        $persona = $registro->persona;

        return [
            ...$registro->only(['id', 'nro_registro', 'nombre_supuesto', 'especialidad', 'edad_aproximada', 'estatura', 'peso',
                'rasgos', 'caracteristicas_particulares', 'modus_operandi', 'zonas_opera']),
            'alias' => $registro->alias ?: $persona->alias,
            'fecha_registro' => $registro->fecha_registro?->toDateString(),
            'division' => $registro->division?->division,
            'foto_frente' => $registro->fotos->firstWhere('tipo', 'FRONTAL')?->ruta_archivo,
            'foto_perfil' => $registro->fotos->firstWhere('tipo', 'LATERAL')?->ruta_archivo,
            'fotos' => $registro->fotos->pluck('ruta_archivo')->values(),
            // Todos los delitos (especialidades) de la persona, no sólo el de este registro.
            'delitos' => $persona->registroCriminal->pluck('especialidad')->filter()->map(fn (string $delito) => trim($delito))->unique()->values(),
            'persona' => [
                ...$persona->only(['id', 'nombres', 'apellidos', 'ci', 'complemento', 'genero', 'lugar_nacimiento']),
                'edad' => $persona->fecha_nacimiento?->age,
                'nacionalidad' => $persona->pais?->gentilicio,
            ],
        ];
    }
}
