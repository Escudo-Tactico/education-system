// secretaria.js — Gestión de estudiantes, representantes, secciones, horarios, inscripciones, recaudos y notificaciones

const CHECKLIST_DOCUMENTOS_BASE = [
  { id_documento: 1, nombre_documento: 'Partida de nacimiento', obligatorio: true, estado: 'pendiente' },
  { id_documento: 2, nombre_documento: 'Copia de cédula de representante', obligatorio: true, estado: 'pendiente' },
  { id_documento: 3, nombre_documento: 'Fotos tipo carnet', obligatorio: true, estado: 'pendiente' },
  { id_documento: 4, nombre_documento: 'Boletín de notas', obligatorio: false, estado: 'opcional' },
  { id_documento: 5, nombre_documento: 'Carta de buena conducta', obligatorio: false, estado: 'opcional' },
  { id_documento: 6, nombre_documento: 'Recibo de servicio público', obligatorio: true, estado: 'pendiente' }
];

const estadoSecretaria = {
  estudiantes: [],
  secciones: [],
  inscripciones: [],
  representantes: [],
  vinculos: [],
  aulas: [],
  horarios: {
    secciones: [],
    grados: [],
    aulas: [],
    turnos: [],
    horarios: [],
    asignaciones: [],
    docentes: [],
    asignaturas: []
  },
  recaudos: [],
  inscripcionRecaudosId: null,
  editandoEstudiante: null,
  editandoSeccion: null,
  editandoInscripcion: null,
  editandoRepresentante: null,
  editandoHorario: null
};

function formatearValorCeldaSecretaria(campo, valor) {
  if (campo === 'obligatorio') {
    return valor === true || valor === 1 || valor === '1' ? 'Obligatorio' : 'Opcional';
  }
  if (campo === 'estado' || campo === 'es_principal') {
    if (valor === 1 || valor === true || valor === '1' || valor === 'true' || valor === 'activo' || valor === 'ACTIVA') return 'Activo';
    if (valor === 0 || valor === false || valor === '0' || valor === 'false' || valor === 'inactivo' || valor === 'INACTIVA') return 'Inactivo';
    if (valor === 'entregado') return 'Entregado';
    if (valor === 'pendiente') return 'Pendiente';
    if (valor === 'opcional') return 'Opcional';
    return valor ?? '—';
  }
  if (typeof valor === 'boolean') return valor ? 'Sí' : 'No';
  return valor ?? '—';
}

function normalizarFilaInscripcion(fila) {
  const rep = fila.representante || fila.datos_representante || {};
  const nombreCompleto =
    fila.representante_nombre_completo ||
    [rep.nombres ?? fila.rep_nombres, rep.apellidos ?? fila.rep_apellidos]
      .filter(Boolean)
      .join(' ')
      .trim();

  return {
    ...fila,
    representante_nombre: nombreCompleto || '—',
    representante_cedula: rep.cedula ?? fila.rep_cedula ?? fila.cedula_representante ?? '—',
    representante_telefono: rep.telefono ?? fila.rep_telefono ?? fila.telefono_representante ?? '—',
    representante_parentesco: fila.parentesco ?? rep.parentesco ?? fila.rep_parentesco ?? '—',
    representante_ocupacion: rep.ocupacion ?? fila.rep_ocupacion ?? fila.ocupacion_representante ?? '—',
    representante_direccion: rep.direccion ?? fila.rep_direccion ?? fila.direccion_representante ?? '—'
  };
}

function sincronizarChecklistConCatalogo(documentosBackend = []) {
  if (!Array.isArray(documentosBackend) || !documentosBackend.length) return;
  const checkboxes = document.querySelectorAll('.chk-recaudo-doc');
  checkboxes.forEach((chk) => {
    const nombre = (chk.dataset.nombre || '').toLowerCase();
    const coincidencia = documentosBackend.find((d) =>
      (d.nombre_documento || '').toLowerCase().includes(nombre.slice(0, 12))
    );
    if (coincidencia?.id_documento) {
      chk.dataset.idDocumento = String(coincidencia.id_documento);
    }
  });
}

function crearCeldaTexto(texto, clase = 'p-2.5') {
  const td = document.createElement('td');
  td.className = clase;
  td.textContent = texto === null || texto === undefined || texto === '' ? '—' : String(texto);
  return td;
}

function crearFilaVacia(tbody, columnas, mensaje) {
  const tr = document.createElement('tr');
  const td = document.createElement('td');
  td.colSpan = columnas;
  td.className = 'p-4 text-center text-[#4a5568]';
  td.textContent = mensaje;
  tr.appendChild(td);
  tbody.appendChild(tr);
}

function crearBotonAccion(texto, clase, atributos = {}) {
  const boton = document.createElement('button');
  boton.type = 'button';
  boton.className = clase;
  boton.textContent = texto;

  Object.entries(atributos).forEach(([clave, valor]) => {
    if (clave === 'dataset') {
      Object.entries(valor).forEach(([nombre, dato]) => {
        boton.dataset[nombre] = String(dato);
      });
    } else {
      boton.setAttribute(clave, String(valor));
    }
  });

  return boton;
}

function pintarTablaSecretaria(idTbody, filas, campos) {
  const tbody = document.getElementById(idTbody);
  if (!tbody) return;
  tbody.replaceChildren();

  if (!Array.isArray(filas) || !filas.length) {
    crearFilaVacia(tbody, campos.length, 'Sin registros disponibles.');
    return;
  }

  filas.forEach((fila) => {
    const tr = document.createElement('tr');
    campos.forEach((campo) => {
      tr.appendChild(crearCeldaTexto(formatearValorCeldaSecretaria(campo, fila[campo])));
    });
    tbody.appendChild(tr);
  });
}

function renderizarSelectAulasSecretaria(aulas) {
  const select = document.getElementById('sec_id_aula');
  if (!select) return;
  select.replaceChildren();

  const opcionInicial = document.createElement('option');
  opcionInicial.value = '';
  opcionInicial.textContent = 'Selecciona un aula';
  opcionInicial.disabled = true;
  opcionInicial.selected = true;
  select.appendChild(opcionInicial);

  const disponibles = (Array.isArray(aulas) ? aulas : []).filter((aula) => {
    const estado = String(aula.estado ?? '').toLowerCase();
    return !estado || estado === 'activo' || estado === '1' || estado === 'true';
  });

  disponibles.forEach((aula) => {
    const opcion = document.createElement('option');
    opcion.value = aula.id_aula;
    opcion.textContent = aula.nombre_aula || `Aula #${aula.id_aula}`;
    select.appendChild(opcion);
  });

  if (!disponibles.length) {
    opcionInicial.textContent = 'No hay aulas activas disponibles';
  }
}

