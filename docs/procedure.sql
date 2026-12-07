-- DROP PROCEDURE public.create_tenant_schema(varchar, varchar, varchar);

-- -----------------------------------------------------------------------------
-- Config SKU a nivel tenant (idempotente).
-- Instalación limpia: columnas ya están en api/docs/esquemassql.sql
-- Migración: si tenants existía sin SKU, este bloque las agrega.
-- -----------------------------------------------------------------------------
ALTER TABLE public.tenants
    ADD COLUMN IF NOT EXISTS sku_mode varchar(20) NOT NULL DEFAULT 'hybrid',
    ADD COLUMN IF NOT EXISTS sku_prefix varchar(20) NOT NULL DEFAULT 'PRD',
    ADD COLUMN IF NOT EXISTS sku_pad smallint NOT NULL DEFAULT 6,
    ADD COLUMN IF NOT EXISTS logo varchar(500) NULL,
    ADD COLUMN IF NOT EXISTS email varchar(255) NULL,
    ADD COLUMN IF NOT EXISTS phone varchar(50) NULL;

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

COMMENT ON COLUMN public.tenants.sku_mode IS 'hybrid=manual si viene / auto si vacío; auto=genera; manual=obligatorio';
COMMENT ON COLUMN public.tenants.sku_prefix IS 'Default SKU si el producto no tiene categoría (ej. PRD)';
COMMENT ON COLUMN public.tenants.sku_pad IS 'Dígitos del correlativo, ej. 6 => PRD-000001';

CREATE OR REPLACE PROCEDURE public.create_tenant_schema(IN tenant_name character varying, IN tenant_nit character varying, IN tenant_direccion character varying)
 LANGUAGE plpgsql
