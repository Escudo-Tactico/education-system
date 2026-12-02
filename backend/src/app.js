require('dotenv').config();
const express = require('express');
const cors = require('cors');

const authRoutes = require('./routes/auth.routes');
const portalRoutes = require('./routes/portal.routes');
const superadminRoutes = require('./routes/superadmin.routes');
const directorRoutes = require('./routes/director.routes');
const secretariaRoutes = require('./routes/secretaria.routes');
const docenteRoutes = require('./routes/docente.routes');
const representanteRoutes = require('./routes/representante.routes');

const app = express();
const PORT = process.env.PORT || 3000;

app.use(cors());
app.use(express.json());

app.get('/api/salud', (req, res) => {
  res.json({ ok: true, mensaje: 'Servidor de la Escuela Maestro Feliciano Rodríguez activo.' });
});

app.use('/api/auth', authRoutes);
app.use('/api/portal', portalRoutes);
app.use('/api/superadmin', superadminRoutes);
app.use('/api/director', directorRoutes);
app.use('/api/secretaria', secretariaRoutes);
app.use('/api/docente', docenteRoutes);
app.use('/api/representante', representanteRoutes);

app.use((req, res) => {
  res.status(404).json({ mensaje: 'Ruta no encontrada en el servidor.' });
});

if (require.main === module) {
  app.listen(PORT, () => {
    console.log(`Servidor escuchando en http://localhost:${PORT}`);
  });
}

module.exports = app;
