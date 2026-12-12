// auth.js — Sesión, redirección por rol, login, registro y recuperación

const AUTH_STORAGE_KEYS = {
  token: 'mf_token',
  usuario: 'mf_usuario'
};

function guardarSesion(token, datosUsuario) {
  localStorage.setItem(AUTH_STORAGE_KEYS.token, token);
  localStorage.setItem(AUTH_STORAGE_KEYS.usuario, JSON.stringify(datosUsuario));
}

function obtenerUsuarioActual() {
  try {
    const raw = localStorage.getItem(AUTH_STORAGE_KEYS.usuario);
    return raw ? JSON.parse(raw) : null;
  } catch (_) {
    return null;
  }
}

async function cerrarSesion() {
  const token = localStorage.getItem(AUTH_STORAGE_KEYS.token);
  try {
    if (token) {
      await fetch(`${API_CONFIG.baseUrl}/auth/logout`, {
        method: 'POST',
        headers: { Authorization: `Bearer ${token}` }
      });
    }
  } catch (error) {
    // Aunque el servidor no responda, se limpia la sesión local para cerrar el acceso en este navegador.
    console.warn('No se pudo confirmar el cierre de sesión en el servidor.', error);
  } finally {
    localStorage.removeItem(AUTH_STORAGE_KEYS.token);
    localStorage.removeItem(AUTH_STORAGE_KEYS.usuario);
    window.location.href = '../index.html';
  }
}

function normalizarNombreRol(rol) {
  return String(rol || '')
    .trim()
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '');
}

function obtenerRutaPorRol(rol) {
  switch (normalizarNombreRol(rol)) {
    case 'superadmin':
    case 'superadministrador':
      return 'panel-superadmin.html';
    case 'direccion':
    case 'director':
      return 'panel-director.html';
    case 'secretaria':
      return 'panel-secretaria.html';
    case 'docente':
    case 'docentes':
      return 'panel-docente.html';
    case 'representante':
    case 'representantes':
      return 'panel-representante.html';
    default:
      return '../index.html';
  }
}

function mostrarMensajeAuth(elemento, texto, tipo) {
  if (!elemento) return;
  elemento.textContent = texto || '';
  elemento.classList.remove('mensaje-estado--visible', 'mensaje-estado--exito', 'mensaje-estado--error');
  if (!texto) return;
  elemento.classList.add('mensaje-estado--visible', tipo === 'exito' ? 'mensaje-estado--exito' : 'mensaje-estado--error');
}

async function iniciarSesion(correo, password) {
  const url = `${API_CONFIG.baseUrl}${API_CONFIG.endpoints.login}`;
  let respuesta;
  try {
    respuesta = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ correo, password })
    });
  } catch (error) {
    throw new Error(traducirErrorConexion(error));
  }

  const datos = await respuesta.json().catch(() => ({}));
  if (!respuesta.ok) {
    if (respuesta.status === 401 || respuesta.status === 403) {
      throw new Error(datos.mensaje || 'Correo o contraseña incorrectos. Inténtalo nuevamente.');
    }
    throw new Error(datos.mensaje || 'No se pudo iniciar sesión. Inténtalo nuevamente.');
  }

  guardarSesion(datos.token, datos.usuario);
  const rolUsuario = datos.usuario && (datos.usuario.Nombre_rol || datos.usuario.rol);
  return obtenerRutaPorRol(rolUsuario);
}

async function solicitarRecuperacionPassword(correo) {
  const correoLimpio = String(correo || '').trim();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correoLimpio)) {
    throw new Error('Por favor, ingresa un correo electrónico válido.');
  }

  const url = `${API_CONFIG.baseUrl}${API_CONFIG.endpoints.recuperarPassword}`;
  let respuesta;
  try {
    respuesta = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ correo: correoLimpio })
    });
  } catch (error) {
    if (esErrorDeRed(error)) {
      return {
        mensaje: 'El servidor backend aún no está encendido; solicitud simulada en modo local. Al activarse el servicio, se enviará el enlace de recuperación a tu correo afiliado.'
      };
    }
    throw new Error(traducirErrorConexion(error));
  }

  const datos = await respuesta.json().catch(() => ({}));
  if (!respuesta.ok) {
    throw new Error(datos.mensaje || 'No se pudo enviar el enlace de recuperación. Verifica el correo ingresado.');
  }

  return {
    mensaje: datos.mensaje || 'Se ha enviado un mensaje de recuperación a tu correo afiliado. Revisa tu bandeja de entrada.'
  };
}

