// superadmin.js — Gestión integral para Superadmin

const ROLES_RESPALDO = [
  { id_rol: 1, nombre_rol: 'DIRECTOR' },
  { id_rol: 2, nombre_rol: 'SECRETARIA' },
  { id_rol: 3, nombre_rol: 'DOCENTE' },
  { id_rol: 4, nombre_rol: 'REPRESENTANTE' }
];

const ID_ROL_SUPERADMIN = 5;
let rolesPermitidos = [...ROLES_RESPALDO];

function esRolSuperadmin(rol) {
  if (!rol) return false;
  const id = Number(rol.Id_Rol ?? rol.id_rol);
  const nombre = String(rol.Nombre_rol ?? rol.nombre_rol ?? '')
    .trim().toLowerCase().normalize('NFD').replace(/[\\u0300-\\u036f]/g, '');
  return id === ID_ROL_SUPERADMIN || nombre === 'superadmin' || nombre === 'superadministrador';
}

function obtenerRolesPermitidos(roles) {
  const base = Array.isArray(roles) && roles.length ? roles : ROLES_RESPALDO;
  const filtrados = base.filter((rol) => !esRolSuperadmin(rol));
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

async function cargarDatosSuperadmin() {
  try {
    const [rolesRes, usuariosRes, periodosRes, bitacoraRes] = await Promise.all([
      fetchSeguro(API_CONFIG.endpoints.superadminRoles),
      fetchSeguro(API_CONFIG.endpoints.superadminUsuarios),
      fetchSeguro(API_CONFIG.endpoints.superadminPeriodos),
      fetchSeguro(API_CONFIG.endpoints.superadminBitacora)
    ]);

    renderizarSelectRoles(rolesRes.roles || []);
    renderizarTablaSimple('tabla-sa-usuarios', usuariosRes.usuarios || [], [
      'id_usuario', 'nombres', 'apellidos', 'nombre_usuario', 'correo', (u) => u.nombre_rol || u.id_rol, 'estado'
    ]);
    renderizarTablaSimple('tabla-sa-periodos', periodosRes.periodos || [], [
      'id_periodo', 'nombre_periodo', 'fecha_inicio', 'fecha_fin', 'estado'
    ]);
    renderizarTablaSimple('tabla-sa-bitacora', bitacoraRes.bitacora || [], [
      'id_bitacora', 'id_usuario', 'accion', 'descripcion', 'motivo', 'fecha_hora'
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
      nombres: document.getElementById('sa_nombres').value.trim(),
      apellidos: document.getElementById('sa_apellidos').value.trim(),
      nombre_usuario: document.getElementById('sa_nombre_usuario').value.trim(),
      correo: document.getElementById('sa_correo').value.trim(),
      password: document.getElementById('sa_contraseña').value
    }),
    true,
    (datos) => {
      const idRol = Number(datos.id_rol);
      const rolElegido = rolesPermitidos.find((r) => Number(r.Id_Rol ?? r.id_rol) === idRol);
      if (!rolElegido || esRolSuperadmin(rolElegido) || idRol === ID_ROL_SUPERADMIN) {
        const err = new Error('No se permite crear ni asignar el rol de Superadmin.');
        err.esValidacionLocal = true;
        throw err;
      }
    }
  );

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