// docente.js — Panel de Docente (Horarios en bloques, Alumnos y Reportes a Padres)

const DIAS_SEMANA_HORARIO = ['LUNES', 'MARTES', 'MIÉRCOLES', 'JUEVES', 'VIERNES'];

const ESTRUCTURA_FILAS_HORARIO = [
  { tipo: 'clase', bloqueNum: '1', hora: '07:30 - 08:15' },
  { tipo: 'clase', bloqueNum: '2', hora: '08:15 - 09:00' },
  { tipo: 'recreo', hora: '09:00 - 09:20', etiqueta: 'Recreo' },
  { tipo: 'clase', bloqueNum: '3', hora: '09:20 - 10:05' },
  { tipo: 'clase', bloqueNum: '4', hora: '10:05 - 10:50' },
  { tipo: 'recreo', hora: '10:50 - 11:05', etiqueta: 'Recreo' },
  { tipo: 'clase', bloqueNum: '5', hora: '11:05 - 11:50' },
  { tipo: 'clase', bloqueNum: '6', hora: '11:50 - 12:35' }
];

// Datos de simulación local cuando el backend aún no responde
const DATOS_RESPALDO_DOCENTE = {
  docentes: [
    { id_docente: 10, id_usuario: 3, nombres: 'Elena', apellidos: 'Mendoza', estado: 'activo' },
    { id_docente: 12, id_usuario: 4, nombres: 'Carlos', apellidos: 'Rivas', estado: 'activo' }
  ],
  secciones: [
    { id_seccion: 1, grado: '3er Grado', letra_seccion: 'A', periodo_escolar: '2026-2027', id_docente: 10 },
    { id_seccion: 2, grado: '2do Grado', letra_seccion: 'B', periodo_escolar: '2026-2027', id_docente: 12 }
  ],
  horarios: [
    { id_seccion: 1, id_docente: 10, grado: '3er Grado', letra_seccion: 'A', bloque_horario: 'Lun-Mie 07:30-09:00', aula: 'Aula 03' },
    { id_seccion: 2, id_docente: 12, grado: '2do Grado', letra_seccion: 'B', bloque_horario: 'Lun-Mie 09:15-10:45', aula: 'Aula 02' }
  ],
  estudiantes: [
    { id_estudiante: 1, cedula_escolar: '11524680321', nombres: 'Sofía Valentina', apellidos: 'Rojas Mendoza', estado: 'activo' },
    { id_estudiante: 2, cedula_escolar: '11719450812', nombres: 'Mateo Alejandro', apellidos: 'Silva Torres', estado: 'activo' }
  ],
  inscripciones: [
    { id_inscripcion: 1, fecha_inscripcion: '2026-09-15', estado: 'aprobada', id_estudiante: 1, id_seccion: 1 },
    { id_inscripcion: 2, fecha_inscripcion: '2026-09-18', estado: 'pendiente', id_estudiante: 2, id_seccion: 2 }
  ],
  representantes: [
    { id_representante: 1, Nombres: 'María Elena', Apellidos: 'Mendoza', telefono: '0414-0000000' },
    { id_representante: 2, Nombres: 'José Luis', Apellidos: 'Silva', telefono: '0412-0000000' }
  ],
  vinculos: [
    { id_representante_estudiante: 1, id_estudiante: 1, id_representante: 1, parentesco: 'Madre', es_principal: true },
    { id_representante_estudiante: 2, id_estudiante: 2, id_representante: 2, parentesco: 'Padre', es_principal: true }
  ],
  reportes: [
    {
      id_reporte: 1,
      fecha: '2026-10-10',
      id_estudiante: 1,
      id_representante: 1,
      representante_nombre: 'María Elena Mendoza (Madre)',
      tipo_reporte: 'academico',
      observacion: 'Excelente participación en lectura y comprensión.'
    }
  ]
};

const estadoDocente = {
  idDocenteActivo: 10,
  secciones: [],
  horarios: [],
  estudiantes: [],
  inscripciones: [],
  representantes: [],
  vinculos: [],
  reportes: [],
  idReporteEditando: null,
  modoSimulacion: false
};