AS $procedure$
BEGIN

	-- INSERT new TENANT
	INSERT INTO public.tenants (
	        id,
	        "name",
	        created_at,
	        subdomain,
	        nit,
	        direccion,
	        state
	    )
	    VALUES (
	        nextval('tenants_id_seq'::regclass),
	        tenant_name,
	        CURRENT_TIMESTAMP,
	        tenant_name,
	        tenant_nit,
	        tenant_direccion,
	        1
	    );

	EXECUTE format('CREATE SCHEMA IF NOT EXISTS %I', tenant_name);
	
	EXECUTE format('CREATE SEQUENCE %I.users_id_seq START 1;', tenant_name);
	
	EXECUTE format($f$
	    CREATE TABLE %I.users (
			id bigint PRIMARY KEY DEFAULT nextval('%I.users_id_seq'),
		    name character varying(255) NOT NULL,
		    email character varying(255) NOT NULL,
		    email_verified_at timestamp(0) without time zone,
		    password character varying(255) NOT NULL,
		    remember_token character varying(100),
		    created_at timestamp(0) without time zone,
		    updated_at timestamp(0) without time zone,
		    role_id bigint DEFAULT 1 NOT NULL,
		    surname character varying(255),
		    avatar character varying(255),
		    sucursale_id bigint DEFAULT 1,
		    phone character varying(50),
		    type_document character varying(50),
		    n_document character varying(50),
		    deleted_at timestamp without time zone,
		    state smallint DEFAULT 1,
		    gender character varying(5),
	        
	        CONSTRAINT uq_%I_users_email UNIQUE (email)
	    );
	$f$, tenant_name, tenant_name, tenant_name);
	
	EXECUTE format('CREATE INDEX idx_%I_users_email ON %I.users(email);', tenant_name, tenant_name);
	EXECUTE format('CREATE INDEX idx_%I_users_created_at ON %I.users(created_at);', tenant_name, tenant_name);
	
	EXECUTE format('COMMENT ON TABLE %I.users IS ''System users with authentication and audit tracking'';', tenant_name);
	EXECUTE format('COMMENT ON COLUMN %I.users.email_verified_at IS ''Timestamp when the user verified their email'';', tenant_name);
	EXECUTE format('COMMENT ON COLUMN %I.users.remember_token IS ''Token used for remember-me login functionality'';', tenant_name);
		
	EXECUTE format('CREATE SEQUENCE %I.roles_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);
	
	-- Crear tabla roles
	EXECUTE format($f$
	    CREATE TABLE %I.roles (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.roles_id_seq'),
	        name VARCHAR(255) NOT NULL,
	        guard_name VARCHAR(255) NOT NULL,
	        created_at TIMESTAMP WITHOUT TIME ZONE,
	        updated_at TIMESTAMP WITHOUT TIME ZONE,
	        
	        CONSTRAINT uq_%I_roles_name_guard UNIQUE (name, guard_name)
	    );
	$f$, tenant_name, tenant_name, tenant_name);
	
	-- Índices para búsqueda eficiente
	--EXECUTE format('CREATE INDEX idx_%I_roles_name ON %I.roles(name);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_roles_guard ON %I.roles(guard_name);', tenant_name, tenant_name);
	
	-- Comentarios para documentación
	EXECUTE format('COMMENT ON TABLE %I.roles IS ''Roles del sistema utilizados para autorización y control de acceso'';', tenant_name);
	EXECUTE format('COMMENT ON COLUMN %I.roles.guard_name IS ''Contexto o nombre del guard (por ejemplo: web, api)'';', tenant_name);
	
	
	-- Crear secuencia para permissions
	EXECUTE format('
	    CREATE SEQUENCE %I.permissions_id_seq
	    START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;',
	    tenant_name
	);
	
	-- Crear tabla permissions
	EXECUTE format($f$
	    CREATE TABLE %I.permissions (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.permissions_id_seq'),
	        name VARCHAR(255) NOT NULL,
	        guard_name VARCHAR(255) NOT NULL,
	        created_at TIMESTAMP WITHOUT TIME ZONE,
	        updated_at TIMESTAMP WITHOUT TIME ZONE,
	
	        CONSTRAINT uq_%I_permissions_name_guard UNIQUE (name, guard_name)
	    );
	$f$, tenant_name, tenant_name, tenant_name);
	
	-- Índices útiles
	--EXECUTE format('CREATE INDEX idx_%I_permissions_name ON %I.permissions(name);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_permissions_guard ON %I.permissions(guard_name);', tenant_name, tenant_name);
	
	-- Comentarios de documentación
	EXECUTE format('COMMENT ON TABLE %I.permissions IS ''Permisos asignables a roles o usuarios para control granular de acceso'';', tenant_name);
	EXECUTE format('COMMENT ON COLUMN %I.permissions.guard_name IS ''Contexto del guard que define el ámbito del permiso (por ejemplo, web o api)'';', tenant_name);
	
	
	-- Crear tabla model_has_permissions
	EXECUTE format($f$
	    CREATE TABLE %I.model_has_permissions (
	        permission_id BIGINT NOT NULL,
	        model_type VARCHAR(255) NOT NULL,
	        model_id BIGINT NOT NULL,
	        PRIMARY KEY (permission_id, model_id, model_type),
	        CONSTRAINT fk_permission FOREIGN KEY (permission_id) REFERENCES %I.permissions(id),
	        CONSTRAINT uq_%I_mhp UNIQUE (permission_id, model_id, model_type)
	    );
	$f$, tenant_name, tenant_name, tenant_name);
	
	-- Índices
	EXECUTE format('CREATE INDEX idx_%I_mhp_permission ON %I.model_has_permissions(permission_id);', tenant_name, tenant_name);
	EXECUTE format('CREATE INDEX idx_%I_mhp_model ON %I.model_has_permissions(model_id, model_type);', tenant_name, tenant_name);
	
	
	-- Crear tabla model_has_roles
	EXECUTE format($f$
	    CREATE TABLE %I.model_has_roles (
	        role_id BIGINT NOT NULL,
	        model_type VARCHAR(255) NOT NULL,
	        model_id BIGINT NOT NULL,
	        PRIMARY KEY (role_id, model_id, model_type),
	        CONSTRAINT fk_role FOREIGN KEY (role_id) REFERENCES %I.roles(id),
	        CONSTRAINT uq_%I_mhr UNIQUE (role_id, model_id, model_type)
	    );
	$f$, tenant_name, tenant_name, tenant_name);
	
	-- Índices
	EXECUTE format('CREATE INDEX idx_%I_mhr_role ON %I.model_has_roles(role_id);', tenant_name, tenant_name);
	EXECUTE format('CREATE INDEX idx_%I_mhr_model ON %I.model_has_roles(model_id, model_type);', tenant_name, tenant_name);
		
	-- secuencia sucursales 
	EXECUTE format('CREATE SEQUENCE %I.sucursales_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);	
		
	-- Tabla sucursales
	EXECUTE format($f$
	    CREATE TABLE %I.sucursales (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.sucursales_id_seq'),
	        name VARCHAR(255) NOT NULL,
	        state SMALLINT DEFAULT 1 NOT NULL CHECK (state IN (0, 1)),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        address VARCHAR(255)
	    )
	$f$, tenant_name, tenant_name);
	
	-- Índices
	--EXECUTE format('CREATE INDEX idx_%I_sucursales_state ON %I.sucursales(state);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_sucursales_name ON %I.sucursales(name);', tenant_name, tenant_name);
	
	-- Crear secuencia para clients
	EXECUTE format('CREATE SEQUENCE %I.clients_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);
	
	-- Crear tabla clients
	EXECUTE format($f$
	    CREATE TABLE %I.clients (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.clients_id_seq'),
	        name VARCHAR(250),
	        surname VARCHAR(250),
	        full_name VARCHAR(250) NOT NULL,
	        phone VARCHAR(35), -- opcional (alta rápida)
	        email VARCHAR(250),
	        type_client SMALLINT DEFAULT 1 NOT NULL, -- 1=Final, 2=Empresa
	        type_document VARCHAR(20) NOT NULL,
	        n_document VARCHAR(100) NOT NULL,
	        birth_date TIMESTAMP,
	        user_id BIGINT NOT NULL,
	        sucursale_id BIGINT NOT NULL,
	        state SMALLINT DEFAULT 1 NOT NULL,
	        address VARCHAR(250), -- opcional
	        gender VARCHAR(4),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	
	        CONSTRAINT fk_client_user FOREIGN KEY (user_id) REFERENCES %I.users(id),
	        CONSTRAINT fk_client_sucursal FOREIGN KEY (sucursale_id) REFERENCES %I.sucursales(id)
	    )
	$f$, tenant_name, tenant_name, tenant_name, tenant_name);
	
	-- Índices sugeridos
	--EXECUTE format('CREATE INDEX idx_%I_clients_user ON %I.clients(user_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_clients_document ON %I.clients(n_document);', tenant_name, tenant_name);
	
	EXECUTE format('
	    COMMENT ON TABLE %I.clients IS ''Clientes: mínimo full_name, type_document, n_document; contacto/dirección opcionales'';', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.clients.type_client IS ''1=Retail, 2=Wholesale'';', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.clients.state IS ''1=Activo, 0=Inactivo'';', tenant_name);
		
	-- Secuencia products
	EXECUTE format('
	    CREATE SEQUENCE %I.products_id_seq 
	    START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;
	', tenant_name);
	
	-- Tabla products
	EXECUTE format($f$
	    CREATE TABLE %I.products (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.products_id_seq'),
	        title VARCHAR(250) NOT NULL,
	        imagen VARCHAR(1000), -- archivo local o URL externa
	        product_categorie_id BIGINT NOT NULL,
	        price_general DOUBLE PRECISION NOT NULL CHECK (price_general >= 0),
	        price_company DOUBLE PRECISION NOT NULL CHECK (price_company >= 0),
	        description TEXT NOT NULL,
	        is_discount SMALLINT DEFAULT 1 NOT NULL CHECK (is_discount IN (1, 2)), -- 1=No, 2=Sí
	        max_discount DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (max_discount >= 0),
	        is_gift SMALLINT DEFAULT 1 NOT NULL CHECK (is_gift IN (1, 2)), -- 1=No, 2=Sí
	        disponibilidad SMALLINT DEFAULT 2 NOT NULL, -- Puedes definir enum si lo deseas
	        state SMALLINT DEFAULT 1 NOT NULL CHECK (state IN (0, 1)),
	        state_stock SMALLINT DEFAULT 1 NOT NULL CHECK (state_stock IN (0, 1)),
	        warranty_day DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (warranty_day >= 0),
	        tax_selected SMALLINT DEFAULT 1 NOT NULL,
	        importe_iva DOUBLE PRECISION DEFAULT 18 NOT NULL CHECK (importe_iva >= 0),
	        parent_id BIGINT,
	        product_kind SMALLINT DEFAULT 1 NOT NULL CHECK (product_kind IN (1, 2, 3)),
	        size_label VARCHAR(10),
	        color_label VARCHAR(30),
	        attributes JSONB,
	        size_type SMALLINT,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        sku VARCHAR(100) NOT NULL UNIQUE,
	        CONSTRAINT products_parent_id_fkey FOREIGN KEY (parent_id) REFERENCES %I.products(id),
	        CONSTRAINT products_size_type_check CHECK (size_type IS NULL OR size_type IN (1, 2)),
	        CONSTRAINT products_variant_shape_check CHECK (
	            (product_kind = 1 AND parent_id IS NULL AND size_label IS NULL)
	            OR (product_kind = 2 AND parent_id IS NULL)
	            OR (product_kind = 3 AND parent_id IS NOT NULL AND size_label IS NOT NULL)
	        )
	    )
	$f$, tenant_name, tenant_name, tenant_name);
	
	-- Índices recomendados
	EXECUTE format('
	    CREATE INDEX idx_%I_products_category ON %I.products(product_categorie_id);
	', tenant_name, tenant_name);

	EXECUTE format('CREATE INDEX %I ON %I.products(parent_id);', 'idx_' || tenant_name || '_products_parent', tenant_name);
	EXECUTE format('CREATE INDEX %I ON %I.products(product_kind);', 'idx_' || tenant_name || '_products_kind', tenant_name);
	EXECUTE format('
	    CREATE UNIQUE INDEX %I ON %I.products (parent_id, lower(size_label))
	    WHERE deleted_at IS NULL AND parent_id IS NOT NULL;
	', 'uq_' || tenant_name || '_products_parent_size', tenant_name);
	
	--EXECUTE format('    CREATE UNIQUE INDEX uq_%I_products_sku ON %I.products(sku);', tenant_name, tenant_name);

	-- Secuencia legacy (fallback) + contadores por prefijo de categoría
	EXECUTE format('
	    CREATE SEQUENCE IF NOT EXISTS %I.product_sku_seq
	    START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;
	', tenant_name);

	EXECUTE format($f$
	    CREATE TABLE IF NOT EXISTS %I.product_sku_counters (
	        prefix VARCHAR(20) PRIMARY KEY,
	        last_value BIGINT NOT NULL DEFAULT 0
	    )
	$f$, tenant_name);
	
	-- Comentarios
	EXECUTE format('
	    COMMENT ON TABLE %I.products IS ''Productos con precios, descuentos, estado y stock'';
	', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.products.is_discount IS ''1=No tiene descuento, 2=Sí tiene descuento'';
	', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.products.is_gift IS ''1=No es regalo, 2=Sí es regalo'';
	', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.products.state IS ''Estado del producto: 0=Inactivo, 1=Activo'';
	', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.products.state_stock IS ''Estado del stock: 0=Inactivo, 1=Activo'';
	', tenant_name);

	EXECUTE format('
	    COMMENT ON COLUMN %I.products.product_kind IS ''1=simple, 2=padre (no vendible), 3=variante (talla)'';
	', tenant_name);

	EXECUTE format('
	    COMMENT ON COLUMN %I.products.parent_id IS ''Producto padre cuando product_kind=3. NULL en simple y padre'';
	', tenant_name);

	EXECUTE format('
	    COMMENT ON COLUMN %I.products.size_label IS ''Etiqueta de talla. Solo en variantes'';
	', tenant_name);

	EXECUTE format('
	    COMMENT ON COLUMN %I.products.color_label IS ''Reservado. El MVP de variantes no usa color'';
	', tenant_name);

	EXECUTE format('
	    COMMENT ON COLUMN %I.products.size_type IS ''Tipo de talle del padre: 1=zapatos, 2=ropa (camisa y pantalón). NULL en simple y variante'';
	', tenant_name);

	-- Crear secuencia para warehouses
	EXECUTE format('CREATE SEQUENCE %I.warehouses_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);
	
	-- Crear tabla warehouses
	EXECUTE format($f$
	    CREATE TABLE %I.warehouses (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.warehouses_id_seq'),
	        name VARCHAR(250) NOT NULL,
	        address VARCHAR(250) NOT NULL,
	        sucursale_id BIGINT NOT NULL,
	        state SMALLINT DEFAULT 1 NOT NULL,
	        created_at TIMESTAMP WITHOUT TIME ZONE,
	        updated_at TIMESTAMP WITHOUT TIME ZONE,
	        deleted_at TIMESTAMP WITHOUT TIME ZONE
	    );
	$f$, tenant_name, tenant_name);
	
	-- Comentarios
	EXECUTE format('COMMENT ON COLUMN %I.warehouses.state IS ''1 es activo\n2 es inactivo'';', tenant_name);
	
	-- Índices adicionales recomendados (opcional)
	--EXECUTE format('CREATE INDEX idx_%I_warehouses_name ON %I.warehouses(name);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_warehouses_sucursale ON %I.warehouses(sucursale_id);', tenant_name, tenant_name);

	
	-- Secuencia product_warehouses
	EXECUTE format(' CREATE SEQUENCE %I.product_warehouses_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1; ', tenant_name);
	
	-- Tabla product_warehouses
	EXECUTE format($f$
	    CREATE TABLE %I.product_warehouses (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.product_warehouses_id_seq'),
	        product_id BIGINT NOT NULL,
	        warehouse_id BIGINT NOT NULL,
	        unit_id BIGINT NOT NULL,
	        stock DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (stock >= 0),
	        umbral DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (umbral >= 0),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        state_stock SMALLINT DEFAULT 1 NOT NULL CHECK (state_stock IN (0, 1)) -- 0=Inactivo, 1=Activo
	    )
	$f$, tenant_name, tenant_name);
	
	-- Índices recomendados
	--EXECUTE format('    CREATE INDEX idx_%I_product_warehouses_product ON %I.product_warehouses(product_id);', tenant_name, tenant_name);
	
	--EXECUTE format('    CREATE INDEX idx_%I_product_warehouses_warehouse ON %I.product_warehouses(warehouse_id);', tenant_name, tenant_name);
	
	-- Comentarios
	EXECUTE format('
	    COMMENT ON TABLE %I.product_warehouses IS ''Stock y umbrales por producto, almacén y unidad'';
	', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.product_warehouses.state_stock IS ''Estado del stock: 0=Inactivo, 1=Activo'';
	', tenant_name);
	
	-- Crear secuencia para units
	EXECUTE format('CREATE SEQUENCE %I.units_id_seq START 5 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);

	-- Crear tabla units
	EXECUTE format($f$
		CREATE TABLE %I.units (
			id BIGINT PRIMARY KEY DEFAULT nextval('%I.units_id_seq'),
			name VARCHAR(250) NOT NULL,
			description VARCHAR(300) NOT NULL,
			state SMALLINT DEFAULT 1 NOT NULL,
			created_at TIMESTAMP WITHOUT TIME ZONE,
			updated_at TIMESTAMP WITHOUT TIME ZONE,
			deleted_at TIMESTAMP WITHOUT TIME ZONE
		);
	$f$, tenant_name, tenant_name);

	-- Comentario de la columna 'state'
	EXECUTE format('COMMENT ON COLUMN %I.units.state IS ''1 activo\n2 inactivo'';', tenant_name);

	-- Índices sugeridos (opcional)
	--EXECUTE format('CREATE INDEX idx_%I_units_name ON %I.units(name);', tenant_name, tenant_name);
	
	
	-- Crear secuencia para conversions
	EXECUTE format('CREATE SEQUENCE %I.conversions_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);
	
	-- Crear tabla conversions
	EXECUTE format($f$
	    CREATE TABLE %I.conversions (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.conversions_id_seq'),
	        product_id BIGINT NOT NULL,
	        warehouse_id BIGINT NOT NULL,
	        unit_start_id BIGINT NOT NULL,
	        unit_end_id BIGINT NOT NULL,
	        user_id BIGINT NOT NULL,
	        quantity_start DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (quantity_start >= 0),
	        quantity_end DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (quantity_end >= 0),
	        description TEXT,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	
	        -- FOREIGN KEYS (comentadas si las tablas aún no están creadas)
	        CONSTRAINT fk_conversion_product FOREIGN KEY (product_id) REFERENCES %I.products(id),
	        CONSTRAINT fk_conversion_warehouse FOREIGN KEY (warehouse_id) REFERENCES %I.warehouses(id),
	        CONSTRAINT fk_conversion_unit_start FOREIGN KEY (unit_start_id) REFERENCES %I.units(id),
	        CONSTRAINT fk_conversion_unit_end FOREIGN KEY (unit_end_id) REFERENCES %I.units(id),
	        CONSTRAINT fk_conversion_user FOREIGN KEY (user_id) REFERENCES %I.users(id)
	    )
	$f$, tenant_name, tenant_name, tenant_name, tenant_name, tenant_name, tenant_name, tenant_name);
	
	-- Índices sugeridos para rendimiento en búsquedas frecuentes
	--EXECUTE format('CREATE INDEX idx_%I_conversions_product ON %I.conversions(product_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_conversions_warehouse ON %I.conversions(warehouse_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_conversions_units ON %I.conversions(unit_start_id, unit_end_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_conversions_user ON %I.conversions(user_id);', tenant_name, tenant_name);
	
	-- Comentarios documentativos
	EXECUTE format('
	    COMMENT ON TABLE %I.conversions IS 
	    ''Registro de conversiones de unidades de productos entre almacenes'';', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.conversions.quantity_start IS 
	    ''Cantidad de origen convertida'';', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.conversions.quantity_end IS 
	    ''Cantidad resultante después de la conversión'';', tenant_name);
	
	
	
	-- Crear secuencia para product_categories
	EXECUTE format('
	    CREATE SEQUENCE %I.product_categories_id_seq 
	    START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;
	', tenant_name);
	
	-- Crear tabla product_categories
	EXECUTE format($f$
	    CREATE TABLE %I.product_categories (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.product_categories_id_seq'),
	        title VARCHAR(250) NOT NULL,
	        imagen VARCHAR(250),
	        state SMALLINT DEFAULT 1 NOT NULL CHECK (state BETWEEN 0 AND 2), -- 0=Inactivo, 1=Activo, 2=Archivado (ejemplo)
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        sku_prefix VARCHAR(20) NULL -- Prefijo SKU; si NULL se deriva del título
	    )
	$f$, tenant_name, tenant_name);
	
	-- Crear índices
	--EXECUTE format('CREATE INDEX idx_%I_product_categories_state ON %I.product_categories(state);', tenant_name, tenant_name);
	
	--EXECUTE format('CREATE INDEX idx_%I_product_categories_title ON %I.product_categories(title);', tenant_name, tenant_name);
	
	-- Comentarios documentativos
	EXECUTE format('
	    COMMENT ON TABLE %I.product_categories IS 
	    ''Categorías para clasificar productos dentro del sistema'';
	', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.product_categories.state IS 
	    ''0=Inactivo, 1=Activo, 2=Archivado'';
	', tenant_name);

	EXECUTE format('
	    COMMENT ON COLUMN %I.product_categories.sku_prefix IS 
	    ''Prefijo SKU. Si NULL, se deriva del título (3 letras). Sin categoría: tenants.sku_prefix'';
	', tenant_name);
	
	
	-- Crear secuencia para product_stock_initials
	EXECUTE format('
	    CREATE SEQUENCE %I.product_stock_initials_id_seq 
	    START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;
	', tenant_name);
	
	-- Crear tabla product_stock_initials
	EXECUTE format($f$
	    CREATE TABLE %I.product_stock_initials (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.product_stock_initials_id_seq'),
	        product_id BIGINT NOT NULL,
	        unit_id BIGINT NOT NULL,
	        warehouse_id BIGINT NOT NULL,
	        price_unit_avg DOUBLE PRECISION NOT NULL CHECK (price_unit_avg >= 0),
	        stock DOUBLE PRECISION NOT NULL CHECK (stock >= 0),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP
	    )
	$f$, tenant_name, tenant_name);
	
	-- Crear índices para mejorar performance de consultas frecuentes
	--EXECUTE format('CREATE INDEX idx_%I_product_stock_initials_product ON %I.product_stock_initials(product_id);', tenant_name, tenant_name);
	
	--EXECUTE format('CREATE INDEX idx_%I_product_stock_initials_warehouse ON %I.product_stock_initials(warehouse_id);', tenant_name, tenant_name);
	
	-- Comentarios documentativos
	EXECUTE format('
	    COMMENT ON TABLE %I.product_stock_initials IS 
	    ''Stock inicial de productos por almacén y unidad de medida'';
	', tenant_name);
	
	
	-- Crear secuencia para product_wallets
	EXECUTE format('
	    CREATE SEQUENCE %I.product_wallets_id_seq 
	    START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;
	', tenant_name);
	
	-- Crear tabla product_wallets
	EXECUTE format($f$
	    CREATE TABLE %I.product_wallets (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.product_wallets_id_seq'),
	        product_id BIGINT NOT NULL,
	        type_client SMALLINT DEFAULT 1 NOT NULL CHECK (type_client IN (1, 2)), -- 1=Retail, 2=Wholesale
	        unit_id BIGINT NOT NULL,
	        sucursale_id BIGINT,
	        price DOUBLE PRECISION NOT NULL CHECK (price >= 0),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP
	    )
	$f$, tenant_name, tenant_name);
	
	-- Crear índices para consultas frecuentes
	EXECUTE format(' CREATE INDEX idx_%I_product_wallets_product ON %I.product_wallets(product_id);', tenant_name, tenant_name);
	
	--EXECUTE format(' CREATE INDEX idx_%I_product_wallets_type_client ON %I.product_wallets(type_client);', tenant_name, tenant_name);
	
	--EXECUTE format(' CREATE INDEX idx_%I_product_wallets_sucursal ON %I.product_wallets(sucursale_id);', tenant_name, tenant_name);
	
	-- Comentarios descriptivos
	EXECUTE format('
	    COMMENT ON TABLE %I.product_wallets IS 
	    ''Precios de productos diferenciados por cliente, unidad y sucursal'';
	', tenant_name);
	
	EXECUTE format('
	    COMMENT ON COLUMN %I.product_wallets.type_client IS 
	    ''1=Retail, 2=Wholesale'';
	', tenant_name);	
	
	-- Secuencia providers_id_seq
	EXECUTE format($f$
	    CREATE SEQUENCE %I.providers_id_seq
	        START WITH 1
	        INCREMENT BY 1
	        NO MINVALUE
	        NO MAXVALUE
	        CACHE 1;
	$f$, tenant_name);
	
	-- Tabla providers
	EXECUTE format($f$
	    CREATE TABLE %I.providers (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.providers_id_seq'),
	        full_name VARCHAR(255) NOT NULL,
	        imagen VARCHAR(255),
	        email VARCHAR(250),
	        phone VARCHAR(25) NOT NULL,
	        address VARCHAR(250),
	        state SMALLINT DEFAULT 1 NOT NULL CHECK (state IN (0, 1)),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        ruc VARCHAR(50) NOT NULL UNIQUE
	    )
	$f$, tenant_name, tenant_name);
	
	-- Comentarios para providers
	EXECUTE format($f$
	    COMMENT ON TABLE %I.providers IS 'Tabla que almacena los proveedores';
	    COMMENT ON COLUMN %I.providers.full_name IS 'Nombre completo del proveedor';
	    COMMENT ON COLUMN %I.providers.ruc IS 'Número RUC único del proveedor';
	$f$, tenant_name, tenant_name, tenant_name);
	
	-- Secuencia purchases_id_seq
	EXECUTE format($f$
	    CREATE SEQUENCE %I.purchases_id_seq
	        START WITH 1
	        INCREMENT BY 1
	        NO MINVALUE
	        NO MAXVALUE
	        CACHE 1;
	$f$, tenant_name);
	
	-- Tabla purchases
	EXECUTE format($f$
	    CREATE TABLE %I.purchases (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.purchases_id_seq'),
	        warehouse_id BIGINT NOT NULL,
	        user_id BIGINT NOT NULL,
	        sucursale_id BIGINT NOT NULL,
	        date_emision TIMESTAMP,
	        state SMALLINT DEFAULT 1 NOT NULL CHECK (state IN (1, 2, 3)), -- 1 solicitud, 2 parcial, 3 completo
	        type_comprobant VARCHAR(100) NOT NULL,
	        n_comprobant VARCHAR(100) NOT NULL,
	        provider_id BIGINT NOT NULL,
	        total DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (total >= 0),
	        importe DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (importe >= 0),
	        igv DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (igv >= 0),
	        date_entrega TIMESTAMP,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        description TEXT
	    )
	$f$, tenant_name, tenant_name);
	
	-- Comentarios para purchases
	EXECUTE format($f$
	    COMMENT ON TABLE %I.purchases IS 'Compras realizadas, encabezado con datos generales';
	$f$, tenant_name);
	
	-- Claves foráneas purchases
	EXECUTE format($f$
	    ALTER TABLE %I.purchases
	    ADD CONSTRAINT fk_purchases_provider
	    FOREIGN KEY (provider_id) REFERENCES %I.providers(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.purchases
	    ADD CONSTRAINT fk_purchases_warehouse
	    FOREIGN KEY (warehouse_id) REFERENCES %I.warehouses(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.purchases
	    ADD CONSTRAINT fk_purchases_user
	    FOREIGN KEY (user_id) REFERENCES %I.users(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.purchases
	    ADD CONSTRAINT fk_purchases_sucursale
	    FOREIGN KEY (sucursale_id) REFERENCES %I.sucursales(id);
	$f$, tenant_name, tenant_name);
	
	-- Índices
	
	
	--EXECUTE format($f$ 	    CREATE INDEX idx_%I_purchases_provider_id ON %I.purchases(provider_id); 	$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$     CREATE INDEX idx_%I_purchases_warehouse_id ON %I.purchases(warehouse_id); 	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$ 	    CREATE INDEX idx_%I_purchases_user_id ON %I.purchases(user_id);  $f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$ 	    CREATE INDEX idx_%I_purchases_sucursale_id ON %I.purchases(sucursale_id); 	$f$, tenant_name, tenant_name);
	
	-- Secuencia purchase_details_id_seq
	EXECUTE format($f$
	    CREATE SEQUENCE %I.purchase_details_id_seq
	        START WITH 1
	        INCREMENT BY 1
	        NO MINVALUE
	        NO MAXVALUE
	        CACHE 1;
	$f$, tenant_name);
	
	-- Tabla purchase_details
	EXECUTE format($f$
	    CREATE TABLE %I.purchase_details (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.purchase_details_id_seq'),
	        purchase_id BIGINT NOT NULL,
	        product_id BIGINT NOT NULL,
	        unit_id BIGINT NOT NULL,
	        quantity DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (quantity >= 0),
	        price_unit DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (price_unit >= 0),
	        total DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (total >= 0),
	        state SMALLINT DEFAULT 1 NOT NULL CHECK (state IN (0, 1, 2)),
	        user_entrega BIGINT,
	        date_entrega TIMESTAMP,
	        description TEXT,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP
	    )
	$f$, tenant_name, tenant_name);
	
	-- Comentarios para purchase_details
	EXECUTE format($f$
	    COMMENT ON TABLE %I.purchase_details IS 'Detalle de cada compra con productos y cantidades';
	$f$, tenant_name);
	
	-- Claves foráneas purchase_details
	EXECUTE format($f$
	    ALTER TABLE %I.purchase_details
	    ADD CONSTRAINT fk_purchase_details_purchase
	    FOREIGN KEY (purchase_id) REFERENCES %I.purchases(id) ON DELETE CASCADE;
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.purchase_details
	    ADD CONSTRAINT fk_purchase_details_product
	    FOREIGN KEY (product_id) REFERENCES %I.products(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.purchase_details
	    ADD CONSTRAINT fk_purchase_details_unit
	    FOREIGN KEY (unit_id) REFERENCES %I.units(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    CREATE INDEX idx_%I_purchase_details_purchase_id ON %I.purchase_details(purchase_id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    CREATE INDEX idx_%I_purchase_details_product_id ON %I.purchase_details(product_id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    CREATE INDEX idx_%I_purchase_details_unit_id ON %I.purchase_details(unit_id);
	$f$, tenant_name, tenant_name);
	
	-- Secuencia refound_products_id_seq
	EXECUTE format($f$
	    CREATE SEQUENCE %I.refound_products_id_seq
	        START WITH 1
	        INCREMENT BY 1
	        NO MINVALUE
	        NO MAXVALUE
	        CACHE 1;
	$f$, tenant_name);
	
	-- Create secuencia sales
	EXECUTE format('CREATE SEQUENCE %I.sales_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);
	
	-- Tabla sales
	EXECUTE format($f$
	    CREATE TABLE %I.sales (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.sales_id_seq'),
	        user_id BIGINT NOT NULL,
	        client_id BIGINT NOT NULL,
	        type_client SMALLINT DEFAULT 1 NOT NULL CHECK (type_client IN (1, 2)), -- Define valores permitidos si se desea
	        sucursale_id BIGINT NOT NULL,
	        subtotal DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (subtotal >= 0),
	        total DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (total >= 0),
	        igv DOUBLE PRECISION NOT NULL CHECK (igv >= 0),
	        state_sale SMALLINT DEFAULT 1 NOT NULL CHECK (state_sale IN (0, 1, 2, 3, 4)),
	        state_payment SMALLINT DEFAULT 1 NOT NULL CHECK (state_payment IN (0, 1, 2, 3, 4)),
	        debt DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (debt >= 0),
	        paid_out DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (paid_out >= 0),
	        date_validation TIMESTAMP,
	        date_pay_complete TIMESTAMP,
	        description TEXT,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        state_entrega SMALLINT DEFAULT 1 NOT NULL CHECK (state_entrega IN (0, 1, 2, 3, 4)),
	        discount DOUBLE PRECISION DEFAULT 0 CHECK (discount >= 0)
	    )
	$f$, tenant_name, tenant_name);
	
	-- Llaves foráneas
	EXECUTE format('
	    ALTER TABLE %I.sales
	    ADD CONSTRAINT fk_%I_sales_user_id FOREIGN KEY (user_id) REFERENCES %I.users(id),
	    ADD CONSTRAINT fk_%I_sales_client_id FOREIGN KEY (client_id) REFERENCES %I.clients(id),
	    ADD CONSTRAINT fk_%I_sales_sucursale_id FOREIGN KEY (sucursale_id) REFERENCES %I.sucursales(id)
	;', tenant_name, tenant_name,
	   tenant_name, tenant_name,
	   tenant_name, tenant_name, tenant_name);
	
	-- Índices
	EXECUTE format('CREATE INDEX idx_%I_sales_user_id ON %I.sales(user_id);', tenant_name, tenant_name);
	EXECUTE format('CREATE INDEX idx_%I_sales_client_id ON %I.sales(client_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_sales_sucursale_id ON %I.sales(sucursale_id);', tenant_name, tenant_name);
	EXECUTE format('CREATE INDEX idx_%I_sales_state_sale ON %I.sales(state_sale);', tenant_name, tenant_name);
	
	-- Tabla sale_details
	EXECUTE format('
	CREATE SEQUENCE %I.sale_details_id_seq
		START WITH 1
		INCREMENT BY 1
		NO MINVALUE
		NO MAXVALUE
		CACHE 1;
', tenant_name);

	EXECUTE format($f$
	    CREATE TABLE %I.sale_details (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.sale_details_id_seq'),
	        sale_id BIGINT NOT NULL,
	        product_id BIGINT NOT NULL,
	        product_categorie_id BIGINT NOT NULL,
	        quantity DOUBLE PRECISION DEFAULT 1 NOT NULL CHECK (quantity >= 0),
	        price_unit DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (price_unit >= 0),
	        discount DOUBLE PRECISION DEFAULT 0 CHECK (discount >= 0),
	        subtotal DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (subtotal >= 0),
	        total DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (total >= 0),
	        unit_id BIGINT NOT NULL,
	        warehouse_id BIGINT,
	        igv DOUBLE PRECISION DEFAULT 0 CHECK (igv >= 0),
	        description TEXT,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        state_attention SMALLINT DEFAULT 1 NOT NULL CHECK (state_attention IN (0, 1, 2, 3, 4)),
	        quantity_pending DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (quantity_pending >= 0)
	    )
	$f$, tenant_name, tenant_name);
	
	
	EXECUTE format('
	    ALTER TABLE %I.sale_details
	        ADD CONSTRAINT %I_sale_details_sale_id_fkey FOREIGN KEY (sale_id) REFERENCES %I.sales(id) ON DELETE CASCADE;
	', tenant_name, tenant_name, tenant_name);
	
	EXECUTE format('
	    ALTER TABLE %I.sale_details
	        ADD CONSTRAINT %I_sale_details_product_id_fkey FOREIGN KEY (product_id) REFERENCES %I.products(id);
	', tenant_name, tenant_name, tenant_name);
	
	EXECUTE format('
	    ALTER TABLE %I.sale_details
	        ADD CONSTRAINT %I_sale_details_product_categorie_id_fkey FOREIGN KEY (product_categorie_id) REFERENCES %I.product_categories(id);
	', tenant_name, tenant_name, tenant_name);
	
	EXECUTE format('
	    ALTER TABLE %I.sale_details
	        ADD CONSTRAINT %I_sale_details_unit_id_fkey FOREIGN KEY (unit_id) REFERENCES %I.units(id);
	', tenant_name, tenant_name, tenant_name);
	
	EXECUTE format('
	    ALTER TABLE %I.sale_details
	        ADD CONSTRAINT %I_sale_details_warehouse_id_fkey FOREIGN KEY (warehouse_id) REFERENCES %I.warehouses(id);
	', tenant_name, tenant_name, tenant_name);
	
	--EXECUTE format('CREATE INDEX idx_%I_sale_details_sale_id ON %I.sale_details(sale_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_sale_details_product_id ON %I.sale_details(product_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_sale_details_product_categorie_id ON %I.sale_details(product_categorie_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_sale_details_unit_id ON %I.sale_details(unit_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_sale_details_warehouse_id ON %I.sale_details(warehouse_id);', tenant_name, tenant_name);
	
	
	EXECUTE format('
	    COMMENT ON TABLE %I.sale_details IS ''Detalle de ventas, relaciona productos con ventas y sus cantidades, precios y descuentos'';
	', tenant_name);
	
	
	-- Tabla refound_products
	EXECUTE format($f$
	    CREATE TABLE %I.refound_products (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.refound_products_id_seq'),
	        product_id BIGINT NOT NULL,
	        unit_id BIGINT NOT NULL,
	        warehouse_id BIGINT NOT NULL,
	        quantity DOUBLE PRECISION NOT NULL CHECK (quantity >= 0),
	        sale_detail_id BIGINT NOT NULL,
	        client_id BIGINT NOT NULL,
	        type SMALLINT NOT NULL CHECK (type IN (0,1,2,3,4,5)), -- Ajusta valores según tipos definidos
	        state SMALLINT DEFAULT 0 NOT NULL CHECK (state IN (0,1,2,3,4,5)),
	        description TEXT NOT NULL,
	        user_id BIGINT NOT NULL,
	        resolution_date TIMESTAMP,
	        description_resolution TEXT,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP,
	        state_clone SMALLINT DEFAULT 0 NOT NULL CHECK (state_clone IN (0,1,2,3,4,5))
	    )
	$f$, tenant_name, tenant_name);
	
	-- Comentarios
	EXECUTE format($f$
	    COMMENT ON TABLE %I.refound_products IS 'Productos devueltos o reclamos relacionados a ventas';
	    COMMENT ON COLUMN %I.refound_products.type IS 'Tipo de devolución o reclamo';
	    COMMENT ON COLUMN %I.refound_products.state IS 'Estado del reclamo/devolución';
	    COMMENT ON COLUMN %I.refound_products.state_clone IS 'Estado clone para procesos internos';
	$f$, tenant_name, tenant_name, tenant_name, tenant_name);
	
	-- Claves foráneas
	EXECUTE format($f$
	    ALTER TABLE %I.refound_products
	    ADD CONSTRAINT fk_refound_products_product
	    FOREIGN KEY (product_id) REFERENCES %I.products(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.refound_products
	    ADD CONSTRAINT fk_refound_products_unit
	    FOREIGN KEY (unit_id) REFERENCES %I.units(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.refound_products
	    ADD CONSTRAINT fk_refound_products_warehouse
	    FOREIGN KEY (warehouse_id) REFERENCES %I.warehouses(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.refound_products
	    ADD CONSTRAINT fk_refound_products_sale_detail
	    FOREIGN KEY (sale_detail_id) REFERENCES %I.sale_details(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.refound_products
	    ADD CONSTRAINT fk_refound_products_client
	    FOREIGN KEY (client_id) REFERENCES %I.clients(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.refound_products
	    ADD CONSTRAINT fk_refound_products_user
	    FOREIGN KEY (user_id) REFERENCES %I.users(id);
	$f$, tenant_name, tenant_name);
	
	-- Índices recomendados
	--EXECUTE format($f$    CREATE INDEX idx_%I_refound_products_product_id ON %I.refound_products(product_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_refound_products_unit_id ON %I.refound_products(unit_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_refound_products_warehouse_id ON %I.refound_products(warehouse_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_refound_products_sale_detail_id ON %I.refound_products(sale_detail_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_refound_products_client_id ON %I.refound_products(client_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_refound_products_user_id ON %I.refound_products(user_id);$f$, tenant_name, tenant_name);
	
	
	-- Secuencia sale_detail_attentions_id_seq
	EXECUTE format($f$
	    CREATE SEQUENCE %I.sale_detail_attentions_id_seq
	        START WITH 1
	        INCREMENT BY 1
	        NO MINVALUE
	        NO MAXVALUE
	        CACHE 1;
	$f$, tenant_name);
	
	-- Tabla sale_detail_attentions
	EXECUTE format($f$
	    CREATE TABLE %I.sale_detail_attentions (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.sale_detail_attentions_id_seq'),
	        sale_detail_id BIGINT NOT NULL,
	        product_id BIGINT NOT NULL,
	        warehouse_id BIGINT NOT NULL,
	        unit_id BIGINT NOT NULL,
	        quantity DOUBLE PRECISION NOT NULL CHECK (quantity >= 0),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP
	    )
	$f$, tenant_name, tenant_name);
	
	-- Comentarios
	EXECUTE format($f$
	    COMMENT ON TABLE %I.sale_detail_attentions IS 'Detalles de atención relacionados a ventas';
	    COMMENT ON COLUMN %I.sale_detail_attentions.quantity IS 'Cantidad atendida en el detalle de venta';
	$f$, tenant_name, tenant_name);
	
	-- Claves foráneas
	EXECUTE format($f$
	    ALTER TABLE %I.sale_detail_attentions
	    ADD CONSTRAINT fk_sale_detail_attentions_sale_detail
	    FOREIGN KEY (sale_detail_id) REFERENCES %I.sale_details(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.sale_detail_attentions
	    ADD CONSTRAINT fk_sale_detail_attentions_product
	    FOREIGN KEY (product_id) REFERENCES %I.products(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.sale_detail_attentions
	    ADD CONSTRAINT fk_sale_detail_attentions_warehouse
	    FOREIGN KEY (warehouse_id) REFERENCES %I.warehouses(id);
	$f$, tenant_name, tenant_name);
	
	EXECUTE format($f$
	    ALTER TABLE %I.sale_detail_attentions
	    ADD CONSTRAINT fk_sale_detail_attentions_unit
	    FOREIGN KEY (unit_id) REFERENCES %I.units(id);
	$f$, tenant_name, tenant_name);
	
	-- Índices recomendados
	--EXECUTE format($f$    CREATE INDEX idx_%I_sale_detail_attentions_sale_detail_id ON %I.sale_detail_attentions(sale_detail_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_sale_detail_attentions_product_id ON %I.sale_detail_attentions(product_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_sale_detail_attentions_warehouse_id ON %I.sale_detail_attentions(warehouse_id);$f$, tenant_name, tenant_name);
	
	--EXECUTE format($f$    CREATE INDEX idx_%I_sale_detail_attentions_unit_id ON %I.sale_detail_attentions(unit_id);$f$, tenant_name, tenant_name);
	
	-- Crear secuencia para sale_payments
	EXECUTE format('CREATE SEQUENCE %I.sale_payments_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);

	-- Tabla sale_payments
	EXECUTE format($f$
	    CREATE TABLE %I.sale_payments (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.sale_payments_id_seq'),
	        sale_id BIGINT NOT NULL,
	        method_payment VARCHAR(100) NOT NULL,
	        n_transaction VARCHAR(100),
	        banco VARCHAR(100),
	        amount DOUBLE PRECISION NOT NULL CHECK (amount >= 0),
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP
	    )
	$f$, tenant_name, tenant_name);
	
	-- Llaves foráneas
	EXECUTE format('
	    ALTER TABLE %I.sale_payments
	    ADD CONSTRAINT fk_%I_sale_payments_sale_id FOREIGN KEY (sale_id) REFERENCES %I.sales(id) ON DELETE CASCADE
	;', tenant_name, tenant_name, tenant_name);
	
	-- Índices
	--EXECUTE format('CREATE INDEX idx_%I_sale_payments_sale_id ON %I.sale_payments(sale_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_sale_payments_method_payment ON %I.sale_payments(method_payment);', tenant_name, tenant_name);
	
	-- Crear secuencia para transport_details
	EXECUTE format('CREATE SEQUENCE %I.transport_details_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);

	-- Tabla transport_details
	EXECUTE format($f$
	    CREATE TABLE %I.transport_details (
	        id BIGINT PRIMARY KEY DEFAULT nextval('%I.transport_details_id_seq'),
	        transport_id BIGINT NOT NULL,
	        product_id BIGINT NOT NULL,
	        unit_id BIGINT NOT NULL,
	        quantity DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (quantity >= 0),
	        price_unit DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (price_unit >= 0),
	        total DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (total >= 0),
	        state SMALLINT DEFAULT 1 NOT NULL CHECK (state IN (0, 1)),
	        user_entrega BIGINT,
	        date_entrega TIMESTAMP,
	        user_salida BIGINT,
	        date_salida TIMESTAMP,
	        description TEXT,
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP,
	        deleted_at TIMESTAMP
	    )
	$f$, tenant_name, tenant_name);
	
	-- Índices transport_details
	--EXECUTE format('CREATE INDEX idx_%I_transport_details_transport_id ON %I.transport_details(transport_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_transport_details_product_id ON %I.transport_details(product_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_transport_details_unit_id ON %I.transport_details(unit_id);', tenant_name, tenant_name);
	
	
	-- Crear secuencia para transports
	EXECUTE format('CREATE SEQUENCE %I.transports_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);

	-- Crear tabla transports
	EXECUTE format($f$
		CREATE TABLE %I.transports (
			id BIGINT PRIMARY KEY DEFAULT nextval('%I.transports_id_seq'),
			warehouse_start_id BIGINT NOT NULL,
			warehouse_end_id BIGINT NOT NULL,
			date_emision TIMESTAMP,
			user_id BIGINT NOT NULL,
			state SMALLINT DEFAULT 1 NOT NULL CHECK (state IN (0, 1)),
			total DOUBLE PRECISION DEFAULT 0 NOT NULL CHECK (total >= 0)
		)
	$f$, tenant_name, tenant_name);
	
	-- Índices transports
	--EXECUTE format('CREATE INDEX idx_%I_transports_warehouse_start_id ON %I.transports(warehouse_start_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_transports_warehouse_end_id ON %I.transports(warehouse_end_id);', tenant_name, tenant_name);
	--EXECUTE format('CREATE INDEX idx_%I_transports_user_id ON %I.transports(user_id);', tenant_name, tenant_name);


	-- Tabla role_has_permissions
	EXECUTE format($f$
	    CREATE TABLE %I.role_has_permissions (
	        permission_id BIGINT NOT NULL,
	        role_id       BIGINT NOT NULL,
	        PRIMARY KEY (permission_id, role_id)
	    )
	$f$, tenant_name);
	
	-- Agregar claves foráneas para role_has_permissions
	EXECUTE format('
	    ALTER TABLE %I.role_has_permissions
	    ADD CONSTRAINT fk_%I_role_has_permissions_permission_id
	    FOREIGN KEY (permission_id) REFERENCES %I.permissions(id) ON DELETE CASCADE;
	', tenant_name, tenant_name, tenant_name);
	
	EXECUTE format('
	    ALTER TABLE %I.role_has_permissions
	    ADD CONSTRAINT fk_%I_role_has_permissions_role_id
	    FOREIGN KEY (role_id) REFERENCES %I.roles(id) ON DELETE CASCADE;
	', tenant_name, tenant_name, tenant_name);

	
	-- Crear secuencia y tabla unit_conversions
	EXECUTE format('CREATE SEQUENCE %I.unit_conversions_id_seq START 1 INCREMENT 1 NO MINVALUE NO MAXVALUE CACHE 1;', tenant_name);
	
	EXECUTE format($f$
	    CREATE TABLE %I.unit_conversions (
	        id         BIGINT PRIMARY KEY DEFAULT nextval('%I.unit_conversions_id_seq'),
	        unit_id    BIGINT NOT NULL, -- Unidad de origen
	        unit_to_id BIGINT NOT NULL, -- Unidad de destino
	        created_at TIMESTAMP,
	        updated_at TIMESTAMP
	    )
	$f$, tenant_name, tenant_name);	

	--INSERT usuario
	EXECUTE format($f$
	    INSERT INTO %1$I.users (id, "name", email, email_verified_at, "password", remember_token, created_at, updated_at, role_id, avatar, sucursale_id, phone, type_document, n_document, deleted_at, state, gender)
	    VALUES
	        (1, 'Test User', 'wcordova007@gmail.com', CURRENT_TIMESTAMP, '$2y$12$oMIUlj1X20v2w3eZZdzJGuJMUDpZ21bxLCmyScZAshVJygstMlLKW', 'chivete89', CURRENT_TIMESTAMP, null, 1, NULL, 1, '30345177', NULL, NULL, NULL, 1, 'M')
	$f$, tenant_name);

	--INSERT roles
	EXECUTE format($f$
	    INSERT INTO %1$I.roles (id, name, guard_name, created_at, updated_at)
	    VALUES
	        (1, 'Super-Admin', 'api', CURRENT_TIMESTAMP, NULL)
	       -- (2, 'Administrador de Sucursales', 'api', CURRENT_TIMESTAMP, NULL),
	       -- (3, 'Encargado de almacen', 'api', CURRENT_TIMESTAMP, NULL),
	       -- (4, 'Contador', 'api', CURRENT_TIMESTAMP, NULL),
	       -- (5, 'Encargado de compras', 'api', CURRENT_TIMESTAMP, NULL),
	       -- (9, 'Asesor Comercial', 'api', CURRENT_TIMESTAMP, NULL)
	$f$, tenant_name);

	-- INSERT permissions
	EXECUTE format($f$
	    INSERT INTO %1$I.permissions (id, name, guard_name, created_at, updated_at)
	    VALUES
	        (1, 'dashboard', 'api', CURRENT_TIMESTAMP, NULL),
	        (2, 'register_role', 'api', CURRENT_TIMESTAMP, NULL),
	        (3, 'list_role', 'api', CURRENT_TIMESTAMP, NULL),
	        (4, 'edit_role', 'api', CURRENT_TIMESTAMP, NULL),
	        (5, 'delete_role', 'api', CURRENT_TIMESTAMP, NULL),
	        (6, 'register_user', 'api', CURRENT_TIMESTAMP, NULL),
	        (7, 'list_user', 'api', CURRENT_TIMESTAMP, NULL),
	        (8, 'edit_user', 'api', CURRENT_TIMESTAMP, NULL),
	        (9, 'delete_user', 'api', CURRENT_TIMESTAMP, NULL),
	        (10, 'settings', 'api', CURRENT_TIMESTAMP, NULL),
	        (11, 'register_product', 'api', CURRENT_TIMESTAMP, NULL),
	        (12, 'list_product', 'api', CURRENT_TIMESTAMP, NULL),
	        (13, 'edit_product', 'api', CURRENT_TIMESTAMP, NULL),
	        (14, 'delete_product', 'api', CURRENT_TIMESTAMP, NULL),
	        (15, 'show_inventory_product', 'api', CURRENT_TIMESTAMP, NULL),
	        (16, 'show_wallet_price_product', 'api', CURRENT_TIMESTAMP, NULL),
	        (17, 'register_client', 'api', CURRENT_TIMESTAMP, NULL),
	        (18, 'list_client', 'api', CURRENT_TIMESTAMP, NULL),
	        (19, 'edit_client', 'api', CURRENT_TIMESTAMP, NULL),
	        (20, 'delete_client', 'api', CURRENT_TIMESTAMP, NULL),
	        (21, 'register_sale', 'api', CURRENT_TIMESTAMP, NULL),
	        (22, 'list_sale', 'api', CURRENT_TIMESTAMP, NULL),
	        (23, 'edit_sale', 'api', CURRENT_TIMESTAMP, NULL),
	        (24, 'delete_sale', 'api', CURRENT_TIMESTAMP, NULL),
	        (25, 'return', 'api', CURRENT_TIMESTAMP, NULL),
	        (26, 'register_purchase', 'api', CURRENT_TIMESTAMP, NULL),
	        (27, 'list_purchase', 'api', CURRENT_TIMESTAMP, NULL),
	        (28, 'edit_purchase', 'api', CURRENT_TIMESTAMP, NULL),
	        (29, 'delete_purchase', 'api', CURRENT_TIMESTAMP, NULL),
	        (30, 'register_transport', 'api', CURRENT_TIMESTAMP, NULL),
	        (31, 'list_transport', 'api', CURRENT_TIMESTAMP, NULL),
	        (32, 'edit_transport', 'api', CURRENT_TIMESTAMP, NULL),
	        (33, 'delete_transport', 'api', CURRENT_TIMESTAMP, NULL),
	        (34, 'conversions', 'api', CURRENT_TIMESTAMP, NULL),
	        (35, 'kardex', 'api', CURRENT_TIMESTAMP, NULL),
	        (36, 'profile_user', 'api', CURRENT_TIMESTAMP, NULL)
	$f$, tenant_name);

	-- INSERT units
	EXECUTE format($f$
	    INSERT INTO %1$I.units 
	        (id, name, description, state, created_at, updated_at, deleted_at)
	    VALUES
	        (1, 'Unidad', 'La unidad mas pequeña, unidad suelta', 1, '2025-01-13 21:28:31.000', '2025-01-13 21:28:31.000', NULL),
	        (2, 'Caja', 'La unidad que puede contener varios productos o unidades', 1, '2025-01-13 21:29:14.000', '2025-01-13 21:51:09.000', NULL),
	        (3, 'Paquetes', 'Conjunto de artículos o productos empaquetados', 1, '2025-01-14 04:15:46.000', '2025-01-14 04:15:46.000', NULL),
	        (4, 'Kit', 'Conjunto de artículos o elementos que se agrupan', 1, '2025-01-14 04:16:06.000', '2025-01-14 04:16:06.000', NULL)
	$f$, tenant_name);

	-- Insertar relaciones rol-modelo en el esquema del tenant
	EXECUTE format($f$
	    INSERT INTO %1$I.model_has_roles 
	        (role_id, model_type, model_id)
	    VALUES
	        (1, 'App\Models\Role', 1)
	$f$, tenant_name);
	
	-- adecuaciones
	EXECUTE format('
	    ALTER TABLE %I.transports ADD importe float8 DEFAULT 0 NOT NULL;
	', tenant_name);
	EXECUTE format('
	    ALTER TABLE %I.transports ADD igv float8 DEFAULT 0 NOT NULL;
	', tenant_name);
	EXECUTE format('
	    ALTER TABLE %I.transports ADD description text NULL;
	', tenant_name);
	EXECUTE format('
	    ALTER TABLE %I.transports ADD date_entrega timestamp NULL;
	', tenant_name);
	EXECUTE format('
	    ALTER TABLE %I.transports ADD created_at timestamp NULL;
	', tenant_name);
	EXECUTE format('
	    ALTER TABLE %I.transports ADD updated_at timestamp NULL;
	', tenant_name);
	EXECUTE format('
	    ALTER TABLE %I.transports ADD deleted_at timestamp NULL;
	', tenant_name);
	EXECUTE format('
	    ALTER TABLE %I.transports ADD date_salida timestamp NULL;
	', tenant_name);

	-- Insert en sucursales
	EXECUTE format($f$
		INSERT INTO %I.sucursales (id, "name", state, created_at, updated_at, deleted_at, address)
		VALUES (1, 'Principal', 1, '2025-08-13 18:07:00.000', NULL, NULL, 'Ciudad')
	$f$, tenant_name);

	-- Insert en model_has_permissions
	FOR i IN 1..35 LOOP
        EXECUTE format($f$
            INSERT INTO %I.model_has_permissions (permission_id, model_type, model_id)
            VALUES (%s, 'App\Models\User', 1)
        $f$, tenant_name, i);
    END LOOP;

	FOR i IN 1..35 LOOP
        EXECUTE format($f$
            INSERT INTO %I.role_has_permissions (permission_id, role_id)
            VALUES (%s, 1)
        $f$, tenant_name, i);
    END LOOP;
	  



END;
$procedure$
;
