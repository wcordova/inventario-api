-- =============================================================================
-- SKU automático / híbrido — SOLO para BDs YA existentes (migración).
-- Instalación limpia: NO hace falta. Va incluido en:
--   - api/docs/esquemassql.sql  → columnas en public.tenants
--   - api/docs/procedure.sql    → product_categories.sku_prefix + product_sku_counters
-- =============================================================================

-- 1) Configuración de SKU a nivel tenant (public)
ALTER TABLE public.tenants
    ADD COLUMN IF NOT EXISTS sku_mode varchar(20) NOT NULL DEFAULT 'hybrid',
    ADD COLUMN IF NOT EXISTS sku_prefix varchar(20) NOT NULL DEFAULT 'PRD',
    ADD COLUMN IF NOT EXISTS sku_pad smallint NOT NULL DEFAULT 6;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'tenants_sku_mode_check'
    ) THEN
        ALTER TABLE public.tenants
            ADD CONSTRAINT tenants_sku_mode_check
            CHECK (sku_mode IN ('hybrid', 'auto', 'manual'));
    END IF;
END $$;

COMMENT ON COLUMN public.tenants.sku_mode IS 'hybrid=manual si viene lleno / auto si vacío; auto=siempre genera si vacío; manual=SKU obligatorio';
COMMENT ON COLUMN public.tenants.sku_prefix IS 'Prefijo del SKU generado, ej. PRD';
COMMENT ON COLUMN public.tenants.sku_pad IS 'Cantidad de dígitos numéricos, ej. 6 => PRD-000001';

-- 2) Prefijo por categoría + contadores (ver también sku_category_prefix.sql)
ALTER TABLE demo.product_categories
    ADD COLUMN IF NOT EXISTS sku_prefix varchar(20) NULL;

CREATE TABLE IF NOT EXISTS demo.product_sku_counters (
    prefix varchar(20) PRIMARY KEY,
    last_value bigint NOT NULL DEFAULT 0
);

-- 3) Secuencia legacy por schema de tenant existente
--    REEMPLAZA 'demo' por cada subdomain/schema real, o usa el bloque dinámico de abajo.

CREATE SEQUENCE IF NOT EXISTS demo.product_sku_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;

-- Alinear secuencia con productos ya existentes (toma el máximo numérico al final del SKU con el prefijo)
SELECT setval(
    'demo.product_sku_seq',
    GREATEST(
        1,
        COALESCE((
            SELECT MAX(NULLIF(regexp_replace(sku, '^.*[^0-9]', '', 'g'), '')::bigint)
            FROM demo.products
            WHERE sku ~ '[0-9]+$'
        ), 0)
    ),
    true
);

-- 3) (Opcional) Aplicar a TODOS los schemas de tenants activos:
-- DO $$
-- DECLARE
--     r record;
--     v_max bigint;
-- BEGIN
--     FOR r IN SELECT subdomain FROM public.tenants WHERE state = 1 LOOP
--         EXECUTE format('CREATE SEQUENCE IF NOT EXISTS %I.product_sku_seq START 1 INCREMENT 1', r.subdomain);
--         EXECUTE format(
--             $q$
--             SELECT COALESCE(MAX(NULLIF(regexp_replace(sku, '^.*[^0-9]', '', 'g'), '')::bigint), 0)
--             FROM %I.products
--             WHERE sku ~ '[0-9]+$'
--             $q$, r.subdomain
--         ) INTO v_max;
--         EXECUTE format('SELECT setval(%L, %s, true)', r.subdomain || '.product_sku_seq', GREATEST(1, v_max));
--     END LOOP;
-- END $$;
