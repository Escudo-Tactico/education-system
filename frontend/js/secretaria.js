// secretaria.js — Gestión de estudiantes, secciones, horarios, inscripciones, documentos y reportes

function pintarTablaSecretaria(idTbody, filas, campos) {
  const tbody = document.getElementById(idTbody);
  if (!tbody) return;
  tbody.innerHTML = '';

  if (!filas.length) {
    tbody.innerHTML = `<tr><td colspan="${campos.length}" class="p-4 text-center text-[#4a5568]">Sin registros disponibles.</td></tr>`;
    return;
  }

  filas.forEach((fila) => {
    const tr = document.createElement('tr');
    campos.forEach((campo) => {
      const td = document.createElement('td');
      td.className = 'p-2.5';
      const valor = fila[campo];
      td.textContent = typeof valor === 'boolean' ? (valor ? 'Sí' : 'No') : (valor ?? '—');
      tr.appendChild(td);
    });
    tbody.appendChild(tr);
  });
}

function pintarHorariosSecretaria({ secciones = [], grados = [], aulas = [], turnos = [] }) {
  const tbody = document.getElementById('tabla-sec-horarios');
  if (!tbody) return;
  tbody.innerHTML = '';

  if (!secciones.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="p-4 text-center text-[#4a5568]">No hay horarios o secciones configuradas.</td></tr>';
    return;
  }

  secciones.forEach((sec, idx) => {
    const grado = grados.find((g) => g.id_grado === sec.id_grado);
    const aula = aulas[idx % Math.max(aulas.length, 1)];
    const turno = turnos[idx % Math.max(turnos.length, 1)];
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="p-2.5">${sec.nombre_seccion}</td>
      <td class="p-2.5">${grado ? grado.nombre_grado : `Grado #${sec.id_grado}`}</td>
      <td class="p-2.5">${aula ? aula.nombre_aula : 'Por asignar'}</td>
      <td class="p-2.5">${turno ? turno.nombre_turno : 'Mañana'}</td>
      <td class="p-2.5">${turno ? `${turno.hora_inicio} - ${turno.hora_fin}` : '07:30 - 12:35'}</td>
    `;
    tbody.appendChild(tr);
  });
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

    pintarTablaSecretaria('tabla-sec-estudiantes', estRes.estudiantes || [], ['id_estudiante', 'cedula_escolar', 'nombres', 'apellidos', 'estado']);
    pintarTablaSecretaria('tabla-sec-secciones', secRes.secciones || [], ['id_seccion', 'id_grado', 'nombre_seccion', 'capacidad', 'estado']);
    pintarTablaSecretaria('tabla-sec-inscripciones', inscRes.inscripciones || [], ['id_inscripcion', 'id_estudiante', 'id_periodo', 'id_grado', 'id_seccion', 'estado']);
    pintarTablaSecretaria('tabla-sec-documentos', docRes.documentos || [], ['id_documento', 'nombre_documento', 'obligatorio', 'estado']);
    pintarHorariosSecretaria(horRes || {});
  } catch (error) {
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.btn-menu-nav', '.vista-panel');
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
        cargarPanelSecretaria();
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
    capacidad: Number(document.getElementById('sec_capacidad').value)
  }));

  vincularFormulario('form-inscripcion', API_CONFIG.endpoints.inscripciones, () => ({
    id_estudiante: Number(document.getElementById('insc_id_estudiante').value),
    id_periodo: Number(document.getElementById('insc_id_periodo').value),
    id_grado: Number(document.getElementById('insc_id_grado').value),
    id_seccion: Number(document.getElementById('insc_id_seccion').value),
    estado: document.getElementById('insc_estado').value
  }));

  vincularFormulario('form-documento', API_CONFIG.endpoints.documentos, () => ({
    nombre_documento: document.getElementById('doc_nombre_documento').value.trim(),
    descripcion: document.getElementById('doc_descripcion').value.trim(),
    obligatorio: document.getElementById('doc_obligatorio').checked
  }));

  vincularFormulario('form-reporte-sec', API_CONFIG.endpoints.secretariaReportes, () => ({
    id_estudiante: Number(document.getElementById('sec_rep_id_estudiante').value),
    titulo: document.getElementById('sec_rep_titulo').value.trim(),
    comentario: document.getElementById('sec_rep_comentario').value.trim(),
    tipo_reporte: 'administrativo'
  }));

  cargarPanelSecretaria();
});
