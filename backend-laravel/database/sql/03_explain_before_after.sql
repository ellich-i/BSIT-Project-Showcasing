-- Index evidence. Run after PerformanceSeeder (about 20,000 rows).
-- Run as the owner so RLS does not change the plan: psql -U postgres -d showcase_dev -f this_file
-- The gallery query (approved, newest first, 12 rows):
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, title FROM projects WHERE status = 'approved' ORDER BY created_at DESC LIMIT 12;

-- BEFORE: drop the partial index and compare (the plan changes to Seq Scan + Sort)
DROP INDEX IF EXISTS projects_gallery_idx;
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, title FROM projects WHERE status = 'approved' ORDER BY created_at DESC LIMIT 12;

-- AFTER: recreate it (same definition as the migration)
CREATE INDEX projects_gallery_idx ON projects (created_at DESC) WHERE status = 'approved';
ANALYZE projects;
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, title FROM projects WHERE status = 'approved' ORDER BY created_at DESC LIMIT 12;
