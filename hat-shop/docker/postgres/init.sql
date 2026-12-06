-- Runs once, when the database volume is first created.
-- The development database (hats_dev) is created by POSTGRES_DB; tests use their own database.
CREATE DATABASE hats_testing OWNER hats;