function asegurarOpcionSelect(select, valor, etiqueta) {
  if (!select) return;
  const textoValor = String(valor);
  const existe = Array.from(select.options).some((opcion) => String(opcion.value) === textoValor);
  if (!existe) {
    const opcion = document.createElement('option');
    opcion.value = textoValor;
    opcion.textContent = etiqueta || `Opción #${textoValor}`;
    select.appendChild(opcion);
  }
  select.value = textoValor;
}

function esActivoValor(valor) {
  return valor === true || valor === 1 || valor === '1' || valor === 'true' || valor === 'activo' || valor === 'ACTIVA';
}

function pintarEstudiantesSecretaria(estudiantes) {
  const tbody = document.getElementById('tabla-sec-estudiantes');
  if (!tbody) return;
  estadoSecretaria.estudiantes = Array.isArray(estudiantes) ? estudiantes : [];
  tbody.replaceChildren();

  if (!estadoSecretaria.estudiantes.length) {
    crearFilaVacia(tbody, 6, 'Sin estudiantes registrados.');
    return;
  }

  estadoSecretaria.estudiantes.forEach((est) => {
    const tr = document.createElement('tr');
    [
      est.id_estudiante,
      est.cedula_escolar,
      est.nombres,
      est.apellidos,
      formatearValorCeldaSecretaria('estado', est.estado)
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));

    const tdAccion = crearCeldaTexto('', 'p-2.5 no-print');
    tdAccion.appendChild(crearBotonAccion('Editar', 'btn-aceptar', {
      dataset: { editarEstudiante: est.id_estudiante }
    }));
    tr.appendChild(tdAccion);
    tbody.appendChild(tr);
  });
}

function pintarSeccionesSecretaria(secciones, aulas) {
  const tbody = document.getElementById('tabla-sec-secciones');
  if (!tbody) return;
  estadoSecretaria.secciones = Array.isArray(secciones) ? secciones : [];
  estadoSecretaria.aulas = Array.isArray(aulas) ? aulas : [];
  tbody.replaceChildren();

  if (!estadoSecretaria.secciones.length) {
    crearFilaVacia(tbody, 7, 'Sin secciones registradas.');
    return;
  }

  estadoSecretaria.secciones.forEach((seccion) => {
    const aula = estadoSecretaria.aulas.find((a) => String(a.id_aula) === String(seccion.id_aula));
    const tr = document.createElement('tr');
    [
      seccion.id_seccion,
      seccion.id_grado,
      seccion.nombre_seccion,
      seccion.capacidad,
      aula?.nombre_aula || (seccion.id_aula ? `Aula #${seccion.id_aula}` : '—'),
      formatearValorCeldaSecretaria('estado', seccion.estado)
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));

    const tdAccion = crearCeldaTexto('', 'p-2.5 no-print');
    tdAccion.appendChild(crearBotonAccion('Editar', 'btn-aceptar', {
      dataset: { editarSeccion: seccion.id_seccion }
    }));
    tr.appendChild(tdAccion);
    tbody.appendChild(tr);
  });
}

function pintarInscripcionesSecretaria(inscripciones) {
  const tbody = document.getElementById('tabla-sec-inscripciones');
  if (!tbody) return;
  estadoSecretaria.inscripciones = Array.isArray(inscripciones) ? inscripciones : [];
  tbody.replaceChildren();

  if (!estadoSecretaria.inscripciones.length) {
    crearFilaVacia(tbody, 14, 'Sin inscripciones registradas.');
    return;
  }

  estadoSecretaria.inscripciones.forEach((fila) => {
    const normalizada = normalizarFilaInscripcion(fila);
    const tr = document.createElement('tr');
    [
      normalizada.id_inscripcion,
      normalizada.id_estudiante,
      normalizada.id_periodo,
      normalizada.id_grado,
      normalizada.id_seccion,
      normalizada.fecha_inscripcion,
      formatearValorCeldaSecretaria('estado', normalizada.estado),
      normalizada.representante_nombre,
      normalizada.representante_cedula,
      normalizada.representante_telefono,
      normalizada.representante_parentesco,
      normalizada.representante_ocupacion,
      normalizada.representante_direccion
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));

    const tdAccion = crearCeldaTexto('', 'p-2.5 no-print');
    tdAccion.appendChild(crearBotonAccion('Editar', 'btn-aceptar', {
      dataset: { editarInscripcion: normalizada.id_inscripcion }
    }));
    tr.appendChild(tdAccion);
    tbody.appendChild(tr);
  });
}

function pintarRepresentantesSecretaria(representantes) {
  const tbody = document.getElementById('tabla-sec-representantes');
  if (!tbody) return;
  estadoSecretaria.representantes = Array.isArray(representantes) ? representantes : [];
  tbody.replaceChildren();

  if (!estadoSecretaria.representantes.length) {
    crearFilaVacia(tbody, 7, 'Sin representantes registrados.');
    return;
  }

  estadoSecretaria.representantes.forEach((rep) => {
    const tr = document.createElement('tr');
    [
      rep.id_representante,
      rep.cedula,
      rep.nombres,
      rep.apellidos,
      rep.telefono,
      rep.direccion
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));

    const tdAccion = crearCeldaTexto('', 'p-2.5 no-print');
    tdAccion.appendChild(crearBotonAccion('Editar', 'btn-aceptar', {
      dataset: { editarRepresentante: rep.id_representante }
    }));
    tr.appendChild(tdAccion);
    tbody.appendChild(tr);
  });
}

