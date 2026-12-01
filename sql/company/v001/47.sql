--
-- ADD WALLET SUBSCRIPTIONS TABLE
--

CREATE TABLE IF NOT EXISTS wallet_subscriptions
(
    employee_id       INTEGER PRIMARY KEY REFERENCES employees(id) NOT NULL,
    subscribed        BOOLEAN NOT NULL DEFAULT FALSE,
    updated_on        TIMESTAMP WITHOUT TIME ZONE NOT NULL,
    updated_by_user_id INTEGER NOT NULL,
    spendl_user_id    VARCHAR
);

CREATE TABLE IF NOT EXISTS wallet_histories
(
    id                          SERIAL PRIMARY KEY NOT NULL,
    payrun_id                   INTEGER REFERENCES payruns(id) NOT NULL,
    payslip_id                  INTEGER REFERENCES payslips(id) NOT NULL,
    employee_id                 INTEGER REFERENCES employees(id) NOT NULL,
    idempotency_key             VARCHAR(200) NOT NULL,
    http_status                 INTEGER NOT NULL,
    transport_ok                BOOLEAN NOT NULL,
    response_status             VARCHAR,
    spendl_payslip_id           VARCHAR,
    spendl_user_id              VARCHAR,
    idempotent_replay           BOOLEAN NOT NULL DEFAULT FALSE,
    error_type                  VARCHAR,
    error_message               TEXT,
    response_body               JSONB,
    created_on                  TIMESTAMP WITHOUT TIME ZONE NOT NULL,
    document_http_status        INTEGER,
    document_transport_ok       BOOLEAN,
    document_status             VARCHAR,
    document_error_type         VARCHAR,
    document_error_message      TEXT,
    document_response_body      JSONB,
    document_uploaded_on        TIMESTAMP WITHOUT TIME ZONE
);

--
-- ADD LOOKUP INDEXES
--

CREATE INDEX IF NOT EXISTS wallet_histories_payrun_id_idx
ON wallet_histories(payrun_id);

CREATE INDEX IF NOT EXISTS wallet_histories_payslip_id_idx
ON wallet_histories(payslip_id);

CREATE INDEX IF NOT EXISTS wallet_histories_employee_id_idx
ON wallet_histories(employee_id);

CREATE INDEX IF NOT EXISTS wallet_histories_idempotency_key_idx
ON wallet_histories(idempotency_key);

--
-- ADD PAYACCSYS PAYMENTS INTEGRATED TABLES
--

--SUPPLIER TABLE
CREATE TABLE IF NOT EXISTS payments_integrated_suppliers
(
    id                  SERIAL PRIMARY KEY,
    employee_id         INTEGER NOT NULL REFERENCES employees(id),
    unique_reference    VARCHAR NOT NULL,
    supplier_code       VARCHAR,
    supplier_type       VARCHAR NOT NULL,
    created_on          TIMESTAMP WITHOUT TIME ZONE NOT NULL,

    CONSTRAINT payments_integrated_suppliers_employee_uq
        UNIQUE (employee_id),

    CONSTRAINT payments_integrated_suppliers_reference_uq
        UNIQUE (unique_reference),

    CONSTRAINT payments_integrated_suppliers_code_uq
        UNIQUE (supplier_code)
);

--BATCH TABLE
CREATE TABLE IF NOT EXISTS payments_integrated_batches
(
    id                  SERIAL PRIMARY KEY,
    payrun_id           INTEGER NOT NULL REFERENCES payruns(id),

     -- Submitted values
    batch_description   VARCHAR NOT NULL,
    payment_date        DATE NOT NULL,
    payee_reference     VARCHAR NOT NULL,
    payment_option      VARCHAR NOT NULL,

    -- Local processing state
    local_status        VARCHAR NOT NULL,

    -- Returned values
    provider_status     VARCHAR,
    batch_reference     VARCHAR,

    created_on          TIMESTAMP WITHOUT TIME ZONE NOT NULL,
    responded_on        TIMESTAMP WITHOUT TIME ZONE
);

--BATCH PAYMENTS TABLE
CREATE TABLE IF NOT EXISTS payments_integrated_batch_payments
(
    id                      SERIAL PRIMARY KEY,
    batch_id                INTEGER NOT NULL REFERENCES payments_integrated_batches(id),
    payslip_id              INTEGER NOT NULL REFERENCES payslips(id),
    supplier_id             INTEGER NOT NULL REFERENCES payments_integrated_suppliers(id),

    -- Submitted values
    custom                  VARCHAR NOT NULL,
    amount                  NUMERIC(15,2) NOT NULL,

    -- Local processing state
    local_status            VARCHAR NOT NULL,

    -- Returned values
    payment_status          VARCHAR,
    payment_reference       VARCHAR,
    returned_amount         NUMERIC(15,2),
    message                 VARCHAR,
    product_service_type    VARCHAR,

    created_on                  TIMESTAMP WITHOUT TIME ZONE NOT NULL,
    responded_on                TIMESTAMP WITHOUT TIME ZONE,

    CONSTRAINT payments_integrated_batch_payments_batch_payslip_uq
        UNIQUE (batch_id, payslip_id),

    CONSTRAINT payments_integrated_batch_payments_batch_custom_uq
        UNIQUE (batch_id, custom)
);

--INDEX SECTION
CREATE INDEX IF NOT EXISTS payments_integrated_batches_payrun_id_idx
ON payments_integrated_batches(payrun_id);

CREATE INDEX IF NOT EXISTS payments_integrated_batches_reference_idx
ON payments_integrated_batches(batch_reference)
WHERE batch_reference IS NOT NULL;

CREATE INDEX IF NOT EXISTS payments_integrated_batch_payments_payslip_id_idx
ON payments_integrated_batch_payments(payslip_id);

CREATE INDEX IF NOT EXISTS payments_integrated_batch_payments_supplier_id_idx
ON payments_integrated_batch_payments(supplier_id);

CREATE INDEX IF NOT EXISTS payments_integrated_batch_payments_payment_reference_idx
ON payments_integrated_batch_payments(payment_reference)
WHERE payment_reference IS NOT NULL;


--
-- UPDATE DATABASE VERSION
--

INSERT INTO database_updates (major_version, minor_version)
VALUES (1, 47);
