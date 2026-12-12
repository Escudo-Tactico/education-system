// superadmin.js — Gestión integral para Superadmin

const ROLES_RESPALDO = [
  { Id_Rol: 2, Nombre_rol: 'Dirección' },
  { Id_Rol: 3, Nombre_rol: 'Secretaría' },
  { Id_Rol: 4, Nombre_rol: 'Docente' }
];

const ID_ROL_SUPERADMIN = 1;
const ID_ROL_REPRESENTANTE = 5;
let rolesPermitidos = [...ROLES_RESPALDO];
let horariosActuales = [];

function normalizarTextoRol(texto) {
  return String(texto || '')
    .trim()
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '');
}

function esRolSuperadmin(rol) {
  if (!rol) return false;
  const id = Number(rol.Id_Rol ?? rol.id_rol);
  const nombre = normalizarTextoRol(rol.Nombre_rol ?? rol.nombre_rol);
  return id === ID_ROL_SUPERADMIN || nombre === 'superadmin' || nombre === 'superadministrador';
}

function esRolRepresentante(rol) {
  if (!rol) return false;
  const id = Number(rol.Id_Rol ?? rol.id_rol);
  const nombre = normalizarTextoRol(rol.Nombre_rol ?? rol.nombre_rol);
  if (nombre) {
    return nombre === 'representante' || nombre === 'representantes';
  }
  return id === ID_ROL_REPRESENTANTE;
}

function obtenerRolesPermitidos(roles) {
  const base = Array.isArray(roles) && roles.length ? roles : ROLES_RESPALDO;
  const filtrados = base.filter((rol) => !esRolSuperadmin(rol) && !esRolRepresentante(rol));
  return filtrados.length ? filtrados : ROLES_RESPALDO;
}

function renderizarSelectRoles(roles) {
  const select = document.getElementById('sa_id_rol');
  if (!select) return;
  const lista = obtenerRolesPermitidos(roles);
  rolesPermitidos = lista;
  select.innerHTML = '';
  lista.forEach((rol) => {
    const opt = document.createElement('option');
    opt.value = rol.Id_Rol ?? rol.id_rol;
    opt.textContent = rol.Nombre_rol ?? rol.nombre_rol;
    select.appendChild(opt);
  });
}

function renderizarTablaSimple(idTbody, filas, columnas) {
  const tbody = document.getElementById(idTbody);
  if (!tbody) return;
  tbody.innerHTML = '';

  if (!filas.length) {
    tbody.innerHTML = `<tr><td colspan="${columnas.length}" class="p-4 text-center text-[#4a5568]">Sin registros disponibles.</td></tr>`;
    return;
  }

  filas.forEach((fila) => {
    const tr = document.createElement('tr');
    columnas.forEach((col) => {
      const td = document.createElement('td');
      td.className = 'p-2.5';
      td.textContent = typeof col === 'function' ? col(fila) : (fila[col] ?? '—');
      tr.appendChild(td);
    });
    tbody.appendChild(tr);
  });
}

function cargarHorarioEnFormulario(horario) {
  const select = document.getElementById('sa_id_turno');
  const inputNombre = document.getElementById('sa_nombre_turno');
  const inputInicio = document.getElementById('sa_hora_inicio');
  const inputFin = document.getElementById('sa_hora_fin');
  const selectEstado = document.getElementById('sa_estado_turno');

  if (!horario) {
    if (inputNombre) inputNombre.value = '';
  
    if (inputInicio) inputInicio.value = '';
    if (inputFin) inputFin.value = '';
    if (selectEstado) selectEstado.value = 'activo';
    return;
  }

  if (select) select.value = String(horario.id_turno);
  if (inputNombre) inputNombre.value = horario.nombre_turno || '';
  if (inputInicio) inputInicio.value = String(horario.hora_inicio || '').slice(0, 5);
  if (inputFin) inputFin.value = String(horario.hora_fin || '').slice(0, 5);
  if (selectEstado) {
    const estadoRaw = String(horario.estado ?? 'activo').trim().toLowerCase();
    selectEstado.value = (estadoRaw === '0' || estadoRaw === 'inactivo' || estadoRaw === 'false') ? 'inactivo' : 'activo';
  }
}

function formatearEstadoHorario(estado) {
  if (estado === 1 || estado === true || estado === '1' || String(estado).toLowerCase() === 'activo') {
    return 'Activo';
  }
  if (estado === 0 || estado === false || estado === '0' || String(estado).toLowerCase() === 'inactivo') {
    return 'Inactivo';
  }
  return estado ?? '—';
}

