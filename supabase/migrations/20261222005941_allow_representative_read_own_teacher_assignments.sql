CREATE POLICY asignaciones_consultar_representante
ON public.asignaciones_docentes
FOR SELECT
TO authenticated
USING (
    (SELECT private.tiene_rol('REPRESENTANTE'))
    AND (SELECT private.puede_consultar_horario(id_asignacion))
);