function pintarVinculosSecretaria(vinculos) {
  const tbody = document.getElementById('tabla-sec-vinculos');
  if (!tbody) return;
  estadoSecretaria.vinculos = Array.isArray(vinculos) ? vinculos : [];
  tbody.replaceChildren();

  if (!estadoSecretaria.vinculos.length) {
    crearFilaVacia(tbody, 6, 'Sin vínculos registrados.');
    return;
  }

  estadoSecretaria.vinculos.forEach((vinculo) => {
    const estudiante = estadoSecretaria.estudiantes.find(
      (e) => String(e.id_estudiante) === String(vinculo.id_estudiante)
    );
    const representante = estadoSecretaria.representantes.find(
      (r) => String(r.id_representante) === String(vinculo.id_representante)
    );
    const nombreEstudiante = estudiante
      ? `${estudiante.nombres || ''} ${estudiante.apellidos || ''} (#${vinculo.id_estudiante})`.trim()
      : `#${vinculo.id_estudiante}`;
    const nombreRepresentante = representante
      ? `${representante.nombres || ''} ${representante.apellidos || ''} (#${vinculo.id_representante})`.trim()
      : `#${vinculo.id_representante}`;

    const tr = document.createElement('tr');
    [
      vinculo.id_representante_estudiante,
      nombreEstudiante,
      nombreRepresentante,
      vinculo.parentesco,
      esActivoValor(vinculo.es_principal) ? 'Sí' : 'No'
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));

    const tdAccion = crearCeldaTexto('', 'p-2.5 no-print');
    tdAccion.appendChild(crearBotonAccion('Desvincular', 'btn-cancelar', {
      dataset: {
        desvincularEstudiante: vinculo.id_estudiante,
        desvincularRepresentante: vinculo.id_representante
      }
    }));
    tr.appendChild(tdAccion);
    tbody.appendChild(tr);
  });
}

function etiquetaAsignacionHorario(asignacion) {
  if (!asignacion) return 'Asignación no disponible';
  const datos = estadoSecretaria.horarios;
  const docente = datos.docentes.find((d) => String(d.id_docente) === String(asignacion.id_docente));
  const asignatura = datos.asignaturas.find((a) => String(a.id_asignatura) === String(asignacion.id_asignatura));
  const seccion = datos.secciones.find((s) => String(s.id_seccion) === String(asignacion.id_seccion));
  const grado = seccion
    ? datos.grados.find((g) => String(g.id_grado) === String(seccion.id_grado))
    : null;

  const partes = [];
  if (asignatura) partes.push(asignatura.nombre_asignatura || `Asignatura #${asignacion.id_asignatura}`);
  if (docente) partes.push(`${docente.nombres || ''} ${docente.apellidos || ''}`.trim());
  if (seccion) {
    const gradoTexto = grado ? grado.nombre_grado : `Grado #${seccion.id_grado}`;
    partes.push(`${gradoTexto} "${seccion.nombre_seccion}"`);
  }
  return partes.filter(Boolean).join(' — ') || `Asignación #${asignacion.id_asignacion}`;
}

function renderizarSelectAsignacionesHorario(datos) {
  const selectAsignacion = document.getElementById('hor_id_asignacion');
  if (selectAsignacion) {
    selectAsignacion.replaceChildren();
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = datos.asignaciones.length
      ? 'Selecciona una asignación'
      : 'No hay asignaciones docentes disponibles';
    placeholder.disabled = true;
    placeholder.selected = true;
    selectAsignacion.appendChild(placeholder);

    datos.asignaciones.forEach((asignacion) => {
      const opcion = document.createElement('option');
      opcion.value = asignacion.id_asignacion;
      opcion.textContent = etiquetaAsignacionHorario(asignacion);
      selectAsignacion.appendChild(opcion);
    });
  }

  const selectTurno = document.getElementById('hor_id_turno');
  if (selectTurno) {
    selectTurno.replaceChildren();
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = datos.turnos.length
      ? 'Selecciona un turno'
      : 'No hay turnos disponibles';
    placeholder.disabled = true;
    placeholder.selected = true;
    selectTurno.appendChild(placeholder);

    datos.turnos.forEach((turno) => {
      const opcion = document.createElement('option');
      opcion.value = turno.id_turno;
      opcion.textContent = `${turno.nombre_turno || `Turno #${turno.id_turno}`} (${String(turno.hora_inicio || '').slice(0, 5)} - ${String(turno.hora_fin || '').slice(0, 5)})`;
      selectTurno.appendChild(opcion);
    });
  }
}

function pintarHorariosSecretaria(horRes) {
  const datos = estadoSecretaria.horarios;
  datos.secciones = Array.isArray(horRes.secciones) ? horRes.secciones : [];
  datos.grados = Array.isArray(horRes.grados) ? horRes.grados : [];
  datos.aulas = Array.isArray(horRes.aulas) ? horRes.aulas : [];
  datos.turnos = Array.isArray(horRes.turnos) ? horRes.turnos : [];
  datos.horarios = Array.isArray(horRes.horarios) ? horRes.horarios : [];
  datos.asignaciones = Array.isArray(horRes.asignaciones) ? horRes.asignaciones : [];
  datos.docentes = Array.isArray(horRes.docentes) ? horRes.docentes : [];
  datos.asignaturas = Array.isArray(horRes.asignaturas) ? horRes.asignaturas : [];

  renderizarSelectAsignacionesHorario(datos);

  const tbody = document.getElementById('tabla-sec-horarios');
  if (!tbody) return;
  tbody.replaceChildren();

  if (!datos.horarios.length) {
    crearFilaVacia(tbody, 7, 'No hay horarios configurados.');
    return;
  }

  datos.horarios.forEach((horario) => {
    const asignacion = datos.asignaciones.find(
      (a) => String(a.id_asignacion) === String(horario.id_asignacion)
    );
    const turno = datos.turnos.find((t) => String(t.id_turno) === String(horario.id_turno));
    const inicio = String(horario.hora_inicio || '').slice(0, 5);
    const fin = String(horario.hora_fin || '').slice(0, 5);
    const activo = esActivoValor(horario.estado);

    const tr = document.createElement('tr');
    [
      horario.id_horario,
      etiquetaAsignacionHorario(asignacion),
      horario.dia_semana,
      turno ? turno.nombre_turno : (horario.id_turno ? `Turno #${horario.id_turno}` : '—'),
      `${inicio || '—'} - ${fin || '—'}`,
      activo ? 'Activo' : 'Inactivo'
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));

    const tdAccion = crearCeldaTexto('', 'p-2.5 no-print flex gap-2');
    tdAccion.appendChild(crearBotonAccion('Editar', 'btn-aceptar', {
      dataset: { editarHorario: horario.id_horario }
    }));
    tdAccion.appendChild(crearBotonAccion(activo ? 'Desactivar' : 'Activar', activo ? 'btn-cancelar' : 'btn-aceptar', {
      dataset: { cambiarEstadoHorario: horario.id_horario, estadoNuevo: activo ? 'false' : 'true' }
    }));
    tr.appendChild(tdAccion);
    tbody.appendChild(tr);
  });
}

