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
let usuariosSuperadmin = [];
let periodosSuperadmin = [];
let galeriaSuperadmin = [];
let periodoEditandoId = null;
let fotoEditandoId = null;
let informacionInstitucionalId = null;

function normalizarRolSuperadmin(rol) {
  return String(rol || '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

function esRolSuperadmin(rol) {
  if (!rol) return false;
  const id = Number(rol.Id_Rol ?? rol.id_rol);
  const nombre = normalizarRolSuperadmin(rol.Nombre_rol ?? rol.nombre_rol);
  return id === ID_ROL_SUPERADMIN || nombre === 'superadmin' || nombre === 'superadministrador';
}

function esRolRepresentante(rol) {
  if (!rol) return false;
  const id = Number(rol.Id_Rol ?? rol.id_rol);
  const nombre = normalizarRolSuperadmin(rol.Nombre_rol ?? rol.nombre_rol);
  return id === ID_ROL_REPRESENTANTE || nombre === 'representante' || nombre === 'representantes';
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
  select.replaceChildren();
  lista.forEach((rol) => {
    const opt = document.createElement('option');
    opt.value = rol.Id_Rol ?? rol.id_rol;
    opt.textContent = rol.Nombre_rol ?? rol.nombre_rol;
    select.appendChild(opt);
  });
}

function crearCelda(texto, clase = 'p-2.5') {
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

function crearBoton(texto, clase, dataset = {}) {
  const boton = document.createElement('button');
  boton.type = 'button';
  boton.className = clase;
  boton.textContent = texto;
  Object.entries(dataset).forEach(([clave, valor]) => {
    boton.dataset[clave] = String(valor);
  });
  return boton;
}

function valorActivo(estado) {
  return estado === 1 || estado === '1' || estado === true || estado === 'true'
    || ['activo', 'activa'].includes(normalizarRolSuperadmin(estado));
}

function formatearEstadoUsuario(estado) {
  const normalizado = normalizarRolSuperadmin(estado);
  if (valorActivo(estado)) return 'Activo';
  if (Number(estado) === 2 || normalizado === 'suspendido') return 'Suspendido';
  if (Number(estado) === 0 || normalizado === 'inactivo' || estado === false || estado === 'false') return 'Inactivo';
  return estado ?? '—';
}

function obtenerNombreRolUsuario(usuario) {
  const nombre = usuario?.nombre_rol
    || usuario?.Nombre_rol
    || usuario?.Roles?.Nombre_rol
    || usuario?.roles?.Nombre_rol
    || usuario?.roles?.nombre_rol;
  if (nombre) return String(nombre);

  const idRol = Number(usuario?.id_rol ?? usuario?.Roles?.Id_Rol);
  const mapa = [
    ...ROLES_RESPALDO,
    { Id_Rol: ID_ROL_SUPERADMIN, Nombre_rol: 'Superadministrador' },
    { Id_Rol: ID_ROL_REPRESENTANTE, Nombre_rol: 'Representante' }
  ];
  const rol = mapa.find((item) => item.Id_Rol === idRol);
  return rol ? rol.Nombre_rol : (usuario?.id_rol ? `Rol #${usuario.id_rol}` : '—');
}

function usuarioEsSuperadmin(usuario) {
  return esRolSuperadmin({
    id_rol: usuario?.id_rol,
    nombre_rol: obtenerNombreRolUsuario(usuario)
  });
}

function renderizarTablaUsuarios(usuarios) {
  const tbody = document.getElementById('tabla-sa-usuarios');
  if (!tbody) return;
  usuariosSuperadmin = Array.isArray(usuarios) ? usuarios : [];
  tbody.replaceChildren();

  if (!usuariosSuperadmin.length) {
    crearFilaVacia(tbody, 6, 'Sin registros disponibles.');
    return;
  }

  usuariosSuperadmin.forEach((usuario) => {
    const fila = document.createElement('tr');
    const activo = valorActivo(usuario.estado);

    [
      usuario.id_usuario,
      usuario.nombre_usuario,
      usuario.correo,
      obtenerNombreRolUsuario(usuario),
      formatearEstadoUsuario(usuario.estado)
    ].forEach((valor) => fila.appendChild(crearCelda(valor)));

    const celdaAccion = crearCelda('', 'p-2.5 no-print');
    celdaAccion.classList.add('space-y-1.5');

    if (usuarioEsSuperadmin(usuario)) {
      celdaAccion.textContent = 'Protegido';
    } else {
      const contenedor = document.createElement('div');
      contenedor.className = 'flex flex-wrap gap-1.5';

      contenedor.appendChild(crearBoton(activo ? 'Desactivar' : 'Activar', activo ? 'btn-cancelar' : 'btn-aceptar', {
        accionUsuario: 'estado',
        idUsuario: usuario.id_usuario,
        estadoNuevo: activo ? '0' : '1'
      }));
      contenedor.appendChild(crearBoton('Restablecer clave', 'btn-aceptar', {
        accionUsuario: 'password',
        idUsuario: usuario.id_usuario
      }));
      contenedor.appendChild(crearBoton('Eliminar', 'btn-cancelar', {
        accionUsuario: 'eliminar',
        idUsuario: usuario.id_usuario
      }));
      celdaAccion.appendChild(contenedor);
    }

    fila.appendChild(celdaAccion);
    tbody.appendChild(fila);
  });
}

function renderizarTablaHorarios(horarios) {
  const tbody = document.getElementById('tabla-sa-horarios');
  const select = document.getElementById('sa_id_turno');
  if (!tbody || !select) return;
  horariosSuperadmin = Array.isArray(horarios) ? horarios : [];
  tbody.replaceChildren();
  select.replaceChildren();

  if (!horariosSuperadmin.length) {
    crearFilaVacia(tbody, 5, 'No hay turnos disponibles para modificar.');
    return;
  }

  horariosSuperadmin.forEach((horario) => {
    const opcion = document.createElement('option');
    opcion.value = horario.id_turno;
    opcion.textContent = horario.nombre_turno || `Turno #${horario.id_turno}`;
    select.appendChild(opcion);

    const fila = document.createElement('tr');
    [horario.id_turno, horario.nombre_turno, horario.hora_inicio, horario.hora_fin].forEach((valor) => {
      fila.appendChild(crearCelda(valor));
    });
    const celdaAccion = crearCelda('', 'p-2.5');
    celdaAccion.appendChild(crearBoton('Editar', 'btn-menu-nav', {
      editarHorario: horario.id_turno
    }));
    fila.appendChild(celdaAccion);
    tbody.appendChild(fila);
  });

  if (horariosSuperadmin.length) {
    select.value = String(horariosSuperadmin[0].id_turno);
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

function actualizarModoEdicionPeriodo() {
  const editando = Boolean(periodoEditandoId);
  const titulo = document.getElementById('titulo-form-periodo');
  const boton = document.getElementById('btn-guardar-periodo');
  const cancelar = document.getElementById('btn-cancelar-periodo');
  if (titulo) titulo.textContent = editando ? `Editar Período #${periodoEditandoId}` : 'Nuevo Período Académico';
  if (boton) boton.innerHTML = editando
    ? '<i class="fa-solid fa-floppy-disk"></i> Actualizar Período'
    : '<i class="fa-solid fa-floppy-disk"></i> Guardar Período';
  if (cancelar) cancelar.classList.toggle('hidden', !editando);
}

function cancelarEdicionPeriodo() {
  periodoEditandoId = null;
  document.getElementById('form-periodo-sa')?.reset();
  const estado = document.getElementById('sa_estado_periodo');
  if (estado) estado.checked = true;
  actualizarModoEdicionPeriodo();
}

function iniciarEdicionPeriodo(id) {
  const periodo = periodosSuperadmin.find((item) => String(item.id_periodo) === String(id));
  if (!periodo) return;
  periodoEditandoId = periodo.id_periodo;
  document.getElementById('sa_nombre_periodo').value = periodo.nombre_periodo || '';
  document.getElementById('sa_fecha_inicio').value = String(periodo.fecha_inicio || '').slice(0, 10);
  document.getElementById('sa_fecha_fin').value = String(periodo.fecha_fin || '').slice(0, 10);
  const estado = document.getElementById('sa_estado_periodo');
  if (estado) estado.checked = valorActivo(periodo.estado);
  actualizarModoEdicionPeriodo();
}

function renderizarTablaPeriodos(periodos) {
  const tbody = document.getElementById('tabla-sa-periodos');
  if (!tbody) return;
  periodosSuperadmin = Array.isArray(periodos) ? periodos : [];
  tbody.replaceChildren();

  if (!periodosSuperadmin.length) {
    crearFilaVacia(tbody, 6, 'Sin períodos académicos registrados.');
    return;
  }

  periodosSuperadmin.forEach((periodo) => {
    const activo = valorActivo(periodo.estado);
    const fila = document.createElement('tr');
    [
      periodo.id_periodo,
      periodo.nombre_periodo,
      periodo.fecha_inicio,
      periodo.fecha_fin,
      activo ? 'Activo' : 'Inactivo'
    ].forEach((valor) => fila.appendChild(crearCelda(valor)));

    const celdaAccion = crearCelda('', 'p-2.5 no-print');
    const contenedor = document.createElement('div');
    contenedor.className = 'flex flex-wrap gap-2';
    contenedor.appendChild(crearBoton('Editar', 'btn-aceptar', {
      editarPeriodo: periodo.id_periodo
    }));
    contenedor.appendChild(crearBoton(activo ? 'Cerrar' : 'Activar', activo ? 'btn-cancelar' : 'btn-aceptar', {
      estadoPeriodo: periodo.id_periodo,
      estadoNuevo: activo ? 'false' : 'true'
    }));
    celdaAccion.appendChild(contenedor);
    fila.appendChild(celdaAccion);
    tbody.appendChild(fila);
  });
}

function actualizarModoEdicionGaleria() {
  const editando = Boolean(fotoEditandoId);
  const titulo = document.getElementById('titulo-form-galeria');
  const boton = document.getElementById('btn-guardar-galeria');
  const cancelar = document.getElementById('btn-cancelar-galeria');
  const inputArchivo = document.getElementById('sa_imagen');
  if (titulo) titulo.textContent = editando ? `Editar Fotografía #${fotoEditandoId}` : 'Galería del Carrusel';
  if (boton) boton.innerHTML = editando
    ? '<i class="fa-solid fa-image"></i> Actualizar Fotografía'
    : '<i class="fa-solid fa-image"></i> Guardar Imagen';
  if (cancelar) cancelar.classList.toggle('hidden', !editando);
  if (inputArchivo) inputArchivo.required = !editando;
}

function cancelarEdicionGaleria() {
  fotoEditandoId = null;
  document.getElementById('form-galeria-sa')?.reset();
  const estado = document.getElementById('sa_estado_foto');
  if (estado) estado.checked = true;
  actualizarModoEdicionGaleria();
}

function iniciarEdicionGaleria(id) {
  const foto = galeriaSuperadmin.find((item) => String(item.id_foto) === String(id));
  if (!foto) return;
  fotoEditandoId = foto.id_foto;
  document.getElementById('sa_titulo_foto').value = foto.titulo || '';
  document.getElementById('sa_desc_foto').value = foto.descripcion || '';
  const estado = document.getElementById('sa_estado_foto');
  if (estado) estado.checked = valorActivo(foto.estado ?? true);
  const inputArchivo = document.getElementById('sa_imagen');
  if (inputArchivo) inputArchivo.value = '';
  actualizarModoEdicionGaleria();
}

function renderizarTablaGaleria(fotos) {
  const tbody = document.getElementById('tabla-sa-galeria');
  if (!tbody) return;
  galeriaSuperadmin = Array.isArray(fotos) ? fotos : [];
  tbody.replaceChildren();

  if (!galeriaSuperadmin.length) {
    crearFilaVacia(tbody, 6, 'No hay fotografías registradas en la galería.');
    return;
  }

  galeriaSuperadmin.forEach((foto) => {
    const fila = document.createElement('tr');
    const visible = valorActivo(foto.estado ?? true);
    [
      foto.id_foto,
      foto.titulo,
      foto.descripcion,
      foto.fecha_publicacion,
      visible ? 'Visible' : 'Oculta'
    ].forEach((valor) => {
      fila.appendChild(crearCelda(valor));
    });
    const celdaAccion = crearCelda('', 'p-2.5 no-print');
    const contenedor = document.createElement('div');
    contenedor.className = 'flex flex-wrap gap-2';
    contenedor.appendChild(crearBoton('Editar', 'btn-aceptar', { editarFoto: foto.id_foto }));
    contenedor.appendChild(crearBoton('Eliminar', 'btn-cancelar', { eliminarFoto: foto.id_foto }));
    celdaAccion.appendChild(contenedor);
    fila.appendChild(celdaAccion);
    tbody.appendChild(fila);
  });
}

function renderizarTablaBitacora(registros) {
  const tbody = document.getElementById('tabla-sa-bitacora');
  if (!tbody) return;
  tbody.replaceChildren();

  if (!Array.isArray(registros) || !registros.length) {
    crearFilaVacia(tbody, 6, 'Sin registros en la bitácora.');
    return;
  }

  registros.forEach((registro) => {
    const fila = document.createElement('tr');
    [
      registro.id_bitacora,
      registro.id_usuario,
      registro.accion,
      registro.descripcion,
      registro.motivo,
      registro.fecha_hora
    ].forEach((valor) => fila.appendChild(crearCelda(valor)));
    tbody.appendChild(fila);
  });
}

function cargarInformacionInstitucional(info) {
  if (!info || !info.id_informacion) return;
  informacionInstitucionalId = info.id_informacion;
  document.getElementById('sa_mision').value = info.mision || '';
  document.getElementById('sa_vision').value = info.vision || '';
  document.getElementById('sa_objetivos').value = info.objetivos || '';
  document.getElementById('sa_descripcion_info').value = info.descripcion || '';
}

async function cargarDatosSuperadmin() {
  try {
    const resultados = await Promise.allSettled([
      fetchSeguro(API_CONFIG.endpoints.superadminRoles),
      fetchSeguro(API_CONFIG.endpoints.superadminUsuarios),
      fetchSeguro(API_CONFIG.endpoints.superadminHorarios),
      fetchSeguro(API_CONFIG.endpoints.superadminPeriodos),
      fetchSeguro(API_CONFIG.endpoints.superadminBitacora),
      fetchSeguro(API_CONFIG.endpoints.superadminGaleria),
      fetchSeguro(API_CONFIG.endpoints.portalInformacion)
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

    const rolesRes = valor(0);
    const usuariosRes = valor(1);
    const horariosRes = valor(2);
    const periodosRes = valor(3);
    const bitacoraRes = valor(4);
    const galeriaRes = valor(5);
    const informacionRes = valor(6);

    renderizarSelectRoles(rolesRes.roles || []);
    renderizarTablaUsuarios(usuariosRes.usuarios || []);
    renderizarTablaHorarios(horariosRes.horarios || []);
    renderizarTablaPeriodos(periodosRes.periodos || []);
    renderizarTablaBitacora(bitacoraRes.bitacora || []);
    renderizarTablaGaleria(galeriaRes.fotos || []);
    cargarInformacionInstitucional(informacionRes.informacion || null);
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

  document.getElementById('form-usuario-sa')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const idRol = Number(document.getElementById('sa_id_rol').value);
      const rolElegido = rolesPermitidos.find((r) => Number(r.Id_Rol ?? r.id_rol) === idRol);
      if (!rolElegido || esRolSuperadmin(rolElegido) || esRolRepresentante(rolElegido)) {
        throw new Error('No se permite crear ni asignar usuarios con el rol de Representante o Superadmin.');
      }

      const res = await fetchSeguro(API_CONFIG.endpoints.superadminUsuarios, {
        method: 'POST',
        body: JSON.stringify({
          id_rol: idRol,
          nombres: document.getElementById('sa_nombres').value.trim(),
          apellidos: document.getElementById('sa_apellidos').value.trim(),
          nombre_usuario: document.getElementById('sa_nombre_usuario').value.trim(),
          correo: document.getElementById('sa_correo').value.trim(),
          password: document.getElementById('sa_password').value
        })
      });
      mostrarToast(res.mensaje || 'Usuario creado correctamente.', 'exito');
      e.target.reset();
      renderizarSelectRoles(rolesPermitidos);
      await cargarDatosSuperadmin();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('tabla-sa-usuarios')?.addEventListener('click', async (evento) => {
    const boton = evento.target.closest('[data-accion-usuario]');
    if (!boton) return;
    const idUsuario = encodeURIComponent(boton.dataset.idUsuario);
    const accion = boton.dataset.accionUsuario;

    if (accion === 'estado') {
      const estadoNuevo = Number(boton.dataset.estadoNuevo);
      const activar = estadoNuevo === 1;
      if (!window.confirm(`¿Confirmas que deseas ${activar ? 'activar' : 'desactivar'} este usuario del personal?`)) return;
      boton.disabled = true;
      try {
        const res = await fetchSeguro(`${API_CONFIG.endpoints.superadminUsuarios}/${idUsuario}`, {
          method: 'PUT',
          body: JSON.stringify({ estado: estadoNuevo })
        });
        mostrarToast(res.mensaje || 'Usuario actualizado correctamente.', 'exito');
        await cargarDatosSuperadmin();
      } catch (error) {
        boton.disabled = false;
        mostrarToast(traducirErrorConexion(error), 'error');
      }
      return;
    }

    if (accion === 'password') {
      const nuevaPassword = window.prompt('Ingresa la nueva contraseña (mínimo 12 caracteres):');
      if (nuevaPassword === null) return;
      if (nuevaPassword.length < 12) {
        mostrarToast('La nueva contraseña debe tener al menos 12 caracteres.', 'error');
        return;
      }
      if (!window.confirm('¿Confirmas que deseas restablecer la contraseña de este usuario?')) return;
      boton.disabled = true;
      try {
        const res = await fetchSeguro(`${API_CONFIG.endpoints.superadminUsuarios}/${idUsuario}/password`, {
          method: 'PUT',
          body: JSON.stringify({ password: nuevaPassword })
        });
        mostrarToast(res.mensaje || 'Contraseña actualizada correctamente.', 'exito');
      } catch (error) {
        mostrarToast(traducirErrorConexion(error), 'error');
      } finally {
        boton.disabled = false;
      }
      return;
    }

    if (accion === 'eliminar') {
      if (!window.confirm('¿Confirmas que deseas eliminar este usuario? Esta acción elimina su perfil y su cuenta de autenticación.')) return;
      boton.disabled = true;
      try {
        const res = await fetchSeguro(`${API_CONFIG.endpoints.superadminUsuarios}/${idUsuario}`, {
          method: 'DELETE'
        });
        mostrarToast(res.mensaje || 'Usuario eliminado correctamente.', 'exito');
        await cargarDatosSuperadmin();
      } catch (error) {
        boton.disabled = false;
        mostrarToast(traducirErrorConexion(error), 'error');
      }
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

  document.getElementById('form-periodo-sa')?.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    try {
      const datos = {
        nombre_periodo: document.getElementById('sa_nombre_periodo').value.trim(),
        fecha_inicio: document.getElementById('sa_fecha_inicio').value,
        fecha_fin: document.getElementById('sa_fecha_fin').value,
        estado: document.getElementById('sa_estado_periodo').checked
      };
      const id = periodoEditandoId;
      const ruta = id
        ? `${API_CONFIG.endpoints.superadminPeriodos}/${encodeURIComponent(id)}`
        : API_CONFIG.endpoints.superadminPeriodos;
      const res = await fetchSeguro(ruta, {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(datos)
      });
      mostrarToast(res.mensaje || 'Período académico guardado correctamente.', 'exito');
      cancelarEdicionPeriodo();
      await cargarDatosSuperadmin();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('btn-cancelar-periodo')?.addEventListener('click', cancelarEdicionPeriodo);

  document.getElementById('tabla-sa-periodos')?.addEventListener('click', async (evento) => {
    const botonEditar = evento.target.closest('[data-editar-periodo]');
    if (botonEditar) {
      iniciarEdicionPeriodo(botonEditar.dataset.editarPeriodo);
      return;
    }

    const botonEstado = evento.target.closest('[data-estado-periodo]');
    if (!botonEstado) return;
    const activar = botonEstado.dataset.estadoNuevo === 'true';
    if (!window.confirm(`¿Confirmas que deseas ${activar ? 'activar' : 'cerrar'} este período académico?`)) return;

    botonEstado.disabled = true;
    try {
      const res = await fetchSeguro(
        `${API_CONFIG.endpoints.superadminPeriodos}/${encodeURIComponent(botonEstado.dataset.estadoPeriodo)}`,
        {
          method: 'PUT',
          body: JSON.stringify({ estado: activar })
        }
      );
      mostrarToast(res.mensaje || 'Estado del período actualizado.', 'exito');
      await cargarDatosSuperadmin();
    } catch (error) {
      botonEstado.disabled = false;
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-galeria-sa')?.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    try {
      const inputArchivo = document.getElementById('sa_imagen');
      const archivo = inputArchivo?.files?.[0];
      if (!archivo && !fotoEditandoId) {
        mostrarToast('Selecciona una imagen JPEG, PNG o WebP.', 'error');
        return;
      }

      const formData = new FormData();
      formData.append('titulo', document.getElementById('sa_titulo_foto').value.trim());
      formData.append('descripcion', document.getElementById('sa_desc_foto').value.trim());
      formData.append('estado', String(document.getElementById('sa_estado_foto').checked));
      if (fotoEditandoId) {
        formData.append('id_foto', String(fotoEditandoId));
      }
      if (archivo) {
        formData.append('imagen', archivo);
      }

      const res = await fetchSeguro(API_CONFIG.endpoints.superadminGaleria, {
        method: 'POST',
        body: formData
      });
      mostrarToast(res.mensaje || 'Fotografía guardada correctamente.', 'exito');
      cancelarEdicionGaleria();
      await cargarDatosSuperadmin();
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('btn-cancelar-galeria')?.addEventListener('click', cancelarEdicionGaleria);

  document.getElementById('tabla-sa-galeria')?.addEventListener('click', async (evento) => {
    const botonEditar = evento.target.closest('[data-editar-foto]');
    if (botonEditar) {
      iniciarEdicionGaleria(botonEditar.dataset.editarFoto);
      return;
    }

    const botonEliminar = evento.target.closest('[data-eliminar-foto]');
    if (!botonEliminar) return;
    if (!window.confirm('¿Confirmas que deseas eliminar esta fotografía de la galería?')) return;

    botonEliminar.disabled = true;
    try {
      const res = await fetchSeguro(
        `${API_CONFIG.endpoints.superadminGaleria}/${encodeURIComponent(botonEliminar.dataset.eliminarFoto)}`,
        { method: 'DELETE' }
      );
      mostrarToast(res.mensaje || 'Fotografía eliminada correctamente.', 'exito');
      if (String(fotoEditandoId) === String(botonEliminar.dataset.eliminarFoto)) {
        cancelarEdicionGaleria();
      }
      await cargarDatosSuperadmin();
    } catch (error) {
      botonEliminar.disabled = false;
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  document.getElementById('form-info-sa')?.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    try {
      const datos = {
        mision: document.getElementById('sa_mision').value.trim(),
        vision: document.getElementById('sa_vision').value.trim(),
        objetivos: document.getElementById('sa_objetivos').value.trim(),
        descripcion: document.getElementById('sa_descripcion_info').value.trim()
      };
      if (informacionInstitucionalId !== null) {
        datos.id_informacion = informacionInstitucionalId;
      }
      const res = await fetchSeguro(API_CONFIG.endpoints.superadminInformacion, {
        method: 'POST',
        body: JSON.stringify(datos)
      });
      if (res.informacion?.id_informacion) {
        informacionInstitucionalId = res.informacion.id_informacion;
      }
      mostrarToast(res.mensaje || 'Información institucional actualizada.', 'exito');
    } catch (error) {
      mostrarToast(traducirErrorConexion(error), 'error');
    }
  });

  cargarDatosSuperadmin();
});
