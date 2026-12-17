-- DBA audit: run in psql against showcase_dev. Each block answers one question.

-- 1. Which tables have Row Level Security on?
SELECT relname, relrowsecurity AS rls_on, relforcerowsecurity AS forced
FROM pg_class WHERE relnamespace = 'public'::regnamespace AND relkind = 'r' ORDER BY relname;

-- 2. Every policy
SELECT tablename, policyname, cmd, roles, qual, with_check FROM pg_policies WHERE schemaname = 'public' ORDER BY tablename, policyname;

-- 3. Roles and their dangerous flags (app role must NOT be superuser or bypassrls)
SELECT rolname, rolsuper, rolbypassrls, rolcreatedb, rolcanlogin FROM pg_roles WHERE rolname IN ('showcase_app', 'postgres');

-- 4. Privileges granted to the app role
SELECT table_name, string_agg(privilege_type, ', ' ORDER BY privilege_type) AS privileges
FROM information_schema.role_table_grants WHERE grantee = 'showcase_app' AND table_schema = 'public' GROUP BY table_name ORDER BY table_name;

-- 5. All indexes
SELECT tablename, indexname, indexdef FROM pg_indexes WHERE schemaname = 'public' ORDER BY tablename, indexname;

-- 6. Index usage (idx_scan = 0 after real traffic means an unused index)
SELECT relname AS table, indexrelname AS index, idx_scan FROM pg_stat_user_indexes ORDER BY idx_scan;

-- 7. Foreign keys without a supporting index
SELECT c.conrelid::regclass AS table, c.conname AS fk
FROM pg_constraint c WHERE c.contype = 'f'
AND NOT EXISTS (SELECT 1 FROM pg_index i WHERE i.indrelid = c.conrelid AND (i.indkey::int2[])[0] = c.conkey[1]);

-- 8. Table sizes
SELECT relname, pg_size_pretty(pg_total_relation_size(oid)) AS size FROM pg_class
WHERE relnamespace = 'public'::regnamespace AND relkind = 'r' ORDER BY pg_total_relation_size(oid) DESC;
