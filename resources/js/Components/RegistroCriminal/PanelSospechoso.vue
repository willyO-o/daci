<script setup>
import { computed } from 'vue';
import { GENEROS, ciCompleto, guion, nombreCompleto, urlArchivo } from '@/Utils/formato';

/**
 * Panel «Fotografías del Sospechoso» del Reconocimiento por fotografía: las fotos frontal y de perfil en grande, los
 * datos de identificación y las señas particulares del registro elegido en la tabla, y el botón para dejar constancia
 * del reconocimiento.
 */
const props = defineProps({
    /** Fila de `ReconocimientoFotograficoController::sospechoso()`; null mientras no hay ninguno elegido. */
    sospechoso: { type: Object, default: null },
    /** Ya se registró su reconocimiento en esta sesión de la pantalla. */
    reconocido: { type: Boolean, default: false },
    /** Cargando la primera página: esqueleto en lugar de «Ningún registro elegido». */
    cargando: { type: Boolean, default: false },
});

const emit = defineEmits(['ver-imagenes', 'registrar']);

const persona = computed(() => props.sospechoso?.persona ?? null);

const vistas = computed(() => [
    { titulo: 'Vista Frontal', ruta: props.sospechoso?.foto_frente },
    { titulo: 'Vista Perfil', ruta: props.sospechoso?.foto_perfil },
]);

const edad = computed(() => {
    if (persona.value?.edad !== null && persona.value?.edad !== undefined) {
        return `${persona.value.edad} años`;
    }

    return props.sospechoso?.edad_aproximada ? `${props.sospechoso.edad_aproximada} (aprox.)` : null;
});

/** Datos de identificación y señas, en el orden en que se comparan; los vacíos no se muestran. */
const datos = computed(() => {
    const s = props.sospechoso;
    if (!s) {
        return [];
    }

    // `corto`: ocupa media fila (dos datos por línea); los textos largos ocupan la fila entera.
    return [
        { etiqueta: 'Nombre', valor: nombreCompleto(persona.value).toUpperCase(), fuerte: true },
        { etiqueta: 'C.I.', valor: ciCompleto(persona.value), cifra: true, corto: true },
        { etiqueta: 'Sexo', valor: GENEROS[persona.value?.genero] ?? persona.value?.genero, corto: true },
        { etiqueta: 'Edad', valor: edad.value, corto: true },
        { etiqueta: 'Nacionalidad', valor: persona.value?.nacionalidad, corto: true },
        { etiqueta: 'Alias', valor: s.alias, corto: true },
        { etiqueta: 'Procedencia', valor: persona.value?.lugar_nacimiento, corto: true },
        { etiqueta: 'Nombre sup.', valor: s.nombre_supuesto, corto: true },
        { etiqueta: 'Estatura / peso', valor: [s.estatura, s.peso].filter(Boolean).join(' · '), corto: true },
        { etiqueta: 'Delitos', valor: s.delitos?.join(', ') || s.especialidad },
        { etiqueta: 'Rasgos', valor: s.rasgos },
        { etiqueta: 'Señas particulares', valor: s.caracteristicas_particulares },
        { etiqueta: 'Modus operandi', valor: s.modus_operandi },
        { etiqueta: 'Zonas de operación', valor: s.zonas_opera },
    ].filter((dato) => dato.valor !== null && dato.valor !== undefined && dato.valor !== '' && dato.valor !== '—');
});

const fotos = computed(() => props.sospechoso?.fotos ?? []);

const ampliar = (ruta) => {
    if (ruta) {
        emit('ver-imagenes', fotos.value, Math.max(0, fotos.value.indexOf(ruta)));
    }
};
</script>

