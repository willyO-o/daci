<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import PageHeader from '@/Components/Layout/PageHeader.vue';
import BaseModal from '@/Components/Ui/BaseModal.vue';
import BotonAyuda from '@/Components/Ui/BotonAyuda.vue';
import CampoError from '@/Components/Ui/CampoError.vue';
import EstadoVacio from '@/Components/Ui/EstadoVacio.vue';
import Paginacion from '@/Components/Ui/Paginacion.vue';
import VisorImagenes from '@/Components/Ui/VisorImagenes.vue';
import BuscadorRegistros from '@/Components/RegistroCriminal/BuscadorRegistros.vue';
import DetalleRegistro from '@/Components/RegistroCriminal/DetalleRegistro.vue';
import PanelSospechoso from '@/Components/RegistroCriminal/PanelSospechoso.vue';
import { useFormularioJson } from '@/Composables/useFormularioJson';
import { useNotificacion } from '@/Composables/useNotificacion';
import { usePermisos } from '@/Composables/usePermisos';
import { useTour } from '@/Composables/useTour';
import { GENEROS, ciCompleto, cifra, guion, nombreCompleto, urlArchivo } from '@/Utils/formato';
import { guiaReconocimientoFotografico } from '@/Utils/guias';
import { http } from '@/Utils/http';
import { MINIMO_LISTADO, busquedaCompleta } from '@/Utils/registroCriminal';
import { nuevoIdentificador } from '@/Utils/uuid';

/**
 * Reconocimiento por fotografía: quien reconoce compara las fotos frontal y de perfil de los registros (filtrados con
 * el mismo «Filtrar por» de Registro Criminal, más sexo, edad y «sólo con fotografía») y el funcionario deja
 * constancia del reconocimiento. Cada búsqueda, cada detalle abierto y cada reconocimiento quedan en la Auditoría de
 * consultas.
 */
const props = defineProps({
    /** Filtros de «Filtrar por» (`BuscadorRegistros::paraVista()`). */
    filtrosBusqueda: { type: Array, required: true },
    /** Filas por página de «Mostrar». */
    tamanos: { type: Array, default: () => [5, 10, 20] },
});

const { puede } = usePermisos();
const { exito, errorDeRespuesta } = useNotificacion();

const { iniciar: iniciarGuia } = useTour();
const abrirGuia = () => iniciarGuia(guiaReconocimientoFotografico());

/** Rangos de edad rápidos («desde-hasta», el mismo formato del filtro «Edad (rango)»). */
const RANGOS_EDAD = [
    { valor: '-17', etiqueta: 'Menor de 18' },
    { valor: '18-25', etiqueta: '18 a 25 años' },
    { valor: '26-35', etiqueta: '26 a 35 años' },
    { valor: '36-45', etiqueta: '36 a 45 años' },
    { valor: '46-60', etiqueta: '46 a 60 años' },
    { valor: '61-', etiqueta: 'Más de 60' },
];

const VACIOS = { filtro: '', search: '', genero: '', edad: '', con_fotos: true };

const filtros = reactive({ ...VACIOS });
/** Criterios de la última búsqueda (los que muestra la tabla). */
const aplicados = ref({ ...VACIOS });
const porPagina = ref(10);
const identificador = ref(null);

const resultado = ref(null);
const cargando = ref(false);
const fallo = ref(false);
let peticion = 0;

const elegido = ref(null);
/** Registros reconocidos en esta visita a la pantalla (para marcarlos en la tabla). */
const reconocidos = ref(new Set());

const criterios = () => ({ ...filtros, search: filtros.search.trim() });

// Sin texto vale (sólo sexo, edad o fotos); con texto, completo para su filtro (3 caracteres en los de texto).
const busquedaValida = computed(() => {
    const texto = filtros.search.trim();

    return texto === '' || busquedaCompleta(props.filtrosBusqueda, filtros.filtro, texto, MINIMO_LISTADO);
});

const sinAplicar = computed(() => JSON.stringify(criterios()) !== JSON.stringify(aplicados.value));

