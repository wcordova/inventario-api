-- =============================================================================
-- Logo / contacto del tenant para PDFs (migración)
-- Instalación limpia: columnas incluidas en api/docs/esquemassql.sql
-- =============================================================================

ALTER TABLE public.tenants
    ADD COLUMN IF NOT EXISTS logo varchar(500) NULL,
    ADD COLUMN IF NOT EXISTS email varchar(255) NULL,
    ADD COLUMN IF NOT EXISTS phone varchar(50) NULL;

COMMENT ON COLUMN public.tenants.logo IS
    'Ruta relativa a public/ (ej. moda-logo.png). Si NULL, PDF usa devcreative.png';
COMMENT ON COLUMN public.tenants.email IS 'Correo de contacto en documentos PDF';
COMMENT ON COLUMN public.tenants.phone IS 'Teléfono de contacto en documentos PDF';

-- Dejar NULL para usar el default de app (devcreative.png), o setear uno propio:
-- UPDATE public.tenants SET logo = 'moda-logo.png' WHERE subdomain = 'demo';
