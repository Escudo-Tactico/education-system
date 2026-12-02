const jwt = require('jsonwebtoken');

function normalizarRol(rol) {
  return String(rol || '')
    .trim()
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '');
}

function verificarToken(req, res, next) {
  const cabecera = req.headers.authorization || '';
  const token = cabecera.startsWith('Bearer ') ? cabecera.slice(7).trim() : null;

  if (!token) {
    return res.status(401).json({ mensaje: 'Acceso no autorizado. Inicia sesión para continuar.' });
  }

  try {
    const secreto = process.env.JWT_SECRET || 'clave_temporal_desarrollo';
    req.usuario = jwt.verify(token, secreto);
    return next();
  } catch (_) {
    return res.status(401).json({ mensaje: 'Tu sesión ha expirado o el token no es válido.' });
  }
}

// Superadmin tiene prioridad máxima y acceso total sin restricciones operativas
function permitirRoles(...rolesPermitidos) {
  const permitidos = rolesPermitidos.map(normalizarRol);

  return (req, res, next) => {
    if (!req.usuario) {
      return res.status(401).json({ mensaje: 'Sesión no válida.' });
    }

    const rolUsuario = normalizarRol(req.usuario.Nombre_rol || req.usuario.rol);
    if (rolUsuario === 'superadmin' || permitidos.includes(rolUsuario)) {
      return next();
    }

    return res.status(403).json({ mensaje: 'No tienes permisos para acceder a este módulo.' });
  };
}

module.exports = { verificarToken, permitirRoles, normalizarRol };
