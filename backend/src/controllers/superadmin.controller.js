const bcrypt = require('bcryptjs');
const { supabase } = require('../config/supabase');

function asegurarDb(res) {
  if (!supabase) {
    res.status(503).json({ mensaje: 'La base de datos no está configurada.' });
    return false;
  }
  return true;
}

async function listarUsuarios(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Usuarios')
      .select('id_usuario, id_rol, nombre_usuario, correo, estado, fecha_creacion, Roles(Id_Rol, Nombre_rol)')
      .order('id_usuario', { ascending: false });
    if (error) throw error;
    return res.json({ usuarios: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar los usuarios.' });
  }
}

async function crearUsuario(req, res) {
  if (!asegurarDb(res)) return;
  const { id_rol, nombre_usuario, correo, contraseña, password, estado } = req.body || {};
  const clave = contraseña || password;
  if (!id_rol || !nombre_usuario || !correo || !clave) {
    return res.status(400).json({ mensaje: 'Completa rol, nombre de usuario, correo y contraseña.' });
  }
  try {
    const hash = await bcrypt.hash(clave, 10);
    const { data, error } = await supabase
      .from('Usuarios')
      .insert([{
        id_rol,
        nombre_usuario: String(nombre_usuario).trim(),
        correo: String(correo).trim(),
        contraseña: hash,
        estado: estado || 'activo',
        fecha_creacion: new Date().toISOString()
      }])
      .select('id_usuario, id_rol, nombre_usuario, correo, estado, fecha_creacion')
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Usuario registrado correctamente.', usuario: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo registrar el usuario.' });
  }
}

async function actualizarUsuario(req, res) {
  if (!asegurarDb(res)) return;
  const { id } = req.params;
  const { id_rol, nombre_usuario, correo, estado } = req.body || {};
  try {
    const { data, error } = await supabase
      .from('Usuarios')
      .update({ id_rol, nombre_usuario, correo, estado })
      .eq('id_usuario', id)
      .select('id_usuario, id_rol, nombre_usuario, correo, estado')
      .single();
    if (error) throw error;
    return res.json({ mensaje: 'Usuario actualizado correctamente.', usuario: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo actualizar el usuario.' });
  }
}

async function listarRoles(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Roles')
      .select('Id_Rol, Nombre_rol, Descripcion')
      .order('Id_Rol', { ascending: true });
    if (error) throw error;
    return res.json({ roles: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar los roles.' });
  }
}

async function crearRol(req, res) {
  if (!asegurarDb(res)) return;
  const { Nombre_rol, Descripcion } = req.body || {};
  if (!Nombre_rol) return res.status(400).json({ mensaje: 'El nombre del rol es obligatorio.' });
  try {
    const { data, error } = await supabase
      .from('Roles')
      .insert([{ Nombre_rol, Descripcion: Descripcion || '' }])
      .select('Id_Rol, Nombre_rol, Descripcion')
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Rol creado correctamente.', rol: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo crear el rol.' });
  }
}

async function listarPeriodos(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Periodo academicos')
      .select('id_periodo, nombre_periodo, fecha_inicio, fecha_fin, estado')
      .order('id_periodo', { ascending: false });
    if (error) throw error;
    return res.json({ periodos: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudieron consultar los períodos académicos.' });
  }
}

async function crearPeriodo(req, res) {
  if (!asegurarDb(res)) return;
  const { nombre_periodo, fecha_inicio, fecha_fin, estado } = req.body || {};
  if (!nombre_periodo || !fecha_inicio || !fecha_fin) {
    return res.status(400).json({ mensaje: 'Completa nombre, fecha de inicio y fecha de fin del período.' });
  }
  try {
    const { data, error } = await supabase
      .from('Periodo academicos')
      .insert([{ nombre_periodo, fecha_inicio, fecha_fin, estado: estado || 'activo' }])
      .select()
      .single();
    if (error) throw error;
    return res.status(201).json({ mensaje: 'Período académico guardado.', periodo: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo guardar el período académico.' });
  }
}

async function guardarFotoGaleria(req, res) {
  if (!asegurarDb(res)) return;
  const { id_foto, titulo, descripcion, ruta_imagen, estado } = req.body || {};
  if (!titulo || !ruta_imagen) {
    return res.status(400).json({ mensaje: 'El título y la URL de imagen son obligatorios.' });
  }
  try {
    const registro = {
      id_usuario: req.usuario.id_usuario,
      titulo,
      descripcion: descripcion || '',
      ruta_imagen,
      fecha_publicacion: new Date().toISOString(),
      estado: estado || 'activo'
    };

    const consulta = id_foto
      ? supabase.from('Galeria').update(registro).eq('id_foto', id_foto).select().single()
      : supabase.from('Galeria').insert([registro]).select().single();

    const { data, error } = await consulta;
    if (error) throw error;
    return res.status(id_foto ? 200 : 201).json({ mensaje: 'Imagen de galería guardada.', foto: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo guardar la imagen en Galeria.' });
  }
}

async function guardarInformacionInstitucional(req, res) {
  if (!asegurarDb(res)) return;
  const { id_informacion, mision, vision, objetivos, descripcion } = req.body || {};
  if (!mision || !vision) {
    return res.status(400).json({ mensaje: 'La misión y visión son obligatorias.' });
  }
  try {
    const registro = {
      id_usuario: req.usuario.id_usuario,
      mision,
      vision,
      objetivos: objetivos || '',
      descripcion: descripcion || '',
      fecha_actualizacion: new Date().toISOString()
    };

    const consulta = id_informacion
      ? supabase.from('Inftomacion institucional').update(registro).eq('id_informacion', id_informacion).select().single()
      : supabase.from('Inftomacion institucional').insert([registro]).select().single();

    const { data, error } = await consulta;
    if (error) throw error;
    return res.json({ mensaje: 'Información institucional actualizada.', informacion: data });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo actualizar la información institucional.' });
  }
}

async function consultarBitacora(req, res) {
  if (!asegurarDb(res)) return;
  try {
    const { data, error } = await supabase
      .from('Bitacora')
      .select('id_bitacora, in_usuario, accion_grado, descripcion, motivo, fecha_hora')
      .order('fecha_hora', { ascending: false })
      .limit(200);
    if (error) throw error;
    return res.json({ bitacora: data || [] });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo consultar la bitácora.' });
  }
}

module.exports = {
  listarUsuarios,
  crearUsuario,
  actualizarUsuario,
  listarRoles,
  crearRol,
  listarPeriodos,
  crearPeriodo,
  guardarFotoGaleria,
  guardarInformacionInstitucional,
  consultarBitacora
};
