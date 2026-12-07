-- =============================================================================
-- Variantes de producto (talla) — SOLO migración sobre schemas YA existentes.
-- Instalación limpia: incluido en api/docs/procedure.sql (create_tenant_schema).
-- product_kind: 1=simple, 2=padre (no se vende), 3=variante (talla).
-- Los productos actuales quedan simples (product_kind = 1).
-- =============================================================================

DO $$
DECLARE
    r record;
BEGIN
    FOR r IN
        SELECT n.nspname AS schema_name
        FROM pg_namespace n
        WHERE n.nspname = 'public'
           OR n.nspname IN (SELECT subdomain FROM public.tenants)
    LOOP
        IF NOT EXISTS (
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = r.schema_name
              AND table_name = 'products'
        ) THEN
            CONTINUE;
        END IF;

        EXECUTE format(
            'ALTER TABLE %I.products ADD COLUMN IF NOT EXISTS parent_id BIGINT NULL',
            r.schema_name
        );
        EXECUTE format(
            'ALTER TABLE %I.products ADD COLUMN IF NOT EXISTS product_kind SMALLINT NOT NULL DEFAULT 1',
            r.schema_name
        );
        EXECUTE format(
            'ALTER TABLE %I.products ADD COLUMN IF NOT EXISTS size_label VARCHAR(10) NULL',
            r.schema_name
        );
        EXECUTE format(
            'ALTER TABLE %I.products ADD COLUMN IF NOT EXISTS color_label VARCHAR(30) NULL',
            r.schema_name
        );
        EXECUTE format(
            'ALTER TABLE %I.products ADD COLUMN IF NOT EXISTS attributes JSONB NULL',
            r.schema_name
        );

        EXECUTE format(
            'UPDATE %I.products SET product_kind = 1 WHERE product_kind IS NULL',
            r.schema_name
        );

        EXECUTE format(
            'CREATE INDEX IF NOT EXISTS %I ON %I.products(parent_id)',
            'idx_' || r.schema_name || '_products_parent',
            r.schema_name
        );
        EXECUTE format(
            'CREATE INDEX IF NOT EXISTS %I ON %I.products(product_kind)',
            'idx_' || r.schema_name || '_products_kind',
            r.schema_name
        );
        EXECUTE format(
            'CREATE UNIQUE INDEX IF NOT EXISTS %I ON %I.products (parent_id, lower(size_label)) WHERE deleted_at IS NULL AND parent_id IS NOT NULL',
            'uq_' || r.schema_name || '_products_parent_size',
            r.schema_name
        );

        IF NOT EXISTS (
            SELECT 1
            FROM pg_constraint c
            JOIN pg_namespace n ON n.oid = c.connamespace
            WHERE n.nspname = r.schema_name
              AND c.conname = 'products_parent_id_fkey'
        ) THEN
            EXECUTE format(
                'ALTER TABLE %I.products ADD CONSTRAINT products_parent_id_fkey FOREIGN KEY (parent_id) REFERENCES %I.products(id)',
                r.schema_name, r.schema_name
            );
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM pg_constraint c
            JOIN pg_namespace n ON n.oid = c.connamespace
            WHERE n.nspname = r.schema_name
              AND c.conname = 'products_product_kind_check'
        ) THEN
            EXECUTE format(
                'ALTER TABLE %I.products ADD CONSTRAINT products_product_kind_check CHECK (product_kind IN (1, 2, 3))',
                r.schema_name
            );
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM pg_constraint c
            JOIN pg_namespace n ON n.oid = c.connamespace
            WHERE n.nspname = r.schema_name
              AND c.conname = 'products_variant_shape_check'
        ) THEN
            EXECUTE format($f$
                ALTER TABLE %I.products ADD CONSTRAINT products_variant_shape_check CHECK (
                    (product_kind = 1 AND parent_id IS NULL AND size_label IS NULL)
                    OR (product_kind = 2 AND parent_id IS NULL)
                    OR (product_kind = 3 AND parent_id IS NOT NULL AND size_label IS NOT NULL)
                )
            $f$, r.schema_name);
        END IF;

        EXECUTE format(
            'COMMENT ON COLUMN %I.products.product_kind IS ''1=simple, 2=padre (no vendible), 3=variante''',
            r.schema_name
        );
        EXECUTE format(
            'COMMENT ON COLUMN %I.products.size_label IS ''Etiqueta de talla. Solo en variantes.''',
            r.schema_name
        );
        EXECUTE format(
            'COMMENT ON COLUMN %I.products.parent_id IS ''Producto padre cuando product_kind=3''',
            r.schema_name
        );

        EXECUTE format(
            'ALTER TABLE %I.products ADD COLUMN IF NOT EXISTS size_type SMALLINT NULL',
            r.schema_name
        );

        IF NOT EXISTS (
            SELECT 1
            FROM pg_constraint c
            JOIN pg_namespace n ON n.oid = c.connamespace
            WHERE n.nspname = r.schema_name
              AND c.conname = 'products_size_type_check'
        ) THEN
            EXECUTE format(
                'ALTER TABLE %I.products ADD CONSTRAINT products_size_type_check CHECK (size_type IS NULL OR size_type IN (1, 2))',
                r.schema_name
            );
        END IF;

        EXECUTE format(
            'COMMENT ON COLUMN %I.products.size_type IS ''Tipo de talle del padre: 1=zapatos, 2=ropa (camisa y pantalón)''',
            r.schema_name
        );
    END LOOP;
END $$;