const datos = computed(() => resultado.value?.datos ?? []);

/**
 * @param {number} pagina
 * @param {boolean} nueva  búsqueda nueva: se audita con un identificador nuevo
 */
const cargar = async (pagina = 1, nueva = false) => {
    const numero = ++peticion;
    cargando.value = true;
    fallo.value = false;

    const { con_fotos: conFotos, ...resto } = aplicados.value;
    try {
        const { data } = await http.get(route('registro-criminal.reconocimiento'), {
            params: {
                ...resto,
                con_fotos: conFotos ? 1 : 0,
                por_pagina: porPagina.value,
                page: pagina,
                identificador: identificador.value,
                ...(nueva ? { nuevo_filtro: 1 } : {}),
            },
        });
        if (numero !== peticion) {
            return;
        }
        resultado.value = data;
        // Se mantiene el elegido si sigue a la vista; si no, el primero de la página (como una hoja del álbum).
        if (!data.datos.some((fila) => fila.id === elegido.value?.id)) {
            elegido.value = data.datos[0] ?? null;
        }
    } catch (err) {
        if (numero === peticion) {
            fallo.value = true;
            errorDeRespuesta(err);
        }
    } finally {
        if (numero === peticion) {
            cargando.value = false;
        }
    }
};

const aplicar = () => {
    if (!busquedaValida.value) {
        return;
    }
    aplicados.value = criterios();
    identificador.value = nuevoIdentificador();
    elegido.value = null;
    cargar(1, true);
};

const limpiar = () => {
    Object.assign(filtros, VACIOS);
    aplicar();
};

const cambiarTamano = () => cargar(1);

onMounted(aplicar);

// Tabla: clic o Enter eligen la fila; las flechas recorren los registros como un álbum.
const filas = ref([]);
const elegir = (fila) => {
    elegido.value = fila;
};
const mover = async (indice, paso) => {
    const destino = indice + paso;
    if (destino < 0 || destino >= datos.value.length) {
        return;
    }
    elegir(datos.value[destino]);
    await nextTick();
    filas.value[destino]?.focus();
};

const edad = (fila) => fila.persona.edad ?? fila.edad_aproximada;
const procedencia = (fila) => fila.persona.lugar_nacimiento || fila.persona.nacionalidad;
const SEXO = {
    MASCULINO: { letra: 'M', clase: 'bg-soft-info text-info' },
    FEMENINO: { letra: 'F', clase: 'bg-soft-danger text-danger' },
};

// Detalle completo (la misma ficha de Registro Criminal), sumado a la búsqueda auditada.
const modalDetalle = ref(false);
const detalle = ref(null);
const verDetalle = async (fila) => {
    detalle.value = null;
    modalDetalle.value = true;
    try {
        detalle.value = (await http.get(route('registro-criminal.show', fila.id), { params: { identificador: identificador.value } })).data;
    } catch (err) {
        modalDetalle.value = false;
        errorDeRespuesta(err);
    }
};

const visor = ref(false);
const imagenes = ref([]);
const inicio = ref(0);
const verImagenes = (rutas, desde = 0) => {
    if (rutas?.length) {
        imagenes.value = rutas;
        inicio.value = desde;
        visor.value = true;
    }
};

// Constancia del reconocimiento.
const modalReconocimiento = ref(false);
const aReconocer = ref(null);
const formulario = useFormularioJson({ reconocido_por: '', cud: '', observaciones: '' });
const abrirReconocimiento = (fila) => {
    aReconocer.value = fila;
    formulario.reiniciar();
    modalReconocimiento.value = true;
};
const registrar = async () => {
    try {
        await formulario.enviar(route('registro-criminal.reconocimiento.registrar', aReconocer.value.id), 'post', (valores) => ({
            ...valores,
            identificador: identificador.value,
        }));
        reconocidos.value = new Set([...reconocidos.value, aReconocer.value.id]);
        modalReconocimiento.value = false;
        exito(`Se registró el reconocimiento de ${nombreCompleto(aReconocer.value.persona)}.`);
    } catch (err) {
        if (err.response?.status !== 422) {
            errorDeRespuesta(err);
        }
    }
};
</script>

