-- AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
-- ============================================================
-- Studio Visio: paint shop database (schema + starter catalogue)
-- ------------------------------------------------------------
-- Every table is prefixed sv_ so the shop can share the single
-- database the live host allows (ecommerce_2026A_andrew_quarcoo)
-- with the lab's shoppn tables without touching them.
--
-- Import (local):
--   mysql -u root -e "CREATE DATABASE IF NOT EXISTS studiovisio
--                     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
--   mysql -u root studiovisio < database/studiovisio.sql
-- Import (live): phpMyAdmin → select the database → Import.
--
-- Re-importing drops and recreates only the sv_ tables.
--
-- First admin: register on the site, then
--   php tools/make_admin.php you@example.com
-- (or UPDATE sv_customers SET user_role = 1 WHERE email = '...').
--
-- Money is DECIMAL(10,2) in cedis. Paint prices live per tin size
-- (sv_product_sizes) and are scaled by the finish (sv_finishes), so
-- a 4 L tin of Silk costs the 4 L price × 1.15.
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS sv_payments;
DROP TABLE IF EXISTS sv_order_items;
DROP TABLE IF EXISTS sv_orders;
DROP TABLE IF EXISTS sv_cart;
DROP TABLE IF EXISTS sv_colour_requests;
DROP TABLE IF EXISTS sv_product_sizes;
DROP TABLE IF EXISTS sv_products;
DROP TABLE IF EXISTS sv_categories;
DROP TABLE IF EXISTS sv_tin_sizes;
DROP TABLE IF EXISTS sv_finishes;
DROP TABLE IF EXISTS sv_colours;
DROP TABLE IF EXISTS sv_collections;
DROP TABLE IF EXISTS sv_customers;
DROP TABLE IF EXISTS sv_settings;
DROP TABLE IF EXISTS sv_rate_limits;
DROP TABLE IF EXISTS sv_audit_log;

SET FOREIGN_KEY_CHECKS = 1;

