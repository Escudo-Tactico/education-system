# Backend — Escuela Maestro Feliciano Rodríguez

API REST en Node.js + Express conectada a Supabase (`@supabase/supabase-js`).

## Instalación y arranque

1. Instala las dependencias:
   ```bash
   cd backend
   npm install
   ```
2. Copia `.env.example` a `.env` y completa tus credenciales:
   - `PORT=3000`
   - `SUPABASE_URL`
   - `SUPABASE_SERVICE_ROLE_KEY`
   - `JWT_SECRET`
3. Inicia el servidor:
   ```bash
   npm start
   ```
   En desarrollo con recarga automática:
   ```bash
   npm run dev
   ```
4. Verifica el estado en `GET http://localhost:3000/api/salud`.
