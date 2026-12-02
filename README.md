# Sistema de Gestión Escolar — Escuela Maestro Feliciano Rodríguez

## Sobre el proyecto
Este repositorio reúne el desarrollo de nuestra plataforma web institucional, creada de manera colaborativa con el propósito de agilizar y modernizar los procesos de inscripción, seguimiento académico y gestión administrativa de la **Escuela Maestro Feliciano Rodríguez** en educación primaria. A través de este sistema, buscamos reemplazar los registros manuales dispersos por un entorno digital centralizado, accesible y ordenado tanto para el personal de la institución como para los representantes.

## ¿Qué permite hacer el sistema?
Permite responder a las necesidades reales de la escuela, estructuramos la plataforma en un portal informativo público y cinco módulos de acceso por rol:

* **Portal Institucional:** Presenta la identidad de la escuela, su misión, visión, objetivos y una galería de actividades para la comunidad educativa.
* **Superadministrador:** Gestiona las cuentas de usuario, la asignación de roles, la apertura de períodos escolares, el contenido del portal y la auditoría mediante la bitácora del sistema.
* **Dirección:** Supervisa el personal docente, organiza los grados, asignaturas, aulas y turnos, y evalúa las solicitudes de modificación de calificaciones.
* **Secretaría:** Centraliza el registro de estudiantes, la creación de secciones con sus respectivos horarios, la formalización de inscripciones y el control de documentos consignados.
* **Docentes:** Permite consultar los horarios de clase asignados, visualizar la lista de estudiantes por sección, registrar calificaciones y enviar reportes de seguimiento a los representantes.
* **Representantes:** Ofrece un espacio de consulta directa para verificar el estado de inscripción de sus representados, revisar sus calificaciones y leer los reportes enviados por los docentes.

## Arquitectura y tecnologías utilizadas
El proyecto está organizado en dos carpetas principales para mantener una separación clara entre la interfaz visual y la lógica del servidor:

* **Frontend (`frontend/`):** Desarrollado con HTML5, CSS3, JavaScript modular y Tailwind CSS, manteniendo una línea gráfica institucional uniforme, responsiva y orientada a la facilidad de uso.
* **Backend (`backend/`):** Implementado mediante una API REST conectada a nuestra base de datos relacional en **Supabase**, encargándose de la autenticación, el control de permisos por rol y el registro histórico de acciones.
