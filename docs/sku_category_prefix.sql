-- =============================================================================
-- Prefijo de SKU por categoría — SOLO migración sobre schemas YA existentes.
-- Instalación limpia: incluido en api/docs/procedure.sql (create_tenant_schema).
-- Regla: sku_prefix de categoría → derivado del título (3 letras) → tenant.sku_prefix
-- =============================================================================

-- 1) Prefijo opcional en categorías
ALTER TABLE demo.product_categories
    ADD COLUMN IF NOT EXISTS sku_prefix varchar(20) NULL;

COMMENT ON COLUMN demo.product_categories.sku_prefix IS
    'Prefijo SKU de la categoría. Si es NULL, se deriva del título (3 letras). Si no hay categoría, usa public.tenants.sku_prefix';

-- 2) Contador por prefijo (ACC-000001, CAB-000001, etc.)
CREATE TABLE IF NOT EXISTS demo.product_sku_counters (
    prefix varchar(20) PRIMARY KEY,
    last_value bigint NOT NULL DEFAULT 0
);

-- 3) Inicializar contadores desde SKUs existentes (demo)
INSERT INTO demo.product_sku_counters (prefix, last_value)
SELECT
    upper(split_part(sku, '-', 1)) AS prefix,
    COALESCE(MAX(NULLIF(regexp_replace(sku, '^.*[^0-9]', '', 'g'), '')::bigint), 0) AS last_value
FROM demo.products
WHERE sku LIKE '%-%'
  AND split_part(sku, '-', 1) <> ''
GROUP BY upper(split_part(sku, '-', 1))
ON CONFLICT (prefix) DO UPDATE
SET last_value = GREATEST(demo.product_sku_counters.last_value, EXCLUDED.last_value);

-- 4) (Opcional) Para TODOS los tenants activos:
-- DO $$
-- DECLARE r record;
-- BEGIN
--   FOR r IN SELECT subdomain FROM public.tenants WHERE state = 1 LOOP
--     EXECUTE format('ALTER TABLE %I.product_categories ADD COLUMN IF NOT EXISTS sku_prefix varchar(20) NULL', r.subdomain);
--     EXECUTE format($f$
--       CREATE TABLE IF NOT EXISTS %I.product_sku_counters (
--         prefix varchar(20) PRIMARY KEY,
--         last_value bigint NOT NULL DEFAULT 0
--       )
--     $f$, r.subdomain);
--   END LOOP;
-- END $$;