function clonarLista(lista) {
  return Array.isArray(lista) ? lista.map((item) => ({ ...item })) : [];
}

// Calcula el siguiente ID autoincremental sin reutilizar IDs eliminados
function generarSiguienteIdAutoincremental(lista, campoId) {
  const maxActual = (Array.isArray(lista) ? lista : []).reduce(
    (max, item) => Math.max(max, Number(item[campoId]) || 0),
    0
  );
  return maxActual + 1;
}

function crearCelda(valor) {
  const td = document.createElement('td');
  td.textContent = valor !== undefined && valor !== null && valor !== '' ? String(valor) : '-';
  return td;
}

function mostrarMensajeDocente(texto, tipo = 'exito') {
  const caja = document.getElementById('mensaje-docente');
  if (!caja) return;
  caja.textContent = texto;
  caja.className = 'mensaje-estado mensaje-estado--visible';
  caja.classList.add(tipo === 'error' ? 'mensaje-estado--error' : 'mensaje-estado--exito');
}

function cambiarPestanaDocente(nombreTab) {
  document.querySelectorAll('.panel-tab').forEach((btn) => {
    btn.classList.toggle('panel-tab--activa', btn.dataset.tab === nombreTab);
  });
  document.querySelectorAll('.panel-seccion').forEach((sec) => {
    sec.classList.toggle('panel-seccion--activa', sec.id === `seccion-${nombreTab}`);
  });
}

function validarAccesoDocente() {
  const etiqueta = document.getElementById('docente-usuario-actual');
  let usuario = null;

  try {
    usuario = typeof obtenerUsuarioActual === 'function' ? obtenerUsuarioActual() : null;
  } catch (_) {
    usuario = null;
  }

  if (!usuario) {
    if (etiqueta) etiqueta.textContent = 'Sesión no iniciada (simulación local — Docente #10).';
    estadoDocente.idDocenteActivo = 10;
    return true;
  }

  const rolRaw = usuario.Nombre_rol || usuario.rol || '';
  const rolNorm = typeof normalizarNombreRol === 'function'
    ? normalizarNombreRol(rolRaw)
    : String(rolRaw).toLowerCase();

  if (rolNorm && rolNorm !== APP_CONFIG.ROLES.DOCENTE && typeof obtenerRutaPorRol === 'function') {
    window.location.href = obtenerRutaPorRol(rolRaw);
    return false;
  }

  estadoDocente.idDocenteActivo = Number(usuario.id_docente) || 10;
  if (etiqueta) {
    const nombre = usuario.nombre_usuario || usuario.correo || 'Docente';
    etiqueta.textContent = `Sesión activa: ${nombre} (id_docente: ${estadoDocente.idDocenteActivo})`;
  }
  return true;
}

async function pedirApiDocente(ruta, opciones = {}) {
  const token = typeof AUTH_STORAGE_KEYS !== 'undefined'
    ? localStorage.getItem(AUTH_STORAGE_KEYS.token)
    : null;
  const headers = { 'Content-Type': 'application/json', ...(opciones.headers || {}) };
  if (token) headers.Authorization = `Bearer ${token}`;

  const respuesta = await fetch(construirUrlApi(ruta), { ...opciones, headers });
  let datos = null;
  try { datos = await respuesta.json(); } catch (_) { datos = null; }

  if (!respuesta.ok) {
    throw new Error((datos && (datos.mensaje || datos.error)) || `Error HTTP ${respuesta.status}`);
  }
  return datos;
}

function extraerArreglo(respuesta, clave) {
  if (Array.isArray(respuesta)) return respuesta;
  if (respuesta && clave && Array.isArray(respuesta[clave])) return respuesta[clave];
  if (respuesta && Array.isArray(respuesta.datos)) return respuesta.datos;
  return null;
}

