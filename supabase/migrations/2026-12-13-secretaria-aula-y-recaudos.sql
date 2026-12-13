ALTER TABLE public."Secciones"
ADD COLUMN IF NOT EXISTS id_aula bigint;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'Secciones_id_aula_fkey'
          AND conrelid = 'public."Secciones"'::regclass
    ) THEN
        ALTER TABLE public."Secciones"
        ADD CONSTRAINT "Secciones_id_aula_fkey"
        FOREIGN KEY (id_aula)
        REFERENCES public."Aula" ("id_aula");
    END IF;
END $$;

INSERT INTO public."Documentos" ("nombre_documento", "descripcion", "obligatorio", "estado")
SELECT documentos.nombre_documento, documentos.descripcion, documentos.obligatorio, 'activo'
FROM (
    VALUES
        ('Carta de buena conducta', 'Recaudo opcional para la inscripción.', false),
        ('Recibo de servicio público', 'Recaudo obligatorio para la inscripción.', true)
) AS documentos(nombre_documento, descripcion, obligatorio)
WHERE NOT EXISTS (
    SELECT 1
    FROM public."Documentos" existentes
    WHERE lower(trim(existentes.nombre_documento)) = lower(documentos.nombre_documento)
);
