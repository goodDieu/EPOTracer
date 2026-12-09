-- EPOTracer v2 : création (ou mise à niveau) du rôle applicatif et des bases (dev + tests).
-- Script idempotent : peut être relancé sans erreur, que le rôle ou les bases existent déjà ou non.
-- À exécuter avec un superutilisateur PostgreSQL, le mot de passe est passé en variable :
--   sudo -u postgres psql -v mdp='MOT_DE_PASSE_FORT' < scripts/create-database.sql
-- Le même mot de passe doit figurer dans DB_PASSWORD du fichier .env.
-- Si le rôle existe déjà, son mot de passe est remplacé par celui fourni.
\set ON_ERROR_STOP on

SELECT 'CREATE ROLE epotracer' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'epotracer')
\gexec

ALTER ROLE epotracer LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD :'mdp';

SELECT 'CREATE DATABASE epotracer OWNER epotracer ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'epotracer')
\gexec

SELECT 'CREATE DATABASE epotracer_test OWNER epotracer ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'epotracer_test')
\gexec

ALTER DATABASE epotracer OWNER TO epotracer;
ALTER DATABASE epotracer_test OWNER TO epotracer;
REVOKE ALL ON DATABASE epotracer FROM PUBLIC;
REVOKE ALL ON DATABASE epotracer_test FROM PUBLIC;

\connect epotracer
ALTER SCHEMA public OWNER TO epotracer;
\connect epotracer_test
ALTER SCHEMA public OWNER TO epotracer;