async function cargarDatosDocente() {
  const ep = API_CONFIG.endpoints;
  const peticiones = await Promise.allSettled([
    pedirApiDocente(ep.secciones),
    pedirApiDocente(ep.horarios),
    pedirApiDocente(ep.estudiantes),
    pedirApiDocente(ep.inscripciones),
    pedirApiDocente(ep.representantes)
  ]);

  const fallos = peticiones.filter((p) => p.status === 'rejected').length;
  const resolver = (idx, clave, respaldo) =>
    peticiones[idx].status === 'fulfilled'
      ? extraerArreglo(peticiones[idx].value, clave) || clonarLista(respaldo)
      : clonarLista(respaldo);

  const todasSecciones = resolver(0, 'secciones', DATOS_RESPALDO_DOCENTE.secciones);
  const todosHorarios = resolver(1, 'horarios', DATOS_RESPALDO_DOCENTE.horarios);
  const todosEstudiantes = resolver(2, 'estudiantes', DATOS_RESPALDO_DOCENTE.estudiantes);
  const todasInscripciones = resolver(3, 'inscripciones', DATOS_RESPALDO_DOCENTE.inscripciones);

  estadoDocente.secciones = todasSecciones.filter(
    (s) => Number(s.id_docente) === Number(estadoDocente.idDocenteActivo)
  );
  estadoDocente.horarios = todosHorarios.filter(
    (h) => Number(h.id_docente) === Number(estadoDocente.idDocenteActivo)
  );

  const idsSeccionDocente = new Set(estadoDocente.secciones.map((s) => Number(s.id_seccion)));
  estadoDocente.inscripciones = todasInscripciones.filter(
    (i) => idsSeccionDocente.has(Number(i.id_seccion))
  );

  const mapaSeccionPorEstudiante = new Map();
  estadoDocente.inscripciones.forEach((ins) => {
    mapaSeccionPorEstudiante.set(Number(ins.id_estudiante), Number(ins.id_seccion));
  });

  estadoDocente.estudiantes = todosEstudiantes
    .filter((est) => mapaSeccionPorEstudiante.has(Number(est.id_estudiante)))
    .map((est) => ({
      ...est,
      id_seccion: mapaSeccionPorEstudiante.get(Number(est.id_estudiante))
    }));

  estadoDocente.representantes = clonarLista(DATOS_RESPALDO_DOCENTE.representantes);
  estadoDocente.vinculos = clonarLista(DATOS_RESPALDO_DOCENTE.vinculos);

  if (!estadoDocente.reportes.length) {
    estadoDocente.reportes = clonarLista(DATOS_RESPALDO_DOCENTE.reportes);
  }

  estadoDocente.modoSimulacion = fallos > 0;
  renderizarBloquesHorarioDocente();
  poblarSelectoresDocente();
  renderizarAlumnosDocente();
  sincronizarRepresentanteReporte();
  renderizarReportesDocente();

  if (estadoDocente.modoSimulacion) {
    mostrarMensajeDocente('Mostrando datos de respaldo local mientras se completan las rutas del backend.', 'exito');
  }
}

function parsearMinutosHora(textoHora) {
  const match = String(textoHora || '').match(/(\d{1,2}):(\d{2})/);
  if (!match) return null;
  return Number(match[1]) * 60 + Number(match[2]);
}

