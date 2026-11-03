<script setup>
import { computed } from 'vue';
import { CLASE_ESTADO, CLASE_PUBLICACION, ETIQUETA_ESTADO, ETIQUETA_PUBLICACION, ICONO_GRUPO, tituloArticulo } from '@/Utils/evidencias';
import { fecha, fechaHora, guion } from '@/Utils/formato';

/**
 * Un artículo en la Consulta de evidencias (cuadrícula o lista): qué es, cómo se identifica (IMEI, serie), de qué
 * evidencia es y si ya lo recogió el ciudadano.
 */
const props = defineProps({
    articulo: { type: Object, required: true },
    vista: { type: String, default: 'grid' },
});

defineEmits(['ver', 'ver-imagenes']);

const titulo = computed(() => tituloArticulo(props.articulo));
const identificacion = computed(() => [
    props.articulo.imei_1 && ['IMEI', props.articulo.imei_1],
    props.articulo.imei_2 && ['IMEI 2', props.articulo.imei_2],
    props.articulo.numero_serie && ['Serie', props.articulo.numero_serie],
].filter(Boolean));
const evidencia = computed(() => props.articulo.evidencia);
</script>

<template>
    <div :class="vista === 'grid' ? 'col-xxl-4 col-md-6 mb-3' : 'col-12 mb-2'">
        <div class="card h-100 mb-0 border" data-tour="tarjeta">
            <div class="card-header border-0 pb-0 pt-3 d-flex align-items-start gap-2">
                <div class="flex-grow-1 min-w-0">
                    <h5 class="card-title mb-1 text-truncate" :title="titulo">{{ titulo }}</h5>
                    <div class="d-flex flex-wrap gap-1">
                        <span v-if="articulo.recogido" class="badge bg-soft-info text-info"><i class="ri-user-received-2-line align-bottom" /> Recogido</span>
                        <span v-else class="badge bg-soft-warning text-warning">Por entregar</span>
                        <span class="badge" :class="CLASE_PUBLICACION[articulo.estado_publicacion]">{{ ETIQUETA_PUBLICACION[articulo.estado_publicacion] }}</span>
                        <span v-if="evidencia.estado !== 'REGISTRADA'" class="badge" :class="CLASE_ESTADO[evidencia.estado]">{{ ETIQUETA_ESTADO[evidencia.estado] }}</span>
                    </div>
                </div>
                <button type="button" class="btn btn-soft-secondary btn-sm flex-shrink-0" title="Ver detalles" data-tour="tarjeta-ver" @click="$emit('ver', articulo)"><i class="ri-eye-line" /></button>
            </div>
            <div class="card-body">
                <div :class="vista === 'grid' ? 'd-flex gap-3' : 'd-md-flex align-items-center gap-3'">
                    <div class="flex-shrink-0">
                        <button
                            type="button"
                            class="btn p-0 border-0"
                            :disabled="!articulo.fotos.length"
                            :aria-label="articulo.fotos.length ? 'Ver fotografías' : 'Sin fotografías'"
                            data-tour="tarjeta-foto"
                            @click="$emit('ver-imagenes', articulo.fotos)"
                        >
                            <img v-if="articulo.foto" :src="articulo.foto" alt="Fotografía del artículo" :class="vista === 'grid' ? 'avatar-lg' : 'avatar-md'" class="rounded" style="object-fit: cover" loading="lazy">
                            <span v-else :class="vista === 'grid' ? 'avatar-lg' : 'avatar-md'" class="d-inline-block">
                                <span class="avatar-title rounded bg-soft-primary text-primary fs-2"><i :class="ICONO_GRUPO[articulo.tipo?.grupo] ?? 'mdi mdi-cube-outline'" /></span>
                            </span>
                        </button>
                    </div>
                    <div class="flex-grow-1 min-w-0" :class="{ 'my-3 my-md-0': vista === 'list' }">
                        <p v-for="[etiqueta, valor] in identificacion" :key="etiqueta" class="mb-1">{{ etiqueta }}: <strong class="cifra">{{ valor }}</strong></p>
                        <p v-if="!identificacion.length && articulo.descripcion" class="mb-1 text-truncate" :title="articulo.descripcion">{{ articulo.descripcion }}</p>
                        <p v-if="articulo.color" class="mb-1 text-muted">Color: {{ articulo.color }}</p>
                        <p v-if="articulo.recogido" class="mb-0 small text-info text-truncate" :title="articulo.funcionario_recoge">
                            Recogió {{ articulo.funcionario_recoge }} el <span class="cifra">{{ fecha(articulo.fecha_recepcion) }}</span>
                        </p>
                    </div>
                    <div class="small" :class="vista === 'grid' ? 'd-none' : 'text-muted text-md-end'">
                        <div>Evidencia <strong>{{ guion(evidencia.codigo) }}</strong></div>
                        <div v-if="evidencia.cud">CUD <span class="cifra">{{ evidencia.cud }}</span></div>
                    </div>
                </div>
                <div v-if="vista === 'grid'" class="border-top mt-3 pt-2 small text-muted">
                    <div class="d-flex justify-content-between gap-2">
                        <span>Evidencia <strong class="text-body">{{ guion(evidencia.codigo) }}</strong></span>
                        <span v-if="evidencia.cud" class="cifra">CUD {{ evidencia.cud }}</span>
                    </div>
                    <div class="text-truncate" :title="evidencia.lugar"><i class="ri-map-pin-line align-bottom" /> {{ evidencia.lugar }}</div>
                    <div><i class="ri-calendar-line align-bottom" /> <span class="cifra">{{ fechaHora(evidencia.fecha_hora) }}</span></div>
                </div>
                <div v-else class="small text-muted mt-1">
                    <i class="ri-calendar-line align-bottom" /> <span class="cifra">{{ fechaHora(evidencia.fecha_hora) }}</span> · <i class="ri-map-pin-line align-bottom" /> {{ evidencia.lugar }}
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.min-w-0 {
    min-width: 0;
}
</style>
