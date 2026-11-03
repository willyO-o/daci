<?php

namespace App\Http\Controllers;

use App\Models\AuditarConsultas;
use App\Models\EvidenciaArchivo;
use App\Models\EvidenciaArticulo;
use App\Support\Evidencias\CoincidenciasEvidencia;
use App\Support\Evidencias\ReglasEvidencia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Consulta de evidencias (`consultas.evidencias`, D-041): busca ARTÍCULOS (lo que se consulta es «¿este celular está
 * secuestrado?») por IMEI o serie, CUD, código o acta, descripción, quien lo recogió, funcionario o lugar, como las
 * otras consultas: filtro, al menos 4 caracteres y resultados que se cargan al desplazarse. Cada búsqueda nueva queda en
 * la Auditoría de consultas (`consulta_evidencias`) con su identificador, y cada detalle abierto se suma a ella.
 */
class ConsultaEvidenciaController extends Controller
{
    /** Filtro => etiqueta (lista blanca: nada del request va a SQL sin pasar por aquí). */
    public const FILTROS = [
        'todos' => 'Todos los campos',
        'imei' => 'IMEI o número de serie',
        'cud' => 'CUD / Caso',
        'codigo' => 'Código o N.° de acta',
        'articulo' => 'Marca, modelo o descripción',
        'recojo' => 'Quien lo recogió (nombre o CI)',
        'funcionario' => 'Funcionario responsable',
        'lugar' => 'Lugar',
    ];

    public const ESTADOS_RECOJO = ['POR_ENTREGAR' => 'Por entregar', 'RECOGIDO' => 'Recogidos'];

    public const MINIMO_CARACTERES = 4;

    public function index(Request $request): JsonResponse|Response
    {
        if (! $request->wantsJson()) {
            return Inertia::render('Consultas/Evidencias', [
                'filtros' => self::FILTROS,
                'estadosRecojo' => self::ESTADOS_RECOJO,
                'minimo' => self::MINIMO_CARACTERES,
                'reglas' => ReglasEvidencia::paraVista(),
            ]);
        }

        $filtro = array_key_exists($request->input('filtro'), self::FILTROS) ? $request->input('filtro') : null;
        $texto = trim((string) $request->input('search'));
        $recojo = array_key_exists($request->input('recojo'), self::ESTADOS_RECOJO) ? $request->input('recojo') : null;

        if ($filtro === null || mb_strlen($texto) < self::MINIMO_CARACTERES) {
            return response()->json(['datos' => [], 'total' => 0, 'page' => 1, 'last_page' => 1]);
        }

        $pagina = EvidenciaArticulo::query()
            ->with([
                'tipo:id,nombre,grupo',
                'evidencia:id,codigo,fecha_hora,lugar,numero_acta,estado,id_caso,id_division',
                'evidencia.caso:id,codigo',
                'evidencia.division:id,division',
                'archivos' => fn ($q) => $q->where('tipo', 'FOTO_ARTICULO')->orderBy('id'),
            ])
            ->whereHas('evidencia')
            ->where(fn (Builder $q) => $this->buscar($q, $filtro, $texto))
            ->when($recojo === 'RECOGIDO', fn (Builder $q) => $q->whereNotNull('fecha_recepcion'))
            ->when($recojo === 'POR_ENTREGAR', fn (Builder $q) => $q->whereNull('fecha_recepcion'))
            ->orderByDesc('id')
            ->paginate($this->tamanoPagina($request, 6));

        if ($request->boolean('nuevo_filtro')) {
            $request->merge(['cantidad_resultados' => $pagina->total()]);
            AuditarConsultas::registrar($request->user(), 'consulta_evidencias', $request, $recojo ? ['estado_recojo' => $recojo] : []);
        }

        return response()->json([
            'datos' => collect($pagina->items())->map(fn (EvidenciaArticulo $a) => $this->tarjeta($a))->values(),
            'total' => $pagina->total(),
            'page' => $pagina->currentPage(),
            'last_page' => $pagina->lastPage(),
        ]);
    }