// Interpreta cadenas como "Lun-Mie 07:30-09:00" o "Mar-Jue 09:15-10:45"
function parsearBloqueHorario(bloqueTexto) {
  const limpio = String(bloqueTexto || '').trim();
  const partes = limpio.split(/\s+/);
  const diasRaw = (partes[0] || '').toLowerCase();
  const rangoHoras = partes.slice(1).join(' ');

  const mapaCortos = {
    lun: 0, lunes: 0,
    mar: 1, martes: 1,
    mie: 2, mié: 2, miercoles: 2, miércoles: 2,
    jue: 3, jueves: 3,
    vie: 4, viernes: 4
  };

  const diasIndices = new Set();
  const rangoMatch = diasRaw.match(/^([a-záéíóú]+)-([a-záéíóú]+)$/);

  if (rangoMatch && mapaCortos[rangoMatch[1]] !== undefined && mapaCortos[rangoMatch[2]] !== undefined) {
    const inicio = mapaCortos[rangoMatch[1]];
    const fin = mapaCortos[rangoMatch[2]];
    const paso = inicio <= fin ? 1 : -1;
    for (let i = inicio; paso > 0 ? i <= fin : i >= fin; i += paso) {
      diasIndices.add(i);
    }
  } else {
    diasRaw.split(/[,/;-]/).forEach((token) => {
      const clave = token.trim();
      if (mapaCortos[clave] !== undefined) {
        diasIndices.add(mapaCortos[clave]);
      }
    });
  }

  let inicioMin = null;
  let finMin = null;
  const tramos = rangoHoras.split('-').map((t) => t.trim());
  if (tramos.length >= 2) {
    inicioMin = parsearMinutosHora(tramos[0]);
    finMin = parsearMinutosHora(tramos[1]);
  }

  return {
    diasIndices: diasIndices.size ? Array.from(diasIndices) : [0, 1, 2, 3, 4],
    inicioMin,
    finMin
  };
}

function claseCaeEnFranja(parseado, horaFilaTexto) {
  if (parseado.inicioMin === null || parseado.finMin === null) return true;
  const partesFila = String(horaFilaTexto || '').split('-').map((t) => t.trim());
  if (partesFila.length < 2) return true;
  const fInicio = parsearMinutosHora(partesFila[0]);
  const fFin = parsearMinutosHora(partesFila[1]);
  if (fInicio === null || fFin === null) return true;
  return parseado.inicioMin < fFin && parseado.finMin > fInicio;
}

// Renderiza la grilla semanal con columnas #, HORA, LUNES..VIERNES y filas de Recreo
function renderizarBloquesHorarioDocente() {
  const contenedor = document.getElementById('bloques-docente-horarios');
  if (!contenedor) return;
  contenedor.innerHTML = '';

  const tituloSeccion = document.getElementById('titulo-horario-docente');
  if (tituloSeccion) {
    const primeraSec = estadoDocente.secciones[0];
    tituloSeccion.textContent = primeraSec
      ? `Horario de Clases — ${primeraSec.grado} "${primeraSec.letra_seccion}" (${primeraSec.periodo_escolar})`
      : 'Horario de Clases';
  }

  const mapaSeccion = new Map(
    estadoDocente.secciones.map((s) => [Number(s.id_seccion), s])
  );

  const tabla = document.createElement('table');
  tabla.className = 'horario-cuadricula';

  const thead = document.createElement('thead');
  const trHead = document.createElement('tr');

  const thNum = document.createElement('th');
  thNum.textContent = '';
  trHead.appendChild(thNum);

  const thHora = document.createElement('th');
  thHora.textContent = 'HORA';
  trHead.appendChild(thHora);

  DIAS_SEMANA_HORARIO.forEach((dia) => {
    const th = document.createElement('th');
    th.textContent = dia;
    trHead.appendChild(th);
  });

  thead.appendChild(trHead);
  tabla.appendChild(thead);

  const tbody = document.createElement('tbody');

  ESTRUCTURA_FILAS_HORARIO.forEach((fila) => {
    const tr = document.createElement('tr');

    if (fila.tipo === 'recreo') {
      tr.className = 'horario-cuadricula__recreo';
      const tdVacio = document.createElement('td');
      tr.appendChild(tdVacio);

      const tdHora = document.createElement('td');
      tdHora.className = 'horario-cuadricula__hora';
      tdHora.textContent = fila.hora;
      tr.appendChild(tdHora);

      const tdRecreo = document.createElement('td');
      tdRecreo.colSpan = DIAS_SEMANA_HORARIO.length;
      tdRecreo.textContent = fila.etiqueta;
      tr.appendChild(tdRecreo);

      tbody.appendChild(tr);
      return;
    }

    const tdNum = document.createElement('td');
    tdNum.className = 'horario-cuadricula__num';
    tdNum.textContent = fila.bloqueNum;
    tr.appendChild(tdNum);

    const tdHora = document.createElement('td');
    tdHora.className = 'horario-cuadricula__hora';
    tdHora.textContent = fila.hora;
    tr.appendChild(tdHora);

    for (let idxDia = 0; idxDia < DIAS_SEMANA_HORARIO.length; idxDia += 1) {
      const tdDia = document.createElement('td');
      const clasesEnCelda = [];

      estadoDocente.horarios.forEach((hor) => {
        const parsed = parsearBloqueHorario(hor.bloque_horario);
        if (parsed.diasIndices.includes(idxDia) && claseCaeEnFranja(parsed, fila.hora)) {
          const sec = mapaSeccion.get(Number(hor.id_seccion)) || {};
          clasesEnCelda.push({
            grado: hor.grado || sec.grado || '-',
            letra: hor.letra_seccion || sec.letra_seccion || '-',
            aula: hor.aula || '-'
          });
        }
      });

      if (!clasesEnCelda.length) {
        const spanLibre = document.createElement('span');
        spanLibre.className = 'horario-celda-libre';
        spanLibre.textContent = '-';
        tdDia.appendChild(spanLibre);
      } else {
        clasesEnCelda.forEach((cl) => {
          const caja = document.createElement('div');
          caja.className = 'horario-celda-clase';

          const t = document.createElement('span');
          t.className = 'horario-celda-clase__titulo';
          t.textContent = `${cl.grado} "${cl.letra}"`;

          const s = document.createElement('span');
          s.className = 'horario-celda-clase__sub';
          s.textContent = cl.aula;

          caja.appendChild(t);
          caja.appendChild(s);
          tdDia.appendChild(caja);
        });
      }

      tr.appendChild(tdDia);
    }

    tbody.appendChild(tr);
  });

  tabla.appendChild(tbody);
  contenedor.appendChild(tabla);
}