function renderizarHorariosSuperadmin(horarios) {
  const tbody = document.getElementById('tabla-sa-horarios');
  const select = document.getElementById('sa_id_turno');
  if (!tbody || !select) return;

  horariosActuales = Array.isArray(horarios) ? horarios : [];
  const seleccionPrevia = select.value;

  tbody.replaceChildren();
  select.replaceChildren();

  if (!horariosActuales.length) {
    cargarHorarioEnFormulario(null);
    const fila = document.createElement('tr');
    const celda = document.createElement('td');
    celda.colSpan = 6;
    celda.className = 'p-4 text-center text-[#4a5568]';
    celda.textContent = 'No hay turnos disponibles para editar.';
    fila.appendChild(celda);
    tbody.appendChild(fila);
    return;
  }

  horariosActuales.forEach((horario) => {
    const opcion = document.createElement('option');
    opcion.value = horario.id_turno;
    opcion.textContent = `${horario.nombre_turno || `Turno #${horario.id_turno}`} (${String(horario.hora_inicio || '').slice(0, 5)} - ${String(horario.hora_fin || '').slice(0, 5)})`;
    select.appendChild(opcion);

    const fila = document.createElement('tr');
    [
      horario.id_turno,
      horario.nombre_turno,
      String(horario.hora_inicio || '').slice(0, 5) || '—',
      String(horario.hora_fin || '').slice(0, 5) || '—',
      formatearEstadoHorario(horario.estado)
    ].forEach((valor) => {
      const celda = document.createElement('td');
      celda.className = 'p-2.5';
      celda.textContent = valor ?? '—';
      fila.appendChild(celda);
    });

    const celdaAccion = document.createElement('td');
    celdaAccion.className = 'p-2.5';
    const boton = document.createElement('button');
    boton.type = 'button';
    boton.className = 'btn-menu-nav';
    boton.dataset.editarTurno = horario.id_turno;
    boton.textContent = 'Editar';
    boton.addEventListener('click', () => {
      cargarHorarioEnFormulario(horario);
      document.getElementById('sa_nombre_turno')?.focus();
    });
    celdaAccion.appendChild(boton);
    fila.appendChild(celdaAccion);
    tbody.appendChild(fila);
  });

  const seleccionado = horariosActuales.find((item) => String(item.id_turno) === String(seleccionPrevia)) || horariosActuales[0];
  cargarHorarioEnFormulario(seleccionado);
}

