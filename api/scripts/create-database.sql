-- EPOTracer v2 : rôle applicatif et bases dédiés (développement + tests).
-- Noms propres à la v2 (epotracer_v2*) pour ne jamais entrer en collision avec d'autres projets.
-- Script idempotent : peut être relancé sans erreur ; il ne supprime jamais rien.
-- À exécuter avec un superutilisateur PostgreSQL, le mot de passe est passé en variable :
--   sudo -u postgres psql -v ON_ERROR_STOP=1 -v mdp='MOT_DE_PASSE_FORT' < scripts/create-database.sql
-- Le même mot de passe doit figurer dans DB_PASSWORD du fichier .env.
\set ON_ERROR_STOP on
SET app.mdp = :'mdp';

-- Rôle : créé s'il est absent, sinon remis aux bons attributs et au mot de passe fourni.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'epotracer_v2') THEN
        EXECUTE format('CREATE ROLE epotracer_v2 WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD %L',
            current_setting('app.mdp'));
    ELSE
        EXECUTE format('ALTER ROLE epotracer_v2 WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT PASSWORD %L',
            current_setting('app.mdp'));
    END IF;
END
$$;
RESET app.mdp;

-- Bases : créées seulement si elles n'existent pas.
SELECT 'CREATE DATABASE epotracer_v2 OWNER epotracer_v2 ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'epotracer_v2')
\gexec

SELECT 'CREATE DATABASE epotracer_v2_test OWNER epotracer_v2 ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'epotracer_v2_test')
\gexec

REVOKE CONNECT ON DATABASE epotracer_v2 FROM PUBLIC;
REVOKE CONNECT ON DATABASE epotracer_v2_test FROM PUBLIC;
GRANT CONNECT ON DATABASE epotracer_v2 TO epotracer_v2;
GRANT CONNECT ON DATABASE epotracer_v2_test TO epotracer_v2;

\connect epotracer_v2
ALTER SCHEMA public OWNER TO epotracer_v2;
\connect epotracer_v2_test
ALTER SCHEMA public OWNER TO epotracer_v2;
