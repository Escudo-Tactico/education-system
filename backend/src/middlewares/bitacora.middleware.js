const { supabase } = require('../config/supabase');

async function registrarBitacora({ id_usuario, accion_grado, descripcion, motivo = '' }) {
  if (!supabase || !id_usuario) return;

  try {
    // La columna en Supabase se llama in_usuario según el esquema acordado
    await supabase.from('Bitacora').insert([
      {
        in_usuario: id_usuario,
        accion_grado,
        descripcion,
        motivo,
        fecha_hora: new Date().toISOString()
      }
    ]);
  } catch (error) {
    console.error('Error al registrar en Bitacora:', error.message);
  }
}

function auditarAccion(accion_grado, construirDescripcion) {
  return (req, res, next) => {
    res.on('finish', () => {
      if (res.statusCode >= 200 && res.statusCode < 300 && req.usuario?.id_usuario) {
        const descripcion = typeof construirDescripcion === 'function'
          ? construirDescripcion(req)
          : `${req.method} ${req.originalUrl}`;
        registrarBitacora({
          id_usuario: req.usuario.id_usuario,
          accion_grado,
          descripcion,
          motivo: (req.body && req.body.motivo) || ''
        });
      }
    });
    next();
  };
}

module.exports = { registrarBitacora, auditarAccion };
