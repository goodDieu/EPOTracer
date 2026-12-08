-- EPOTracer v2 : création du rôle applicatif et des bases (dev + tests).
-- À exécuter avec un superutilisateur PostgreSQL, le mot de passe est passé en variable :
--   sudo -u postgres psql -v mdp='MOT_DE_PASSE_FORT' < scripts/create-database.sql
-- Le même mot de passe doit être reporté dans DB_PASSWORD du fichier .env.
\set ON_ERROR_STOP on

CREATE ROLE epotracer LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD :'mdp';

CREATE DATABASE epotracer OWNER epotracer ENCODING 'UTF8' TEMPLATE template0;
CREATE DATABASE epotracer_test OWNER epotracer ENCODING 'UTF8' TEMPLATE template0;

REVOKE ALL ON DATABASE epotracer FROM PUBLIC;
REVOKE ALL ON DATABASE epotracer_test FROM PUBLIC;

\connect epotracer
ALTER SCHEMA public OWNER TO epotracer;
\connect epotracer_test
ALTER SCHEMA public OWNER TO epotracer;
