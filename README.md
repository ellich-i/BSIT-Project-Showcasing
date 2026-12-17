# BSIT Showcase

Student project portfolio platform (PUP Calauan BSIT).
**Stack:** React + Vite (frontend) · Laravel 13 API with Sanctum (backend) · PostgreSQL with Row Level Security.

## Setup (Windows / any OS)

### 1. Database (once, as the PostgreSQL superuser)
```bash
psql -U postgres -f backend-laravel/database/sql/01_create_roles.sql
```
Change the `showcase_app` password in that file first.

### 2. Backend
```bash
cd backend-laravel
composer install
cp .env.example .env            # then set DB_PASSWORD (showcase_app) and DB_OWNER_PASSWORD (postgres)
php artisan key:generate
php artisan migrate --database=pgsql_owner     # owner role runs migrations
php artisan db:seed --database=pgsql_owner     # demo data (password: password123)
php artisan storage:link
php artisan serve               # http://localhost:8000
```
Demo logins: `admin@showcase.test`, `teacher@showcase.test`, `student1@showcase.test` ... `student5@showcase.test`.
Uploads: raise `upload_max_filesize` and `post_max_size` in php.ini if images are rejected.

### 3. Frontend
```bash
cd frontend
npm install
echo VITE_API_URL=http://localhost:8000 > .env
npm run dev                     # http://localhost:5173
```

### 4. Tests (needs a migrated `showcase_test` database)
```bash
cd backend-laravel
php artisan migrate --database=pgsql_owner --env=testing
php artisan test
```

## Backup and restore
`backend-laravel/scripts/backup.sh|ps1` and `restore.sh|ps1` (pg_dump custom format, restore into a fresh database).

## Database administration files
`backend-laravel/database/sql/` holds role creation, the catalog audit queries and the EXPLAIN before/after script.
Environments: `.env.development.example`, `.env.staging.example`, `.env.production.example`.
