----------------------- ESQUEMA multitenant -----------------------
create table tenants
(
    id         serial
        primary key,
    name       varchar(255)        not null
        unique,
    created_at timestamp default CURRENT_TIMESTAMP,
    subdomain  varchar(255)        not null,
    nit        varchar(20),
    direccion  text,
    state      integer   default 1 not null,
    -- SKU: hybrid=manual si viene / auto si vacío; auto=genera; manual=obligatorio
    sku_mode   varchar(20)         not null default 'hybrid'
        constraint tenants_sku_mode_check check (sku_mode in ('hybrid', 'auto', 'manual')),
    sku_prefix varchar(20)         not null default 'PRD', -- default si producto sin categoría
    sku_pad    smallint            not null default 6,
    logo       varchar(500), -- public/relative path, storage path o URL para PDFs
    email      varchar(255),
    phone      varchar(50)
);

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);

ALTER TABLE public.cache ADD CONSTRAINT cache_key_unique UNIQUE (key);

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration integer NOT NULL
);

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    tenant_id BIGINT REFERENCES tenants(id),
    created_at timestamp(0) without time zone
);

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    tenant_id BIGINT NOT NULL REFERENCES tenants(id),
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);
	
CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    tenant_id BIGINT REFERENCES tenants(id),
    name character varying(255) NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

