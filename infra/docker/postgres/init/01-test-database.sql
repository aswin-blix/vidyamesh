-- Runs once, when the local PostgreSQL volume is first created.
-- The automated tests use their own database so they never touch development data.
CREATE DATABASE vidyamesh_test OWNER vidyamesh_owner;