function poblarSelectoresDocente() {
  const filtroSeccion = document.getElementById('filtro-seccion-alumnos');
  if (filtroSeccion) {
    const valorPrevio = filtroSeccion.value;
    filtroSeccion.innerHTML = '<option value="">Todas mis secciones</option>';
    estadoDocente.secciones.forEach((sec) => {
      const opt = document.createElement('option');
      opt.value = sec.id_seccion;
      opt.textContent = `Sección #${sec.id_seccion} — ${sec.grado} "${sec.letra_seccion}"`;
      filtroSeccion.appendChild(opt);
    });
    filtroSeccion.value = valorPrevio;
  }

  const selectEstReporte = document.getElementById('reporte_id_estudiante');
  if (selectEstReporte) {
    const valorPrevio = selectEstReporte.value;
    selectEstReporte.innerHTML = '<option value="">Seleccione estudiante...</option>';
    estadoDocente.estudiantes.forEach((est) => {
      const opt = document.createElement('option');
      opt.value = est.id_estudiante;
      opt.textContent = `#${est.id_estudiante} — ${est.nombres} ${est.apellidos} (${est.cedula_escolar})`;
      selectEstReporte.appendChild(opt);
    });
    if (valorPrevio) selectEstReporte.value = valorPrevio;
  }
}

function renderizarAlumnosDocente() {
  const tbody = document.getElementById('tabla-docente-alumnos');
  if (!tbody) return;
  tbody.innerHTML = '';

  const seccionElegida = document.getElementById('filtro-seccion-alumnos')?.value || '';
  const listaFiltrada = seccionElegida
    ? estadoDocente.estudiantes.filter((e) => Number(e.id_seccion) === Number(seccionElegida))
    : estadoDocente.estudiantes;

  listaFiltrada.forEach((est) => {
    const tr = document.createElement('tr');
    ['id_estudiante', 'cedula_escolar', 'nombres', 'apellidos', 'id_seccion', 'estado']
      .forEach((campo) => tr.appendChild(crearCelda(est[campo])));
    tbody.appendChild(tr);
  });
}

