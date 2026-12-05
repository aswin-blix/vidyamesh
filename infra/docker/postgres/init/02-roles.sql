-- Database roles (docs/architecture/03-multi-tenancy.md, section 5.1). Safe to run more than once.
-- The passwords here are for local development and CI only. Production sets its own.
--
--   vidyamesh_owner     owns the tables; used only to run migrations
--   vidyamesh_app       all tenant work; can never bypass row-level security
--   vidyamesh_platform  Super Admin console; sees across tenants
DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'vidyamesh_app') THEN
        CREATE ROLE vidyamesh_app LOGIN PASSWORD 'secret'
            NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
    END IF;

    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'vidyamesh_platform') THEN
        CREATE ROLE vidyamesh_platform LOGIN PASSWORD 'secret'
            NOSUPERUSER BYPASSRLS NOCREATEDB NOCREATEROLE;
    END IF;
END
$$;

GRANT CONNECT ON DATABASE vidyamesh TO vidyamesh_app, vidyamesh_platform;
GRANT CONNECT ON DATABASE vidyamesh_test TO vidyamesh_app, vidyamesh_platform;
