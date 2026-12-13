// representante.js — Consulta de estudiantes vinculados, notas, inscripciones y reportes

async function cargarResumenRepresentante() {
  const perfilEl = document.getElementById('datos-representante');

  try {
    const res = await fetchSeguro(API_CONFIG.endpoints.representanteResumen);
    if (res.representante && perfilEl) {
      perfilEl.textContent = `${res.representante.Nombres} ${res.representante.Apellidos} — C.I. ${res.representante.cedula}`;
    }

    const inscripciones = res.inscripciones || [];
    const tbodyEst = document.getElementById('tabla-rep-estudiantes');
    if (tbodyEst) {
      tbodyEst.innerHTML = '';
      const gradosMap = res.grados || {};
      const seccionesMap = res.secciones || {};
      const lista = res.estudiantes || [];
      if (!lista.length) {
        tbodyEst.innerHTML = '<tr><td colspan="8" class="p-4 text-center text-[#4a5568]">No hay estudiantes vinculados.</td></tr>';
      } else {
        lista.forEach((v) => {
          const est = v.Estudiantes || {};
          const insc = inscripciones.find((i) => i.id_estudiante === v.id_estudiante);
          const gradoNombre = insc && gradosMap[insc.id_grado] ? gradosMap[insc.id_grado] : '—';
          const seccionNombre = insc && seccionesMap[insc.id_seccion] ? seccionesMap[insc.id_seccion] : '—';
          const tr = document.createElement('tr');
          tr.innerHTML = `<td class="p-2.5">${v.id_estudiante}</td><td class="p-2.5">${est.cedula_escolar || '—'}</td><td class="p-2.5">${est.nombres || '—'}</td><td class="p-2.5">${est.apellidos || '—'}</td><td class="p-2.5">${gradoNombre}</td><td class="p-2.5">${seccionNombre}</td><td class="p-2.5">${v.parentesco || '—'}</td><td class="p-2.5">${insc ? insc.estado : 'Sin inscripción'}</td>`;
          tbodyEst.appendChild(tr);
        });
      }
    }

    const tbodyCal = document.getElementById('tabla-rep-calificaciones');
    if (tbodyCal) {
      tbodyCal.innerHTML = '';
      const notas = res.calificaciones || [];
      if (!notas.length) {
        tbodyCal.innerHTML = '<tr><td colspan="5" class="p-4 text-center text-[#4a5568]">No hay calificaciones registradas.</td></tr>';
      } else {
        notas.forEach((c) => {
          const tr = document.createElement('tr');
          tr.innerHTML = `<td class="p-2.5">${c.id_estudiante}</td><td class="p-2.5">${c.id_asignatura}</td><td class="p-2.5">${c.actividad}</td><td class="p-2.5">${c.calificacion}</td><td class="p-2.5">${c.observacion || '—'}</td>`;
          tbodyCal.appendChild(tr);
        });
      }
    }

    const tbodyRep = document.getElementById('tabla-rep-reportes');
    if (tbodyRep) {
      tbodyRep.innerHTML = '';
      const reportes = res.reportes || [];
      if (!reportes.length) {
        tbodyRep.innerHTML = '<tr><td colspan="4" class="p-4 text-center text-[#4a5568]">No hay reportes recibidos.</td></tr>';
      } else {
        reportes.forEach((r) => {
          const tr = document.createElement('tr');
          tr.innerHTML = `<td class="p-2.5">${r.titulo}</td><td class="p-2.5">${r.tipo_reporte}</td><td class="p-2.5">${r.comentario}</td><td class="p-2.5">${r.fecha_creacion || '—'}</td>`;
          tbodyRep.appendChild(tr);
        });
      }
    }
  } catch (error) {
    if (perfilEl) perfilEl.textContent = 'Vista sin conexión con el servidor.';
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.btn-menu-nav', '.vista-panel');
  iniciarFechaInstitucional();
  document.getElementById('btn-cerrar-sesion')?.addEventListener('click', cerrarSesion);
  document.getElementById('btn-imprimir')?.addEventListener('click', () => window.print());
  cargarResumenRepresentante();
});
