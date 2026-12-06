CREATE TABLE checkout_sessions (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    cart_id         bigint        NOT NULL REFERENCES carts (id) ON DELETE RESTRICT,
    user_id         bigint        NULL REFERENCES users (id) ON DELETE SET NULL,
    status          varchar(20)   NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'completed', 'cancelled', 'expired')),
    -- Server-side price quote taken when stock was reserved (items only; shipping depends on the city).
    quoted_subtotal numeric(12,2) NOT NULL CHECK (quoted_subtotal >= 0),
    expires_at      timestamptz   NOT NULL,
    completed_at    timestamptz   NULL,
    cancelled_at    timestamptz   NULL,
    created_at      timestamptz   NOT NULL DEFAULT now(),
    updated_at      timestamptz   NOT NULL DEFAULT now()
);
-- At most one live checkout per cart: stops double clicks / two tabs from reserving twice.
CREATE UNIQUE INDEX checkout_sessions_one_active_per_cart_uq ON checkout_sessions (cart_id) WHERE status = 'active';

CREATE TABLE inventory_levels (
    variant_id bigint      PRIMARY KEY REFERENCES product_variants (id) ON DELETE RESTRICT,
    on_hand    integer     NOT NULL DEFAULT 0 CHECK (on_hand >= 0),
    reserved   integer     NOT NULL DEFAULT 0 CHECK (reserved >= 0),
    available  integer     GENERATED ALWAYS AS (on_hand - reserved) STORED,
    updated_at timestamptz NOT NULL DEFAULT now(),
    -- Last line of defence against overselling, even if application code has a bug.
    CONSTRAINT inventory_levels_reserved_lte_on_hand CHECK (reserved <= on_hand)
);
