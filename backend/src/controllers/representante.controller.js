const { supabase } = require('../config/supabase');

async function obtenerResumenRepresentante(req, res) {
  if (!supabase) {
    return res.status(503).json({ mensaje: 'La base de datos no está configurada.' });
  }

  try {
    const { data: representante } = await supabase
      .from('Representantes')
      .select('id_representante, cedula, Nombres, Apellidos, telefono, correo')
      .eq('id_usuario', req.usuario.id_usuario)
      .maybeSingle();

    if (!representante) {
      return res.json({
        representante: null,
        estudiantes: [],
        inscripciones: [],
        calificaciones: [],
        reportes: []
      });
    }

    const { data: vinculos } = await supabase
      .from('Estudiante-representante')
      .select('id_representante_estudiante, id_estudiante, parentesco, es_principal, Estudiantes(*)')
      .eq('id_representante', representante.id_representante);

    const idsEstudiantes = (vinculos || []).map((v) => v.id_estudiante).filter(Boolean);

    if (!idsEstudiantes.length) {
      return res.json({
        representante,
        estudiantes: [],
        inscripciones: [],
        calificaciones: [],
        reportes: []
      });
    }

    const [inscripciones, calificaciones, reportes] = await Promise.all([
      supabase.from('Inscripciones').select('*').in('id_estudiante', idsEstudiantes),
      supabase.from('Calificaciones').select('*').in('id_estudiante', idsEstudiantes),
      supabase.from('Reportes').select('*').in('id_estudiante', idsEstudiantes).order('fecha_creacion', { ascending: false })
    ]);

    return res.json({
      representante,
      estudiantes: vinculos || [],
      inscripciones: inscripciones.data || [],
      calificaciones: calificaciones.data || [],
      reportes: reportes.data || []
    });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo consultar la información del representante.' });
  }
}

module.exports = { obtenerResumenRepresentante };
