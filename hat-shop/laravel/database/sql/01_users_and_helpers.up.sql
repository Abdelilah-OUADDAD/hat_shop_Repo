-- Shop columns on Laravel's default users table + shared helper function.
ALTER TABLE users
    ADD COLUMN role   varchar(20) NOT NULL DEFAULT 'customer',
    ADD COLUMN locale varchar(5)  NOT NULL DEFAULT 'fr',
    ADD COLUMN phone  varchar(20) NULL,
    ADD CONSTRAINT users_role_check CHECK (role IN ('customer', 'admin'));

-- Used by audit/ledger tables that must never be edited or deleted.
CREATE OR REPLACE FUNCTION prevent_modification() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME USING ERRCODE = 'integrity_constraint_violation';
END;
$$;
