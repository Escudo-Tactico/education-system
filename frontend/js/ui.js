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

function actualizarValidezEntradaNumerica(input) {
  input.setCustomValidity('');

  if (input.dataset.noNegativos !== undefined) {
    const texto = input.value.trim();
    if (/^-\s*\d/.test(texto)) {
      input.setCustomValidity(`El campo ${input.dataset.nombreCampo || 'indicado'} no puede ser negativo.`);
      return;
    }
  }

  if (!input.value.trim()) return;

  const valor = input.valueAsNumber;
  const esGrado = input.dataset.gradoEscolar !== undefined;
  const minimo = esGrado ? 1 : (input.min === '' ? 0 : Number(input.min));
  const maximo = esGrado ? 6 : (input.max === '' ? null : Number(input.max));
  const etiqueta = input.dataset.nombreCampo || 'El valor';

  if (!Number.isFinite(valor)) {
    input.setCustomValidity(`${etiqueta} debe ser un número válido.`);
  } else if (valor < minimo || (maximo !== null && valor > maximo)) {
    input.setCustomValidity(esGrado
      ? 'El grado debe ser un número entero entre 1 y 6.'
      : `${etiqueta} debe ser mayor o igual a ${minimo}${maximo !== null ? ` y menor o igual a ${maximo}` : ''}.`);
  } else if (input.validity.stepMismatch) {
    input.setCustomValidity(esGrado
      ? 'El grado debe ser un número entero entre 1 y 6.'
      : `${etiqueta} no tiene un formato numérico válido.`);
  }
}

function inicializarValidacionesNumericas() {
  const entradas = document.querySelectorAll('input[type="number"], [data-no-negativos]');
  entradas.forEach((input) => {
    input.addEventListener('keydown', (evento) => {
      const posicion = input.type === 'number' ? 0 : (input.selectionStart ?? input.value.length);
      if ((evento.key === '-' || evento.key === 'Subtract') && (input.type === 'number' || posicion === 0)) {
        evento.preventDefault();
        input.setCustomValidity(`El campo ${input.dataset.nombreCampo || 'indicado'} no puede ser negativo.`);
        input.reportValidity();
      }
    });

    input.addEventListener('paste', (evento) => {
      const texto = evento.clipboardData?.getData('text') || '';
      const seleccionInicio = input.type === 'number' ? 0 : (input.selectionStart ?? input.value.length);
      const pegaNegativo = input.type === 'number' ? texto.includes('-') : /^-\s*\d/.test(texto);
      if (pegaNegativo && (input.type === 'number' || seleccionInicio === 0)) {
        evento.preventDefault();
        input.setCustomValidity(`El campo ${input.dataset.nombreCampo || 'indicado'} no puede ser negativo.`);
        input.reportValidity();
      }
    });

    input.addEventListener('input', () => actualizarValidezEntradaNumerica(input));
    input.addEventListener('change', () => actualizarValidezEntradaNumerica(input));
  });

  document.addEventListener('submit', (evento) => {
    const formulario = evento.target;
    const campos = formulario.querySelectorAll('input[type="number"], [data-no-negativos]');
    campos.forEach(actualizarValidezEntradaNumerica);

    const invalido = Array.from(campos).find((campo) => !campo.validity.valid);
    if (invalido) {
      evento.preventDefault();
      evento.stopImmediatePropagation();
      invalido.focus();
      invalido.reportValidity();
    }
  }, true);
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
  const esFormData = typeof FormData !== 'undefined' && opciones.body instanceof FormData;
  const cabeceras = {
    ...(esFormData ? {} : { 'Content-Type': 'application/json' }),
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
  window.inicializarValidacionesNumericas = inicializarValidacionesNumericas;
  window.esErrorDeRed = esErrorDeRed;
  window.traducirErrorConexion = traducirErrorConexion;
  window.fetchSeguro = fetchSeguro;
}

document.addEventListener('DOMContentLoaded', inicializarValidacionesNumericas);