<template>
    <div class="card panel-sospechoso" data-tour="panel">
        <div class="card-header bg-primary d-flex align-items-center gap-2">
            <i class="ri-user-3-fill text-white fs-18" />
            <h5 class="card-title text-white mb-0 flex-grow-1">Fotografías del Sospechoso</h5>
            <span v-if="sospechoso" class="badge bg-light text-primary cifra">NRO {{ guion(sospechoso.nro_registro) }}</span>
        </div>

        <div v-if="!sospechoso && cargando" class="card-body" aria-hidden="true">
            <div class="row g-2 mb-2">
                <div v-for="vista in 2" :key="vista" class="col-6"><span class="esqueleto-panel foto-vista rounded" /></div>
            </div>
            <div class="border rounded p-2">
                <span v-for="ancho in [55, 80, 65, 90, 45, 70]" :key="ancho" class="esqueleto-panel esqueleto-panel--linea" :style="{ width: `${ancho}%` }" />
            </div>
            <span class="esqueleto-panel esqueleto-panel--boton mt-2" />
        </div>

        <div v-else-if="!sospechoso" class="card-body text-center text-muted py-5">
            <div class="avatar-md mx-auto mb-3">
                <div class="avatar-title bg-soft-primary text-primary rounded-circle fs-24"><i class="mdi mdi-face-recognition" /></div>
            </div>
            <h5 class="fs-15 mb-1 text-body">Ningún registro elegido</h5>
            <p class="mb-0">Elija una fila de los resultados para comparar sus fotografías.</p>
        </div>

        <div v-else class="card-body">
            <div class="row g-2 mb-2">
                <div v-for="vista in vistas" :key="vista.titulo" class="col-6">
                    <button
                        type="button"
                        class="foto-vista btn p-0 border-0 w-100 rounded overflow-hidden"
                        :disabled="!vista.ruta"
                        :aria-label="vista.ruta ? `Ampliar ${vista.titulo.toLowerCase()}` : `${vista.titulo}: sin fotografía`"
                        @click="ampliar(vista.ruta)"
                    >
                        <img v-if="vista.ruta" :src="urlArchivo(vista.ruta)" :alt="`${vista.titulo} de ${nombreCompleto(persona)}`" class="foto-vista__imagen">
                        <span v-else class="foto-vista__vacia">
                            <i class="ri-image-line fs-1" />
                            <small>Sin fotografía</small>
                        </span>
                        <span class="foto-vista__titulo"><i class="ri-camera-line me-1" />{{ vista.titulo }}</span>
                    </button>
                </div>
            </div>

            <div class="border rounded">
                <div class="d-flex align-items-center gap-1 px-2 py-1 bg-light border-bottom">
                    <i class="ri-information-fill text-primary" />
                    <h6 class="fs-12 mb-0 flex-grow-1">Información Básica</h6>
                    <span v-if="reconocido" class="badge bg-soft-success text-success"><i class="ri-check-double-line me-1" />Reconocido</span>
                </div>
                <dl class="datos-sospechoso mb-0">
                    <div v-for="dato in datos" :key="dato.etiqueta" class="datos-sospechoso__dato" :class="{ 'datos-sospechoso__dato--ancho': !dato.corto }">
                        <dt>{{ dato.etiqueta }}:</dt>
                        <dd :class="{ cifra: dato.cifra, 'fw-semibold': dato.fuerte }">{{ dato.valor }}</dd>
                    </div>
                </dl>
            </div>

            <button type="button" class="btn btn-primary w-100 mt-2" data-tour="registrar" @click="$emit('registrar', sospechoso)">
                <i class="ri-checkbox-circle-line me-1" /> {{ reconocido ? 'Registrar otro reconocimiento' : 'Registrar Reconocimiento' }}
            </button>
        </div>
    </div>
</template>

<style scoped>
@media (min-width: 1200px) {
    .panel-sospechoso {
        position: sticky;
        top: calc(70px + 1.5rem);
    }
}

.foto-vista {
    position: relative;
    display: block;
    aspect-ratio: 4 / 5;
    background-color: var(--vz-light);
}

.foto-vista:disabled {
    opacity: 1;
}

.foto-vista__imagen {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.foto-vista__vacia {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
    height: 100%;
    color: var(--vz-gray-500);
}

.foto-vista__titulo {
    position: absolute;
    inset: auto 0 0 0;
    padding: 0.4rem 0.5rem;
    background-color: rgba(var(--vz-primary-rgb), 0.92);
    color: #fff;
    font-weight: 500;
    font-size: 0.8125rem;
}

/* Esqueleto mientras llega la primera página (mismo pulso que la tabla). */
.esqueleto-panel {
    display: block;
    background-color: var(--vz-gray-300);
    border-radius: 4px;
    animation: esqueleto-pulso 1.1s ease-in-out infinite alternate;
}

.esqueleto-panel--linea {
    height: 0.65rem;
    margin: 0.35rem 0;
}

.esqueleto-panel--boton {
    height: 2.4rem;
    width: 100%;
}

@keyframes esqueleto-pulso {
    from {
        opacity: 0.45;
    }

    to {
        opacity: 1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .esqueleto-panel {
        animation: none;
    }
}

.datos-sospechoso {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    grid-auto-flow: row dense;
    font-size: 0.75rem;
    line-height: 1.35;
}

.datos-sospechoso__dato {
    padding: 0.2rem 0.5rem;
    border-bottom: 1px solid var(--vz-border-color);
    overflow-wrap: anywhere;
}

.datos-sospechoso__dato--ancho {
    grid-column: 1 / -1;
}

.datos-sospechoso dt,
.datos-sospechoso dd {
    display: inline;
    margin: 0;
}

.datos-sospechoso dt {
    font-weight: 500;
    color: var(--vz-gray-600);
    margin-right: 0.25rem;
}
</style>
