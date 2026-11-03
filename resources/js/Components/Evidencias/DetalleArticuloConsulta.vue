<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import GaleriaArchivos from '@/Components/Evidencias/GaleriaArchivos.vue';
import { usePermisos } from '@/Composables/usePermisos';
import { CLASE_ESTADO, CLASE_PUBLICACION, ETIQUETA_ESTADO, ETIQUETA_PUBLICACION, ICONO_GRUPO, camposDelGrupo, tituloArticulo } from '@/Utils/evidencias';
import { cifra, fecha, fechaHora, guion } from '@/Utils/formato';

/**
 * Detalle de un artículo en la Consulta de evidencias (respuesta de `consultas.evidencias.show`): el artículo, si lo
 * recogió el ciudadano, sus coincidencias de IMEI o serie, sus archivos y la evidencia a la que pertenece.
 */
const props = defineProps({
    /** { articulo, evidencia, archivos: { visibles, ocultos }, coincidencias } */
    detalle: { type: Object, required: true },
    reglas: { type: Object, required: true },
});

const { puede } = usePermisos();

const articulo = computed(() => props.detalle.articulo);
const evidencia = computed(() => props.detalle.evidencia);
const coincidencias = computed(() => props.detalle.coincidencias);
const tiene = (campo) => camposDelGrupo(props.reglas, articulo.value.tipo?.grupo).includes(campo);
</script>

