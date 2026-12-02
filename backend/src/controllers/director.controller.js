const { supabase } = require('../config/supabase');

function asegurarDb(res) {
  if (!supabase) {
    res.status(503).json({ mensaje: 'La base de datos no está configurada.' });
    return false;
  }
  return true;
}

async function listarDocentes(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Docentes')
      .select('id_docente, id_usuario, cedula, nombres, apellidos, telefono, correo, direccion, estado')
      .order('apellidos', { ascending: true });
    if (error) throw error;
    return res.json({ docentes: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo consultar la lista de docentes.' });
  }
}

async function crearDocente(req, res) {
  if (!asegurarDb(res)) return;
  const { id_usuario, cedula, nombres, apellidos, telefono, correo, direccion, estado } = req.body || {};
  if (!cedula || !nombres || !apellidos) {
    return res.status(400).json({ mensaje: 'Cédula, nombres y apellidos son obligatorios.' });
  }
  try {
    const { data, error } = await supabase
      .from('Docentes')
      .insert([{ id_usuario: id_usuario || null, cedula, nombres, apellidos, telefono, correo, direccion, estado: estado || 'activo' }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Docente registrado correctamente.', docente: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo registrar al docente.' });
  }
}

async function listarCatalogoAcademico(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const [grados, secciones, asignaturas, aulas, turnos] = await Promise.all([
      supabase.from('Grados').select('*').order('id_grado', { ascending: true }),
      supabase.from('Secciones').select('*').order('id_seccion', { ascending: true }),
      supabase.from('Asignaturas').select('*').order('id_asignatura', { ascending: true }),
      supabase.from('Aula').select('*').order('id_aula', { ascending: true }),
      supabase.from('Turnos').select('*').order('id_turno', { ascending: true })
    ]);
    return res.json({
      grados: grados.data || [],
      secciones: secciones.data || [],
      asignaturas: asignaturas.data || [],
      aulas: aulas.data || [],
      turnos: turnos.data || []
    });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo cargar la estructura académica.' });
  }
}

function crearItemCatalogo(tabla, camposRequeridos, mensajeExito) {
  return async (req, res) => {
    if (!asegurarDb(res)) return;
    for (const campo of camposRequeridos) {
      if (!req.body?.[campo]) {
        return res.status(400).json({ mensaje: `El campo ${campo} es obligatorio.` });
      }
    }
    try {
      const { data, error } = await supabase.from(tabla).insert([req.body]).select().single();
      if (error) throw error;
      return res.status(201).json({ mensaje: mensajeExito, registro: data });
    } catch (_) {
      return res.status(400).json({ mensaje: `No se pudo guardar el registro en ${tabla}.` });
    }
  };
}

async function listarSolicitudesModificacion(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Solicitudes_modificacion')
      .select('id_solicitud, id_calificacion, id_usuario_solicitante, id_usuario_autorizador, nota_anterior, nota_nueva, motivo, estado')
      .order('id_solicitud', { ascending: false });
    if (error) throw error;
    return res.json({ solicitudes: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar las solicitudes de modificación.' });
  }
}

async function resolverSolicitudModificacion(req, res) {
  if (!asegurarDb(res)) return;
  const { id } = req.params;
  const { estado } = req.body || {};
  if (!['aprobada', 'rechazada'].includes(String(estado || '').toLowerCase())) {
    return res.status(400).json({ mensaje: 'El estado debe ser aprobada o rechazada.' });
  }

  try {
    const estadoFinal = estado.toLowerCase();
    const { data: solicitud, error } = await supabase
      .from('Solicitudes_modificacion')
      .update({ estado: estadoFinal, id_usuario_autorizador: req.usuario.id_usuario })
      .eq('id_solicitud', id)
      .select()
      .single();

    if (error) throw error;

    if (estadoFinal === 'aprobada' && solicitud?.id_calificacion) {
      await supabase
        .from('Calificaciones')
        .update({ calificacion: solicitud.nota_nueva })
        .eq('id_calificacion', solicitud.id_calificacion);
    }

    return res.json({ mensaje: `Solicitud ${estadoFinal} correctamente.`, solicitud });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo procesar la solicitud de modificación.' });
  }
}

module.exports = {
  listarDocentes,
  crearDocente,
  listarCatalogoAcademico,
  crearGrado: crearItemCatalogo('Grados', ['nombre_grado'], 'Grado creado correctamente.'),
  crearAsignatura: crearItemCatalogo('Asignaturas', ['nombre_asignatura'], 'Asignatura creada correctamente.'),
  crearAula: crearItemCatalogo('Aula', ['nombre_aula'], 'Aula registrada correctamente.'),
  crearTurno: crearItemCatalogo('Turnos', ['nombre_turno', 'hora_inicio', 'hora_fin'], 'Turno registrado correctamente.'),
  listarSolicitudesModificacion,
  resolverSolicitudModificacion
};
