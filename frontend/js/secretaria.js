// secretaria.js — Gestión de estudiantes, secciones, horarios, inscripciones, checklist documental y notificaciones

const CHECKLIST_DOCUMENTOS_BASE = [
  { id_documento: 1, nombre_documento: 'Partida de nacimiento', obligatorio: true, estado: 'pendiente' },
  { id_documento: 2, nombre_documento: 'Copia de cédula de representante', obligatorio: true, estado: 'pendiente' },
  { id_documento: 3, nombre_documento: 'Fotos tipo carnet', obligatorio: true, estado: 'pendiente' },
  { id_documento: 4, nombre_documento: 'Boletín de notas', obligatorio: false, estado: 'opcional' },
  { id_documento: 5, nombre_documento: 'Carta de buena conducta', obligatorio: false, estado: 'opcional' },
  { id_documento: 6, nombre_documento: 'Recibo de servicio público', obligatorio: true, estado: 'pendiente' }
];

function formatearValorCeldaSecretaria(campo, valor) {
  if (campo === 'obligatorio') {
    return valor === true || valor === 1 || valor === '1' ? 'Obligatorio' : 'Opcional';
  }
  if (campo === 'estado') {
    if (valor === 1 || valor === true || valor === '1' || valor === 'activo') return 'Activo';
    if (valor === 0 || valor === false || valor === '0' || valor === 'inactivo') return 'Inactivo';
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

function normalizarReporteSecretaria(reporte) {
  const fecha = reporte.fecha_creacion ? new Date(reporte.fecha_creacion) : null;
  const fechaValida = fecha && Number.isFinite(fecha.getTime());
  const tipo = String(reporte.tipo_reporte || '').toLowerCase();

  return {
    ...reporte,
    fecha_creacion_formateada: fechaValida
      ? fecha.toLocaleString('es-VE', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
      })
      : '—',
    tipo_reporte_formateado: tipo === 'administrativo'
      ? 'Administrativa'
      : (reporte.tipo_reporte || '—')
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

function pintarTablaSecretaria(idTbody, filas, campos) {
  const tbody = document.getElementById(idTbody);
  if (!tbody) return;
  tbody.innerHTML = '';

  if (!Array.isArray(filas) || !filas.length) {
    tbody.innerHTML = `<tr><td colspan="${campos.length}" class="p-4 text-center text-[#4a5568]">Sin registros disponibles.</td></tr>`;
    return;
  }

  filas.forEach((fila) => {
    const tr = document.createElement('tr');
    campos.forEach((campo) => {
      const td = document.createElement('td');
      td.className = 'p-2.5';
      td.textContent = formatearValorCeldaSecretaria(campo, fila[campo]);
      tr.appendChild(td);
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

  const disponibles = aulas.filter((aula) => {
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

function pintarHorariosSecretaria({
  horarios = [],
  asignaciones = [],
  secciones = [],
  grados = [],
  aulas = [],
  turnos = []
}) {
  const tbody = document.getElementById('tabla-sec-horarios');
  if (!tbody) return;
  tbody.innerHTML = '';

  const filasBase = Array.isArray(horarios) && horarios.length ? horarios : secciones;
  if (!filasBase.length) {
    tbody.innerHTML = '<tr><td colspan="6" class="p-4 text-center text-[#4a5568]">No hay horarios o secciones configuradas.</td></tr>';
    return;
  }

  filasBase.forEach((item, idx) => {
    const asignacion = item.id_asignacion
      ? asignaciones.find((a) => a.id_asignacion === item.id_asignacion)
      : asignaciones[idx];

    const idSeccion = item.id_seccion ?? asignacion?.id_seccion;
    const seccion = secciones.find((s) => s.id_seccion === idSeccion) || (!item.id_horario ? item : null);

    const idGrado = seccion?.id_grado ?? item.id_grado;
    const grado = grados.find((g) => g.id_grado === idGrado);

    const idAula = asignacion?.id_aula ?? item.id_aula;
    const aula = aulas.find((a) => a.id_aula === idAula) || aulas[idx % Math.max(aulas.length, 1)];

    const idTurno = asignacion?.id_turno ?? item.id_turno;
    const turno = turnos.find((t) => t.id_turno === idTurno) || turnos[idx % Math.max(turnos.length, 1)];

    const diaSemana = item.dia_semana || 'Por asignar';
    const horaInicio = item.hora_inicio || turno?.hora_inicio || '07:30';
    const horaFin = item.hora_fin || turno?.hora_fin || '12:35';

    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="p-2.5">${seccion ? seccion.nombre_seccion : (idSeccion ? `Sección #${idSeccion}` : '—')}</td>
      <td class="p-2.5">${grado ? grado.nombre_grado : (idGrado ? `Grado #${idGrado}` : '—')}</td>
      <td class="p-2.5">${diaSemana}</td>
      <td class="p-2.5">${aula ? aula.nombre_aula : 'Por asignar'}</td>
      <td class="p-2.5">${turno ? turno.nombre_turno : 'Mañana'}</td>
      <td class="p-2.5">${horaInicio} - ${horaFin}</td>
    `;
    tbody.appendChild(tr);
  });
}

function actualizarResumenSecretaria(estudiantes, secciones, inscripciones) {
  const estados = {
    [APP_CONFIG.ESTADOS_INSCRIPCION.PENDIENTE]: 0,
    [APP_CONFIG.ESTADOS_INSCRIPCION.EN_REVISION]: 0,
    [APP_CONFIG.ESTADOS_INSCRIPCION.APROBADA]: 0,
    [APP_CONFIG.ESTADOS_INSCRIPCION.RECHAZADA]: 0
  };

  inscripciones.forEach((inscripcion) => {
    const estado = String(inscripcion.estado || '')
      .trim()
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/[\s-]+/g, '_');
    if (Object.prototype.hasOwnProperty.call(estados, estado)) estados[estado] += 1;
  });

  document.getElementById('resumen-estudiantes').textContent = estudiantes.length.toLocaleString('es-VE');
  document.getElementById('resumen-secciones').textContent = secciones.length.toLocaleString('es-VE');
  document.getElementById('resumen-inscripciones').textContent = inscripciones.length.toLocaleString('es-VE');
  document.getElementById('estado-inscripcion-pendiente').textContent =
    estados[APP_CONFIG.ESTADOS_INSCRIPCION.PENDIENTE].toLocaleString('es-VE');
  document.getElementById('estado-inscripcion-revision').textContent =
    estados[APP_CONFIG.ESTADOS_INSCRIPCION.EN_REVISION].toLocaleString('es-VE');
  document.getElementById('estado-inscripcion-aprobada').textContent =
    estados[APP_CONFIG.ESTADOS_INSCRIPCION.APROBADA].toLocaleString('es-VE');
  document.getElementById('estado-inscripcion-rechazada').textContent =
    estados[APP_CONFIG.ESTADOS_INSCRIPCION.RECHAZADA].toLocaleString('es-VE');
}

async function cargarNotificacionesSecretaria() {
  try {
    const reporteRes = await fetchSeguro(API_CONFIG.endpoints.secretariaReportes);
    const reportes = (reporteRes.reportes || []).map(normalizarReporteSecretaria);
    pintarTablaSecretaria('tabla-sec-reportes', reportes, [
      'fecha_creacion_formateada',
      'id_estudiante',
      'id_representante',
      'tipo_reporte_formateado',
      'titulo',
      'comentario'
    ]);
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

async function cargarPanelSecretaria() {
  try {
    const [estRes, secRes, inscRes, docRes, horRes] = await Promise.all([
      fetchSeguro(API_CONFIG.endpoints.estudiantes),
      fetchSeguro(API_CONFIG.endpoints.secciones),
      fetchSeguro(API_CONFIG.endpoints.inscripciones),
      fetchSeguro(API_CONFIG.endpoints.documentos),
      fetchSeguro(API_CONFIG.endpoints.secretariaHorarios)
    ]);

    const estudiantes = estRes.estudiantes || [];
    const secciones = secRes.secciones || [];
    const inscripciones = inscRes.inscripciones || [];
    actualizarResumenSecretaria(estudiantes, secciones, inscripciones);

    pintarTablaSecretaria('tabla-sec-estudiantes', estudiantes, [
      'id_estudiante',
      'cedula_escolar',
      'nombres',
      'apellidos',
      'estado'
    ]);

    renderizarSelectAulasSecretaria(horRes.aulas || []);

    const seccionesNormalizadas = secciones.map((seccion) => ({
      ...seccion,
      nombre_aula: (horRes.aulas || []).find((aula) => String(aula.id_aula) === String(seccion.id_aula))?.nombre_aula || '—'
    }));
    pintarTablaSecretaria('tabla-sec-secciones', seccionesNormalizadas, [
      'id_seccion',
      'id_grado',
      'nombre_seccion',
      'capacidad',
      'nombre_aula',
      'estado'
    ]);

    const inscripcionesNormalizadas = inscripciones.map(normalizarFilaInscripcion);
    pintarTablaSecretaria('tabla-sec-inscripciones', inscripcionesNormalizadas, [
      'id_inscripcion',
      'id_estudiante',
      'id_periodo',
      'id_grado',
      'id_seccion',
      'fecha_inscripcion',
      'estado',
      'representante_nombre',
      'representante_cedula',
      'representante_telefono',
      'representante_parentesco',
      'representante_ocupacion',
      'representante_direccion'
    ]);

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

    pintarHorariosSecretaria(horRes || {});
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.secretaria-nav .btn-menu-nav', '.vista-panel');
  document.querySelectorAll('.secretaria-quick-action, .secretaria-status-link, [data-dialog]').forEach((boton) => {
    boton.addEventListener('click', () => {
      const destino = boton.dataset.vista;
      if (destino) {
        cambiarVista(destino, '.secretaria-nav .btn-menu-nav', '.vista-panel');
      }

      if (!boton.dataset.dialog) return;
      const dialogo = document.getElementById(boton.dataset.dialog);
      if (!dialogo || typeof dialogo.showModal !== 'function') {
        mostrarToast('No se pudo abrir el formulario solicitado.', 'error');
        return;
      }
      dialogo.showModal();
    });
  });
  document.querySelectorAll('.secretaria-dialog').forEach((dialogo) => {
    dialogo.querySelector('.secretaria-dialog__close')?.addEventListener('click', () => dialogo.close());
    dialogo.addEventListener('click', (event) => {
      if (event.target === dialogo) dialogo.close();
    });
  });
  iniciarFechaInstitucional();
  document.getElementById('btn-cerrar-sesion')?.addEventListener('click', cerrarSesion);

  const vincularFormulario = (idForm, endpoint, obtenerDatos) => {
    document.getElementById(idForm)?.addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const res = await fetchSeguro(endpoint, {
          method: 'POST',
          body: JSON.stringify(obtenerDatos())
        });
        mostrarToast(res.mensaje, 'exito');
        e.target.reset();
        e.target.closest('.secretaria-dialog')?.close();
        cargarPanelSecretaria();
        if (idForm === 'form-reporte-sec') cargarNotificacionesSecretaria();
      } catch (error) {
        mostrarToast(traducirErrorConexion(error), 'error');
      }
    });
  };

  vincularFormulario('form-estudiante', API_CONFIG.endpoints.estudiantes, () => ({
    cedula_escolar: document.getElementById('est_cedula_escolar').value.trim(),
    nombres: document.getElementById('est_nombres').value.trim(),
    apellidos: document.getElementById('est_apellidos').value.trim(),
    fecha_nacimiento: document.getElementById('est_fecha_nacimiento').value,
    sexo: document.getElementById('est_sexo').value,
    direccion: document.getElementById('est_direccion').value.trim()
  }));

  vincularFormulario('form-seccion', API_CONFIG.endpoints.secciones, () => ({
    id_grado: Number(document.getElementById('sec_id_grado').value),
    nombre_seccion: document.getElementById('sec_nombre_seccion').value.trim(),
    capacidad: Number(document.getElementById('sec_capacidad').value),
    id_aula: Number(document.getElementById('sec_id_aula').value)
  }));

  vincularFormulario('form-inscripcion', API_CONFIG.endpoints.inscripciones, () => {
    const fechaInput = document.getElementById('insc_fecha_inscripcion').value;
    const fechaHoy = new Date().toISOString().slice(0, 10);

    const representante = {
      cedula: document.getElementById('rep_cedula').value.trim(),
      nombres: document.getElementById('rep_nombres').value.trim(),
      apellidos: document.getElementById('rep_apellidos').value.trim(),
      telefono: document.getElementById('rep_telefono').value.trim(),
      direccion: document.getElementById('rep_direccion').value.trim(),
      ocupacion: document.getElementById('rep_ocupacion').value.trim()
    };

    const parentesco = document.getElementById('rep_parentesco').value;

    return {
      id_estudiante: Number(document.getElementById('insc_id_estudiante').value),
      id_periodo: Number(document.getElementById('insc_id_periodo').value),
      id_grado: Number(document.getElementById('insc_id_grado').value),
      id_seccion: Number(document.getElementById('insc_id_seccion').value),
      fecha_inscripcion: fechaInput || fechaHoy,
      estado: document.getElementById('insc_estado').value,
      parentesco,
      representante
    };
  });

  vincularFormulario('form-documento', API_CONFIG.endpoints.documentos, () => {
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

    return {
      id_inscripcion: idInscripcion,
      fecha_entrega: fechaEntregaInput || fechaHoy,
      observacion,
      recaudos
    };
  });

  vincularFormulario('form-reporte-sec', API_CONFIG.endpoints.secretariaReportes, () => {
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
    return payload;
  });

  cargarPanelSecretaria();
  cargarNotificacionesSecretaria();
});