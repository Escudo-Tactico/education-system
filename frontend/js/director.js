// director.js — Supervisión académica, docentes, estructura y solicitudes de modificación

function pintarSolicitudes(solicitudes) {
  const tbody = document.getElementById('tabla-dir-solicitudes');
  if (!tbody) return;
  tbody.innerHTML = '';

  if (!solicitudes.length) {
    tbody.innerHTML = '<tr><td colspan="7" class="p-4 text-center text-[#4a5568]">No hay solicitudes pendientes.</td></tr>';
    return;
  }

  solicitudes.forEach((sol) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="p-2.5">${sol.id_solicitud}</td>
      <td class="p-2.5">${sol.id_calificacion}</td>
      <td class="p-2.5">${sol.nota_anterior ?? '—'}</td>
      <td class="p-2.5">${sol.nota_nueva}</td>
      <td class="p-2.5">${sol.motivo}</td>
      <td class="p-2.5">${sol.estado}</td>
      <td class="p-2.5 no-print flex gap-2"></td>
    `;

    const celdaAccion = tr.lastElementChild;
    if (String(sol.estado).toLowerCase() === 'pendiente') {
      const btnAprobar = document.createElement('button');
      btnAprobar.type = 'button';
      btnAprobar.className = 'btn-aceptar';
      btnAprobar.textContent = 'Aprobar';
      btnAprobar.addEventListener('click', () => resolverSolicitud(sol.id_solicitud, 'aprobada'));

      const btnRechazar = document.createElement('button');
      btnRechazar.type = 'button';
      btnRechazar.className = 'btn-cancelar';
      btnRechazar.textContent = 'Rechazar';
      btnRechazar.addEventListener('click', () => resolverSolicitud(sol.id_solicitud, 'rechazada'));

      celdaAccion.append(btnAprobar, btnRechazar);
    } else {
      celdaAccion.textContent = 'Procesada';
    }

    tbody.appendChild(tr);
  });
}

async function resolverSolicitud(id, estado) {
  try {
    const res = await fetchSeguro(`${API_CONFIG.endpoints.directorSolicitudes}/${id}`, {
      method: 'PUT',
      body: JSON.stringify({ estado })
    });
    mostrarToast(res.mensaje, 'exito');
    cargarPanelDirector();
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

async function cargarPanelDirector() {
  try {
    const [docRes, solRes, bitRes] = await Promise.all([
      fetchSeguro(API_CONFIG.endpoints.directorDocentes),
      fetchSeguro(API_CONFIG.endpoints.directorSolicitudes),
      fetchSeguro(API_CONFIG.endpoints.directorBitacora)
    ]);

    const tbodyDoc = document.getElementById('tabla-dir-docentes');
    if (tbodyDoc) {
      tbodyDoc.innerHTML = '';
      (docRes.docentes || []).forEach((d) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td class="p-2.5">${d.id_docente}</td><td class="p-2.5">${d.cedula}</td><td class="p-2.5">${d.nombres}</td><td class="p-2.5">${d.apellidos}</td><td class="p-2.5">${d.estado}</td>`;
        tbodyDoc.appendChild(tr);
      });
    }

    pintarSolicitudes(solRes.solicitudes || []);

    const tbodyBit = document.getElementById('tabla-dir-bitacora');
    if (tbodyBit) {
      tbodyBit.innerHTML = '';
      (bitRes.bitacora || []).forEach((b) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td class="p-2.5">${b.id_bitacora}</td><td class="p-2.5">${b.in_usuario}</td><td class="p-2.5">${b.accion_grado}</td><td class="p-2.5">${b.descripcion}</td><td class="p-2.5">${b.fecha_hora}</td>`;
        tbodyBit.appendChild(tr);
      });
    }
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.btn-menu-nav', '.vista-panel');
  iniciarFechaInstitucional();
  document.getElementById('btn-cerrar-sesion')?.addEventListener('click', cerrarSesion);

  document.getElementById('form-docente-dir')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await fetchSeguro(API_CONFIG.endpoints.directorDocentes, {
        method: 'POST',
        body: JSON.stringify({
          cedula: document.getElementById('dir_cedula').value.trim(),
          nombres: document.getElementById('dir_nombres').value.trim(),
          apellidos: document.getElementById('dir_apellidos').value.trim(),
          telefono: document.getElementById('dir_telefono').value.trim(),
          correo: document.getElementById('dir_correo').value.trim()
        })
      });
      mostrarToast(res.mensaje, 'exito');
      e.target.reset();
      cargarPanelDirector();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  function mostrarErrorCampoDirector(idCampo, mensaje) {
    const el = document.getElementById(idCampo);
    const errEl = document.getElementById('error-' + idCampo);
    if (el) el.classList.add('border-red-500');
    if (errEl) { errEl.textContent = mensaje; errEl.classList.remove('hidden'); }
  }

  function limpiarErrorCampoDirector(idCampo) {
    const el = document.getElementById(idCampo);
    const errEl = document.getElementById('error-' + idCampo);
    if (el) el.classList.remove('border-red-500');
    if (errEl) { errEl.textContent = ''; errEl.classList.add('hidden'); }
  }

  function validarNumeroPositivoDirector(valor, nombreCampo) {
    const n = Number(valor);
    if (!Number.isFinite(n) || n <= 0 || !Number.isInteger(n)) {
      return `${nombreCampo} debe ser un número entero positivo (no negativos).`;
    }
    return null;
  }

  function validarGradoRangoDirector(valor) {
    const n = Number(valor);
    if (!Number.isFinite(n) || n < 1 || n > 6 || !Number.isInteger(n)) {
      return 'El grado debe ser un número entero entre 1 y 6.';
    }
    return null;
  }

  const registrarCatalogo = (formId, endpoint, construirBody) => {
    document.getElementById(formId)?.addEventListener('submit', async (e) => {
      e.preventDefault();

      // Limpiar errores previos
      const form = document.getElementById(formId);
      form.querySelectorAll('input').forEach((inp) => limpiarErrorCampoDirector(inp.id));

      try {
        const datos = construirBody();

        // Validaciones específicas para el formulario de grado
        if (formId === 'form-grado-dir') {
          const errNombre = datos.nombre_grado === '' ? 'El nombre del grado es obligatorio.' : null;
          if (errNombre) { mostrarErrorCampoDirector('dir_nombre_grado', errNombre); return; }

          const errGrado = validarGradoRangoDirector(datos.numero_grado);
          if (errGrado) { mostrarErrorCampoDirector('dir_numero_grado', errGrado); return; }
        }

        const res = await fetchSeguro(endpoint, {
          method: 'POST',
          body: JSON.stringify(datos)
        });
        mostrarToast(res.mensaje, 'exito');
        e.target.reset();
      } catch (error) {
        mostrarToast(traducirErrorConexion(error), 'error');
      }
    });
  };

  registrarCatalogo('form-grado-dir', API_CONFIG.endpoints.directorGrados, () => ({
    nombre_grado: document.getElementById('dir_nombre_grado').value.trim(),
    numero_grado: Number(document.getElementById('dir_numero_grado').value)
  }));
  registrarCatalogo('form-asignatura-dir', API_CONFIG.endpoints.directorAsignaturas, () => ({
    nombre_asignatura: document.getElementById('dir_nombre_asignatura').value.trim()
  }));
  registrarCatalogo('form-aula-dir', API_CONFIG.endpoints.directorAulas, () => ({
    nombre_aula: document.getElementById('dir_nombre_aula').value.trim()
  }));
  registrarCatalogo('form-turno-dir', API_CONFIG.endpoints.directorTurnos, () => ({
    nombre_turno: document.getElementById('dir_nombre_turno').value.trim(),
    hora_inicio: document.getElementById('dir_hora_inicio').value,
    hora_fin: document.getElementById('dir_hora_fin').value
  }));

  cargarPanelDirector();
});