async function cargarDatosSuperadmin() {
  try {
    const [rolesRes, usuariosRes, horariosRes, periodosRes, bitacoraRes] = await Promise.all([
      fetchSeguro(API_CONFIG.endpoints.superadminRoles),
      fetchSeguro(API_CONFIG.endpoints.superadminUsuarios),
      fetchSeguro(API_CONFIG.endpoints.superadminHorarios),
      fetchSeguro(API_CONFIG.endpoints.superadminPeriodos),
      fetchSeguro(API_CONFIG.endpoints.superadminBitacora)
    ]);

    renderizarSelectRoles(rolesRes.roles || []);
    renderizarHorariosSuperadmin(horariosRes.horarios || []);
    renderizarTablaSimple('tabla-sa-usuarios', usuariosRes.usuarios || [], [
      'id_usuario', 'nombre_usuario', 'correo', (u) => u.Roles?.Nombre_rol || u.id_rol, 'estado'
    ]);
    renderizarTablaSimple('tabla-sa-periodos', periodosRes.periodos || [], [
      'id_periodo', 'nombre_periodo', 'fecha_inicio', 'fecha_fin', 'estado'
    ]);
    renderizarTablaSimple('tabla-sa-bitacora', bitacoraRes.bitacora || [], [
      'id_bitacora', 'in_usuario', 'accion_grado', 'descripcion', 'motivo', 'fecha_hora'
    ]);
  } catch (error) {
    renderizarSelectRoles(ROLES_RESPALDO);
    renderizarHorariosSuperadmin([]);
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.btn-menu-nav', '.vista-panel');
  iniciarFechaInstitucional();
  document.getElementById('btn-cerrar-sesion')?.addEventListener('click', cerrarSesion);

  const vincular = (id, endpoint, datosFn, recargar = true, validarFn = null) => {
    document.getElementById(id)?.addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const datos = datosFn();
        if (validarFn) {
          validarFn(datos);
        }
        const res = await fetchSeguro(endpoint, { method: 'POST', body: JSON.stringify(datos) });
        mostrarToast(res.mensaje || 'Operación completada.', 'exito');
        e.target.reset();
        renderizarSelectRoles(rolesPermitidos);
        if (recargar) cargarDatosSuperadmin();
      } catch (error) {
        mostrarToast(error.esValidacionLocal ? error.message : traducirErrorConexion(error), 'error');
      }
    });
  };

  vincular(
    'form-usuario-sa',
    API_CONFIG.endpoints.superadminUsuarios,
    () => ({
      id_rol: document.getElementById('sa_id_rol').value,
      nombre_usuario: document.getElementById('sa_nombre_usuario').value.trim(),
      correo: document.getElementById('sa_correo').value.trim(),
      contraseña: document.getElementById('sa_contraseña').value
    }),
    true,
    (datos) => {
      const idRol = Number(datos.id_rol);
      const rolElegido = rolesPermitidos.find((r) => Number(r.Id_Rol ?? r.id_rol) === idRol);
      if (!rolElegido || esRolSuperadmin(rolElegido) || esRolRepresentante(rolElegido) || idRol === ID_ROL_SUPERADMIN || idRol === ID_ROL_REPRESENTANTE) {
        const err = new Error('No se permite crear ni asignar el rol de Superadmin o Representante.');
        err.esValidacionLocal = true;
        throw err;
      }
    }
  );

  document.getElementById('sa_id_turno')?.addEventListener('change', (e) => {
    const horario = horariosActuales.find((item) => String(item.id_turno) === String(e.target.value));
    cargarHorarioEnFormulario(horario || null);
  });

  document.getElementById('form-horario-sa')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const idTurno = document.getElementById('sa_id_turno').value;
      const nombreTurno = document.getElementById('sa_nombre_turno').value.trim();
      const horaInicio = document.getElementById('sa_hora_inicio').value;
      const horaFin = document.getElementById('sa_hora_fin').value;
      const estadoElegido = document.getElementById('sa_estado_turno')?.value || 'activo';

      if (!idTurno || !nombreTurno || !horaInicio || !horaFin) {
        const err = new Error('Selecciona un turno y completa nombre, hora de inicio y hora de fin.');
        err.esValidacionLocal = true;
        throw err;
      }

      if (horaInicio >= horaFin) {
        const err = new Error('La hora de inicio debe ser anterior a la hora de fin.');
        err.esValidacionLocal = true;
        throw err;
      }

      const horarioOriginal = horariosActuales.find((item) => String(item.id_turno) === String(idTurno));
      const estadoEnviar = typeof horarioOriginal?.estado === 'number'
        ? (estadoElegido === 'activo' ? 1 : 0)
        : estadoElegido;

      const datos = {
        nombre_turno: nombreTurno,
        hora_inicio: horaInicio,
        hora_fin: horaFin,
        estado: estadoEnviar
      };

      const res = await fetchSeguro(`${API_CONFIG.endpoints.superadminHorarios}/${encodeURIComponent(idTurno)}`, {
        method: 'PUT',
        body: JSON.stringify(datos)
      });
      mostrarToast(res.mensaje || 'Horario actualizado correctamente.', 'exito');
      await cargarDatosSuperadmin();
    } catch (error) {
      mostrarToast(error.esValidacionLocal ? error.message : traducirErrorConexion(error), 'error');
    }
  });

  vincular('form-periodo-sa', API_CONFIG.endpoints.superadminPeriodos, () => ({
    nombre_periodo: document.getElementById('sa_nombre_periodo').value.trim(),
    fecha_inicio: document.getElementById('sa_fecha_inicio').value,
    fecha_fin: document.getElementById('sa_fecha_fin').value
  }));

  vincular('form-galeria-sa', API_CONFIG.endpoints.superadminGaleria, () => ({
    titulo: document.getElementById('sa_titulo_foto').value.trim(),
    ruta_imagen: document.getElementById('sa_ruta_imagen').value.trim(),
    descripcion: document.getElementById('sa_desc_foto').value.trim()
  }), false);

  vincular('form-info-sa', API_CONFIG.endpoints.superadminInformacion, () => ({
    mision: document.getElementById('sa_mision').value.trim(),
    vision: document.getElementById('sa_vision').value.trim(),
    objetivos: document.getElementById('sa_objetivos').value.trim()
  }), false);

  cargarDatosSuperadmin();
});