-- ── customers ───────────────────────────────────────────────
-- customer_type is who the Design Studio is serving: homeowners,
-- interior designers, contractors and businesses buy differently,
-- and the dashboard reports sales by type.
CREATE TABLE sv_customers (
  customer_id   INT          NOT NULL AUTO_INCREMENT,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  phone         VARCHAR(20)  NOT NULL,
  city          VARCHAR(60)  NOT NULL,
  address       VARCHAR(255) DEFAULT NULL,
  customer_type ENUM('homeowner','designer','contractor','business') NOT NULL DEFAULT 'homeowner',
  company       VARCHAR(100) DEFAULT NULL,
  user_role     TINYINT      NOT NULL DEFAULT 2,       -- 1 = admin, 2 = customer
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id),
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── colour card ─────────────────────────────────────────────
CREATE TABLE sv_collections (
  collection_id INT          NOT NULL AUTO_INCREMENT,
  name          VARCHAR(60)  NOT NULL,
  description   VARCHAR(255) DEFAULT NULL,
  sort_order    INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (collection_id),
  UNIQUE KEY uq_collection_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sv_colours (
  colour_id     INT          NOT NULL AUTO_INCREMENT,
  code          VARCHAR(12)  NOT NULL,                 -- SV-402
  name          VARCHAR(60)  NOT NULL,
  hex           CHAR(7)      NOT NULL,                 -- #8fb8c9
  collection_id INT          NOT NULL,
  description   VARCHAR(255) DEFAULT NULL,
  is_active     TINYINT      NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (colour_id),
  UNIQUE KEY uq_code (code),
  KEY collection_id (collection_id),
  CONSTRAINT fk_colour_collection FOREIGN KEY (collection_id)
      REFERENCES sv_collections (collection_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── catalogue ───────────────────────────────────────────────
CREATE TABLE sv_categories (
  cat_id      INT          NOT NULL AUTO_INCREMENT,
  name        VARCHAR(60)  NOT NULL,
  description VARCHAR(255) DEFAULT NULL,
  sort_order  INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (cat_id),
  UNIQUE KEY uq_cat_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sv_finishes (
  finish_id   INT          NOT NULL AUTO_INCREMENT,
  name        VARCHAR(30)  NOT NULL,
  multiplier  DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  description VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (finish_id),
  UNIQUE KEY uq_finish_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sv_tin_sizes (
  size_id INT          NOT NULL AUTO_INCREMENT,
  litres  DECIMAL(5,2) NOT NULL,
  label   VARCHAR(20)  NOT NULL,                       -- "4 L"
  PRIMARY KEY (size_id),
  UNIQUE KEY uq_litres (litres)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: 'paint'  sold by tin size (sv_product_sizes), coloured if tintable
--       'tester' a 250 ml pot of one colour at a fixed price
--       'item'   tools and accessories at a fixed price
CREATE TABLE sv_products (
  product_id  INT           NOT NULL AUTO_INCREMENT,
  cat_id      INT           NOT NULL,
  name        VARCHAR(100)  NOT NULL,
  kind        ENUM('paint','tester','item') NOT NULL DEFAULT 'item',
  tintable    TINYINT       NOT NULL DEFAULT 0,        -- paint mixed to a colour
  surface     ENUM('interior','exterior','both') DEFAULT NULL,
  coverage    DECIMAL(4,1)  DEFAULT NULL,              -- m² per litre per coat
  price       DECIMAL(10,2) DEFAULT NULL,              -- testers and items
  description VARCHAR(1000) DEFAULT NULL,
  image       VARCHAR(100)  DEFAULT NULL,
  is_active   TINYINT       NOT NULL DEFAULT 1,
  created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (product_id),
  KEY cat_id (cat_id),
  CONSTRAINT fk_product_cat FOREIGN KEY (cat_id)
      REFERENCES sv_categories (cat_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sv_product_sizes (
  product_id INT           NOT NULL,
  size_id    INT           NOT NULL,
  price      DECIMAL(10,2) NOT NULL,                   -- price of one tin, base finish
  PRIMARY KEY (product_id, size_id),
  CONSTRAINT fk_ps_product FOREIGN KEY (product_id)
      REFERENCES sv_products (product_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ps_size FOREIGN KEY (size_id)
      REFERENCES sv_tin_sizes (size_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── cart ────────────────────────────────────────────────────
-- owner_key is 'c:<customer_id>' for a signed-in customer and
-- 'g:<random token>' for a guest; the guest's lines move to the
-- customer at login. line_key identifies "the same thing" (product,
-- colour, finish, size) so adding it again raises the quantity;
-- a UNIQUE index over nullable columns would not, as NULLs differ.
CREATE TABLE sv_cart (
  cart_id     INT         NOT NULL AUTO_INCREMENT,
  owner_key   VARCHAR(40) NOT NULL,
  line_key    VARCHAR(80) NOT NULL,
  product_id  INT         NOT NULL,
  colour_id   INT         DEFAULT NULL,
  custom_hex  CHAR(7)     DEFAULT NULL,                -- a Design Studio colour match
  finish_id   INT         DEFAULT NULL,
  size_id     INT         DEFAULT NULL,
  qty         INT         NOT NULL DEFAULT 1,
  added_at    TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cart_id),
  UNIQUE KEY uq_line (owner_key, line_key),
  KEY product_id (product_id),
  CONSTRAINT fk_cart_product FOREIGN KEY (product_id)
      REFERENCES sv_products (product_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_cart_colour FOREIGN KEY (colour_id)
      REFERENCES sv_colours (colour_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_cart_finish FOREIGN KEY (finish_id)
      REFERENCES sv_finishes (finish_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_cart_size FOREIGN KEY (size_id)
      REFERENCES sv_tin_sizes (size_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── orders ──────────────────────────────────────────────────
-- An order is written as 'pending' when the customer presses Pay,
-- with its own Paystack reference and a snapshot of the cart. The
-- payment is then matched to the order by that reference, which is
-- what lets the webhook (no session) and a late Mobile Money approval
-- settle the right order.
CREATE TABLE sv_orders (
  order_id         INT           NOT NULL AUTO_INCREMENT,
  customer_id      INT           NOT NULL,
  invoice_no       VARCHAR(20)   DEFAULT NULL,         -- set when paid: SV-2611-0007
  reference        VARCHAR(60)   NOT NULL,
  status           ENUM('pending','paid','processing','ready','delivered','cancelled') NOT NULL DEFAULT 'pending',
  fulfilment       ENUM('delivery','pickup') NOT NULL DEFAULT 'delivery',
  contact_phone    VARCHAR(20)   NOT NULL,
  delivery_address VARCHAR(255)  DEFAULT NULL,
  city             VARCHAR(60)   DEFAULT NULL,
  notes            VARCHAR(500)  DEFAULT NULL,
  subtotal         DECIMAL(10,2) NOT NULL,
  delivery_fee     DECIMAL(10,2) NOT NULL DEFAULT 0,
  total            DECIMAL(10,2) NOT NULL,
  cart_hash        CHAR(40)      DEFAULT NULL,         -- which cart this was paid from
  created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at          DATETIME      DEFAULT NULL,
  PRIMARY KEY (order_id),
  UNIQUE KEY uq_reference (reference),
  UNIQUE KEY uq_invoice (invoice_no),
  KEY customer_id (customer_id),
  KEY status (status),
  CONSTRAINT fk_order_customer FOREIGN KEY (customer_id)
      REFERENCES sv_customers (customer_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Line items are copied, not referenced: a receipt must still say
-- what was bought after a product is renamed or repriced.
CREATE TABLE sv_order_items (
  item_id      INT           NOT NULL AUTO_INCREMENT,
  order_id     INT           NOT NULL,
  product_id   INT           DEFAULT NULL,
  product_name VARCHAR(100)  NOT NULL,
  kind         VARCHAR(10)   NOT NULL,
  colour_code  VARCHAR(12)   DEFAULT NULL,
  colour_name  VARCHAR(60)   DEFAULT NULL,
  hex          CHAR(7)       DEFAULT NULL,
  finish       VARCHAR(30)   DEFAULT NULL,
  size_label   VARCHAR(20)   DEFAULT NULL,
  litres       DECIMAL(7,2)  DEFAULT NULL,             -- litres per unit, for reports
  unit_price   DECIMAL(10,2) NOT NULL,
  qty          INT           NOT NULL,
  line_total   DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (item_id),
  KEY order_id (order_id),
  KEY product_id (product_id),
  CONSTRAINT fk_item_order FOREIGN KEY (order_id)
      REFERENCES sv_orders (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_item_product FOREIGN KEY (product_id)
      REFERENCES sv_products (product_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per Paystack reference, enforced by the database so the
-- browser callback and the webhook cannot both record one payment.
CREATE TABLE sv_payments (
  payment_id  INT           NOT NULL AUTO_INCREMENT,
  order_id    INT           NOT NULL,
  customer_id INT           NOT NULL,
  amount      DECIMAL(10,2) NOT NULL,
  currency    VARCHAR(3)    NOT NULL DEFAULT 'GHS',
  reference   VARCHAR(60)   NOT NULL,
  channel     VARCHAR(30)   DEFAULT NULL,              -- card, mobile_money, ...
  paid_at     DATETIME      NOT NULL,
  PRIMARY KEY (payment_id),
  UNIQUE KEY uq_pay_reference (reference),
  KEY order_id (order_id),
  CONSTRAINT fk_pay_order FOREIGN KEY (order_id)
      REFERENCES sv_orders (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pay_customer FOREIGN KEY (customer_id)
      REFERENCES sv_customers (customer_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Design Studio colour-match requests ─────────────────────
CREATE TABLE sv_colour_requests (
  request_id  INT           NOT NULL AUTO_INCREMENT,
  customer_id INT           NOT NULL,
  target_hex  CHAR(7)       DEFAULT NULL,
  description VARCHAR(1000) NOT NULL,
  photo       VARCHAR(100)  DEFAULT NULL,
  status      ENUM('new','mixing','ready','closed') NOT NULL DEFAULT 'new',
  staff_note  VARCHAR(500)  DEFAULT NULL,
  created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  KEY customer_id (customer_id),
  CONSTRAINT fk_req_customer FOREIGN KEY (customer_id)
      REFERENCES sv_customers (customer_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── settings the admin can change ───────────────────────────
CREATE TABLE sv_settings (
  name  VARCHAR(50)  NOT NULL,
  value VARCHAR(255) NOT NULL,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── security: rate limits and the audit log (core/security.php) ──
-- Rate-limit keys are SHA-256 hashes, so no email or address is stored.
CREATE TABLE sv_rate_limits (
  bucket       VARCHAR(30) NOT NULL,
  key_hash     CHAR(64)    NOT NULL,
  hits         INT         NOT NULL DEFAULT 0,
  window_start INT         NOT NULL,              -- unix time
  PRIMARY KEY (bucket, key_hash),
  KEY window_start (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sv_audit_log (
  log_id      INT          NOT NULL AUTO_INCREMENT,
  customer_id INT          DEFAULT NULL,         -- who was signed in, if anyone
  action      VARCHAR(40)  NOT NULL,             -- login_failed, order_status, ...
  detail      VARCHAR(255) DEFAULT NULL,
  ip          VARCHAR(45)  NOT NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY action (action),
  KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Starter catalogue
-- ============================================================

INSERT INTO sv_settings (name, value) VALUES
  ('delivery_fee',       '40'),
  ('free_delivery_over', '1500'),
  ('studio_phone',       '+233 20 158 8243'),
  ('whatsapp_number',    '233201588243'),
  ('studio_address',     'UNN House, near Agazu Homes, Community 25, Tema'),
  ('studio_hours',       'Mon–Sat, 8:00–18:00');

INSERT INTO sv_collections (collection_id, name, description, sort_order) VALUES
  (1, 'Whites & Off-whites', 'Clean, bright bases for any room.', 1),
  (2, 'Warm Neutrals', 'Soft sand and shea tones that sit well with wood and rattan.', 2),
  (3, 'Earth & Clay', 'Laterite reds, clay and kente gold.', 3),
  (4, 'Greens', 'From Aburi fern to deep forest.', 4),
  (5, 'Blues', 'Calm surf blues to indigo dye.', 5),
  (6, 'Bold', 'Statement colours for one wall, a door or a shopfront.', 6);

INSERT INTO sv_colours (code, name, hex, collection_id, description) VALUES
  ('SV-001', 'Cotton Tree White', '#f7f5ef', 1, 'A warm white that never looks cold.'),
  ('SV-002', 'Chalk',             '#f2efe6', 1, 'Soft, slightly grey white for ceilings and trims.'),
  ('SV-003', 'Coconut Milk',      '#f4ecdd', 1, 'Creamy white for living rooms.'),
  ('SV-004', 'Morning Dew',       '#eef1ee', 1, 'A white with a breath of green.'),
  ('SV-005', 'Pure Brilliant',    '#fbfbf9', 1, 'The brightest white on the card.'),
  ('SV-101', 'Shea Butter',       '#efe6d4', 2, NULL),
  ('SV-102', 'Harmattan Haze',    '#e4d6bf', 2, NULL),
  ('SV-103', 'Cape Coast Sand',   '#d8c3a0', 2, NULL),
  ('SV-104', 'Calico',            '#f3efe6', 2, NULL),
  ('SV-105', 'Linen Thread',      '#d9d2c3', 2, NULL),
  ('SV-201', 'Laterite',          '#a8532f', 3, NULL),
  ('SV-202', 'Kumasi Clay',       '#c27a55', 3, NULL),
  ('SV-203', 'Cocoa Bean',        '#5a3a29', 3, NULL),
  ('SV-204', 'Kente Gold',        '#d9a033', 3, NULL),
  ('SV-205', 'Sunset at Labadi',  '#e08a5a', 3, NULL),
  ('SV-301', 'Aburi Fern',        '#5f7a4a', 4, NULL),
  ('SV-302', 'Palm Frond',        '#3f5e3a', 4, NULL),
  ('SV-303', 'Sage Market',       '#a7b39a', 4, NULL),
  ('SV-304', 'Moringa',           '#8c9f5c', 4, NULL),
  ('SV-305', 'Forest Reserve',    '#2d4434', 4, NULL),
  ('SV-401', 'Volta Blue',        '#2f5d7c', 5, NULL),
  ('SV-402', 'Labadi Surf',       '#8fb8c9', 5, NULL),
  ('SV-403', 'Indigo Dye',        '#2b3553', 5, NULL),
  ('SV-404', 'Morning Mist',      '#c9d7dc', 5, NULL),
  ('SV-405', 'Lagoon',            '#3f8a8c', 5, NULL),
  ('SV-501', 'Hibiscus',          '#b23a48', 6, NULL),
  ('SV-502', 'Mango Ripe',        '#f0a830', 6, NULL),
  ('SV-503', 'Plantain Leaf',     '#4b8b3b', 6, NULL),
  ('SV-504', 'Charcoal Pot',      '#33302e', 6, NULL),
  ('SV-505', 'Tro-tro Yellow',    '#f2c230', 6, NULL);

INSERT INTO sv_finishes (finish_id, name, multiplier, description) VALUES
  (1, 'Matt',  1.00, 'Flat and velvety. Hides small marks in plaster; best for living rooms, bedrooms and ceilings.'),
  (2, 'Silk',  1.15, 'A soft sheen you can wipe clean. Good for hallways, kitchens and children''s rooms.'),
  (3, 'Gloss', 1.30, 'Hard-wearing high shine for doors, window frames, trims and metal.');

INSERT INTO sv_tin_sizes (size_id, litres, label) VALUES
  (1, 1.00, '1 L'), (2, 4.00, '4 L'), (3, 20.00, '20 L');

INSERT INTO sv_categories (cat_id, name, description, sort_order) VALUES
  (1, 'Interior Paint', 'Emulsions for walls and ceilings, mixed to any colour on the card.', 1),
  (2, 'Exterior Paint', 'Weatherproof paint for walls, fences and shopfronts.', 2),
  (3, 'Primers & Undercoats', 'Seal new plaster and blocks so the colour coat goes further.', 3),
  (4, 'Testers', '250 ml pots to try a colour on your wall before you commit.', 4),
  (5, 'Tools & Accessories', 'Rollers, brushes, trays and tape.', 5);

INSERT INTO sv_products (product_id, cat_id, name, kind, tintable, surface, coverage, price, description, image) VALUES
  (1, 1, 'Visio Interior Emulsion', 'paint', 1, 'interior', 12.0, NULL,
      'Our everyday wall paint: low odour, quick drying and easy to clean. One litre covers about 12 m² per coat on smooth, primed plaster.', 'tin-interior.svg'),
  (2, 1, 'Visio Kitchen & Bath', 'paint', 1, 'interior', 11.0, NULL,
      'Moisture- and mould-resistant emulsion for kitchens, bathrooms and laundry rooms. Scrubbable once cured.', 'tin-kitchen.svg'),
  (3, 2, 'Visio Weathercoat Exterior', 'paint', 1, 'exterior', 10.0, NULL,
      'Made for the Ghanaian sun and rainy season: UV-stable colour, rain-resistant within two hours, and it lets walls breathe so it will not blister.', 'tin-exterior.svg'),
  (4, 3, 'Visio Plaster Primer', 'paint', 0, 'both', 10.0, NULL,
      'White sealing primer for new plaster, cement blocks and patched walls. Use one coat before your colour coats.', 'tin-primer.svg'),
  (5, 4, 'Colour Tester 250 ml', 'tester', 1, 'both', NULL, 35.00,
      'A 250 ml pot of any colour on the card, enough to paint a 1 m² patch twice. Live with it for a day or two before you buy.', 'tester.svg'),
  (6, 5, 'Roller Set 9"', 'item', 0, NULL, NULL, 65.00,
      'Medium-pile 9-inch roller, frame and extension-ready handle. Right for emulsion on plaster.', 'roller.svg'),
  (7, 5, 'Brush Set (3 pieces)', 'item', 0, NULL, NULL, 45.00,
      '1", 2" and 3" synthetic brushes for cutting in, trims and doors.', 'brush.svg'),
  (8, 5, 'Paint Tray', 'item', 0, NULL, NULL, 25.00,
      'Sturdy 9-inch tray with a ridged slope.', 'tray.svg'),
  (9, 5, 'Masking Tape 48 mm', 'item', 0, NULL, NULL, 18.00,
      'Clean-release tape for sharp lines along ceilings, skirting and window frames.', 'tape.svg'),
  (10, 5, 'Dust Sheet 3.6 × 2.7 m', 'item', 0, NULL, NULL, 40.00,
      'Reusable cotton-backed sheet to protect floors and furniture.', 'sheet.svg');

-- Tin prices (base finish). The 4 L and 20 L tins work out cheaper per
-- litre, and the paint calculator picks the cheapest mix of tins.
INSERT INTO sv_product_sizes (product_id, size_id, price) VALUES
  (1, 1, 85.00),  (1, 2, 300.00), (1, 3, 1350.00),
  (2, 1, 110.00), (2, 2, 395.00),
  (3, 1, 110.00), (3, 2, 395.00), (3, 3, 1750.00),
  (4, 2, 220.00), (4, 3, 990.00);
