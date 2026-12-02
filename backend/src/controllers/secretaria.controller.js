const { supabase } = require('../config/supabase');

function asegurarDb(res) {
  if (!supabase) {
    res.status(503).json({ mensaje: 'La base de datos no está configurada.' });
    return false;
  }
  return true;
}

async function listarEstudiantes(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Estudiantes')
      .select('id_estudiante, cedula_escolar, nombres, apellidos, fecha_nacimiento, sexo, direccion, estado')
      .order('id_estudiante', { ascending: false });
    if (error) throw error;
    return res.json({ estudiantes: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar los estudiantes.' });
  }
}

async function registrarEstudiante(req, res) {
  if (!asegurarDb(res)) return;
  const { cedula_escolar, nombres, apellidos, fecha_nacimiento, sexo, direccion, estado } = req.body || {};
  if (!cedula_escolar || !nombres || !apellidos || !fecha_nacimiento) {
    return res.status(400).json({ mensaje: 'Cédula escolar, nombres, apellidos y fecha de nacimiento son obligatorios.' });
  }
  try {
    const { data, error } = await supabase
      .from('Estudiantes')
      .insert([{ cedula_escolar, nombres, apellidos, fecha_nacimiento, sexo, direccion, estado: estado || 'activo' }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Estudiante registrado correctamente.', estudiante: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo registrar al estudiante.' });
  }
}

async function listarSecciones(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Secciones')
      .select('id_seccion, id_grado, nombre_seccion, capacidad, estado')
      .order('id_seccion', { ascending: true });
    if (error) throw error;
    return res.json({ secciones: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar las secciones.' });
  }
}

async function crearSeccion(req, res) {
  if (!asegurarDb(res)) return;
  const { id_grado, nombre_seccion, capacidad, estado } = req.body || {};
  if (!id_grado || !nombre_seccion || !capacidad) {
    return res.status(400).json({ mensaje: 'Grado, nombre de sección y capacidad son obligatorios.' });
  }
  try {
    const { data, error } = await supabase
      .from('Secciones')
      .insert([{ id_grado, nombre_seccion, capacidad: Number(capacidad), estado: estado || 'activo' }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Sección registrada correctamente.', seccion: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo registrar la sección.' });
  }
}

async function listarInscripciones(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Inscripciones')
      .select('id_inscripcion, id_estudiante, id_periodo, id_grado, id_seccion, fecha_inscripcion, estado')
      .order('id_inscripcion', { ascending: false });
    if (error) throw error;
    return res.json({ inscripciones: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar las inscripciones.' });
  }
}

async function registrarInscripcion(req, res) {
  if (!asegurarDb(res)) return;
  const { id_estudiante, id_periodo, id_grado, id_seccion, fecha_inscripcion, estado } = req.body || {};
  if (!id_estudiante || !id_periodo || !id_grado || !id_seccion) {
    return res.status(400).json({ mensaje: 'Selecciona estudiante, período, grado y sección.' });
  }
  try {
    const { data, error } = await supabase
      .from('Inscripciones')
      .insert([{
        id_estudiante,
        id_periodo,
        id_grado,
        id_seccion,
        fecha_inscripcion: fecha_inscripcion || new Date().toISOString().slice(0, 10),
        estado: estado || 'pendiente'
      }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Inscripción registrada correctamente.', inscripcion: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo registrar la inscripción.' });
  }
}

async function listarDocumentos(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Documentos')
      .select('id_documento, nombre_documento, descripcion, obligatorio, estado')
      .order('id_documento', { ascending: true });
    if (error) throw error;
    return res.json({ documentos: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar los documentos.' });
  }
}

async function guardarDocumento(req, res) {
  if (!asegurarDb(res)) return;
  const { nombre_documento, descripcion, obligatorio, estado } = req.body || {};
  if (!nombre_documento) {
    return res.status(400).json({ mensaje: 'El nombre del documento es obligatorio.' });
  }
  try {
    const { data, error } = await supabase
      .from('Documentos')
      .insert([{
        nombre_documento,
        descripcion: descripcion || '',
        obligatorio: Boolean(obligatorio),
        estado: estado || 'activo'
      }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Documento guardado correctamente.', documento: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo guardar el documento.' });
  }
}

async function listarHorarios(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const [secciones, grados, aulas, turnos] = await Promise.all([
      supabase.from('Secciones').select('id_seccion, id_grado, nombre_seccion, capacidad, estado').order('id_seccion', { ascending: true }),
      supabase.from('Grados').select('id_grado, nombre_grado, estado').order('id_grado', { ascending: true }),
      supabase.from('Aula').select('id_aula, nombre_aula, estado').order('id_aula', { ascending: true }),
      supabase.from('Turnos').select('id_turno, nombre_turno, hora_inicio, hora_fin, estado').order('id_turno', { ascending: true })
    ]);
    return res.json({
      secciones: secciones.data || [],
      grados: grados.data || [],
      aulas: aulas.data || [],
      turnos: turnos.data || []
    });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar los horarios.' });
  }
}

async function emitirReporte(req, res) {
  if (!asegurarDb(res)) return;
  const { id_estudiante, id_representante, titulo, tipo_reporte, comentario } = req.body || {};
  if (!id_estudiante || !titulo || !comentario) {
    return res.status(400).json({ mensaje: 'Estudiante, título y comentario son obligatorios.' });
  }
  try {
    const { data, error } = await supabase
      .from('Reportes')
      .insert([{
        id_estudiante,
        id_representante: id_representante || null,
        id_usuario_autor: req.usuario.id_usuario,
        titulo,
        tipo_reporte: tipo_reporte || 'administrativo',
        comentario,
        fecha_creacion: new Date().toISOString()
      }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Reporte emitido correctamente.', reporte: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo emitir el reporte.' });
  }
}

module.exports = {
  listarEstudiantes,
  registrarEstudiante,
  listarSecciones,
  crearSeccion,
  listarInscripciones,
  registrarInscripcion,
  listarDocumentos,
  guardarDocumento,
  listarHorarios,
  emitirReporte
};
