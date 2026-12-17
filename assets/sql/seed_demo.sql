-- ============================================================================
-- seed_demo.sql - Demo seed data for Circulation (Person C)
-- Compatible with assets/sql/db_library.sql (MySQL 8.0.16+)
-- All demo patron accounts use password: password123
-- ============================================================================

USE db_library;

START TRANSACTION;

SET @demo_pw_hash = '$2y$10$e4.Csccb31xWPWjXfLwUb.1n6CfyQTYoyN.BObeb2S0EzCCohka7C';

-- ----------------------------------------------------------------------------
-- 1. Patrons (person + account)
-- ----------------------------------------------------------------------------
INSERT INTO person (first_name, last_name, email, phone, status)
VALUES ('Alice', 'Johnson', 'alice.patron@example.com', '081200000001', 'active');
SET @patron_alice = LAST_INSERT_ID();
INSERT INTO account (person_id, password_hash, role)
VALUES (@patron_alice, @demo_pw_hash, 'patron');

INSERT INTO person (first_name, last_name, email, phone, status)
VALUES ('Budi', 'Santoso', 'budi.patron@example.com', '081200000002', 'active');
SET @patron_budi = LAST_INSERT_ID();
INSERT INTO account (person_id, password_hash, role)
VALUES (@patron_budi, @demo_pw_hash, 'patron');

INSERT INTO person (first_name, last_name, email, phone, status)
VALUES ('Citra', 'Lestari', 'citra.expired@example.com', '081200000003', 'active');
SET @patron_citra = LAST_INSERT_ID();
INSERT INTO account (person_id, password_hash, role)
VALUES (@patron_citra, @demo_pw_hash, 'patron');

INSERT INTO person (first_name, last_name, email, phone, status)
VALUES ('Dani', 'Pratama', 'dani.suspended@example.com', '081200000004', 'suspended');
SET @patron_dani = LAST_INSERT_ID();
INSERT INTO account (person_id, password_hash, role)
VALUES (@patron_dani, @demo_pw_hash, 'patron');

-- ----------------------------------------------------------------------------
-- 2. Library Cards (active & valid, expired, revoked/suspended)
-- ----------------------------------------------------------------------------
INSERT INTO library_card (person_id, issued_at, expires_at, status)
VALUES (@patron_alice, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR), 'active');

INSERT INTO library_card (person_id, issued_at, expires_at, status)
VALUES (@patron_budi, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 6 MONTH), 'active');

INSERT INTO library_card (person_id, issued_at, expires_at, status)
VALUES (@patron_citra, DATE_SUB(CURDATE(), INTERVAL 2 YEAR), DATE_SUB(CURDATE(), INTERVAL 1 MONTH), 'expired');

INSERT INTO library_card (person_id, issued_at, expires_at, status)
VALUES (@patron_dani, DATE_SUB(CURDATE(), INTERVAL 1 YEAR), DATE_ADD(CURDATE(), INTERVAL 6 MONTH), 'revoked');

-- ----------------------------------------------------------------------------
-- 3. Publisher, Publications, and Physical Items (in_circulation)
-- ----------------------------------------------------------------------------
INSERT INTO publisher (name) VALUES ('Demo Circulation Press')
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);
SET @pub_publisher = LAST_INSERT_ID();

INSERT INTO publication (title, media_type, year, publisher_id, isbn, language, page_count)
VALUES ('Clean Code', 'book', 2008, @pub_publisher, '9780132350884', 'en', 464);
SET @pub_1 = LAST_INSERT_ID();

INSERT INTO publication (title, media_type, year, publisher_id, isbn, language, page_count)
VALUES ('Designing Data-Intensive Applications', 'book', 2017, @pub_publisher, '9781449373320', 'en', 616);
SET @pub_2 = LAST_INSERT_ID();

INSERT INTO publication (title, media_type, year, publisher_id, isbn, language, page_count)
VALUES ('The Pragmatic Programmer', 'book', 2019, @pub_publisher, '9780135957059', 'en', 352);
SET @pub_3 = LAST_INSERT_ID();

INSERT INTO item (publication_id, barcode, acquisition_date, item_condition, status, location)
VALUES (@pub_1, 'DEMO-BC-001', DATE_SUB(CURDATE(), INTERVAL 60 DAY), 'good', 'in_circulation', 'Shelf A-01');
SET @item_1 = LAST_INSERT_ID();

INSERT INTO item (publication_id, barcode, acquisition_date, item_condition, status, location)
VALUES (@pub_2, 'DEMO-BC-002', DATE_SUB(CURDATE(), INTERVAL 60 DAY), 'new', 'in_circulation', 'Shelf A-02');
SET @item_2 = LAST_INSERT_ID();

INSERT INTO item (publication_id, barcode, acquisition_date, item_condition, status, location)
VALUES (@pub_3, 'DEMO-BC-003', DATE_SUB(CURDATE(), INTERVAL 60 DAY), 'good', 'in_circulation', 'Shelf A-03');
SET @item_3 = LAST_INSERT_ID();

-- ----------------------------------------------------------------------------
-- 4. Loans (1 Active, 1 Overdue, 1 Returned)
-- ----------------------------------------------------------------------------
-- Active loan (due in the future)
INSERT INTO loan (person_id, item_id, out_date, due_date, in_date, renewal_count)
VALUES (@patron_alice, @item_1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY), NULL, 0);

-- Overdue loan (due date in the past, not yet returned)
INSERT INTO loan (person_id, item_id, out_date, due_date, in_date, renewal_count)
VALUES (@patron_budi, @item_2, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), NULL, 0);

-- Returned loan (in_date filled; item_3 is now available for new checkout)
INSERT INTO loan (person_id, item_id, out_date, due_date, in_date, renewal_count)
VALUES (@patron_alice, @item_3, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_SUB(CURDATE(), INTERVAL 18 DAY), 0);

COMMIT;
