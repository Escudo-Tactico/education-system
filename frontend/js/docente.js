// docente.js — Horarios semanales, alumnos, calificaciones, solicitudes y reportes

const DIAS_SEMANA = ['LUNES', 'MARTES', 'MIÉRCOLES', 'JUEVES', 'VIERNES'];
const BLOQUES_BASE = [
  { tipo: 'clase', num: '1', hora: '07:30 - 08:15' },
  { tipo: 'clase', num: '2', hora: '08:15 - 09:00' },
  { tipo: 'recreo', hora: '09:00 - 09:20', etiqueta: 'Recreo' },
  { tipo: 'clase', num: '3', hora: '09:20 - 10:05' },
  { tipo: 'clase', num: '4', hora: '10:05 - 10:50' },
  { tipo: 'recreo', hora: '10:50 - 11:05', etiqueta: 'Recreo' },
  { tipo: 'clase', num: '5', hora: '11:05 - 11:50' },
  { tipo: 'clase', num: '6', hora: '11:50 - 12:35' }
];

const estadoDocente = {
  secciones: [],
  grados: [],
  aulas: [],
  alumnos: [],
  reportes: []
};

function renderizarCuadriculaHorario(secciones, grados, aulas) {
  const contenedor = document.getElementById('bloques-docente-horarios');
  if (!contenedor) return;

  const tabla = document.createElement('table');
  tabla.className = 'horario-cuadricula';

  const thead = document.createElement('thead');
  const trHead = document.createElement('tr');
  trHead.innerHTML = '<th>#</th><th>Hora</th>' + DIAS_SEMANA.map((d) => `<th>${d}</th>`).join('');
  thead.appendChild(trHead);
  tabla.appendChild(thead);

  const tbody = document.createElement('tbody');
  BLOQUES_BASE.forEach((fila, idxFila) => {
    const tr = document.createElement('tr');
    if (fila.tipo === 'recreo') {
      tr.className = 'horario-cuadricula__recreo';
      tr.innerHTML = `<td colspan="2">${fila.hora}</td><td colspan="5">${fila.etiqueta}</td>`;
    } else {
      tr.innerHTML = `<td class="horario-cuadricula__num">${fila.num}</td><td class="horario-cuadricula__hora">${fila.hora}</td>`;
      DIAS_SEMANA.forEach((_, idxDia) => {
        const td = document.createElement('td');
        const sec = secciones.length ? secciones[(idxFila + idxDia) % secciones.length] : null;
        if (sec) {
          const grado = grados.find((g) => g.id_grado === sec.id_grado);
          const aula = aulas.length ? aulas[(idxFila + idxDia) % aulas.length] : null;
          td.innerHTML = `
            <div class="horario-celda-clase">
              <span class="horario-celda-clase__titulo">${grado ? grado.nombre_grado : `Grado #${sec.id_grado}`} "${sec.nombre_seccion}"</span>
              <span class="horario-celda-clase__sub">${aula ? aula.nombre_aula : 'Aula asignada'}</span>
            </div>
          `;
        } else {
          td.innerHTML = '<span class="horario-celda-libre">—</span>';
        }
        tr.appendChild(td);
      });
    }
    tbody.appendChild(tr);
  });

  tabla.appendChild(tbody);
  contenedor.innerHTML = '';
  contenedor.appendChild(tabla);
}

function renderizarAlumnosDocente() {
  const tbody = document.getElementById('tabla-docente-alumnos');
  const filtro = document.getElementById('filtro-seccion-alumnos')?.value || '';
  if (!tbody) return;
  tbody.innerHTML = '';

  const lista = estadoDocente.alumnos.filter((a) => !filtro || String(a.id_seccion) === String(filtro));
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="6" class="p-4 text-center text-[#4a5568]">No hay estudiantes en esta sección.</td></tr>';
    return;
  }

  lista.forEach((est) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="p-2.5">${est.id_estudiante}</td>
      <td class="p-2.5">${est.cedula_escolar || '—'}</td>
      <td class="p-2.5">${est.nombres}</td>
      <td class="p-2.5">${est.apellidos}</td>
      <td class="p-2.5">${est.id_seccion || '—'}</td>
      <td class="p-2.5">${est.estado || 'activo'}</td>
    `;
    tbody.appendChild(tr);
  });
}

function renderizarReportesDocente() {
  const tbody = document.getElementById('tabla-docente-reportes');
  if (!tbody) return;
  tbody.innerHTML = '';

  if (!estadoDocente.reportes.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="p-4 text-center text-[#4a5568]">Sin reportes enviados aún.</td></tr>';
    return;
  }

  estadoDocente.reportes.forEach((r) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="p-2.5">${(r.fecha_creacion || '').slice(0, 10) || 'Hoy'}</td>
      <td class="p-2.5">${r.id_estudiante}</td>
      <td class="p-2.5">${r.titulo}</td>
      <td class="p-2.5">${r.tipo_reporte}</td>
      <td class="p-2.5">${r.comentario}</td>
    `;
    tbody.appendChild(tr);
  });
}

async function cargarCalificacionesDocente() {
  const tbody = document.getElementById('tabla-doc-calificaciones');
  if (!tbody) return;

  try {
    const res = await fetchSeguro(API_CONFIG.endpoints.docenteCalificaciones);
    const lista = res.calificaciones || [];
    tbody.innerHTML = '';

    if (!lista.length) {
      tbody.innerHTML = '<tr><td colspan="6" class="p-4 text-center text-[#4a5568]">Sin calificaciones registradas.</td></tr>';
      return;
    }

    lista.forEach((c) => {
      const tr = document.createElement('tr');
      tr.innerHTML = `<td class="p-2.5">${c.id_calificacion}</td><td class="p-2.5">${c.id_estudiante}</td><td class="p-2.5">${c.id_asignatura}</td><td class="p-2.5">${c.calificacion}</td><td class="p-2.5">${c.actividad}</td><td class="p-2.5">${(c.fecha_registro || '').slice(0, 10) || '—'}</td>`;
      tbody.appendChild(tr);
    });
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

async function cargarPanelDocente() {
  const usuario = typeof obtenerUsuarioActual === 'function' ? obtenerUsuarioActual() : null;
  const nombreDocente = usuario ? (usuario.nombre_usuario || usuario.correo || 'Docente') : 'Docente';
  const etiqueta = document.getElementById('docente-usuario-actual');
  if (etiqueta && usuario) etiqueta.textContent = `Sesión activa: ${nombreDocente}`;
  const bienvenida = document.getElementById('docente-bienvenida-nombre');
  if (bienvenida) bienvenida.textContent = `¡Bienvenido/a, ${nombreDocente}!`;

  try {
    const horRes = await fetchSeguro(API_CONFIG.endpoints.docenteHorarios);
    estadoDocente.secciones = horRes.secciones || [];
    estadoDocente.grados = horRes.grados || [];
    estadoDocente.aulas = horRes.aulas || [];

    const filtro = document.getElementById('filtro-seccion-alumnos');
    if (filtro) {
      filtro.innerHTML = '<option value="">Todas mis secciones</option>';
      estadoDocente.secciones.forEach((sec) => {
        const opt = document.createElement('option');
        opt.value = sec.id_seccion;
        opt.textContent = `Sección ${sec.nombre_seccion} (Grado #${sec.id_grado})`;
        filtro.appendChild(opt);
      });
    }

    renderizarCuadriculaHorario(estadoDocente.secciones, estadoDocente.grados, estadoDocente.aulas);
  } catch (_) {
    renderizarCuadriculaHorario([], [], []);
  }

  renderizarAlumnosDocente();
  renderizarReportesDocente();
  cargarCalificacionesDocente();
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.btn-menu-nav', '.vista-panel');
  iniciarFechaInstitucional();
  document.getElementById('btn-cerrar-sesion')?.addEventListener('click', cerrarSesion);
  document.getElementById('filtro-seccion-alumnos')?.addEventListener('change', renderizarAlumnosDocente);
  document.querySelectorAll('[data-ir-vista]').forEach((boton) => {
    boton.addEventListener('click', () => cambiarVista(boton.dataset.irVista));
  });

  const modalCalificacion = document.getElementById('modal-calificacion-doc');
  const formularioCalificacion = document.getElementById('form-calificacion-doc');
  const botonGuardarCalificacion = document.getElementById('btn-guardar-calificacion');
  const botonCancelarCalificacion = document.getElementById('btn-cancelar-calificacion');
  const botonCerrarCalificacion = document.getElementById('btn-cerrar-calificacion');
  let guardandoCalificacion = false;

  const cerrarModalCalificacion = () => {
    if (!modalCalificacion || guardandoCalificacion) return;
    modalCalificacion.classList.remove('modal-fondo--activo');
    modalCalificacion.hidden = true;
    formularioCalificacion?.reset();
  };

  document.getElementById('btn-abrir-calificacion')?.addEventListener('click', () => {
    if (!modalCalificacion) return;
    modalCalificacion.hidden = false;
    modalCalificacion.classList.add('modal-fondo--activo');
    document.getElementById('doc_id_estudiante')?.focus();
  });
  botonCerrarCalificacion?.addEventListener('click', cerrarModalCalificacion);
  botonCancelarCalificacion?.addEventListener('click', cerrarModalCalificacion);
  modalCalificacion?.addEventListener('click', (evento) => {
    if (evento.target === modalCalificacion) cerrarModalCalificacion();
  });
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && modalCalificacion && !modalCalificacion.hidden) cerrarModalCalificacion();
  });

  const modalReporte = document.getElementById('modal-reporte-doc');
  const formularioReporte = document.getElementById('form-reporte-doc');
  const botonEnviarReporte = document.getElementById('btn-enviar-reporte');
  const botonCancelarReporte = document.getElementById('btn-cancelar-reporte');
  const botonCerrarReporte = document.getElementById('btn-cerrar-reporte');
  let guardandoReporte = false;

  const cerrarModalReporte = () => {
    if (!modalReporte || guardandoReporte) return;
    modalReporte.classList.remove('modal-fondo--activo');
    modalReporte.hidden = true;
    formularioReporte?.reset();
  };

  document.getElementById('btn-abrir-reporte')?.addEventListener('click', () => {
    if (!modalReporte) return;
    modalReporte.hidden = false;
    modalReporte.classList.add('modal-fondo--activo');
    document.getElementById('rep_id_estudiante')?.focus();
  });
  botonCerrarReporte?.addEventListener('click', cerrarModalReporte);
  botonCancelarReporte?.addEventListener('click', cerrarModalReporte);
  modalReporte?.addEventListener('click', (evento) => {
    if (evento.target === modalReporte) cerrarModalReporte();
  });
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && modalReporte && !modalReporte.hidden) cerrarModalReporte();
  });

  formularioCalificacion?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (guardandoCalificacion) return;
    guardandoCalificacion = true;
    if (botonGuardarCalificacion) {
      botonGuardarCalificacion.disabled = true;
      botonGuardarCalificacion.textContent = 'Guardando...';
    }
    if (botonCancelarCalificacion) botonCancelarCalificacion.disabled = true;
    if (botonCerrarCalificacion) botonCerrarCalificacion.disabled = true;

    try {
      const res = await fetchSeguro(API_CONFIG.endpoints.docenteCalificaciones, {
        method: 'POST',
        body: JSON.stringify({
          id_estudiante: Number(document.getElementById('doc_id_estudiante').value),
          id_asignatura: Number(document.getElementById('doc_id_asignatura').value),
          calificacion: Number(document.getElementById('doc_calificacion').value),
          actividad: document.getElementById('doc_actividad').value.trim(),
          observacion: document.getElementById('doc_observacion').value.trim()
        })
      });
      mostrarToast(res.mensaje, 'exito');
      guardandoCalificacion = false;
      cerrarModalCalificacion();
      cargarCalificacionesDocente();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    } finally {
      guardandoCalificacion = false;
      if (botonGuardarCalificacion) {
        botonGuardarCalificacion.disabled = false;
        botonGuardarCalificacion.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Guardar Calificación';
      }
      if (botonCancelarCalificacion) botonCancelarCalificacion.disabled = false;
      if (botonCerrarCalificacion) botonCerrarCalificacion.disabled = false;
    }
  });

  document.getElementById('form-solicitud-doc')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await fetchSeguro(API_CONFIG.endpoints.docenteSolicitudes, {
        method: 'POST',
        body: JSON.stringify({
          id_calificacion: Number(document.getElementById('sol_id_calificacion').value),
          nota_anterior: document.getElementById('sol_nota_anterior').value || null,
          nota_nueva: Number(document.getElementById('sol_nota_nueva').value),
          motivo: document.getElementById('sol_motivo').value.trim()
        })
      });
      mostrarToast(res.mensaje, 'exito');
      e.target.reset();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  formularioReporte?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (guardandoReporte) return;
    guardandoReporte = true;
    if (botonEnviarReporte) {
      botonEnviarReporte.disabled = true;
      botonEnviarReporte.textContent = 'Enviando...';
    }
    if (botonCancelarReporte) botonCancelarReporte.disabled = true;
    if (botonCerrarReporte) botonCerrarReporte.disabled = true;

    try {
      const repId = document.getElementById('rep_id_representante').value;
      const res = await fetchSeguro(API_CONFIG.endpoints.docenteReportes, {
        method: 'POST',
        body: JSON.stringify({
          id_estudiante: Number(document.getElementById('rep_id_estudiante').value),
          id_representante: repId ? Number(repId) : null,
          titulo: document.getElementById('rep_titulo').value.trim(),
          tipo_reporte: document.getElementById('rep_tipo').value,
          comentario: document.getElementById('rep_comentario').value.trim()
        })
      });
      if (res.reporte) estadoDocente.reportes.unshift(res.reporte);
      renderizarReportesDocente();
      mostrarToast(res.mensaje, 'exito');
      guardandoReporte = false;
      cerrarModalReporte();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    } finally {
      guardandoReporte = false;
      if (botonEnviarReporte) {
        botonEnviarReporte.disabled = false;
        botonEnviarReporte.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Enviar Reporte';
      }
      if (botonCancelarReporte) botonCancelarReporte.disabled = false;
      if (botonCerrarReporte) botonCerrarReporte.disabled = false;
    }
  });

  cargarPanelDocente();
});
