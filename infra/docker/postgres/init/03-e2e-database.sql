-- The end-to-end (browser) tests run against their own database, reset at the start of every run
-- (playwright.config.js). Runs after 02-roles.sql, so the roles exist.
CREATE DATABASE vidyamesh_e2e OWNER vidyamesh_owner;
GRANT CONNECT ON DATABASE vidyamesh_e2e TO vidyamesh_app, vidyamesh_platform;