function pintarPendientesStorage(pendientes) {
  const tbody = document.getElementById('tabla-sec-pendientes');
  if (!tbody) return;
  tbody.replaceChildren();

  if (!Array.isArray(pendientes) || !pendientes.length) {
    crearFilaVacia(tbody, 6, 'No hay eliminaciones pendientes de Storage.');
    return;
  }

  pendientes.forEach((item) => {
    const tr = document.createElement('tr');
    [
      item.bucket,
      item.ruta,
      item.origen,
      item.intentos,
      item.ultimo_error,
      item.ultimo_intento
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));
    tbody.appendChild(tr);
  });
}

function etiquetaDocumentoRecaudo(recaudo) {
  if (recaudo.nombre_documento) return recaudo.nombre_documento;
  const base = CHECKLIST_DOCUMENTOS_BASE.find(
    (d) => String(d.id_documento) === String(recaudo.id_documento)
  );
  return base ? base.nombre_documento : `Documento #${recaudo.id_documento}`;
}

function pintarRecaudosSecretaria() {
  const tbody = document.getElementById('tabla-sec-recaudos');
  if (!tbody) return;
  tbody.replaceChildren();

  if (estadoSecretaria.inscripcionRecaudosId === null) {
    crearFilaVacia(tbody, 6, 'Ingresa un ID de inscripción y pulsa Cargar Recaudos.');
    return;
  }

  if (!estadoSecretaria.recaudos.length) {
    crearFilaVacia(tbody, 6, 'La inscripción no tiene recaudos registrados.');
    return;
  }

  estadoSecretaria.recaudos.forEach((recaudo) => {
    const idRecaudo = recaudo.id_inscripcion_documento;
    const entregado = recaudo.entregado === true
      || recaudo.entregado === 1
      || recaudo.entregado === '1'
      || String(recaudo.estado || '').toLowerCase() === 'entregado';
    const tieneArchivo = Boolean(recaudo.ruta_archivo);

    const tr = document.createElement('tr');
    [
      idRecaudo,
      etiquetaDocumentoRecaudo(recaudo),
      entregado ? 'Entregado' : 'Pendiente',
      recaudo.fecha_entrega,
      tieneArchivo ? 'Adjunto' : 'Sin archivo'
    ].forEach((valor) => tr.appendChild(crearCeldaTexto(valor)));

    const tdAccion = crearCeldaTexto('', 'p-2.5 no-print');
    tdAccion.classList.add('space-y-2');

    const inputArchivo = document.createElement('input');
    inputArchivo.type = 'file';
    inputArchivo.accept = '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png';
    inputArchivo.dataset.inputArchivoRecaudo = String(idRecaudo);
    inputArchivo.className = 'block text-xs';
    tdAccion.appendChild(inputArchivo);

    const contenedorBotones = document.createElement('div');
    contenedorBotones.className = 'flex flex-wrap gap-2';
    contenedorBotones.appendChild(crearBotonAccion('Subir', 'btn-aceptar', {
      dataset: { subirRecaudo: idRecaudo }
    }));
    if (tieneArchivo) {
      contenedorBotones.appendChild(crearBotonAccion('Descargar', 'btn-aceptar', {
        dataset: { descargarRecaudo: idRecaudo }
      }));
      contenedorBotones.appendChild(crearBotonAccion('Eliminar', 'btn-cancelar', {
        dataset: { eliminarRecaudo: idRecaudo }
      }));
    }
    tdAccion.appendChild(contenedorBotones);
    tr.appendChild(tdAccion);
    tbody.appendChild(tr);
  });
}

function actualizarModoEdicionEstudiante() {
  const editando = Boolean(estadoSecretaria.editandoEstudiante);
  const titulo = document.getElementById('titulo-form-estudiante');
  const boton = document.getElementById('btn-guardar-estudiante');
  const cancelar = document.getElementById('btn-cancelar-estudiante');
  if (titulo) titulo.textContent = editando ? `Editar Estudiante #${estadoSecretaria.editandoEstudiante}` : 'Registrar Estudiante';
  if (boton) boton.innerHTML = editando
    ? '<i class="fa-solid fa-floppy-disk"></i> Actualizar Estudiante'
    : '<i class="fa-solid fa-floppy-disk"></i> Guardar Estudiante';
  if (cancelar) cancelar.classList.toggle('hidden', !editando);
}

function cancelarEdicionEstudiante() {
  estadoSecretaria.editandoEstudiante = null;
  document.getElementById('form-estudiante')?.reset();
  actualizarModoEdicionEstudiante();
}

function actualizarModoEdicionSeccion() {
  const editando = Boolean(estadoSecretaria.editandoSeccion);
  const titulo = document.getElementById('titulo-form-seccion');
  const boton = document.getElementById('btn-guardar-seccion');
  const cancelar = document.getElementById('btn-cancelar-seccion');
  if (titulo) titulo.textContent = editando ? `Editar Sección #${estadoSecretaria.editandoSeccion}` : 'Crear Sección';
  if (boton) boton.innerHTML = editando
    ? '<i class="fa-solid fa-floppy-disk"></i> Actualizar Sección'
    : '<i class="fa-solid fa-floppy-disk"></i> Guardar Sección';
  if (cancelar) cancelar.classList.toggle('hidden', !editando);
}

function cancelarEdicionSeccion() {
  estadoSecretaria.editandoSeccion = null;
  document.getElementById('form-seccion')?.reset();
  actualizarModoEdicionSeccion();
}

