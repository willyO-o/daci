<?php

use App\Http\Controllers\AuditarConsultasController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\CasoController;
use App\Http\Controllers\ConsultaEvidenciaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DelitoController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\EvidenciaArchivoController;
use App\Http\Controllers\EvidenciaController;
use App\Http\Controllers\FaltaContravencionController;
use App\Http\Controllers\FichaRegistroController;
use App\Http\Controllers\ImeiController;
use App\Http\Controllers\ImportacionController;
use App\Http\Controllers\JuzgadoController;
use App\Http\Controllers\MandamientoController;
use App\Http\Controllers\MultimediaController;
use App\Http\Controllers\PaisController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\PlantillaFichaController;
use App\Http\Controllers\PublicacionEvidenciaController;
use App\Http\Controllers\RecojoEvidenciaController;
use App\Http\Controllers\ReconocimientoFotograficoController;
use App\Http\Controllers\RegistroCriminalController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\TelefonoController;
use App\Http\Controllers\TelefonoRepetidoController;
use App\Http\Controllers\TipoArticuloController;
use App\Http\Controllers\TipoMandamientoController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehiculoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas web
|--------------------------------------------------------------------------
|
| Mismas URL y nombres de ruta que el sistema anterior (FELCC), para que los enlaces guardados sigan funcionando.
| Cada ruta exige su permiso con `permission:` (Spatie); los slugs están en App\Support\Acceso\CatalogoPermisos.
| Una ruta sin permiso sólo exige sesión (dashboard, perfil, catálogos para los formularios).
|
*/

Route::redirect('/', '/login');

