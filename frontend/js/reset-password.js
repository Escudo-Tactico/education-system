(function () {
  const form = document.getElementById('form-restablecer');
  if (!form) return;

  const password = document.getElementById('password');
  const confirmation = document.getElementById('confirmar-password');
  const message = document.getElementById('mensaje-restablecer');
  const button = document.getElementById('btn-restablecer');
  const params = new URLSearchParams(window.location.hash.substring(1));
  const token = params.get('access_token');
  const type = params.get('type');

  function showMessage(text, success) {
    message.textContent = text;
    message.classList.remove('mensaje-estado--visible', 'mensaje-estado--exito', 'mensaje-estado--error');
    if (text) {
      message.classList.add('mensaje-estado--visible', success ? 'mensaje-estado--exito' : 'mensaje-estado--error');
    }
  }

  if (!token || (type && type !== 'recovery')) {
    showMessage('El enlace no es válido o expiró. Solicita uno nuevo.', false);
    button.disabled = true;
    return;
  }

  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (password.value.length < 12) {
      showMessage('La contraseña debe tener al menos 12 caracteres.', false);
      return;
    }
    if (password.value !== confirmation.value) {
      showMessage('Las contraseñas no coinciden.', false);
      return;
    }

    button.disabled = true;
    button.textContent = 'Actualizando...';
    try {
      const response = await fetch(API_CONFIG.baseUrl + API_CONFIG.endpoints.restablecerPassword, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + token
        },
        body: JSON.stringify({ password: password.value })
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(data.mensaje || 'No se pudo actualizar la contraseña.');
      form.reset();
      window.history.replaceState(null, '', window.location.pathname);
      showMessage(data.mensaje || 'Contraseña actualizada. Ya puedes iniciar sesión.', true);
      button.textContent = 'Contraseña actualizada';
    } catch (error) {
      showMessage(error.message || 'Ocurrió un error.', false);
      button.disabled = false;
      button.textContent = 'Actualizar contraseña';
    }
  });
})();