function obtenerRepresentantePrincipal(idEstudiante) {
  const vinculo = estadoDocente.vinculos.find(
    (v) => Number(v.id_estudiante) === Number(idEstudiante) && Boolean(v.es_principal)
  ) || estadoDocente.vinculos.find(
    (v) => Number(v.id_estudiante) === Number(idEstudiante)
  );

  if (!vinculo) return null;
  const rep = estadoDocente.representantes.find(
    (r) => Number(r.id_representante) === Number(vinculo.id_representante)
  );
  if (!rep) return null;

  return {
    id_representante: rep.id_representante,
    texto: `${rep.Nombres} ${rep.Apellidos} (${vinculo.parentesco || 'Representante'})`
  };
}

function sincronizarRepresentanteReporte() {
  const selectEst = document.getElementById('reporte_id_estudiante');
  const inputRep = document.getElementById('reporte_representante');
  if (!selectEst || !inputRep) return;

  const infoRep = obtenerRepresentantePrincipal(selectEst.value);
  inputRep.value = infoRep ? infoRep.texto : 'Sin representante vinculado en respaldo';
}

function prepararEdicionReporte(idReporte) {
  const reporte = estadoDocente.reportes.find((r) => Number(r.id_reporte) === Number(idReporte));
  if (!reporte) return;

  estadoDocente.idReporteEditando = Number(reporte.id_reporte);

  const selectEst = document.getElementById('reporte_id_estudiante');
  const selectTipo = document.getElementById('reporte_tipo');
  const txtObs = document.getElementById('reporte_observacion');
  const tituloForm = document.getElementById('titulo-form-reporte');
  const btnGuardar = document.getElementById('btn-guardar-reporte');
  const btnCancelar = document.getElementById('btn-cancelar-edicion-reporte');

  if (selectEst) selectEst.value = String(reporte.id_estudiante);
  sincronizarRepresentanteReporte();
  if (selectTipo) selectTipo.value = reporte.tipo_reporte;
  if (txtObs) {
    txtObs.value = reporte.observacion;
    txtObs.focus();
  }
  if (tituloForm) tituloForm.textContent = `Editando Reporte #${reporte.id_reporte}`;
  if (btnGuardar) btnGuardar.textContent = 'Actualizar reporte';
  if (btnCancelar) btnCancelar.style.display = 'inline-block';

  cambiarPestanaDocente('reportes');
  mostrarMensajeDocente(`Editando reporte #${reporte.id_reporte}. Modifica los campos y pulsa "Actualizar reporte".`, 'exito');
}

function cancelarEdicionReporte() {
  estadoDocente.idReporteEditando = null;
  const tituloForm = document.getElementById('titulo-form-reporte');
  const btnGuardar = document.getElementById('btn-guardar-reporte');
  const btnCancelar = document.getElementById('btn-cancelar-edicion-reporte');
  const txtObs = document.getElementById('reporte_observacion');

  if (tituloForm) tituloForm.textContent = 'Enviar Reporte al Representante';
  if (btnGuardar) btnGuardar.textContent = 'Guardar reporte';
  if (btnCancelar) btnCancelar.style.display = 'none';
  if (txtObs) txtObs.value = '';
}

function eliminarReportePadre(idReporte) {
  const indice = estadoDocente.reportes.findIndex((r) => Number(r.id_reporte) === Number(idReporte));
  if (indice === -1) return;

  estadoDocente.reportes.splice(indice, 1);
  if (Number(estadoDocente.idReporteEditando) === Number(idReporte)) {
    cancelarEdicionReporte();
  }
  renderizarReportesDocente();
  mostrarMensajeDocente(`Reporte #${idReporte} eliminado.`, 'exito');
}