Route::middleware('auth')->group(function () {
    Route::get('/home', fn () => redirect()->route('dashboard'))->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/perfil', [PerfilController::class, 'index'])->name('perfil');
    Route::post('/perfil/password', [PerfilController::class, 'actualizarClave'])->name('perfil.password');

    // Catálogos de los formularios: listar sólo exige sesión; agregar un valor al vuelo, poder registrar o editar
    // el módulo que lo usa (en el sistema anterior no tenían control alguno).
    Route::get('/juzgados', [JuzgadoController::class, 'index'])->name('juzgados.index');
    Route::post('/juzgados', [JuzgadoController::class, 'store'])->name('juzgados.store')->middleware('permission:mandamientos.crear|mandamientos.editar');
    Route::get('/delitos', [DelitoController::class, 'index'])->name('delitos.index');
    Route::post('/delitos', [DelitoController::class, 'store'])->name('delitos.store')->middleware('permission:mandamientos.crear|mandamientos.editar');
    Route::get('/tipos-mandamientos', [TipoMandamientoController::class, 'index'])->name('tipos-mandamientos.index');
    Route::post('/tipos-mandamientos', [TipoMandamientoController::class, 'store'])->name('tipos-mandamientos.store')->middleware('permission:mandamientos.crear|mandamientos.editar');
    Route::get('/divisiones', [DivisionController::class, 'index'])->name('divisiones.index');
    Route::post('/divisiones', [DivisionController::class, 'store'])->name('divisiones.store')->middleware('permission:registro_criminal.crear|registro_criminal.editar|faltas_contravenciones.crear|faltas_contravenciones.editar');
    Route::get('/paises', [PaisController::class, 'index'])->name('paises.index');

    // Mandamientos
    Route::get('/mandamientos', [MandamientoController::class, 'index'])->name('mandamientos.index')->middleware('permission:mandamientos.listar');
    Route::get('/mandamientos/create', [MandamientoController::class, 'create'])->name('mandamientos.create')->middleware('permission:mandamientos.crear');
    Route::post('/mandamientos', [MandamientoController::class, 'store'])->name('mandamientos.store')->middleware('permission:mandamientos.crear');
    Route::get('/mandamientos/{mandamiento}', [MandamientoController::class, 'show'])->whereNumber('mandamiento')->name('mandamientos.show')->middleware('permission:mandamientos.ver');
    Route::match(['put', 'patch'], '/mandamientos/{mandamiento}', [MandamientoController::class, 'update'])->whereNumber('mandamiento')->name('mandamientos.update')->middleware('permission:mandamientos.editar');
    Route::delete('/mandamientos/{mandamiento}', [MandamientoController::class, 'destroy'])->whereNumber('mandamiento')->name('mandamientos.destroy')->middleware('permission:mandamientos.eliminar');
    Route::get('/mandamiento/{codigo}', [MandamientoController::class, 'showByCodigo'])->name('mandamientos.showByCodigo')->middleware('permission:mandamientos.ver');

    // Consultas
    Route::get('/consultas/mandamientos', [MandamientoController::class, 'consultarMandamientos'])->name('consultas.mandamientos')->middleware('permission:consultas.mandamientos');
    Route::patch('/consultas/mandamientos/{mandamiento}/estado', [MandamientoController::class, 'actualizarEstado'])->whereNumber('mandamiento')->name('consultas.mandamientos.estado')->middleware('permission:consultas.mandamientos', 'permission:mandamientos.estado');

    Route::get('/consultas/registro-criminal', [RegistroCriminalController::class, 'consultarRegistroCriminal'])->name('consultas.registro-criminal')->middleware('permission:consultas.registro_criminal');

    // EREBOR › Registro criminal
    Route::get('/registro-criminal', [RegistroCriminalController::class, 'index'])->name('registro-criminal.index')->middleware('permission:registro_criminal.listar');
    Route::get('/registro-criminal/create', [RegistroCriminalController::class, 'create'])->name('registro-criminal.create')->middleware('permission:registro_criminal.crear');
    Route::post('/registro-criminal', [RegistroCriminalController::class, 'store'])->name('registro-criminal.store')->middleware('permission:registro_criminal.crear');
    Route::get('/registro-criminal/{registroCriminal}', [RegistroCriminalController::class, 'show'])->whereNumber('registroCriminal')->name('registro-criminal.show')->middleware('permission:registro_criminal.ver');
    Route::get('/registro-criminal/{registroCriminal}/edit', [RegistroCriminalController::class, 'edit'])->whereNumber('registroCriminal')->name('registro-criminal.edit')->middleware('permission:registro_criminal.editar');
    Route::match(['put', 'patch'], '/registro-criminal/{registroCriminal}', [RegistroCriminalController::class, 'update'])->whereNumber('registroCriminal')->name('registro-criminal.update')->middleware('permission:registro_criminal.editar');
    Route::delete('/registro-criminal/{registroCriminal}', [RegistroCriminalController::class, 'destroy'])->whereNumber('registroCriminal')->name('registro-criminal.destroy')->middleware('permission:registro_criminal.eliminar');
    Route::get('/registro-criminal/reconocimiento', [ReconocimientoFotograficoController::class, 'index'])->name('registro-criminal.reconocimiento')->middleware('permission:registro_criminal.reconocimiento');
    Route::post('/registro-criminal/{registroCriminal}/reconocimiento', [ReconocimientoFotograficoController::class, 'registrar'])->whereNumber('registroCriminal')->name('registro-criminal.reconocimiento.registrar')->middleware('permission:registro_criminal.reconocimiento');
    Route::get('/registro/{codigo}', [RegistroCriminalController::class, 'showByCodigo'])->name('registro-criminal.showByCodigo')->middleware('permission:registro_criminal.ver');
    Route::get('/registro-vista-previa/{registroCriminal}', [RegistroCriminalController::class, 'vistaPrevia'])->whereNumber('registroCriminal')->name('registro.vista-previa')->middleware('permission:registro_criminal.ficha');
    Route::post('/ficha-registro', [FichaRegistroController::class, 'store'])->name('ficha-registro.store')->middleware('permission:registro_criminal.ficha');
    Route::get('/ficha-registro/pdf/{codigo}', [FichaRegistroController::class, 'pdf'])->name('ficha-registro.pdf')->middleware('permission:registro_criminal.ficha');

    // Plantilla de la ficha de registro (Registro Criminal y Faltas y Contravenciones). El permiso del módulo concreto se
    // comprueba también al guardar.
    Route::get('/plantilla-ficha', [PlantillaFichaController::class, 'edit'])->name('plantilla-ficha.edit')->middleware('permission:registro_criminal.plantilla|faltas_contravenciones.plantilla');
    Route::put('/plantilla-ficha/{modulo}', [PlantillaFichaController::class, 'update'])->whereIn('modulo', ['registro_criminal', 'faltas_contravenciones'])->name('plantilla-ficha.update')->middleware('permission:registro_criminal.plantilla|faltas_contravenciones.plantilla');

    // EREBOR › Faltas y Contravenciones (mismo funcionamiento que Registro Criminal, con sus propias tablas y permisos)
    Route::get('/faltas-contravenciones', [FaltaContravencionController::class, 'index'])->name('faltas-contravenciones.index')->middleware('permission:faltas_contravenciones.listar');
    Route::get('/faltas-contravenciones/create', [FaltaContravencionController::class, 'create'])->name('faltas-contravenciones.create')->middleware('permission:faltas_contravenciones.crear');
    Route::post('/faltas-contravenciones', [FaltaContravencionController::class, 'store'])->name('faltas-contravenciones.store')->middleware('permission:faltas_contravenciones.crear');
    Route::get('/faltas-contravenciones/{registro}', [FaltaContravencionController::class, 'show'])->whereNumber('registro')->name('faltas-contravenciones.show')->middleware('permission:faltas_contravenciones.ver');
    Route::get('/faltas-contravenciones/{registro}/edit', [FaltaContravencionController::class, 'edit'])->whereNumber('registro')->name('faltas-contravenciones.edit')->middleware('permission:faltas_contravenciones.editar');
    Route::match(['put', 'patch'], '/faltas-contravenciones/{registro}', [FaltaContravencionController::class, 'update'])->whereNumber('registro')->name('faltas-contravenciones.update')->middleware('permission:faltas_contravenciones.editar');
    Route::delete('/faltas-contravenciones/{registro}', [FaltaContravencionController::class, 'destroy'])->whereNumber('registro')->name('faltas-contravenciones.destroy')->middleware('permission:faltas_contravenciones.eliminar');
    Route::get('/faltas-contravenciones/codigo/{codigo}', [FaltaContravencionController::class, 'showByCodigo'])->name('faltas-contravenciones.showByCodigo')->middleware('permission:faltas_contravenciones.ver');
    Route::get('/faltas-contravenciones/{registro}/vista-previa', [FaltaContravencionController::class, 'vistaPrevia'])->whereNumber('registro')->name('faltas-contravenciones.vista-previa')->middleware('permission:faltas_contravenciones.ficha');
    Route::post('/faltas-contravenciones/ficha', [FaltaContravencionController::class, 'guardarFicha'])->name('faltas-contravenciones.ficha.store')->middleware('permission:faltas_contravenciones.ficha');
    Route::get('/faltas-contravenciones/ficha/pdf/{codigo}', [FaltaContravencionController::class, 'pdf'])->name('faltas-contravenciones.ficha.pdf')->middleware('permission:faltas_contravenciones.ficha');
    Route::get('/consultas/faltas-contravenciones', [FaltaContravencionController::class, 'consultar'])->name('consultas.faltas-contravenciones')->middleware('permission:consultas.faltas_contravenciones');
    // Consulta de evidencias (D-041): artículos por IMEI, serie, CUD…; detalle en JSON (auditado).
    Route::get('/consultas/evidencias', [ConsultaEvidenciaController::class, 'index'])->name('consultas.evidencias')->middleware('permission:consultas.evidencias');
    Route::get('/consultas/evidencias/{articulo}', [ConsultaEvidenciaController::class, 'show'])->whereNumber('articulo')->name('consultas.evidencias.show')->middleware('permission:consultas.evidencias');

    // EREBOR › Personas
    Route::get('/personas', [PersonaController::class, 'index'])->name('personas.index')->middleware('permission:personas.listar');
    Route::get('/personas/create', [PersonaController::class, 'create'])->name('personas.create')->middleware('permission:personas.crear');
    Route::post('/personas', [PersonaController::class, 'store'])->name('personas.store')->middleware('permission:personas.crear');
    Route::get('/personas/{persona}', [PersonaController::class, 'show'])->whereNumber('persona')->name('personas.show')->middleware('permission:personas.ver');
    Route::match(['put', 'patch'], '/personas/{persona}', [PersonaController::class, 'update'])->whereNumber('persona')->name('personas.update')->middleware('permission:personas.editar');
    Route::patch('/personas/{persona}/documento', [PersonaController::class, 'vincularDocumento'])->whereNumber('persona')->name('personas.documento')->middleware('permission:personas.editar');
    Route::delete('/personas/{persona}', [PersonaController::class, 'destroy'])->whereNumber('persona')->name('personas.destroy')->middleware('permission:personas.eliminar');
    Route::get('/personas/{persona}/delete-modal', [PersonaController::class, 'showDeleteModal'])->whereNumber('persona')->name('personas.showDeleteModal')->middleware('permission:personas.eliminar');
    Route::post('/personas-restore/{persona}', [PersonaController::class, 'restore'])->whereNumber('persona')->name('personas.restore')->middleware('permission:personas.restaurar');
    // Buscadores de los formularios (en el sistema anterior sólo exigían sesión).
    Route::get('/personas-search', [PersonaController::class, 'search'])->name('personas.search');
    Route::get('/personas-check-ci', [PersonaController::class, 'checkCI'])->name('personas.check-ci');

    // EREBOR › Teléfonos
    Route::get('/telefonos', [TelefonoController::class, 'index'])->name('telefonos.index')->middleware('permission:telefonos.listar');
    Route::get('/telefonos/create', [TelefonoController::class, 'create'])->name('telefonos.create')->middleware('permission:telefonos.crear');
    Route::post('/telefonos', [TelefonoController::class, 'store'])->name('telefonos.store')->middleware('permission:telefonos.crear');
    Route::get('/telefonos/{telefono}', [TelefonoController::class, 'show'])->whereNumber('telefono')->name('telefonos.show')->middleware('permission:telefonos.ver');
    Route::match(['put', 'patch'], '/telefonos/{telefono}', [TelefonoController::class, 'update'])->whereNumber('telefono')->name('telefonos.update')->middleware('permission:telefonos.editar');
    Route::post('/telefonos-eliminar-seleccionados', [TelefonoController::class, 'destroyMany'])->name('telefonos.destroy-many')->middleware('permission:telefonos.eliminar');
    Route::delete('/telefonos/{telefono}', [TelefonoController::class, 'destroy'])->whereNumber('telefono')->name('telefonos.destroy')->middleware('permission:telefonos.eliminar');
    Route::post('/telefonos/{telefono}/vincular-persona', [TelefonoController::class, 'vincularPersona'])->whereNumber('telefono')->name('telefonos.vincular-persona')->middleware('permission:telefonos.editar');
    // Teléfonos repetidos (D-040): comparar y unir, sólo con `telefonos.unir`.
    Route::get('/telefonos-repetidos', [TelefonoRepetidoController::class, 'index'])->name('telefonos.repetidos.index')->middleware('permission:telefonos.unir');
    Route::post('/telefonos-repetidos/unir-sin-conflicto', [TelefonoRepetidoController::class, 'unirSinConflicto'])->name('telefonos.repetidos.unir-sin-conflicto')->middleware('permission:telefonos.unir');
    Route::get('/telefonos-repetidos/{telefono}', [TelefonoRepetidoController::class, 'show'])->whereNumber('telefono')->name('telefonos.repetidos.show')->middleware('permission:telefonos.unir');
    Route::post('/telefonos-repetidos/{telefono}/unir', [TelefonoRepetidoController::class, 'unir'])->whereNumber('telefono')->name('telefonos.repetidos.unir')->middleware('permission:telefonos.unir');
    Route::get('/telefonos-imeis-search', [TelefonoController::class, 'searchTelefonos'])->name('imeis.telefonos-search')->middleware('permission:imeis.listar|imeis.crear|imeis.editar');

    // EREBOR › Casos (D-037)
    Route::get('/casos', [CasoController::class, 'index'])->name('casos.index')->middleware('permission:casos.listar');
    Route::post('/casos', [CasoController::class, 'store'])->name('casos.store')->middleware('permission:casos.crear');
    Route::get('/casos/{caso}', [CasoController::class, 'show'])->whereNumber('caso')->name('casos.show')->middleware('permission:casos.ver');
    Route::match(['put', 'patch'], '/casos/{caso}', [CasoController::class, 'update'])->whereNumber('caso')->name('casos.update')->middleware('permission:casos.editar');
    Route::delete('/casos/{caso}', [CasoController::class, 'destroy'])->whereNumber('caso')->name('casos.destroy')->middleware('permission:casos.eliminar');
    // Selector de caso de los formularios: lo usa quien registra o edita en esos módulos (registrar el CUD no pide
    // permiso de casos; si el caso no existe, se crea).
    Route::get('/casos-buscar', [CasoController::class, 'buscar'])->name('casos.buscar')
        ->middleware('permission:telefonos.crear|telefonos.editar|vehiculos.crear|vehiculos.editar|vehiculos.vincular|registro_criminal.crear|registro_criminal.editar|faltas_contravenciones.crear|faltas_contravenciones.editar|casos.crear|casos.editar');
    Route::post('/casos-rapido', [CasoController::class, 'storeRapido'])->name('casos.store-rapido')
        ->middleware('permission:telefonos.crear|telefonos.editar|vehiculos.crear|vehiculos.editar|vehiculos.vincular|registro_criminal.crear|registro_criminal.editar|faltas_contravenciones.crear|faltas_contravenciones.editar|casos.crear|casos.editar');

    // Evidencias (D-038)
    Route::get('/evidencias', [EvidenciaController::class, 'index'])->name('evidencias.index')->middleware('permission:evidencias.listar');
    Route::get('/evidencias/create', [EvidenciaController::class, 'create'])->name('evidencias.create')->middleware('permission:evidencias.crear');
    Route::post('/evidencias', [EvidenciaController::class, 'store'])->name('evidencias.store')->middleware('permission:evidencias.crear');
    Route::get('/evidencias/{evidencia}', [EvidenciaController::class, 'show'])->whereNumber('evidencia')->name('evidencias.show')->middleware('permission:evidencias.ver');
    Route::get('/evidencias/{evidencia}/edit', [EvidenciaController::class, 'edit'])->whereNumber('evidencia')->name('evidencias.edit')->middleware('permission:evidencias.editar');
    Route::match(['put', 'patch'], '/evidencias/{evidencia}', [EvidenciaController::class, 'update'])->whereNumber('evidencia')->name('evidencias.update')->middleware('permission:evidencias.editar');
    Route::delete('/evidencias/{evidencia}', [EvidenciaController::class, 'destroy'])->whereNumber('evidencia')->name('evidencias.destroy')->middleware('permission:evidencias.eliminar');
    // Archivos: sólo desde el disco privado (los documentos internos piden además `evidencias.documentos`).
    Route::get('/evidencias/archivos/{archivo}', [EvidenciaArchivoController::class, 'show'])->whereNumber('archivo')->name('evidencias.archivos.show')->middleware('permission:evidencias.ver|consultas.evidencias');
    Route::delete('/evidencias/archivos/{archivo}', [EvidenciaArchivoController::class, 'destroy'])->whereNumber('archivo')->name('evidencias.archivos.destroy')->middleware('permission:evidencias.editar');
    Route::patch('/evidencias/archivos/{archivo}/publico', [EvidenciaArchivoController::class, 'publico'])->whereNumber('archivo')->name('evidencias.archivos.publico')->middleware('permission:evidencias.publicar');
    // Revisión de publicaciones para el portal ciudadano.
    Route::post('/evidencias-articulos/{articulo}/recojo', [RecojoEvidenciaController::class, 'store'])->whereNumber('articulo')->name('evidencias.recojo.store')->middleware('permission:evidencias.recojo');

    Route::get('/evidencias-publicacion', [PublicacionEvidenciaController::class, 'index'])->name('evidencias.publicacion.index')->middleware('permission:evidencias.publicar');
    Route::post('/evidencias-publicacion/{articulo}/aprobar', [PublicacionEvidenciaController::class, 'aprobar'])->whereNumber('articulo')->name('evidencias.publicacion.aprobar')->middleware('permission:evidencias.publicar');
    Route::post('/evidencias-publicacion/{articulo}/rechazar', [PublicacionEvidenciaController::class, 'rechazar'])->whereNumber('articulo')->name('evidencias.publicacion.rechazar')->middleware('permission:evidencias.publicar');
    Route::post('/evidencias-publicacion/{articulo}/retirar', [PublicacionEvidenciaController::class, 'retirar'])->whereNumber('articulo')->name('evidencias.publicacion.retirar')->middleware('permission:evidencias.publicar');
    // Catálogo de tipos de artículo.
    Route::get('/tipos-articulo', [TipoArticuloController::class, 'index'])->name('tipos-articulo.index')->middleware('permission:evidencias.tipos');
    Route::post('/tipos-articulo', [TipoArticuloController::class, 'store'])->name('tipos-articulo.store')->middleware('permission:evidencias.tipos');
    Route::match(['put', 'patch'], '/tipos-articulo/{tipo}', [TipoArticuloController::class, 'update'])->whereNumber('tipo')->name('tipos-articulo.update')->middleware('permission:evidencias.tipos');

    // EREBOR › IMEIs
    Route::get('/imeis', [ImeiController::class, 'index'])->name('imeis.index')->middleware('permission:imeis.listar');
    Route::get('/imeis/create', [ImeiController::class, 'create'])->name('imeis.create')->middleware('permission:imeis.crear');
    Route::post('/imeis', [ImeiController::class, 'store'])->name('imeis.store')->middleware('permission:imeis.crear');
    Route::get('/imeis/{imei}', [ImeiController::class, 'show'])->whereNumber('imei')->name('imeis.show')->middleware('permission:imeis.ver');
    Route::match(['put', 'patch'], '/imeis/{imei}', [ImeiController::class, 'update'])->whereNumber('imei')->name('imeis.update')->middleware('permission:imeis.editar');
    Route::delete('/imeis/{imei}', [ImeiController::class, 'destroy'])->whereNumber('imei')->name('imeis.destroy')->middleware('permission:imeis.eliminar');
    Route::post('/imeis-vincular-telefono/{imei}', [ImeiController::class, 'vincularTelefono'])->whereNumber('imei')->name('imeis.vincular-telefono')->middleware('permission:imeis.crear');

    // EREBOR › Vehículos
    Route::get('/vehiculos', [VehiculoController::class, 'index'])->name('vehiculos.index')->middleware('permission:vehiculos.listar');
    Route::get('/vehiculos/create', [VehiculoController::class, 'create'])->name('vehiculos.create')->middleware('permission:vehiculos.crear');
    Route::post('/vehiculos', [VehiculoController::class, 'store'])->name('vehiculos.store')->middleware('permission:vehiculos.crear');
    Route::get('/vehiculos/{vehiculo}', [VehiculoController::class, 'show'])->whereNumber('vehiculo')->name('vehiculos.show')->middleware('permission:vehiculos.ver');
    Route::match(['put', 'patch'], '/vehiculos/{vehiculo}', [VehiculoController::class, 'update'])->whereNumber('vehiculo')->name('vehiculos.update')->middleware('permission:vehiculos.editar');
    Route::delete('/vehiculos/{vehiculo}', [VehiculoController::class, 'destroy'])->whereNumber('vehiculo')->name('vehiculos.destroy')->middleware('permission:vehiculos.eliminar');
    Route::post('/vehiculos/{vehiculo}/vincular-persona', [VehiculoController::class, 'vincularPersona'])->whereNumber('vehiculo')->name('vehiculos.vincular-persona')->middleware('permission:vehiculos.vincular');
    Route::delete('/vehiculos/{vehiculo}/desvincular-persona/{persona}', [VehiculoController::class, 'desvincularPersona'])->whereNumber(['vehiculo', 'persona'])->name('vehiculos.desvincular-persona')->middleware('permission:vehiculos.vincular');

    // Importaciones (CSV / Excel)
    Route::get('/mandamientos/importar', [ImportacionController::class, 'indexMandamientos'])->name('importar.mandamientos.index')->middleware('permission:importar.mandamientos');
    Route::post('/mandamientos/importar', [ImportacionController::class, 'storeMandamientos'])->name('importar.mandamientos.importar')->middleware('permission:importar.mandamientos');
    Route::get('/evidencias/importar', [ImportacionController::class, 'indexEvidencias'])->name('evidencias.importar.index')->middleware('permission:importar.evidencias');
    Route::post('/evidencias/importar', [ImportacionController::class, 'storeEvidencias'])->name('evidencias.importar.store')->middleware('permission:importar.evidencias');
    Route::get('/evidencias/importar/plantilla', [ImportacionController::class, 'plantillaEvidencias'])->name('evidencias.importar.plantilla')->middleware('permission:importar.evidencias');
    Route::get('/personas/importar', [ImportacionController::class, 'indexPersonas'])->name('personas.importar.index')->middleware('permission:importar.personas');
    Route::post('/personas/importar', [ImportacionController::class, 'storePersonas'])->name('personas.importar.store')->middleware('permission:importar.personas');
    Route::get('/personas/importar/plantilla', [ImportacionController::class, 'plantillaPersonas'])->name('personas.importar.plantilla')->middleware('permission:importar.personas');
    Route::get('/telefonos/importar', [ImportacionController::class, 'indexTelefonos'])->name('telefonos.importar.index')->middleware('permission:importar.telefonos');
    Route::post('/telefonos/importar', [ImportacionController::class, 'storeTelefonos'])->name('telefonos.importar.store')->middleware('permission:importar.telefonos');
    Route::post('/imeis/importar', [ImportacionController::class, 'storeImeis'])->name('imeis.importar.store')->middleware('permission:importar.telefonos');
    Route::get('/vehiculos/importar', [ImportacionController::class, 'indexVehiculos'])->name('vehiculos.importar.index')->middleware('permission:importar.vehiculos');
    Route::post('/vehiculos/importar', [ImportacionController::class, 'storeVehiculos'])->name('vehiculos.importar.store')->middleware('permission:importar.vehiculos');
    Route::post('/vehiculos/carguios/importar', [ImportacionController::class, 'storeCargios'])->name('vehiculos.carguios.importar.store')->middleware('permission:importar.vehiculos');
    Route::post('/vehiculos/inspecciones/importar', [ImportacionController::class, 'storeInspecciones'])->name('vehiculos.inspecciones.importar.store')->middleware('permission:importar.vehiculos');

    // Reportes
    Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index')->middleware('permission:reportes.exportar');
    Route::get('/reportes/exportar', [ReporteController::class, 'exportar'])->name('reportes.exportar')->middleware('permission:reportes.exportar');

    // Seguridad › Auditorías
    Route::get('/auditar-consultas', [AuditarConsultasController::class, 'index'])->name('auditar-consultas.index')->middleware('permission:auditoria.consultas');
    Route::get('/auditar-consultas/{auditarConsulta}', [AuditarConsultasController::class, 'show'])->whereNumber('auditarConsulta')->name('auditar-consultas.show')->middleware('permission:auditoria.consultas');
    Route::get('/auditorias', [AuditoriaController::class, 'index'])->name('auditorias.index')->middleware('permission:auditoria.cambios');
    Route::get('/auditorias/{auditoria}', [AuditoriaController::class, 'show'])->whereNumber('auditoria')->name('auditorias.show')->middleware('permission:auditoria.cambios');

    // Fotos y archivos adjuntos (los quita quien puede editar el registro al que pertenecen).
    Route::delete('/multimedia/{multimedia}', [MultimediaController::class, 'destroy'])->name('multimedia.destroy')->middleware('permission:personas.editar|mandamientos.editar|vehiculos.editar');

    // Seguridad › Usuarios
    Route::get('/usuarios', [UserController::class, 'index'])->name('usuarios.index')->middleware('permission:usuarios.listar');
    Route::post('/usuarios', [UserController::class, 'store'])->name('usuarios.store')->middleware('permission:usuarios.crear');
    Route::put('/usuarios/{usuario}', [UserController::class, 'update'])->name('usuarios.update')->middleware('permission:usuarios.editar');
    Route::delete('/usuarios/{usuario}', [UserController::class, 'destroy'])->name('usuarios.destroy')->middleware('permission:usuarios.eliminar');
    Route::post('/usuarios/{usuario}/toggle-status', [UserController::class, 'toggleStatus'])->name('usuarios.toggle-status')->middleware('permission:usuarios.activar');

    // Seguridad › Roles y permisos (nuevo: roles dinámicos)
    Route::get('/roles', [RolController::class, 'index'])->name('roles.index')->middleware('permission:roles.listar');
    Route::post('/roles', [RolController::class, 'store'])->name('roles.store')->middleware('permission:roles.gestionar');
    Route::put('/roles/{rol}', [RolController::class, 'update'])->name('roles.update')->middleware('permission:roles.gestionar');
    Route::delete('/roles/{rol}', [RolController::class, 'destroy'])->name('roles.destroy')->middleware('permission:roles.gestionar');
});

require __DIR__.'/auth.php';