<template>
    <div>
        <PageHeader titulo="Reconocimiento por Fotografía" :migas="[{ etiqueta: 'EREBOR' }, { etiqueta: 'Registro Criminal', ruta: puede('registro_criminal.listar') ? 'registro-criminal.index' : undefined }, { etiqueta: 'Reconocimiento por Fotografía' }]">
            <template #acciones>
                <BotonAyuda @click="abrirGuia" />
            </template>
        </PageHeader>

        <div class="d-flex align-items-center gap-3 mb-3">
            <div class="avatar-sm flex-shrink-0">
                <div class="avatar-title bg-primary text-white rounded fs-22"><i class="mdi mdi-face-recognition" /></div>
            </div>
            <p class="text-muted mb-0">
                Compare las fotografías y seleccione al sospechoso que coincida con el individuo. Use las flechas
                <kbd>↑</kbd> <kbd>↓</kbd> para recorrer los resultados.
            </p>
        </div>

        <div class="row">
            <div class="col-xl-5 order-2 order-xl-1">
                <PanelSospechoso
                    :sospechoso="elegido"
                    :cargando="cargando && !elegido"
                    :reconocido="elegido ? reconocidos.has(elegido.id) : false"
                    @ver-imagenes="verImagenes"
                    @registrar="abrirReconocimiento"
                />
            </div>

            <div class="col-xl-7 order-1 order-xl-2">
                <div class="card">
                    <div class="card-header d-flex align-items-center gap-2">
                        <i class="ri-filter-3-line text-primary fs-18" />
                        <h5 class="card-title mb-0 flex-grow-1">Filtros de Búsqueda</h5>
                        <span v-if="sinAplicar" class="badge bg-soft-warning text-warning">Hay cambios sin aplicar</span>
                    </div>
                    <div class="card-body">
                        <form class="row g-3 align-items-end" @submit.prevent="aplicar">
                            <div class="col-12">
                                <label class="form-label">Filtrar por</label>
                                <BuscadorRegistros
                                    v-model:filtro="filtros.filtro"
                                    v-model:search="filtros.search"
                                    :grupos="filtrosBusqueda"
                                    placeholder="Buscar por nombre, C.I. o alias..."
                                    con-icono
                                />
                            </div>
                            <div class="col-sm-6 col-lg-3">
                                <label for="reconocimiento-sexo" class="form-label">Sexo</label>
                                <select id="reconocimiento-sexo" v-model="filtros.genero" class="form-select" data-tour="sexo">
                                    <option value="">Todos</option>
                                    <option v-for="(etiqueta, valor) in GENEROS" :key="valor" :value="valor">{{ etiqueta }}</option>
                                </select>
                            </div>
                            <div class="col-sm-6 col-lg-3">
                                <label for="reconocimiento-edad" class="form-label">Edad aprox.</label>
                                <select id="reconocimiento-edad" v-model="filtros.edad" class="form-select" data-tour="edad">
                                    <option value="">Todas</option>
                                    <option v-for="rango in RANGOS_EDAD" :key="rango.valor" :value="rango.valor">{{ rango.etiqueta }}</option>
                                </select>
                            </div>
                            <div class="col-sm-6 col-lg-3">
                                <div class="form-check form-switch mb-2" data-tour="con-fotos">
                                    <input id="reconocimiento-fotos" v-model="filtros.con_fotos" class="form-check-input" type="checkbox" role="switch">
                                    <label class="form-check-label" for="reconocimiento-fotos">Sólo con fotografía</label>
                                </div>
                            </div>
                            <div class="col-sm-6 col-lg-3 d-flex gap-2">
                                <button type="button" class="btn btn-light" title="Quitar todos los filtros" @click="limpiar"><i class="ri-refresh-line" /></button>
                                <button type="submit" class="btn btn-primary flex-grow-1" :disabled="!busquedaValida" data-tour="aplicar">
                                    <i class="ri-filter-2-line me-1" /> Aplicar Filtros
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card" data-tour="resultados" :aria-busy="cargando">
                    <div class="card-header bg-primary d-flex align-items-center gap-2">
                        <i class="ri-list-check text-white fs-18" />
                        <h5 class="card-title text-white mb-0 flex-grow-1">Resultados</h5>
                        <span v-if="cargando" class="text-white small" role="status">
                            <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" />Buscando…
                        </span>
                        <span v-else-if="resultado" class="text-white-50">Total: <strong class="text-white cifra">{{ cifra(resultado.total) }}</strong> {{ resultado.total === 1 ? 'registro' : 'registros' }}</span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 tabla-reconocimiento">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col" class="text-center">#</th>
                                    <th scope="col">Fotos</th>
                                    <th scope="col">Nombre / Alias</th>
                                    <th scope="col">C.I.</th>
                                    <th scope="col" class="text-center">Sexo</th>
                                    <th scope="col" class="text-center">Edad</th>
                                    <th scope="col">Procedencia</th>
                                    <th scope="col" class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Esqueleto con la forma de las filas reales: nada salta al llegar los datos. -->
                                <template v-if="cargando">
                                    <tr v-for="numero in porPagina" :key="`esqueleto-${numero}`" aria-hidden="true">
                                        <td class="text-center"><span class="esqueleto esqueleto--numero" /></td>
                                        <td>
                                            <div class="d-flex gap-1">
                                                <span class="esqueleto miniatura" />
                                                <span class="esqueleto miniatura" />
                                            </div>
                                        </td>
                                        <td>
                                            <span class="esqueleto d-block mb-1" :style="{ width: `${60 + ((numero * 13) % 30)}%` }" />
                                            <span class="esqueleto d-block esqueleto--corto" />
                                        </td>
                                        <td><span class="esqueleto esqueleto--ci" /></td>
                                        <td class="text-center"><span class="esqueleto esqueleto--sexo" /></td>
                                        <td class="text-center"><span class="esqueleto esqueleto--numero" /></td>
                                        <td><span class="esqueleto d-block" :style="{ width: `${45 + ((numero * 17) % 35)}%` }" /></td>
                                        <td class="text-center"><span class="esqueleto esqueleto--boton" /></td>
                                    </tr>
                                </template>
                                <template v-else>
                                    <tr
                                        v-for="(fila, indice) in datos"
                                        :key="fila.id"
                                        :ref="(el) => (filas[indice] = el)"
                                        tabindex="0"
                                        class="fila-sospechoso"
                                        :class="{ 'fila-sospechoso--elegida': fila.id === elegido?.id }"
                                        :aria-selected="fila.id === elegido?.id"
                                        :data-tour="indice === 0 ? 'fila' : undefined"
                                        @click="elegir(fila)"
                                        @keydown.enter.prevent="elegir(fila)"
                                        @keydown.down.prevent="mover(indice, 1)"
                                        @keydown.up.prevent="mover(indice, -1)"
                                    >
                                        <td class="text-center text-muted cifra">{{ (resultado.from ?? 1) + indice }}</td>
                                        <td>
                                            <div class="d-flex gap-1">
                                                <template v-for="(ruta, lado) in { Frontal: fila.foto_frente, Perfil: fila.foto_perfil }" :key="lado">
                                                    <img v-if="ruta" :src="urlArchivo(ruta)" :alt="`${lado} de ${nombreCompleto(fila.persona)}`" class="miniatura rounded" loading="lazy">
                                                    <span v-else class="miniatura miniatura--vacia rounded" :title="`Sin foto ${lado.toLowerCase()}`"><i class="ri-user-line" /></span>
                                                </template>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="fw-medium">{{ nombreCompleto(fila.persona) }}</div>
                                            <small v-if="fila.alias" class="text-muted">Alias: {{ fila.alias }}</small>
                                            <span v-if="reconocidos.has(fila.id)" class="badge bg-soft-success text-success ms-1"><i class="ri-check-line" /> Reconocido</span>
                                        </td>
                                        <td class="cifra text-nowrap">{{ ciCompleto(fila.persona) }}</td>
                                        <td class="text-center">
                                            <span v-if="SEXO[fila.persona.genero]" class="badge" :class="SEXO[fila.persona.genero].clase" :title="GENEROS[fila.persona.genero]">{{ SEXO[fila.persona.genero].letra }}</span>
                                            <span v-else class="text-muted">—</span>
                                        </td>
                                        <td class="text-center cifra">
                                            {{ guion(edad(fila)) }}
                                            <small v-if="fila.persona.edad == null && fila.edad_aproximada" class="d-block text-muted">aprox.</small>
                                        </td>
                                        <td>{{ guion(procedencia(fila)) }}</td>
                                        <td class="text-center">
                                            <button
                                                v-if="puede('registro_criminal.ver')"
                                                type="button"
                                                class="btn btn-sm btn-soft-primary px-2 py-1 fs-11"
                                                :data-tour="indice === 0 ? 'ver' : undefined"
                                                @click.stop="verDetalle(fila)"
                                            >
                                                <i class="ri-eye-line align-bottom me-1" />Ver
                                            </button>
                                            <button v-else type="button" class="btn btn-sm btn-soft-primary px-2 py-1 fs-11" @click.stop="elegir(fila)">Elegir</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <EstadoVacio
                        v-if="!cargando && fallo"
                        titulo="No se pudieron cargar los registros"
                        texto="Revise su conexión e intente de nuevo."
                        icono="ri-error-warning-line"
                    >
                        <button type="button" class="btn btn-soft-primary btn-sm" @click="cargar(resultado?.current_page ?? 1)">Reintentar</button>
                    </EstadoVacio>
                    <EstadoVacio
                        v-else-if="!cargando && resultado && !datos.length"
                        titulo="No se encontraron registros"
                        :texto="aplicados.con_fotos ? 'Pruebe con menos filtros o desactive «Sólo con fotografía».' : 'Pruebe con menos filtros.'"
                    />

                    <div v-if="resultado?.total" class="card-body pt-0 d-flex flex-wrap align-items-end justify-content-between gap-3">
                        <Paginacion class="flex-grow-1" :paginado="resultado" entidad="registros" :deshabilitado="cargando" @ir="cargar" />
                        <div class="d-flex align-items-center gap-2">
                            <label for="reconocimiento-mostrar" class="text-muted small mb-0">Mostrar</label>
                            <select id="reconocimiento-mostrar" v-model.number="porPagina" class="form-select form-select-sm w-auto" @change="cambiarTamano">
                                <option v-for="tamano in tamanos" :key="tamano" :value="tamano">{{ tamano }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <BaseModal v-model="modalDetalle" titulo="Detalles del Registro" tamano="xl" centrado>
            <DetalleRegistro v-if="detalle" :registro="detalle" :identificador="identificador" />
            <div v-else class="text-center py-5"><div class="spinner-border text-primary" role="status" /><p class="text-muted mt-2 mb-0">Cargando detalles...</p></div>
            <template #pie="{ cerrar }">
                <button type="button" class="btn btn-light" @click="cerrar">Cerrar</button>
            </template>
        </BaseModal>

        <BaseModal v-model="modalReconocimiento" titulo="Registrar Reconocimiento" centrado estatico>
            <form v-if="aReconocer" id="formulario-reconocimiento" @submit.prevent="registrar">
                <div class="d-flex align-items-center gap-3 p-2 mb-3 rounded bg-light">
                    <img v-if="aReconocer.foto_frente" :src="urlArchivo(aReconocer.foto_frente)" alt="" class="avatar-md rounded" style="object-fit: cover">
                    <div>
                        <h6 class="mb-1">{{ nombreCompleto(aReconocer.persona) }}</h6>
                        <p class="text-muted mb-0 small">C.I. <span class="cifra">{{ ciCompleto(aReconocer.persona) }}</span> · Registro Nro. <span class="cifra">{{ guion(aReconocer.nro_registro) }}</span></p>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="reconocido-por" class="form-label">Persona que reconoce</label>
                    <input id="reconocido-por" v-model="formulario.datos.reconocido_por" v-mayuscula type="text" maxlength="150" class="form-control" :class="{ 'is-invalid': formulario.errores.value.reconocido_por }" placeholder="Víctima, denunciante o testigo">
                    <CampoError :mensaje="formulario.errores.value.reconocido_por" />
                </div>
                <div class="mb-3">
                    <label for="reconocimiento-cud" class="form-label">CUD / caso</label>
                    <input id="reconocimiento-cud" v-model="formulario.datos.cud" v-mayuscula type="text" maxlength="60" class="form-control" :class="{ 'is-invalid': formulario.errores.value.cud }">
                    <CampoError :mensaje="formulario.errores.value.cud" />
                </div>
                <div>
                    <label for="reconocimiento-observaciones" class="form-label">Observaciones</label>
                    <textarea id="reconocimiento-observaciones" v-model="formulario.datos.observaciones" rows="3" maxlength="1000" class="form-control" :class="{ 'is-invalid': formulario.errores.value.observaciones }" placeholder="Grado de certeza, circunstancias del reconocimiento..." />
                    <CampoError :mensaje="formulario.errores.value.observaciones" />
                </div>
                <p class="text-muted small mt-3 mb-0"><i class="ri-shield-check-line me-1" />Queda registrado en la Auditoría de consultas con su usuario, la fecha y la hora.</p>
            </form>
            <template #pie="{ cerrar }">
                <button type="button" class="btn btn-light" :disabled="formulario.procesando.value" @click="cerrar">Cancelar</button>
                <button type="submit" form="formulario-reconocimiento" class="btn btn-primary" :disabled="formulario.procesando.value">
                    <span v-if="formulario.procesando.value" class="spinner-border spinner-border-sm me-1" role="status" />
                    Registrar Reconocimiento
                </button>
            </template>
        </BaseModal>

        <VisorImagenes v-model="visor" :rutas="imagenes" :inicial="inicio" />
    </div>
</template>

<style scoped>
.tabla-reconocimiento {
    font-size: 0.75rem;
}

.tabla-reconocimiento > :not(caption) > * > * {
    padding: 0.35rem 0.4rem;
}

.tabla-reconocimiento thead th {
    white-space: nowrap;
    font-size: 0.7rem;
    text-transform: uppercase;
    letter-spacing: 0.02em;
}

.tabla-reconocimiento td {
    overflow-wrap: anywhere;
}

/* Esqueleto de carga: pulso suave (quieto si el sistema pide menos movimiento). */
.esqueleto {
    display: inline-block;
    height: 0.65rem;
    width: 70%;
    border-radius: 4px;
    background-color: var(--vz-gray-300);
    animation: esqueleto-pulso 1.1s ease-in-out infinite alternate;
}

.esqueleto.miniatura {
    width: 34px;
    height: 40px;
    background-color: var(--vz-gray-300);
}

.esqueleto--numero {
    width: 1.25rem;
}

.esqueleto--corto {
    width: 40%;
}

.esqueleto--ci {
    width: 4.5rem;
}

.esqueleto--sexo {
    width: 1.25rem;
    height: 1.1rem;
}

.esqueleto--boton {
    width: 2.75rem;
    height: 1.35rem;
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
    .esqueleto {
        animation: none;
    }
}

.miniatura {
    width: 34px;
    height: 40px;
    object-fit: cover;
    background-color: var(--vz-light);
}

.miniatura--vacia {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--vz-gray-500);
}

.fila-sospechoso {
    cursor: pointer;
}

.fila-sospechoso:focus-visible {
    outline: 2px solid var(--vz-primary);
    outline-offset: -2px;
}

.fila-sospechoso--elegida > td {
    background-color: rgba(var(--vz-primary-rgb), 0.08);
}

.fila-sospechoso--elegida > td:first-child {
    box-shadow: inset 3px 0 0 var(--vz-primary);
}
</style>
