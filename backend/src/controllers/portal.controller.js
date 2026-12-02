const { supabase } = require('../config/supabase');

async function obtenerGaleriaPublica(req, res) {
  if (!supabase) return res.json({ fotos: [] });

  try {
    const { data, error } = await supabase
      .from('Galeria')
      .select('id_foto, titulo, descripcion, ruta_imagen, fecha_publicacion, estado')
      .eq('estado', 'activo')
      .order('id_foto', { ascending: true })
      .limit(5);

    if (error) throw error;
    return res.json({ fotos: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo cargar la galería institucional.' });
  }
}

async function obtenerInformacionPublica(req, res) {
  if (!supabase) return res.json({ informacion: null });

  try {
    const { data, error } = await supabase
      .from('Inftomacion institucional')
      .select('id_informacion, mision, vision, objetivos, descripcion, fecha_actualizacion')
      .order('id_informacion', { ascending: false })
      .limit(1)
      .maybeSingle();

    if (error) throw error;
    return res.json({ informacion: data || null });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo cargar la información institucional.' });
  }
}

// Exposición estrictamente pública: sin cedula, telefono, correo ni direccion
async function obtenerDocentesPublicos(req, res) {
  if (!supabase) return res.json({ docentes: [] });

  try {
    const { data, error } = await supabase
      .from('Docentes')
      .select('id_docente, nombres, apellidos, estado')
      .eq('estado', 'activo')
      .order('apellidos', { ascending: true });

    if (error) throw error;
    return res.json({ docentes: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo cargar el equipo docente.' });
  }
}

module.exports = {
  obtenerGaleriaPublica,
  obtenerInformacionPublica,
  obtenerDocentesPublicos
};
