const bcrypt = require('bcryptjs');
const jwt = require('jsonwebtoken');
const { supabase } = require('../config/supabase');
const { registrarBitacora } = require('../middlewares/bitacora.middleware');

function verificarSupabase(res) {
  if (!supabase) {
    res.status(503).json({ mensaje: 'La base de datos no está configurada en el servidor.' });
    return false;
  }
  return true;
}

async function login(req, res) {
  if (!verificarSupabase(res)) return;

  const { correo, password } = req.body || {};
  if (!correo || !password) {
    return res.status(400).json({ mensaje: 'Ingresa tu correo o usuario y tu contraseña.' });
  }

  try {
    const identificador = String(correo).trim();
    const { data: usuario, error } = await supabase
      .from('Usuarios')
      .select('id_usuario, id_rol, nombre_usuario, correo, contraseña, estado, Roles(Id_Rol, Nombre_rol)')
      .or(`correo.eq.${identificador},nombre_usuario.eq.${identificador}`)
      .maybeSingle();

    if (error) throw error;
    if (!usuario) {
      return res.status(401).json({ mensaje: 'Correo o contraseña incorrectos. Inténtalo nuevamente.' });
    }

    if (usuario.estado && String(usuario.estado).toLowerCase() !== 'activo') {
      return res.status(403).json({ mensaje: 'Tu cuenta se encuentra inactiva. Contacta con Dirección o Superadministrador.' });
    }

    const hashGuardado = usuario['contraseña'] || '';
    const coincide = hashGuardado.startsWith('$2')
      ? await bcrypt.compare(password, hashGuardado)
      : password === hashGuardado;

    if (!coincide) {
      return res.status(401).json({ mensaje: 'Correo o contraseña incorrectos. Inténtalo nuevamente.' });
    }

    const nombreRol = usuario.Roles?.Nombre_rol || 'Representante';
    const payload = {
      id_usuario: usuario.id_usuario,
      id_rol: usuario.id_rol,
      nombre_usuario: usuario.nombre_usuario,
      correo: usuario.correo,
      Nombre_rol: nombreRol
    };

    const token = jwt.sign(payload, process.env.JWT_SECRET || 'clave_temporal_desarrollo', {
      expiresIn: '8h'
    });

    await registrarBitacora({
      id_usuario: usuario.id_usuario,
      accion_grado: 'INICIO_SESION',
      descripcion: `Inicio de sesión (${nombreRol})`
    });

    return res.json({
      mensaje: 'Inicio de sesión exitoso.',
      token,
      usuario: payload
    });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo iniciar sesión en este momento.' });
  }
}

async function registrarRepresentantePublico(req, res) {
  if (!verificarSupabase(res)) return;

  const { nombre_usuario, correo, password, cedula, Nombres, Apellidos, telefono, direccion } = req.body || {};
  if (!nombre_usuario || !correo || !password || !cedula || !Nombres || !Apellidos) {
    return res.status(400).json({ mensaje: 'Completa todos los campos obligatorios para el registro.' });
  }

  try {
    const { data: rolRep } = await supabase
      .from('Roles')
      .select('Id_Rol, Nombre_rol')
      .ilike('Nombre_rol', '%representante%')
      .maybeSingle();

    if (!rolRep) {
      return res.status(400).json({ mensaje: 'El rol de Representante no está configurado en la tabla Roles.' });
    }

    const hash = await bcrypt.hash(password, 10);
    const { data: usuarioCreado, error: errorUsuario } = await supabase
      .from('Usuarios')
      .insert([{
        id_rol: rolRep.Id_Rol,
        nombre_usuario: String(nombre_usuario).trim(),
        correo: String(correo).trim(),
        contraseña: hash,
        estado: 'activo',
        fecha_creacion: new Date().toISOString()
      }])
      .select('id_usuario, nombre_usuario, correo, id_rol, estado')
      .single();

    if (errorUsuario) throw errorUsuario;

    const { error: errorRep } = await supabase.from('Representantes').insert([{
      id_usuario: usuarioCreado.id_usuario,
      cedula: String(cedula).trim(),
      Nombres: String(Nombres).trim(),
      Apellidos: String(Apellidos).trim(),
      telefono: telefono || '',
      correo: String(correo).trim(),
      direccion: direccion || ''
    }]);

    if (errorRep) throw errorRep;

    return res.status(201).json({
      mensaje: 'Cuenta de representante registrada correctamente. Ya puedes iniciar sesión.',
      usuario: usuarioCreado
    });
  } catch (_) {
    return res.status(400).json({ mensaje: 'No se pudo completar el registro. Verifica si el correo o usuario ya existen.' });
  }
}

async function recuperarPassword(req, res) {
  if (!verificarSupabase(res)) return;

  const { correo } = req.body || {};
  const correoLimpio = String(correo || '').trim();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correoLimpio)) {
    return res.status(400).json({ mensaje: 'Por favor, ingresa un correo electrónico válido.' });
  }

  try {
    const { data: usuario } = await supabase
      .from('Usuarios')
      .select('id_usuario, correo')
      .eq('correo', correoLimpio)
      .maybeSingle();

    if (!usuario) {
      return res.status(404).json({ mensaje: 'No existe ninguna cuenta afiliada a ese correo electrónico.' });
    }

    await registrarBitacora({
      id_usuario: usuario.id_usuario,
      accion_grado: 'RECUPERAR_PASSWORD',
      descripcion: `Solicitud de recuperación de contraseña para ${correoLimpio}`
    });

    return res.json({
      mensaje: 'Se ha enviado un mensaje de recuperación a tu correo afiliado. Revisa tu bandeja de entrada.'
    });
  } catch (_) {
    return res.status(500).json({ mensaje: 'No se pudo procesar la solicitud de recuperación.' });
  }
}

module.exports = { login, registrarRepresentantePublico, recuperarPassword };
