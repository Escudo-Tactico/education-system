const { supabase } = require('../config/supabase');

function asegurarDb(res) {
  if (!supabase) {
    res.status(503).json({ mensaje: 'La base de datos no está configurada.' });
    return false;
  }
  return true;
}

async function listarHorariosDocente(req, res) {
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
    return res.status(500).json({ mensaje: 'No se pudieron consultar las secciones y horarios.' });
  }
}

async function listarCalificaciones(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Calificaciones')
      .select('id_calificacion, id_estudiante, id_asignatura, calificacion, actividad, observacion, fecha_registro, id_usuario_registro')
      .order('id_calificacion', { ascending: false });
    if (error) throw error;
    return res.json({ calificaciones: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar las calificaciones.' });
  }
}

async function registrarCalificacion(req, res) {
  if (!asegurarDb(res)) return;
  const { id_estudiante, id_asignatura, calificacion, actividad, observacion } = req.body || {};
  if (!id_estudiante || !id_asignatura || calificacion === undefined || !actividad) {
    return res.status(400).json({ mensaje: 'Estudiante, asignatura, actividad y calificación son obligatorios.' });
  }
  try {
    const { data, error } = await supabase
      .from('Calificaciones')
      .insert([{
        id_estudiante,
        id_asignatura,
        calificacion,
        actividad,
        observacion: observacion || '',
        fecha_registro: new Date().toISOString(),
        id_usuario_registro: req.usuario.id_usuario
      }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Calificación registrada correctamente.', calificacion: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo registrar la calificación.' });
  }
}

async function solicitarModificacionNota(req, res) {
  if (!asegurarDb(res)) return;
  const { id_calificacion, nota_anterior, nota_nueva, motivo } = req.body || {};
  if (!id_calificacion || nota_nueva === undefined || !motivo) {
    return res.status(400).json({ mensaje: 'Calificación, nota nueva y motivo son obligatorios.' });
  }
  try {
    const { data, error } = await supabase
      .from('Solicitudes_modificacion')
      .insert([{
        id_calificacion,
        id_usuario_solicitante: req.usuario.id_usuario,
        id_usuario_autorizador: null,
        nota_anterior: nota_anterior ?? null,
        nota_nueva,
        motivo,
        estado: 'pendiente'
      }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Solicitud enviada a Dirección para su revisión.', solicitud: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo enviar la solicitud de modificación.' });
  }
}

async function crearReporteDocente(req, res) {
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
        tipo_reporte: tipo_reporte || 'academico',
        comentario,
        fecha_creacion: new Date().toISOString()
      }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Reporte enviado correctamente.', reporte: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo crear el reporte.' });
  }
}

module.exports = {
  listarHorariosDocente,
  listarCalificaciones,
  registrarCalificacion,
  solicitarModificacionNota,
  crearReporteDocente
};
