-- Run ONCE as the PostgreSQL superuser (psql -U postgres -f 01_create_roles.sql)
-- Two roles = least privilege:
--   showcase_app : used by the running app, CANNOT bypass Row Level Security
--   postgres     : owner, only used for migrations
CREATE ROLE showcase_app LOGIN PASSWORD 'change_me_strong_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
CREATE DATABASE showcase_dev;
CREATE DATABASE showcase_test;
GRANT CONNECT ON DATABASE showcase_dev TO showcase_app;
GRANT CONNECT ON DATABASE showcase_test TO showcase_app;
-- Table grants are added by the migration "enable_row_level_security".
