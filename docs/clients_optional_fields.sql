-- =============================================================================
-- Clientes: campos opcionales + quitar región/depto/municipio
-- Ejecutar en schemas YA existentes (ej. demo).
-- Instalación limpia: ya viene en api/docs/procedure.sql (create_tenant_schema)
-- =============================================================================

-- 1) Teléfono y dirección opcionales
ALTER TABLE demo.clients
    ALTER COLUMN phone DROP NOT NULL;

ALTER TABLE demo.clients
    ALTER COLUMN address DROP NOT NULL;

-- 2) Quitar ubicación (ya no se usa)
ALTER TABLE demo.clients DROP COLUMN IF EXISTS ubigeo_region;
ALTER TABLE demo.clients DROP COLUMN IF EXISTS ubigeo_provincia;
ALTER TABLE demo.clients DROP COLUMN IF EXISTS ubigeo_distrito;
ALTER TABLE demo.clients DROP COLUMN IF EXISTS region;
ALTER TABLE demo.clients DROP COLUMN IF EXISTS provincia;
ALTER TABLE demo.clients DROP COLUMN IF EXISTS distrito;

-- -----------------------------------------------------------------------------
-- Variante dinámica: aplicar a TODOS los tenants activos
-- -----------------------------------------------------------------------------
-- DO $$
-- DECLARE
--     r record;
-- BEGIN
--     FOR r IN SELECT subdomain FROM public.tenants WHERE state = 1 LOOP
--         EXECUTE format('ALTER TABLE %I.clients ALTER COLUMN phone DROP NOT NULL', r.subdomain);
--         EXECUTE format('ALTER TABLE %I.clients ALTER COLUMN address DROP NOT NULL', r.subdomain);
--         EXECUTE format('ALTER TABLE %I.clients DROP COLUMN IF EXISTS ubigeo_region', r.subdomain);
--         EXECUTE format('ALTER TABLE %I.clients DROP COLUMN IF EXISTS ubigeo_provincia', r.subdomain);
--         EXECUTE format('ALTER TABLE %I.clients DROP COLUMN IF EXISTS ubigeo_distrito', r.subdomain);
--         EXECUTE format('ALTER TABLE %I.clients DROP COLUMN IF EXISTS region', r.subdomain);
--         EXECUTE format('ALTER TABLE %I.clients DROP COLUMN IF EXISTS provincia', r.subdomain);
--         EXECUTE format('ALTER TABLE %I.clients DROP COLUMN IF EXISTS distrito', r.subdomain);
--     END LOOP;
-- END $$;
