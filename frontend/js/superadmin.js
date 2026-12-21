// superadmin.js — Gestión integral para Superadmin

const ROLES_RESPALDO = [
  { Id_Rol: 2, Nombre_rol: 'Dirección' },
  { Id_Rol: 3, Nombre_rol: 'Secretaría' },
  { Id_Rol: 4, Nombre_rol: 'Docente' }
];

const ID_ROL_SUPERADMIN = 1;
const ID_ROL_REPRESENTANTE = 5;
let rolesPermitidos = [...ROLES_RESPALDO];
let horariosSuperadmin = [];

function normalizarRolSuperadmin(rol) {
  return String(rol || '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

function esRolSuperadmin(rol) {
  if (!rol) return false;
  const id = Number(rol.Id_Rol ?? rol.id_rol);
  const nombre = normalizarRolSuperadmin(rol.Nombre_rol ?? rol.nombre_rol);
  return id === ID_ROL_SUPERADMIN || nombre === 'superadmin';
}

function esRolRepresentante(rol) {
  if (!rol) return false;
  const id = Number(rol.Id_Rol ?? rol.id_rol);
  const nombre = normalizarRolSuperadmin(rol.Nombre_rol ?? rol.nombre_rol);
  return id === ID_ROL_REPRESENTANTE || nombre === 'representante' || nombre === 'representantes';
}

function esPersonal(rol) {
  const nombre = normalizarRolSuperadmin(rol?.Nombre_rol ?? rol?.nombre_rol);
  return ['direccion', 'director', 'secretaria', 'docente', 'docentes'].includes(nombre);
}

function estaActivo(estado) {
  return !['inactivo', 'inactiva', '0', 'false'].includes(normalizarRolSuperadmin(estado));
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

function renderizarTablaUsuarios(usuarios) {
  const tbody = document.getElementById('tabla-sa-usuarios');
  if (!tbody) return;
  tbody.replaceChildren();

  if (!usuarios.length) {
    const fila = document.createElement('tr');
    const celda = document.createElement('td');
    celda.colSpan = 6;
    celda.className = 'p-4 text-center text-[#4a5568]';
    celda.textContent = 'Sin registros disponibles.';
    fila.appendChild(celda);
    tbody.appendChild(fila);
    return;
  }

  usuarios.forEach((usuario) => {
    const fila = document.createElement('tr');
    const rol = usuario.Roles || {};
    const valores = [
      usuario.id_usuario,
      usuario.nombre_usuario,
      usuario.correo,
      rol.Nombre_rol || usuario.id_rol,
      usuario.estado || '—'
    ];

    valores.forEach((valor) => {
      const celda = document.createElement('td');
      celda.className = 'p-2.5';
      celda.textContent = valor ?? '—';
      fila.appendChild(celda);
    });

    const celdaAccion = document.createElement('td');
    celdaAccion.className = 'p-2.5';
    if (esPersonal(rol)) {
      const boton = document.createElement('button');
      const activar = !estaActivo(usuario.estado);
      boton.type = 'button';
      boton.className = activar ? 'btn-aceptar' : 'btn-cancelar';
      boton.dataset.cambiarEstadoUsuario = usuario.id_usuario;
      boton.dataset.estadoNuevo = activar ? 'activo' : 'inactivo';
      boton.textContent = activar ? 'Activar' : 'Desactivar';
      celdaAccion.appendChild(boton);
    } else {
      celdaAccion.textContent = '—';
    }
    fila.appendChild(celdaAccion);
    tbody.appendChild(fila);
  });
}

function renderizarTablaHorarios(horarios) {
  const tbody = document.getElementById('tabla-sa-horarios');
  const select = document.getElementById('sa_id_turno');
  if (!tbody || !select) return;
  horariosSuperadmin = horarios;
  tbody.replaceChildren();
  select.replaceChildren();

  if (!horarios.length) {
    const fila = document.createElement('tr');
    const celda = document.createElement('td');
    celda.colSpan = 5;
    celda.className = 'p-4 text-center text-[#4a5568]';
    celda.textContent = 'No hay turnos disponibles para modificar.';
    fila.appendChild(celda);
    tbody.appendChild(fila);
    return;
  }

  horarios.forEach((horario) => {
    const opcion = document.createElement('option');
    opcion.value = horario.id_turno;
    opcion.textContent = horario.nombre_turno || `Turno #${horario.id_turno}`;
    select.appendChild(opcion);

    const fila = document.createElement('tr');
    [horario.id_turno, horario.nombre_turno, horario.hora_inicio, horario.hora_fin].forEach((valor) => {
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
    boton.dataset.editarHorario = horario.id_turno;
    boton.textContent = 'Editar';
    celdaAccion.appendChild(boton);
    fila.appendChild(celdaAccion);
    tbody.appendChild(fila);
  });

  if (horarios.length) {
    select.value = String(horarios[0].id_turno);
    mostrarHorarioSeleccionado();
  }

  tbody.querySelectorAll('[data-editar-horario]').forEach((boton) => {
    boton.addEventListener('click', () => {
      select.value = String(boton.dataset.editarHorario);
      mostrarHorarioSeleccionado();
    });
  });
}

function mostrarHorarioSeleccionado() {
  const idTurno = document.getElementById('sa_id_turno')?.value;
  const horario = horariosSuperadmin.find((item) => String(item.id_turno) === idTurno);
  if (!horario) return;
  document.getElementById('sa_nombre_turno').value = horario.nombre_turno || '';
  document.getElementById('sa_hora_inicio').value = String(horario.hora_inicio || '').slice(0, 5);
  document.getElementById('sa_hora_fin').value = String(horario.hora_fin || '').slice(0, 5);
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
    renderizarTablaUsuarios(usuariosRes.usuarios || []);
    renderizarTablaHorarios(horariosRes.horarios || []);
    renderizarTablaSimple('tabla-sa-periodos', periodosRes.periodos || [], [
      'id_periodo', 'nombre_periodo', 'fecha_inicio', 'fecha_fin', 'estado'
    ]);
    renderizarTablaSimple('tabla-sa-bitacora', bitacoraRes.bitacora || [], [
      'id_bitacora', 'in_usuario', 'accion_grado', 'descripcion', 'motivo', 'fecha_hora'
    ]);
  } catch (error) {
    renderizarSelectRoles(ROLES_RESPALDO);
    mostrarToast(traducirErrorConexion(error), 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarNavegacionVistas('.btn-menu-nav', '.vista-panel');
  iniciarFechaInstitucional();
  document.getElementById('btn-cerrar-sesion')?.addEventListener('click', cerrarSesion);
  document.getElementById('sa_id_turno')?.addEventListener('change', mostrarHorarioSeleccionado);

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
      if (!rolElegido || esRolSuperadmin(rolElegido) || esRolRepresentante(rolElegido)) {
        const err = new Error('No se permite crear ni asignar usuarios con el rol de Representante o Superadmin.');
        err.esValidacionLocal = true;
        throw err;
      }
    }
  );

  document.getElementById('tabla-sa-usuarios')?.addEventListener('click', async (evento) => {
    const boton = evento.target.closest('[data-cambiar-estado-usuario]');
    if (!boton) return;
    const estadoNuevo = boton.dataset.estadoNuevo;
    const accion = estadoNuevo === 'activo' ? 'activar' : 'desactivar';
    if (!window.confirm(`¿Confirmas que deseas ${accion} este usuario del personal?`)) return;

    boton.disabled = true;
    try {
      const idUsuario = encodeURIComponent(boton.dataset.cambiarEstadoUsuario);
      const res = await fetchSeguro(`${API_CONFIG.endpoints.superadminUsuarios}/${idUsuario}`, {
        method: 'PUT',
        body: JSON.stringify({ estado: estadoNuevo })
      });
      mostrarToast(res.mensaje || `Usuario ${estadoNuevo} correctamente.`, 'exito');
      await cargarDatosSuperadmin();
    } catch (error) {
      boton.disabled = false;
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-horario-sa')?.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    try {
      const idTurno = encodeURIComponent(document.getElementById('sa_id_turno').value);
      const res = await fetchSeguro(`${API_CONFIG.endpoints.superadminHorarios}/${idTurno}`, {
        method: 'PUT',
        body: JSON.stringify({
          nombre_turno: document.getElementById('sa_nombre_turno').value.trim(),
          hora_inicio: document.getElementById('sa_hora_inicio').value,
          hora_fin: document.getElementById('sa_hora_fin').value
        })
      });
      mostrarToast(res.mensaje || 'Horario actualizado correctamente.', 'exito');
      await cargarDatosSuperadmin();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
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