function inicializarLogin() {
  const formulario = document.getElementById('form-login');
  if (!formulario) return;

  const inputCorreo = document.getElementById('correo');
  const inputPassword = document.getElementById('password');
  const mensajeLogin = document.getElementById('mensaje-login');
  const boton = document.getElementById('btn-login');

  formulario.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    mostrarMensajeAuth(mensajeLogin, '');

    const correo = inputCorreo ? inputCorreo.value.trim() : '';
    const password = inputPassword ? inputPassword.value : '';
    if (!correo || !password) {
      mostrarMensajeAuth(mensajeLogin, 'Por favor, ingresa tu correo o usuario y tu contraseña.', 'error');
      return;
    }

    if (boton) {
      boton.disabled = true;
      boton.textContent = 'Ingresando...';
    }

    try {
      const rutaDestino = await iniciarSesion(correo, password);
      mostrarMensajeAuth(mensajeLogin, 'Inicio de sesión exitoso. Redirigiendo a tu panel...', 'exito');
      setTimeout(() => {
        window.location.href = rutaDestino;
      }, 700);
    } catch (error) {
      mostrarMensajeAuth(mensajeLogin, traducirErrorConexion(error), 'error');
      if (boton) {
        boton.disabled = false;
        boton.textContent = 'Ingresar';
      }
    }
  });

  const modal = document.getElementById('modal-recuperacion');
  const btnAbrir = document.getElementById('btn-abrir-recuperacion');
  const btnCerrar = document.getElementById('btn-cerrar-recuperacion');
  const btnCancelar = document.getElementById('btn-cancelar-recuperacion');
  const formRecuperar = document.getElementById('form-recuperar');
  const inputCorreoRec = document.getElementById('correo-recuperacion');
  const mensajeRec = document.getElementById('mensaje-recuperacion');
  const btnRecuperar = document.getElementById('btn-recuperar');

  if (!modal || !formRecuperar) return;

  const abrirModal = () => {
    mostrarMensajeAuth(mensajeRec, '');
    if (inputCorreoRec && inputCorreo && inputCorreo.value.includes('@')) {
      inputCorreoRec.value = inputCorreo.value.trim();
    }
    modal.hidden = false;
    modal.classList.add('modal-fondo--activo');
    inputCorreoRec?.focus();
  };

  const cerrarModal = () => {
    modal.classList.remove('modal-fondo--activo');
    modal.hidden = true;
    formRecuperar.reset();
    mostrarMensajeAuth(mensajeRec, '');
  };

  btnAbrir?.addEventListener('click', abrirModal);
  btnCerrar?.addEventListener('click', cerrarModal);
  btnCancelar?.addEventListener('click', cerrarModal);
  modal.addEventListener('click', (evento) => {
    if (evento.target === modal) cerrarModal();
  });
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && !modal.hidden) cerrarModal();
  });

  formRecuperar.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    mostrarMensajeAuth(mensajeRec, '');

    if (btnRecuperar) {
      btnRecuperar.disabled = true;
      btnRecuperar.textContent = 'Enviando...';
    }

    try {
      const resultado = await solicitarRecuperacionPassword(inputCorreoRec ? inputCorreoRec.value : '');
      mostrarMensajeAuth(mensajeRec, resultado.mensaje, 'exito');
    } catch (error) {
      mostrarMensajeAuth(
        mensajeRec,
        traducirErrorConexion(error, 'No se pudo enviar el enlace de recuperación. Verifica el correo ingresado.'),
        'error'
      );
    } finally {
      if (btnRecuperar) {
        btnRecuperar.disabled = false;
        btnRecuperar.textContent = 'Enviar solicitud';
      }
    }
  });
}

function inicializarRegistroRepresentante() {
  const formulario = document.getElementById('form-registro');
  if (!formulario) return;

  const mensaje = document.getElementById('mensaje-registro');
  const boton = document.getElementById('btn-registro');

  formulario.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    mostrarMensajeAuth(mensaje, '');

    const datos = {
      nombre_usuario: document.getElementById('nombre_usuario')?.value.trim() || '',
      correo: document.getElementById('correo')?.value.trim() || '',
      password: document.getElementById('password')?.value || '',
      cedula: document.getElementById('cedula')?.value.trim() || '',
      Nombres: document.getElementById('Nombres')?.value.trim() || '',
      Apellidos: document.getElementById('Apellidos')?.value.trim() || '',
      telefono: document.getElementById('telefono')?.value.trim() || '',
      direccion: document.getElementById('direccion')?.value.trim() || ''
    };

    if (!datos.nombre_usuario || !datos.correo || !datos.password || !datos.cedula || !datos.Nombres || !datos.Apellidos) {
      mostrarMensajeAuth(mensaje, 'Completa todos los campos obligatorios para crear tu cuenta.', 'error');
      return;
    }

    if (boton) {
      boton.disabled = true;
      boton.textContent = 'Registrando...';
    }

    try {
      const respuesta = await fetch(`${API_CONFIG.baseUrl}${API_CONFIG.endpoints.registro}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(datos)
      });
      const cuerpo = await respuesta.json().catch(() => ({}));
      if (!respuesta.ok) {
        throw new Error(cuerpo.mensaje || 'No se pudo completar el registro.');
      }
      mostrarMensajeAuth(mensaje, cuerpo.mensaje || 'Cuenta creada correctamente. Ya puedes iniciar sesión.', 'exito');
      formulario.reset();
    } catch (error) {
      if (esErrorDeRed(error)) {
        mostrarMensajeAuth(
          mensaje,
          'El servidor backend aún no está encendido; registro simulado en modo local. Podrás iniciar sesión cuando el servicio esté activo.',
          'exito'
        );
      } else {
        mostrarMensajeAuth(mensaje, traducirErrorConexion(error), 'error');
      }
    } finally {
      if (boton) {
        boton.disabled = false;
        boton.textContent = 'Crear cuenta';
      }
    }
  });
}

document.addEventListener('DOMContentLoaded', () => {
  inicializarLogin();
  inicializarRegistroRepresentante();
});
