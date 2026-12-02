// ui.js — Toast, cambio de vistas, fecha institucional y fetch en español

let temporizadorToast = null;

function asegurarContenedorToast() {
  let toast = document.getElementById('toast-notificacion');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'toast-notificacion';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    document.body.appendChild(toast);
  }
  return toast;
}

function mostrarToast(mensaje, tipo = 'exito') {
  const toast = asegurarContenedorToast();
  toast.textContent = mensaje;
  toast.className = `visible ${tipo}`;

  if (temporizadorToast) clearTimeout(temporizadorToast);
  temporizadorToast = setTimeout(() => {
    toast.classList.remove('visible');
  }, 3500);
}

function cambiarVista(destino, selectorBotones = '.btn-menu-nav', selectorVistas = '.vista-panel') {
  const botones = document.querySelectorAll(selectorBotones);
  const vistas = document.querySelectorAll(selectorVistas);

  botones.forEach((b) => {
    const clave = b.dataset.vista || b.dataset.tab;
    b.classList.toggle('activo', clave === destino);
  });

  vistas.forEach((vista) => {
    const coincide = vista.id === `vista-${destino}` || vista.id === `tab-${destino}`;
    vista.classList.toggle('hidden', !coincide);
    if (coincide) vista.classList.add('anim-entrada');
  });
}

function inicializarNavegacionVistas(selectorBotones = '.btn-menu-nav', selectorVistas = '.vista-panel') {
  const botones = document.querySelectorAll(selectorBotones);
  if (!botones.length) return;

  botones.forEach((boton) => {
    boton.addEventListener('click', () => {
      const destino = boton.dataset.vista || boton.dataset.tab;
      if (destino) cambiarVista(destino, selectorBotones, selectorVistas);
    });
  });
}

function iniciarFechaInstitucional(idElemento = 'fecha-actual-institucional') {
  const el = document.getElementById(idElemento);
  if (!el) return;
  el.textContent = new Date().toLocaleDateString('es-VE', {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric'
  });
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

async function fetchSeguro(ruta, opciones = {}) {
  const token = localStorage.getItem('mf_token') || '';
  const cabeceras = {
    'Content-Type': 'application/json',
    ...(opciones.headers || {})
  };
  if (token) {
    cabeceras.Authorization = `Bearer ${token}`;
  }

  let respuesta;
  try {
    respuesta = await fetch(`${API_CONFIG.baseUrl}${ruta}`, {
      ...opciones,
      headers: cabeceras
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
    throw new Error(datos.mensaje || 'No se pudo completar la operación solicitada.');
  }

  return datos;
}

if (typeof window !== 'undefined') {
  window.mostrarToast = mostrarToast;
  window.cambiarVista = cambiarVista;
  window.inicializarNavegacionVistas = inicializarNavegacionVistas;
  window.iniciarFechaInstitucional = iniciarFechaInstitucional;
  window.esErrorDeRed = esErrorDeRed;
  window.traducirErrorConexion = traducirErrorConexion;
  window.fetchSeguro = fetchSeguro;
}