<template>
    <div>
        <header class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <span class="avatar-sm flex-shrink-0"><span class="avatar-title rounded bg-soft-primary text-primary fs-3"><i :class="ICONO_GRUPO[articulo.tipo?.grupo] ?? 'mdi mdi-cube-outline'" /></span></span>
            <h5 class="mb-0 me-auto">{{ tituloArticulo(articulo) }}</h5>
            <span v-if="articulo.recogido" class="badge bg-soft-info text-info fs-12"><i class="ri-user-received-2-line align-bottom" /> Recogido</span>
            <span v-else class="badge bg-soft-warning text-warning fs-12">Por entregar</span>
            <span class="badge fs-12" :class="CLASE_PUBLICACION[articulo.estado_publicacion]">{{ ETIQUETA_PUBLICACION[articulo.estado_publicacion] }}</span>
        </header>

        <div v-if="articulo.recogido" class="alert alert-info py-2 small" role="status">
            <i class="ri-user-received-2-line align-middle me-1" />
            Recogido por <span class="fw-semibold">{{ articulo.funcionario_recoge }}</span> el <span class="cifra">{{ fecha(articulo.fecha_recepcion) }}</span>.
        </div>

        <div v-if="coincidencias" class="alert alert-warning py-2 small" role="status">
            <i class="ri-alarm-warning-line align-middle me-1" />
            <template v-if="coincidencias.imeis.length">
                El IMEI <span class="cifra fw-semibold">{{ coincidencias.imeis.join(', ') }}</span> figura en la tabla de IMEIs de las investigaciones<template v-if="puede('imeis.listar')">
                    (<Link :href="route('imeis.index', { search: coincidencias.imeis[0] })">ver</Link>)</template>.
            </template>
            <template v-if="coincidencias.otras.length">
                También aparece en {{ coincidencias.otras.length === 1 ? 'otra evidencia' : `${coincidencias.otras.length} evidencias más` }}:
                <template v-for="(otra, i) in coincidencias.otras" :key="otra.id">
                    <Link v-if="puede('evidencias.ver')" :href="route('evidencias.show', otra.id)">{{ otra.codigo ?? `#${otra.id}` }}</Link><template v-else>{{ otra.codigo ?? `#${otra.id}` }}</template><template v-if="i < coincidencias.otras.length - 1">, </template>
                </template>.
            </template>
        </div>

        <h6 class="text-uppercase text-muted fs-12 mb-2">Artículo</h6>
        <dl class="row mb-2 datos-consulta">
            <div class="col-md-4 col-6"><dt>Tipo</dt><dd>{{ guion(articulo.tipo?.nombre) }}</dd></div>
            <div v-if="tiene('marca')" class="col-md-4 col-6"><dt>Marca</dt><dd>{{ guion(articulo.marca) }}</dd></div>
            <div v-if="tiene('modelo')" class="col-md-4 col-6"><dt>Modelo</dt><dd>{{ guion(articulo.modelo) }}</dd></div>
            <div v-if="tiene('color')" class="col-md-4 col-6"><dt>Color</dt><dd>{{ guion(articulo.color) }}</dd></div>
            <div v-if="tiene('imei_1')" class="col-md-4 col-6"><dt>IMEI 1</dt><dd class="cifra">{{ guion(articulo.imei_1) }}</dd></div>
            <div v-if="tiene('imei_1')" class="col-md-4 col-6"><dt>IMEI 2</dt><dd class="cifra">{{ guion(articulo.imei_2) }}</dd></div>
            <div v-if="tiene('numero_serie')" class="col-md-4 col-6"><dt>N.° de serie</dt><dd class="cifra">{{ guion(articulo.numero_serie) }}</dd></div>
            <div v-if="tiene('cantidad')" class="col-md-4 col-6"><dt>Cantidad</dt><dd class="cifra">{{ cifra(Number(articulo.cantidad)) }} {{ articulo.unidad_medida ?? '' }}</dd></div>
            <div class="col-md-4 col-6"><dt>Estado físico</dt><dd>{{ guion(articulo.estado_fisico) }}</dd></div>
            <div v-if="articulo.descripcion" class="col-12"><dt>Descripción</dt><dd>{{ articulo.descripcion }}</dd></div>
            <div v-if="articulo.observaciones" class="col-12"><dt>Observaciones</dt><dd class="texto-largo">{{ articulo.observaciones }}</dd></div>
        </dl>

        <GaleriaArchivos :archivos="detalle.archivos.visibles" :tipos="reglas.tiposArchivo" vacio="Sin fotografías ni documentos." />
        <small v-if="detalle.archivos.ocultos" class="text-muted d-block mt-1"><i class="ri-lock-line" /> {{ detalle.archivos.ocultos }} documento(s) interno(s): su usuario no tiene permiso para verlos.</small>

        <div class="d-flex align-items-center gap-2 mt-4 mb-2">
            <h6 class="text-uppercase text-muted fs-12 mb-0 me-auto">Evidencia</h6>
            <Link v-if="puede('evidencias.ver')" :href="route('evidencias.show', evidencia.id)" class="btn btn-sm btn-soft-primary">
                <i class="ri-external-link-line align-bottom me-1" /> Abrir evidencia ({{ evidencia.articulos_count }} artículo{{ evidencia.articulos_count === 1 ? '' : 's' }})
            </Link>
        </div>
        <dl class="row mb-0 datos-consulta">
            <div class="col-md-4 col-6"><dt>Código interno</dt><dd>{{ guion(evidencia.codigo) }} <span class="badge ms-1" :class="CLASE_ESTADO[evidencia.estado]">{{ ETIQUETA_ESTADO[evidencia.estado] }}</span></dd></div>
            <div class="col-md-4 col-6"><dt>CUD / Caso</dt><dd class="cifra">{{ guion(evidencia.caso?.codigo) }}</dd></div>
            <div class="col-md-4 col-6"><dt>N.° de acta</dt><dd>{{ guion(evidencia.numero_acta) }}</dd></div>
            <div class="col-md-4 col-6"><dt>Fecha y hora</dt><dd class="cifra">{{ fechaHora(evidencia.fecha_hora) }}</dd></div>
            <div class="col-md-4 col-6"><dt>Unidad / División</dt><dd>{{ guion(evidencia.division?.division) }}</dd></div>
            <div class="col-md-4 col-6"><dt>Funcionario responsable</dt><dd>{{ guion(evidencia.funcionario_responsable) }}</dd></div>
            <div class="col-12"><dt>Lugar</dt><dd>{{ evidencia.lugar }}<template v-if="evidencia.detalle_lugar"> — {{ evidencia.detalle_lugar }}</template></dd></div>
            <div v-if="evidencia.observaciones" class="col-12"><dt>Observaciones</dt><dd class="texto-largo">{{ evidencia.observaciones }}</dd></div>
            <div class="col-12"><dd class="small text-muted mb-0">Registrada por {{ evidencia.usuario?.name ?? '—' }} el <span class="cifra">{{ fechaHora(evidencia.created_at) }}</span></dd></div>
        </dl>
    </div>
</template>

<style scoped>
.datos-consulta dt {
    font-weight: 500;
    font-size: 0.75rem;
    color: var(--vz-secondary-color);
    margin-bottom: 0.125rem;
}

.datos-consulta dd {
    margin-bottom: 0.75rem;
}

.texto-largo {
    white-space: pre-line;
    max-width: 75ch;
}
</style>