function registrarReportePadre(evento) {
  evento.preventDefault();
  const idEstudiante = Number(document.getElementById('reporte_id_estudiante').value);
  const tipoReporte = document.getElementById('reporte_tipo').value;
  const observacion = document.getElementById('reporte_observacion').value.trim();

  if (!idEstudiante || !tipoReporte || !observacion) {
    mostrarMensajeDocente('Selecciona un estudiante y escribe la observación para el representante.', 'error');
    return;
  }

  const infoRep = obtenerRepresentantePrincipal(idEstudiante);

  if (estadoDocente.idReporteEditando !== null) {
    const existente = estadoDocente.reportes.find(
      (r) => Number(r.id_reporte) === Number(estadoDocente.idReporteEditando)
    );
    if (existente) {
      existente.id_estudiante = idEstudiante;
      existente.id_representante = infoRep ? infoRep.id_representante : null;
      existente.representante_nombre = infoRep ? infoRep.texto : 'Representante por asignar';
      existente.tipo_reporte = tipoReporte;
      existente.observacion = observacion;
      existente.fecha_actualizacion = new Date().toISOString().slice(0, 10);

      const idEditado = existente.id_reporte;
      cancelarEdicionReporte();
      renderizarReportesDocente();
      mostrarMensajeDocente(`Reporte #${idEditado} actualizado correctamente.`, 'exito');
      return;
    }
  }

  const nuevoReporte = {
    id_reporte: generarSiguienteIdAutoincremental(estadoDocente.reportes, 'id_reporte'),
    fecha: new Date().toISOString().slice(0, 10),
    id_estudiante: idEstudiante,
    id_representante: infoRep ? infoRep.id_representante : null,
    representante_nombre: infoRep ? infoRep.texto : 'Representante por asignar',
    tipo_reporte: tipoReporte,
    observacion
  };

  estadoDocente.reportes.unshift(nuevoReporte);
  renderizarReportesDocente();
  document.getElementById('reporte_observacion').value = '';
  mostrarMensajeDocente('Reporte registrado para el representante.', 'exito');
}

function renderizarReportesDocente() {
  const tbody = document.getElementById('tabla-docente-reportes');
  if (!tbody) return;
  tbody.innerHTML = '';

  estadoDocente.reportes.forEach((rep) => {
    const tr = document.createElement('tr');
    tr.appendChild(crearCelda(rep.fecha));
    tr.appendChild(crearCelda(rep.id_estudiante));
    tr.appendChild(crearCelda(rep.representante_nombre));
    tr.appendChild(crearCelda(rep.tipo_reporte));
    tr.appendChild(crearCelda(rep.observacion));

    const tdAcciones = document.createElement('td');
    const btnEditar = document.createElement('button');
    btnEditar.type = 'button';
    btnEditar.className = 'btn-secundario';
    btnEditar.textContent = 'Editar';
    btnEditar.addEventListener('click', () => prepararEdicionReporte(rep.id_reporte));

    const btnEliminar = document.createElement('button');
    btnEliminar.type = 'button';
    btnEliminar.className = 'btn-secundario';
    btnEliminar.textContent = 'Eliminar';
    btnEliminar.addEventListener('click', () => eliminarReportePadre(rep.id_reporte));

    tdAcciones.appendChild(btnEditar);
    tdAcciones.appendChild(btnEliminar);
    tr.appendChild(tdAcciones);
    tbody.appendChild(tr);
  });
}

function inicializarPanelDocente() {
  if (!validarAccesoDocente()) return;

  cancelarEdicionReporte();

  document.querySelectorAll('.panel-tab').forEach((btn) => {
    btn.addEventListener('click', () => cambiarPestanaDocente(btn.dataset.tab));
  });

  const btnCerrar = document.getElementById('btn-cerrar-sesion');
  if (btnCerrar && typeof cerrarSesion === 'function') {
    btnCerrar.addEventListener('click', cerrarSesion);
  }

  const btnRecargar = document.getElementById('btn-recargar-docente');
  if (btnRecargar) {
    btnRecargar.addEventListener('click', cargarDatosDocente);
  }

  document.getElementById('filtro-seccion-alumnos')?.addEventListener('change', renderizarAlumnosDocente);
  document.getElementById('reporte_id_estudiante')?.addEventListener('change', sincronizarRepresentanteReporte);
  document.getElementById('form-reporte-padre')?.addEventListener('submit', registrarReportePadre);
  document.getElementById('btn-cancelar-edicion-reporte')?.addEventListener('click', cancelarEdicionReporte);

  cargarDatosDocente();
}

document.addEventListener('DOMContentLoaded', inicializarPanelDocente);