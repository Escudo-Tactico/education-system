// auth.js — Sesión y validación de roles

const AUTH_STORAGE_KEYS = {
  token: 'mf_token',
  usuario: 'mf_usuario'
};

function guardarSesion(token, datosUsuario) {
  localStorage.setItem(AUTH_STORAGE_KEYS.token, token);
  localStorage.setItem(AUTH_STORAGE_KEYS.usuario, JSON.stringify(datosUsuario));
}

function obtenerUsuarioActual() {
  const raw = localStorage.getItem(AUTH_STORAGE_KEYS.usuario);
  return raw ? JSON.parse(raw) : null;
}

function cerrarSesion() {
  localStorage.removeItem(AUTH_STORAGE_KEYS.token);
  localStorage.removeItem(AUTH_STORAGE_KEYS.usuario);
  window.location.href = '../index.html';
}

// Normaliza el rol para comparar sin importar tildes ni mayúsculas
function normalizarNombreRol(rol) {
  return String(rol || '')
    .trim()
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '');
}

function obtenerRutaPorRol(rol) {
  switch (normalizarNombreRol(rol)) {
    case 'secretaria':
      return 'panel-secretaria.html';
    case 'docente':
      return 'panel-docente.html';
    case 'direccion':
      return 'panel-direccion.html';
    case 'representante':
      return 'panel-representante.html';
    default:
      return '../index.html';
  }
}

function esErrorDeRed(error) {
  if (!error) return false;
  if (error instanceof TypeError) return true;
  const texto = String(error.message || '').toLowerCase();
  return /failed to fetch|networkerror|load failed|network request failed|err_connection/.test(texto);
}

function traducirErrorConexion(error, mensajePorDefecto) {
  if (esErrorDeRed(error)) {
    return 'No se pudo conectar con el servidor. Verifica tu conexión o que el sistema esté activo.';
  }
  if (error && error.message && !/^(typeerror|syntaxerror|error):/i.test(error.message)) {
    return error.message;
  }
  return mensajePorDefecto || 'Ocurrió un problema al procesar la solicitud. Inténtalo nuevamente.';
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

  let datos = {};
  try {
    datos = await respuesta.json();
  } catch (_) {
    datos = {};
  }

  if (!respuesta.ok) {
    if (respuesta.status === 401 || respuesta.status === 403) {
      throw new Error('Correo o contraseña incorrectos. Inténtalo nuevamente.');
    }
    throw new Error(datos.mensaje || 'No se pudo iniciar sesión. Inténtalo nuevamente.');
  }

  guardarSesion(datos.token, datos.usuario);
  // El backend puede devolver Nombre_rol (tabla Roles) o rol como string
  const rolUsuario = datos.usuario && (datos.usuario.Nombre_rol || datos.usuario.rol);
  return obtenerRutaPorRol(rolUsuario);
}

async function solicitarRecuperacionPassword(correo) {
  const correoLimpio = String(correo || '').trim();
  const formatoValido = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correoLimpio);
  if (!formatoValido) {
    throw new Error('Por favor, ingresa un correo electrónico válido.');
  }

  const ruta = (API_CONFIG.endpoints && API_CONFIG.endpoints.recuperarPassword) || '/auth/recuperar-password';
  const url = `${API_CONFIG.baseUrl}${ruta}`;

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
        simulado: true,
        mensaje: 'El servidor backend aún no está encendido; solicitud simulada en modo local. Al activarse el servicio, se enviará el enlace de recuperación a tu correo afiliado.'
      };
    }
    throw new Error(traducirErrorConexion(error));
  }

  let datos = {};
  try {
    datos = await respuesta.json();
  } catch (_) {
    datos = {};
  }

  if (!respuesta.ok) {
    throw new Error(datos.mensaje || 'No se pudo enviar el enlace de recuperación. Verifica el correo ingresado.');
  }

  return {
    simulado: false,
    mensaje: datos.mensaje || 'Se ha enviado un mensaje de recuperación a tu correo afiliado. Revisa tu bandeja de entrada.'
  };
}

function mostrarMensajeEstado(elemento, texto, tipo) {
  if (!elemento) return;
  elemento.textContent = texto || '';
  elemento.classList.remove('mensaje-estado--visible', 'mensaje-estado--exito', 'mensaje-estado--error');
  if (!texto) return;
  elemento.classList.add('mensaje-estado--visible', tipo === 'exito' ? 'mensaje-estado--exito' : 'mensaje-estado--error');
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
    mostrarMensajeEstado(mensajeLogin, '');

    const correo = inputCorreo ? inputCorreo.value.trim() : '';
    const password = inputPassword ? inputPassword.value : '';

    if (!correo || !password) {
      mostrarMensajeEstado(mensajeLogin, 'Por favor, ingresa tu correo o usuario y tu contraseña.', 'error');
      return;
    }

    if (boton) {
      boton.disabled = true;
      boton.textContent = 'Ingresando...';
    }

    try {
      const rutaDestino = await iniciarSesion(correo, password);
      mostrarMensajeEstado(mensajeLogin, 'Inicio de sesión exitoso. Redirigiendo a tu panel...', 'exito');
      setTimeout(() => {
        window.location.href = rutaDestino;
      }, 700);
    } catch (error) {
      mostrarMensajeEstado(mensajeLogin, traducirErrorConexion(error), 'error');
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
    mostrarMensajeEstado(mensajeRec, '');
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
  };

  btnAbrir?.addEventListener('click', abrirModal);
  btnCerrar?.addEventListener('click', cerrarModal);
  btnCancelar?.addEventListener('click', cerrarModal);
  modal.addEventListener('click', (evento) => {
    if (evento.target === modal) cerrarModal();
  });

  formRecuperar.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    mostrarMensajeEstado(mensajeRec, '');

    if (btnRecuperar) {
      btnRecuperar.disabled = true;
      btnRecuperar.textContent = 'Enviando...';
    }

    try {
      const resultado = await solicitarRecuperacionPassword(inputCorreoRec ? inputCorreoRec.value : '');
      mostrarMensajeEstado(mensajeRec, resultado.mensaje, 'exito');
    } catch (error) {
      mostrarMensajeEstado(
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

document.addEventListener('DOMContentLoaded', inicializarLogin);
