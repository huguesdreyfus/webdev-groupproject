-- ============================================================================
-- Target: MySQL 8.0.16+
-- Conventions: snake_case, singular table names, InnoDB, utf8mb4
-- ============================================================================

DROP DATABASE IF EXISTS db_library;
CREATE DATABASE db_library
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_general_ci;   -- case/accent-insensitive: UNIQUE on email ignores case
USE db_library;

-- ----------------------------------------------------------------------------
-- Catalogue
-- ----------------------------------------------------------------------------

CREATE TABLE publisher (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(255)    NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_publisher_name (name)
) ENGINE=InnoDB;

CREATE TABLE publication (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title           VARCHAR(500)    NOT NULL,
    media_type      ENUM('book','magazine','cd','dvd','vinyl','poster','multimedia','other') NOT NULL,
    year            SMALLINT        NULL,                -- SMALLINT, not YEAR (YEAR only covers 1901-2155)
    publisher_id    BIGINT UNSIGNED NULL,
    isbn            VARCHAR(17)     NULL,                -- string: leading zeros, 'X' check digit; NULL for non-books
    language        VARCHAR(8)      NULL,                -- ISO 639 code, e.g. 'en', 'fr', 'fil'
    description     TEXT            NULL,
    cover_image_url VARCHAR(500)    NULL,
    page_count      SMALLINT UNSIGNED NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_publication_isbn (isbn),               -- multiple NULLs are allowed in MySQL
    KEY idx_publication_publisher (publisher_id),
    KEY idx_publication_media_type (media_type),
    FULLTEXT KEY ft_publication_title (title),
    CONSTRAINT fk_publication_publisher
        FOREIGN KEY (publisher_id) REFERENCES publisher (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_publication_page_count CHECK (page_count IS NULL OR page_count > 0)
) ENGINE=InnoDB;

CREATE TABLE creator (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name    VARCHAR(100)    NULL,                  -- nullable: mononyms, bands, organisations
    last_name     VARCHAR(100)    NOT NULL,
    year_of_birth SMALLINT        NULL,
    year_of_death SMALLINT        NULL,                  -- NULL = living or unknown
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_creator_name (last_name, first_name),
    CONSTRAINT chk_creator_years
        CHECK (year_of_death IS NULL OR year_of_birth IS NULL OR year_of_death >= year_of_birth)
) ENGINE=InnoDB;

CREATE TABLE authorship (
    publication_id BIGINT UNSIGNED NOT NULL,
    creator_id     BIGINT UNSIGNED NOT NULL,
    role           ENUM('author','editor','translator','illustrator',
                        'director','actor','performer','composer','other') NOT NULL DEFAULT 'author',
    position       SMALLINT UNSIGNED NOT NULL DEFAULT 1, -- display/citation order within a role
    PRIMARY KEY (publication_id, creator_id, role),
    KEY idx_authorship_creator (creator_id),
    CONSTRAINT fk_authorship_publication
        FOREIGN KEY (publication_id) REFERENCES publication (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_authorship_creator
        FOREIGN KEY (creator_id) REFERENCES creator (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- A physical copy of a publication.
-- "condition" is a reserved word in MySQL, hence item_condition.
-- "On loan" is deliberately not a status: it is derived from an open row in loan.
CREATE TABLE item (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    publication_id   BIGINT UNSIGNED NOT NULL,
    barcode          VARCHAR(50)     NOT NULL,
    acquisition_date DATE            NOT NULL,
    item_condition   ENUM('new','good','average','bad') NOT NULL DEFAULT 'new',
    status           ENUM('in_circulation','in_repair','lost','withdrawn') NOT NULL DEFAULT 'in_circulation',
    location         VARCHAR(100)    NULL,               -- branch / shelf / call number
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_item_barcode (barcode),
    KEY idx_item_publication (publication_id),
    CONSTRAINT fk_item_publication
        FOREIGN KEY (publication_id) REFERENCES publication (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- People: identity / credentials / library card
-- ----------------------------------------------------------------------------

-- Who the patron is (profile + contact details)
CREATE TABLE person (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name        VARCHAR(100)    NOT NULL,
    last_name         VARCHAR(100)    NOT NULL,
    email             VARCHAR(255)    NULL,
    phone             VARCHAR(30)     NULL,
    address_line1     VARCHAR(255)    NULL,
    address_line2     VARCHAR(255)    NULL,
    city              VARCHAR(100)    NULL,
    postal_code       VARCHAR(20)     NULL,
    country           CHAR(2)         NULL,              -- ISO 3166-1 alpha-2
    status            ENUM('active','suspended','expired') NOT NULL DEFAULT 'active',
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at        TIMESTAMP       NULL,              -- soft delete: keeps loan history intact
    PRIMARY KEY (id),
    UNIQUE KEY uq_person_email (email),                  -- case-insensitive via collation; NULLs allowed
    KEY idx_person_name (last_name, first_name)
) ENGINE=InnoDB;

-- How they log in: strictly 1:1 with person
CREATE TABLE account (
    person_id         BIGINT UNSIGNED NOT NULL,
    password_hash     VARCHAR(255)    NOT NULL,          -- argon2id / bcrypt output, never the password
    role              ENUM('patron','librarian','admin') NOT NULL DEFAULT 'patron',
    email_verified_at TIMESTAMP       NULL,
    last_login_at     TIMESTAMP       NULL,
    failed_attempts   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until      TIMESTAMP       NULL,
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (person_id),
    CONSTRAINT fk_account_person
        FOREIGN KEY (person_id) REFERENCES person (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- The card itself. Its id IS the card number (PRIMARY KEY = NOT NULL + UNIQUE).
-- AUTO_INCREMENT starts at 100000 so card numbers look like card numbers.
CREATE TABLE library_card (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    person_id        BIGINT UNSIGNED NOT NULL,
    issued_at        DATE            NOT NULL DEFAULT (CURRENT_DATE),
    expires_at       DATE            NOT NULL,
    status           ENUM('active','lost','expired','revoked') NOT NULL DEFAULT 'active',
    -- Emulates a partial unique index (MySQL has none): non-NULL only while active,
    -- and UNIQUE ignores NULLs, so at most one active card per person.
    active_person_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (IF(status = 'active', person_id, NULL)) VIRTUAL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_card_one_active_per_person (active_person_id),
    KEY idx_card_person (person_id),
    CONSTRAINT fk_card_person
        FOREIGN KEY (person_id) REFERENCES person (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_card_dates CHECK (expires_at > issued_at)
) ENGINE=InnoDB AUTO_INCREMENT=100000;

-- ----------------------------------------------------------------------------
-- Circulation
-- ----------------------------------------------------------------------------

CREATE TABLE loan (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    person_id     BIGINT UNSIGNED NOT NULL,
    item_id       BIGINT UNSIGNED NOT NULL,
    out_date      DATE            NOT NULL,
    due_date      DATE            NOT NULL,
    in_date       DATE            NULL,                  -- NULL = still on loan
    renewal_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Emulates a partial unique index: an item can have at most one open loan.
    open_item_id  BIGINT UNSIGNED
        GENERATED ALWAYS AS (IF(in_date IS NULL, item_id, NULL)) VIRTUAL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_loan_one_open_per_item (open_item_id),
    KEY idx_loan_person (person_id),
    KEY idx_loan_item (item_id),
    KEY idx_loan_due_date (due_date),
    CONSTRAINT fk_loan_person
        FOREIGN KEY (person_id) REFERENCES person (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_loan_item
        FOREIGN KEY (item_id) REFERENCES item (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_loan_due_date CHECK (due_date >= out_date),
    CONSTRAINT chk_loan_in_date  CHECK (in_date IS NULL OR in_date >= out_date)
) ENGINE=InnoDB;

-- Patrons reserve a title (publication), not a specific copy.
CREATE TABLE reservation (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    person_id      BIGINT UNSIGNED NOT NULL,
    publication_id BIGINT UNSIGNED NOT NULL,
    created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status         ENUM('pending','ready','fulfilled','cancelled','expired') NOT NULL DEFAULT 'pending',
    -- 1 while the reservation is live, NULL otherwise: a person can't hold the
    -- same title twice at once, but can re-reserve after fulfilment/cancellation.
    live_flag      TINYINT
        GENERATED ALWAYS AS (IF(status IN ('pending','ready'), 1, NULL)) VIRTUAL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reservation_one_live (person_id, publication_id, live_flag),
    KEY idx_reservation_publication (publication_id, status),
    CONSTRAINT fk_reservation_person
        FOREIGN KEY (person_id) REFERENCES person (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reservation_publication
        FOREIGN KEY (publication_id) REFERENCES publication (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE fine (
    id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    loan_id   BIGINT UNSIGNED NOT NULL,
    amount    DECIMAL(8,2)    NOT NULL,
    issued_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at   TIMESTAMP       NULL,                      -- NULL = unpaid
    PRIMARY KEY (id),
    KEY idx_fine_loan (loan_id),
    CONSTRAINT fk_fine_loan
        FOREIGN KEY (loan_id) REFERENCES loan (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_fine_amount CHECK (amount > 0)
) ENGINE=InnoDB;