    /**
     * Detalle de un artículo con su evidencia, sus archivos (los documentos internos sólo con `evidencias.documentos`) y
     * sus coincidencias de IMEI o serie. Se suma a la consulta auditada (`identificador`).
     */
    public function show(Request $request, EvidenciaArticulo $articulo): JsonResponse
    {
        abort_unless($articulo->evidencia()->exists(), 404);

        AuditarConsultas::registrarAcceso($request->input('identificador'), $articulo, 'detalle_articulo_evidencia');

        $articulo->load([
            'tipo:id,nombre,grupo',
            'autorizadoPor:id,name',
            'evidencia.caso:id,codigo',
            'evidencia.division:id,division',
            'evidencia.usuario:id,name',
            'archivos' => fn ($q) => $q->orderBy('id'),
        ]);

        $verDocumentos = $request->user()->can('evidencias.documentos');
        $visibles = $articulo->archivos->filter(fn (EvidenciaArchivo $a) => $verDocumentos || ! $a->privado)->values();

        return response()->json([
            'articulo' => $articulo->makeHidden(['archivos', 'evidencia']),
            'evidencia' => $articulo->evidencia->only(['id', 'codigo', 'fecha_hora', 'lugar', 'detalle_lugar', 'numero_acta', 'funcionario_responsable', 'observaciones', 'estado', 'created_at'])
                + ['caso' => $articulo->evidencia->caso, 'division' => $articulo->evidencia->division, 'usuario' => $articulo->evidencia->usuario, 'articulos_count' => $articulo->evidencia->articulos()->count()],
            'archivos' => ['visibles' => $visibles, 'ocultos' => $articulo->archivos->count() - $visibles->count()],
            'coincidencias' => CoincidenciasEvidencia::de(collect([$articulo]), $articulo->evidencia_id)[$articulo->id] ?? null,
        ]);
    }

    private function buscar(Builder $q, string $filtro, string $texto): void
    {
        $como = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $texto).'%';
        // Varias palabras en cualquier orden de posición: «samsung negro» encuentra «SAMSUNG A12 NEGRO».
        $palabras = '%'.implode('%', preg_split('/\s+/', str_replace(['%', '_'], ['\\%', '\\_'], $texto))).'%';
        // El IMEI se busca sólo con sus dígitos (se aceptan espacios y guiones al escribirlo).
        $digitos = preg_replace('/[\s\-.]+/', '', $texto);
        $comoSerie = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $digitos).'%';

        $imei = fn (Builder $a) => $a->where('imei_1', 'like', $comoSerie)->orWhere('imei_2', 'like', $comoSerie)->orWhere('numero_serie', 'like', $comoSerie)->orWhere('numero_serie', 'like', $como);
        $articulo = fn (Builder $a) => $a->whereRaw("CONCAT_WS(' ', marca, modelo, color, descripcion) LIKE ?", [$palabras]);
        $evidencia = fn (string $columna) => fn (Builder $a) => $a->whereHas('evidencia', fn (Builder $e) => $e->where($columna, 'like', $como));
        $codigo = fn (Builder $a) => $a->whereHas('evidencia', fn (Builder $e) => $e->where('codigo', 'like', $como)->orWhere('numero_acta', 'like', $como));
        $cud = fn (Builder $a) => $a->whereHas('evidencia.caso', fn (Builder $c) => $c->where('codigo', 'like', $como));
        $lugar = fn (Builder $a) => $a->whereHas('evidencia', fn (Builder $e) => $e->where('lugar', 'like', $como)->orWhere('detalle_lugar', 'like', $como));

        match ($filtro) {
            'imei' => $q->where($imei),
            'cud' => $q->where($cud),
            'codigo' => $q->where($codigo),
            'articulo' => $q->where($articulo),
            'recojo' => $q->where('funcionario_recoge', 'like', $como),
            'funcionario' => $q->where($evidencia('funcionario_responsable')),
            'lugar' => $q->where($lugar),
            default => $q->where($imei)->orWhere($articulo)->orWhere($codigo)->orWhere($cud)
                ->orWhere('funcionario_recoge', 'like', $como)->orWhere($evidencia('funcionario_responsable'))->orWhere($lugar),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function tarjeta(EvidenciaArticulo $articulo): array
    {
        $evidencia = $articulo->evidencia;

        return [
            'id' => $articulo->id,
            'tipo' => $articulo->tipo?->only(['nombre', 'grupo']),
            'marca' => $articulo->marca,
            'modelo' => $articulo->modelo,
            'color' => $articulo->color,
            'descripcion' => $articulo->descripcion,
            'imei_1' => $articulo->imei_1,
            'imei_2' => $articulo->imei_2,
            'numero_serie' => $articulo->numero_serie,
            'cantidad' => $articulo->cantidad,
            'unidad_medida' => $articulo->unidad_medida,
            'estado_fisico' => $articulo->estado_fisico,
            'estado_publicacion' => $articulo->estado_publicacion,
            'recogido' => $articulo->recogido,
            'funcionario_recoge' => $articulo->funcionario_recoge,
            'fecha_recepcion' => $articulo->fecha_recepcion?->toDateString(),
            'foto' => $articulo->archivos->first()?->url,
            'fotos' => $articulo->archivos->pluck('url')->values(),
            'evidencia' => [
                'id' => $evidencia->id,
                'codigo' => $evidencia->codigo,
                'fecha_hora' => $evidencia->fecha_hora?->toIso8601String(),
                'lugar' => $evidencia->lugar,
                'numero_acta' => $evidencia->numero_acta,
                'estado' => $evidencia->estado,
                'cud' => $evidencia->caso?->codigo,
                'division' => $evidencia->division?->division,
            ],
        ];
    }
}