function actualizarModoEdicionInscripcion() {
  const editando = Boolean(estadoSecretaria.editandoInscripcion);
  const titulo = document.getElementById('titulo-form-inscripcion');
  const boton = document.getElementById('btn-guardar-inscripcion');
  const cancelar = document.getElementById('btn-cancelar-inscripcion');
  const seccionRep = document.getElementById('insc-seccion-representante');
  if (titulo) titulo.textContent = editando ? `Editar Inscripción #${estadoSecretaria.editandoInscripcion}` : 'Registrar Inscripción';
  if (boton) boton.innerHTML = editando
    ? '<i class="fa-solid fa-floppy-disk"></i> Actualizar Inscripción'
    : '<i class="fa-solid fa-check"></i> Registrar Inscripción';
  if (cancelar) cancelar.classList.toggle('hidden', !editando);
  if (seccionRep) {
    seccionRep.classList.toggle('hidden', editando);
    seccionRep.querySelectorAll('input, select, textarea').forEach((campo) => {
      campo.required = !editando;
    });
  }
}

function cancelarEdicionInscripcion() {
  estadoSecretaria.editandoInscripcion = null;
  document.getElementById('form-inscripcion')?.reset();
  actualizarModoEdicionInscripcion();
}

function actualizarModoEdicionRepresentante() {
  const editando = Boolean(estadoSecretaria.editandoRepresentante);
  const titulo = document.getElementById('titulo-form-representante');
  const cancelar = document.getElementById('btn-cancelar-representante');
  if (titulo) titulo.textContent = editando ? `Editar Representante #${estadoSecretaria.editandoRepresentante}` : 'Editar Representante';
  if (cancelar) cancelar.classList.toggle('hidden', !editando);
}

function cancelarEdicionRepresentante() {
  estadoSecretaria.editandoRepresentante = null;
  document.getElementById('form-representante-sec')?.reset();
  actualizarModoEdicionRepresentante();
}

function actualizarModoEdicionHorario() {
  const editando = Boolean(estadoSecretaria.editandoHorario);
  const titulo = document.getElementById('titulo-form-horario');
  const boton = document.getElementById('btn-guardar-horario');
  const cancelar = document.getElementById('btn-cancelar-horario');
  if (titulo) titulo.textContent = editando ? `Editar Horario #${estadoSecretaria.editandoHorario}` : 'Programar Horario';
  if (boton) boton.innerHTML = editando
    ? '<i class="fa-solid fa-floppy-disk"></i> Actualizar Horario'
    : '<i class="fa-solid fa-floppy-disk"></i> Guardar Horario';
  if (cancelar) cancelar.classList.toggle('hidden', !editando);
}

function cancelarEdicionHorario() {
  estadoSecretaria.editandoHorario = null;
  document.getElementById('form-horario-sec')?.reset();
  const estado = document.getElementById('hor_estado');
  if (estado) estado.checked = true;
  actualizarModoEdicionHorario();
}

async function cargarPanelSecretaria() {
  try {
    const resultados = await Promise.allSettled([
      fetchSeguro(API_CONFIG.endpoints.estudiantes),
      fetchSeguro(API_CONFIG.endpoints.secciones),
      fetchSeguro(API_CONFIG.endpoints.inscripciones),
      fetchSeguro(API_CONFIG.endpoints.documentos),
      fetchSeguro(API_CONFIG.endpoints.secretariaHorarios),
      fetchSeguro(API_CONFIG.endpoints.secretariaRepresentantes),
      fetchSeguro(API_CONFIG.endpoints.secretariaVinculos),
      fetchSeguro(API_CONFIG.endpoints.secretariaStoragePendientes)
    ]);

    const valor = (indice) => (
      resultados[indice].status === 'fulfilled' && resultados[indice].value
        ? resultados[indice].value
        : {}
    );

    const fallo = resultados.find((resultado) => resultado.status === 'rejected');
    if (fallo) {
      mostrarToast(traducirErrorConexion(fallo.reason), 'error');
    }

    const estRes = valor(0);
    const secRes = valor(1);
    const inscRes = valor(2);
    const docRes = valor(3);
    const horRes = valor(4);
    const repRes = valor(5);
    const vinRes = valor(6);
    const pendientesRes = valor(7);

    renderizarSelectAulasSecretaria(horRes.aulas || []);
    pintarEstudiantesSecretaria(estRes.estudiantes || []);
    pintarSeccionesSecretaria(secRes.secciones || [], horRes.aulas || []);
    pintarInscripcionesSecretaria(inscRes.inscripciones || []);
    pintarRepresentantesSecretaria(repRes.representantes || []);
    pintarVinculosSecretaria(vinRes.vinculos || []);

    const docsLista = Array.isArray(docRes.documentos) && docRes.documentos.length
      ? docRes.documentos
      : CHECKLIST_DOCUMENTOS_BASE;
    sincronizarChecklistConCatalogo(docRes.documentos || []);
    pintarTablaSecretaria('tabla-sec-documentos', docsLista, [
      'id_documento',
      'nombre_documento',
      'obligatorio',
      'estado'
    ]);

    pintarHorariosSecretaria(horRes);
    pintarPendientesStorage(pendientesRes.pendientes || []);
    if (estadoSecretaria.inscripcionRecaudosId !== null) {
      await cargarRecaudosInscripcion();
    }
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

async function cargarRecaudosInscripcion() {
  const input = document.getElementById('recaudos_id_inscripcion');
  const id = Number(input?.value);
  if (!Number.isInteger(id) || id < 1) {
    mostrarToast('Ingresa un ID de inscripción válido.', 'error');
    return;
  }

  try {
    const res = await fetchSeguro(`${API_CONFIG.endpoints.inscripciones}/${id}/recaudos`);
    estadoSecretaria.inscripcionRecaudosId = id;
    estadoSecretaria.recaudos = Array.isArray(res.recaudos) ? res.recaudos : [];
    pintarRecaudosSecretaria();
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

async function subirArchivoRecaudo(idRecaudo) {
  const input = document.querySelector(`[data-input-archivo-recaudo="${idRecaudo}"]`);
  const archivo = input?.files?.[0];
  if (!archivo) {
    mostrarToast('Selecciona un archivo PDF, JPEG o PNG.', 'error');
    return;
  }

  const formData = new FormData();
  formData.append('archivo', archivo);

  try {
    const res = await fetchSeguro(
      `${API_CONFIG.endpoints.inscripciones}/${estadoSecretaria.inscripcionRecaudosId}/recaudos/${idRecaudo}/archivo`,
      { method: 'POST', body: formData }
    );
    mostrarToast(res.mensaje || 'Archivo cargado correctamente.', 'exito');
    await cargarRecaudosInscripcion();
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

async function descargarArchivoRecaudo(idRecaudo) {
  try {
    const res = await fetchSeguro(`${API_CONFIG.endpoints.archivosRecaudos}/${idRecaudo}/descarga`);
    const url = res.archivo?.url;
    if (!url) {
      throw new Error('No se recibió un enlace de descarga válido.');
    }
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.target = '_blank';
    enlace.rel = 'noopener noreferrer';
    document.body.appendChild(enlace);
    enlace.click();
    enlace.remove();
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

async function eliminarArchivoRecaudo(idRecaudo) {
  if (!window.confirm('¿Confirmas que deseas eliminar el archivo adjunto de este recaudo?')) return;

  try {
    const res = await fetchSeguro(
      `${API_CONFIG.endpoints.inscripciones}/${estadoSecretaria.inscripcionRecaudosId}/recaudos/${idRecaudo}/archivo`,
      { method: 'DELETE' }
    );
    mostrarToast(res.mensaje || 'Archivo eliminado.', 'exito');
    await cargarRecaudosInscripcion();
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

function iniciarEdicionEstudiante(id) {
  const estudiante = estadoSecretaria.estudiantes.find((e) => String(e.id_estudiante) === String(id));
  if (!estudiante) return;
  estadoSecretaria.editandoEstudiante = estudiante.id_estudiante;
  document.getElementById('est_cedula_escolar').value = estudiante.cedula_escolar || '';
  document.getElementById('est_nombres').value = estudiante.nombres || '';
  document.getElementById('est_apellidos').value = estudiante.apellidos || '';
  document.getElementById('est_fecha_nacimiento').value = String(estudiante.fecha_nacimiento || '').slice(0, 10);
  document.getElementById('est_sexo').value = estudiante.sexo || 'F';
  document.getElementById('est_direccion').value = estudiante.direccion || '';
  actualizarModoEdicionEstudiante();
}

function iniciarEdicionSeccion(id) {
  const seccion = estadoSecretaria.secciones.find((s) => String(s.id_seccion) === String(id));
  if (!seccion) return;
  estadoSecretaria.editandoSeccion = seccion.id_seccion;
  document.getElementById('sec_id_grado').value = seccion.id_grado ?? '';
  document.getElementById('sec_nombre_seccion').value = seccion.nombre_seccion || '';
  document.getElementById('sec_capacidad').value = seccion.capacidad ?? 30;

  const selectAula = document.getElementById('sec_id_aula');
  if (selectAula) {
    asegurarOpcionSelect(
      selectAula,
      seccion.id_aula ?? '',
      estadoSecretaria.aulas.find((a) => String(a.id_aula) === String(seccion.id_aula))?.nombre_aula
        || `Aula #${seccion.id_aula}`
    );
  }

  actualizarModoEdicionSeccion();
}

function iniciarEdicionInscripcion(id) {
  const inscripcion = estadoSecretaria.inscripciones.find((i) => String(i.id_inscripcion) === String(id));
  if (!inscripcion) return;
  estadoSecretaria.editandoInscripcion = inscripcion.id_inscripcion;
  document.getElementById('insc_id_estudiante').value = inscripcion.id_estudiante ?? '';
  document.getElementById('insc_id_periodo').value = inscripcion.id_periodo ?? '';
  document.getElementById('insc_id_grado').value = inscripcion.id_grado ?? '';
  document.getElementById('insc_id_seccion').value = inscripcion.id_seccion ?? '';
  document.getElementById('insc_fecha_inscripcion').value = String(inscripcion.fecha_inscripcion || '').slice(0, 10);
  const estadoSelect = document.getElementById('insc_estado');
  const estadoTexto = String(inscripcion.estado || 'ACTIVA').toUpperCase() === 'INACTIVA' ? 'INACTIVA' : 'ACTIVA';
  if (estadoSelect) estadoSelect.value = estadoTexto;
  actualizarModoEdicionInscripcion();
}

function iniciarEdicionRepresentante(id) {
  const rep = estadoSecretaria.representantes.find((r) => String(r.id_representante) === String(id));
  if (!rep) return;
  estadoSecretaria.editandoRepresentante = rep.id_representante;
  document.getElementById('rep_sec_cedula').value = rep.cedula || '';
  document.getElementById('rep_sec_nombres').value = rep.nombres || '';
  document.getElementById('rep_sec_apellidos').value = rep.apellidos || '';
  document.getElementById('rep_sec_telefono').value = rep.telefono || '';
  document.getElementById('rep_sec_direccion').value = rep.direccion || '';
  actualizarModoEdicionRepresentante();
}

function iniciarEdicionHorario(id) {
  const datos = estadoSecretaria.horarios;
  const horario = datos.horarios.find((h) => String(h.id_horario) === String(id));
  if (!horario) return;
  estadoSecretaria.editandoHorario = horario.id_horario;

  const selectAsignacion = document.getElementById('hor_id_asignacion');
  if (selectAsignacion) {
    const asignacion = datos.asignaciones.find(
      (a) => String(a.id_asignacion) === String(horario.id_asignacion)
    );
    asegurarOpcionSelect(
      selectAsignacion,
      horario.id_asignacion,
      asignacion ? etiquetaAsignacionHorario(asignacion) : `Asignación #${horario.id_asignacion}`
    );
  }

  const selectTurno = document.getElementById('hor_id_turno');
  if (selectTurno) {
    const turno = datos.turnos.find((t) => String(t.id_turno) === String(horario.id_turno));
    asegurarOpcionSelect(
      selectTurno,
      horario.id_turno,
      turno ? turno.nombre_turno : `Turno #${horario.id_turno}`
    );
  }

  const selectDia = document.getElementById('hor_dia_semana');
  if (selectDia) {
    const dia = String(horario.dia_semana || 'LUNES')
      .toUpperCase()
      .replace(/[ÁÉÍÓÚ]/g, (letra) => ({ Á: 'A', É: 'E', Í: 'I', Ó: 'O', Ú: 'U' }[letra]));
    asegurarOpcionSelect(selectDia, dia, dia);
  }

  document.getElementById('hor_hora_inicio').value = String(horario.hora_inicio || '').slice(0, 5);
  document.getElementById('hor_hora_fin').value = String(horario.hora_fin || '').slice(0, 5);
  const estado = document.getElementById('hor_estado');
  if (estado) estado.checked = esActivoValor(horario.estado);
  actualizarModoEdicionHorario();
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.btn-menu-nav', '.vista-panel');
  iniciarFechaInstitucional();
  document.getElementById('btn-cerrar-sesion')?.addEventListener('click', cerrarSesion);

  document.getElementById('btn-cancelar-estudiante')?.addEventListener('click', cancelarEdicionEstudiante);
  document.getElementById('btn-cancelar-seccion')?.addEventListener('click', cancelarEdicionSeccion);
  document.getElementById('btn-cancelar-inscripcion')?.addEventListener('click', cancelarEdicionInscripcion);
  document.getElementById('btn-cancelar-representante')?.addEventListener('click', cancelarEdicionRepresentante);
  document.getElementById('btn-cancelar-horario')?.addEventListener('click', cancelarEdicionHorario);

  document.getElementById('form-estudiante')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const datos = {
        cedula_escolar: document.getElementById('est_cedula_escolar').value.trim(),
        nombres: document.getElementById('est_nombres').value.trim(),
        apellidos: document.getElementById('est_apellidos').value.trim(),
        fecha_nacimiento: document.getElementById('est_fecha_nacimiento').value,
        sexo: document.getElementById('est_sexo').value,
        direccion: document.getElementById('est_direccion').value.trim()
      };
      const id = estadoSecretaria.editandoEstudiante;
      const ruta = id
        ? `${API_CONFIG.endpoints.estudiantes}/${encodeURIComponent(id)}`
        : API_CONFIG.endpoints.estudiantes;
      const res = await fetchSeguro(ruta, {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(datos)
      });
      mostrarToast(res.mensaje || 'Estudiante guardado correctamente.', 'exito');
      cancelarEdicionEstudiante();
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-seccion')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const datos = {
        id_grado: Number(document.getElementById('sec_id_grado').value),
        nombre_seccion: document.getElementById('sec_nombre_seccion').value.trim(),
        capacidad: Number(document.getElementById('sec_capacidad').value),
        id_aula: Number(document.getElementById('sec_id_aula').value)
      };
      const id = estadoSecretaria.editandoSeccion;
      const ruta = id
        ? `${API_CONFIG.endpoints.secciones}/${encodeURIComponent(id)}`
        : API_CONFIG.endpoints.secciones;
      const res = await fetchSeguro(ruta, {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(datos)
      });
      mostrarToast(res.mensaje || 'Sección guardada correctamente.', 'exito');
      cancelarEdicionSeccion();
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-inscripcion')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const fechaInput = document.getElementById('insc_fecha_inscripcion').value;
      const fechaHoy = new Date().toISOString().slice(0, 10);
      const datosBase = {
        id_estudiante: Number(document.getElementById('insc_id_estudiante').value),
        id_periodo: Number(document.getElementById('insc_id_periodo').value),
        id_grado: Number(document.getElementById('insc_id_grado').value),
        id_seccion: Number(document.getElementById('insc_id_seccion').value),
        fecha_inscripcion: fechaInput || fechaHoy,
        estado: document.getElementById('insc_estado').value
      };

      const id = estadoSecretaria.editandoInscripcion;
      const datos = id
        ? datosBase
        : {
            ...datosBase,
            parentesco: document.getElementById('rep_parentesco').value,
            representante: {
              cedula: document.getElementById('rep_cedula').value.trim(),
              nombres: document.getElementById('rep_nombres').value.trim(),
              apellidos: document.getElementById('rep_apellidos').value.trim(),
              telefono: document.getElementById('rep_telefono').value.trim(),
              direccion: document.getElementById('rep_direccion').value.trim(),
              ocupacion: document.getElementById('rep_ocupacion').value.trim()
            }
          };

      const ruta = id
        ? `${API_CONFIG.endpoints.inscripciones}/${encodeURIComponent(id)}`
        : API_CONFIG.endpoints.inscripciones;
      const res = await fetchSeguro(ruta, {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(datos)
      });
      mostrarToast(res.mensaje || 'Inscripción guardada correctamente.', 'exito');
      cancelarEdicionInscripcion();
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-representante-sec')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = estadoSecretaria.editandoRepresentante;
    if (!id) {
      mostrarToast('Selecciona un representante de la tabla para editar.', 'error');
      return;
    }
    try {
      const res = await fetchSeguro(`${API_CONFIG.endpoints.secretariaRepresentantes}/${encodeURIComponent(id)}`, {
        method: 'PUT',
        body: JSON.stringify({
          cedula: document.getElementById('rep_sec_cedula').value.trim(),
          nombres: document.getElementById('rep_sec_nombres').value.trim(),
          apellidos: document.getElementById('rep_sec_apellidos').value.trim(),
          telefono: document.getElementById('rep_sec_telefono').value.trim(),
          direccion: document.getElementById('rep_sec_direccion').value.trim()
        })
      });
      mostrarToast(res.mensaje || 'Representante actualizado correctamente.', 'exito');
      cancelarEdicionRepresentante();
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-vinculo-sec')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await fetchSeguro(API_CONFIG.endpoints.secretariaVinculos, {
        method: 'POST',
        body: JSON.stringify({
          id_estudiante: Number(document.getElementById('vin_id_estudiante').value),
          id_representante: Number(document.getElementById('vin_id_representante').value),
          parentesco: document.getElementById('vin_parentesco').value,
          es_principal: document.getElementById('vin_es_principal').checked
        })
      });
      mostrarToast(res.mensaje || 'Representante vinculado correctamente.', 'exito');
      e.target.reset();
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-horario-sec')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const datos = {
        id_asignacion: Number(document.getElementById('hor_id_asignacion').value),
        id_turno: Number(document.getElementById('hor_id_turno').value),
        dia_semana: document.getElementById('hor_dia_semana').value,
        hora_inicio: document.getElementById('hor_hora_inicio').value,
        hora_fin: document.getElementById('hor_hora_fin').value,
        estado: document.getElementById('hor_estado').checked
      };
      const id = estadoSecretaria.editandoHorario;
      const ruta = id
        ? `${API_CONFIG.endpoints.secretariaHorarios}/${encodeURIComponent(id)}`
        : API_CONFIG.endpoints.secretariaHorarios;
      const res = await fetchSeguro(ruta, {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(datos)
      });
      mostrarToast(res.mensaje || 'Horario guardado correctamente.', 'exito');
      cancelarEdicionHorario();
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-documento')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const idInscripcion = Number(document.getElementById('doc_id_inscripcion').value);
      const fechaEntregaInput = document.getElementById('doc_fecha_entrega').value;
      const fechaHoy = new Date().toISOString().slice(0, 10);
      const observacion = document.getElementById('doc_observacion').value.trim();

      const recaudos = Array.from(document.querySelectorAll('.chk-recaudo-doc')).map((chk, idx) => ({
        id_inscripcion: idInscripcion,
        id_documento: Number(chk.dataset.idDocumento || idx + 1),
        nombre_documento: chk.dataset.nombre,
        obligatorio: chk.dataset.obligatorio === 'true',
        estado: chk.checked ? 'entregado' : 'pendiente',
        fecha_entrega: chk.checked ? (fechaEntregaInput || fechaHoy) : null,
        observacion
      }));

      const res = await fetchSeguro(API_CONFIG.endpoints.documentos, {
        method: 'POST',
        body: JSON.stringify({
          id_inscripcion: idInscripcion,
          fecha_entrega: fechaEntregaInput || fechaHoy,
          observacion,
          recaudos
        })
      });
      mostrarToast(res.mensaje || 'Checklist guardado correctamente.', 'exito');
      e.target.reset();
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-reporte-sec')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const repValor = document.getElementById('sec_rep_id_representante')?.value;
      const payload = {
        id_estudiante: Number(document.getElementById('sec_rep_id_estudiante').value),
        titulo: document.getElementById('sec_rep_titulo').value.trim(),
        comentario: document.getElementById('sec_rep_comentario').value.trim(),
        tipo_reporte: 'administrativo'
      };
      if (repValor) {
        payload.id_representante = Number(repValor);
      }
      const res = await fetchSeguro(API_CONFIG.endpoints.secretariaReportes, {
        method: 'POST',
        body: JSON.stringify(payload)
      });
      mostrarToast(res.mensaje || 'Notificación enviada correctamente.', 'exito');
      e.target.reset();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('btn-cargar-recaudos')?.addEventListener('click', cargarRecaudosInscripcion);

  document.getElementById('tabla-sec-recaudos')?.addEventListener('click', async (evento) => {
    const botonSubir = evento.target.closest('[data-subir-recaudo]');
    if (botonSubir) {
      botonSubir.disabled = true;
      await subirArchivoRecaudo(botonSubir.dataset.subirRecaudo);
      botonSubir.disabled = false;
      return;
    }

    const botonDescargar = evento.target.closest('[data-descargar-recaudo]');
    if (botonDescargar) {
      botonDescargar.disabled = true;
      await descargarArchivoRecaudo(botonDescargar.dataset.descargarRecaudo);
      botonDescargar.disabled = false;
      return;
    }

    const botonEliminar = evento.target.closest('[data-eliminar-recaudo]');
    if (botonEliminar) {
      botonEliminar.disabled = true;
      await eliminarArchivoRecaudo(botonEliminar.dataset.eliminarRecaudo);
      botonEliminar.disabled = false;
    }
  });

  document.getElementById('btn-reintentar-storage')?.addEventListener('click', async (evento) => {
    const boton = evento.currentTarget;
    if (!window.confirm('¿Reintentar la eliminación de los archivos pendientes en Storage?')) return;
    boton.disabled = true;
    try {
      const res = await fetchSeguro(API_CONFIG.endpoints.secretariaStorageReintentar, {
        method: 'POST',
        body: JSON.stringify({})
      });
      mostrarToast(res.mensaje || 'Reintento completado.', 'exito');
      await cargarPanelSecretaria();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    } finally {
      boton.disabled = false;
    }
  });

  document.getElementById('tabla-sec-estudiantes')?.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-editar-estudiante]');
    if (boton) iniciarEdicionEstudiante(boton.dataset.editarEstudiante);
  });

  document.getElementById('tabla-sec-secciones')?.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-editar-seccion]');
    if (boton) iniciarEdicionSeccion(boton.dataset.editarSeccion);
  });

  document.getElementById('tabla-sec-inscripciones')?.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-editar-inscripcion]');
    if (boton) iniciarEdicionInscripcion(boton.dataset.editarInscripcion);
  });

  document.getElementById('tabla-sec-representantes')?.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-editar-representante]');
    if (boton) iniciarEdicionRepresentante(boton.dataset.editarRepresentante);
  });

  document.getElementById('tabla-sec-vinculos')?.addEventListener('click', async (evento) => {
    const boton = evento.target.closest('[data-desvincular-estudiante]');
    if (!boton) return;
    const idEstudiante = boton.dataset.desvincularEstudiante;
    const idRepresentante = boton.dataset.desvincularRepresentante;
    if (!window.confirm('¿Confirmas que deseas desvincular este representante del estudiante?')) return;

    boton.disabled = true;
    try {
      const res = await fetchSeguro(
        `${API_CONFIG.endpoints.secretariaVinculos}/${encodeURIComponent(idEstudiante)}/${encodeURIComponent(idRepresentante)}`,
        { method: 'DELETE' }
      );
      mostrarToast(res.mensaje || 'Representante desvinculado correctamente.', 'exito');
      await cargarPanelSecretaria();
    } catch (error) {
      boton.disabled = false;
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('tabla-sec-horarios')?.addEventListener('click', async (evento) => {
    const botonEditar = evento.target.closest('[data-editar-horario]');
    if (botonEditar) {
      iniciarEdicionHorario(botonEditar.dataset.editarHorario);
      return;
    }

    const botonEstado = evento.target.closest('[data-cambiar-estado-horario]');
    if (!botonEstado) return;
    const estadoNuevo = botonEstado.dataset.estadoNuevo === 'true';
    if (!window.confirm(`¿Confirmas que deseas ${estadoNuevo ? 'activar' : 'desactivar'} este horario?`)) return;

    botonEstado.disabled = true;
    try {
      const res = await fetchSeguro(
        `${API_CONFIG.endpoints.secretariaHorarios}/${encodeURIComponent(botonEstado.dataset.cambiarEstadoHorario)}/estado`,
        { method: 'PATCH', body: JSON.stringify({ estado: estadoNuevo }) }
      );
      mostrarToast(res.mensaje || 'Estado del horario actualizado.', 'exito');
      await cargarPanelSecretaria();
    } catch (error) {
      botonEstado.disabled = false;
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  cargarPanelSecretaria();
});
