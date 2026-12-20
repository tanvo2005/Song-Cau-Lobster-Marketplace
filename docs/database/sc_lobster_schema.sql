-- =====================================================================
-- SC-LOBSTER – Database schema (MySQL 8.0.16+, InnoDB, utf8mb4)
-- Nguồn: PRD v1.1 (03/12/2026). Phạm vi: MVP (+ điểm mở rộng Phase 2 ghi chú cuối file)
-- Quy ước: tiền VNĐ = DECIMAL(15,0); khối lượng = DECIMAL(12,3) kg;
--          trạng thái = VARCHAR + CHECK (dễ đổi hơn ENUM khi nghiệp vụ còn "đề xuất");
--          không dùng ON DELETE CASCADE trên cột có CHECK (giới hạn của MySQL).
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. ĐỊNH DANH & PHÂN QUYỀN  (FR01-06, BR02-03)
-- ---------------------------------------------------------------------
CREATE TABLE roles (
  id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(20) NOT NULL,            -- FARMER | TRADER | CUSTOMER | ADMIN
  name        VARCHAR(60) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB;

CREATE TABLE users (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id           TINYINT UNSIGNED NOT NULL,   -- 1 tài khoản = 1 vai trò (BR02)
  full_name         VARCHAR(120) NOT NULL,
  phone             VARCHAR(20)  NOT NULL,
  email             VARCHAR(190) NULL,
  password          VARCHAR(255) NOT NULL,       -- bcrypt/argon2 (NFR03)
  status            VARCHAR(20)  NOT NULL DEFAULT 'pending',  -- pending | active | locked (FR06)
  email_verified_at DATETIME NULL,
  phone_verified_at DATETIME NULL,
  last_login_at     DATETIME NULL,
  locked_at         DATETIME NULL,
  locked_by         BIGINT UNSIGNED NULL,
  locked_reason     VARCHAR(255) NULL,
  remember_token    VARCHAR(100) NULL,
  created_at        TIMESTAMP NULL,
  updated_at        TIMESTAMP NULL,
  deleted_at        TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_phone (phone),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role_id, status),
  CONSTRAINT fk_users_role   FOREIGN KEY (role_id)   REFERENCES roles (id),
  CONSTRAINT fk_users_locker FOREIGN KEY (locked_by) REFERENCES users (id),
  CONSTRAINT ck_users_status CHECK (status IN ('pending','active','locked'))
) ENGINE=InnoDB;

-- Hồ sơ riêng của thương lái / người mua sỉ
CREATE TABLE trader_profiles (
  user_id       BIGINT UNSIGNED NOT NULL,
  business_name VARCHAR(160) NULL,
  address       VARCHAR(255) NULL,
  note          VARCHAR(500) NULL,
  created_at    TIMESTAMP NULL,
  updated_at    TIMESTAMP NULL,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_trader_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. DANH MỤC (FR50) – PRD chưa chốt nội dung => bảng master do Admin quản lý
-- ---------------------------------------------------------------------
CREATE TABLE areas (                              -- khu vực thuộc Sông Cầu (FR09, FR23)
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id  INT UNSIGNED NULL,
  code       VARCHAR(30) NOT NULL,
  name       VARCHAR(120) NOT NULL,
  level      VARCHAR(20) NOT NULL DEFAULT 'ward',   -- district | ward | zone
  latitude   DECIMAL(10,7) NULL,                    -- tâm khu vực: toạ độ ĐƯỢC công khai
  longitude  DECIMAL(10,7) NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_areas_code (code),
  CONSTRAINT fk_areas_parent FOREIGN KEY (parent_id) REFERENCES areas (id)
) ENGINE=InnoDB;

CREATE TABLE lobster_species (
  id              SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code            VARCHAR(30) NOT NULL,
  name            VARCHAR(100) NOT NULL,
  scientific_name VARCHAR(150) NULL,
  description     VARCHAR(500) NULL,
  sort_order      SMALLINT NOT NULL DEFAULT 0,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_species_code (code)
) ENGINE=InnoDB;

CREATE TABLE size_grades (
  id            SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code          VARCHAR(30) NOT NULL,
  name          VARCHAR(100) NOT NULL,              -- vd: "Size 0.5–0.7 kg/con"
  min_weight_g  INT UNSIGNED NULL,
  max_weight_g  INT UNSIGNED NULL,
  sort_order    SMALLINT NOT NULL DEFAULT 0,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_size_code (code),
  CONSTRAINT ck_size_range CHECK (max_weight_g IS NULL OR min_weight_g IS NULL OR max_weight_g >= min_weight_g)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. HỘ NUÔI – BÈ NUÔI – XÁC MINH  (FR07-12, BR04, BR23-24, NFR05, NFR15)
-- ---------------------------------------------------------------------
CREATE TABLE farms (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_user_id       BIGINT UNSIGNED NOT NULL,
  name                VARCHAR(160) NOT NULL,
  representative_name VARCHAR(120) NOT NULL,
  phone               VARCHAR(20)  NOT NULL,
  address             VARCHAR(255) NOT NULL,
  area_id             INT UNSIGNED NOT NULL,
  description         TEXT NULL,
  verification_status VARCHAR(20) NOT NULL DEFAULT 'unsubmitted', -- cache của verification_requests (FR12)
  verified_at         DATETIME NULL,
  created_at          TIMESTAMP NULL,
  updated_at          TIMESTAMP NULL,
  deleted_at          TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_farms_owner (owner_user_id),         -- MVP: 1 chủ = 1 hộ nuôi (bỏ UNIQUE nếu cần nhiều hộ)
  KEY idx_farms_area (area_id),
  KEY idx_farms_verif (verification_status),
  CONSTRAINT fk_farms_owner FOREIGN KEY (owner_user_id) REFERENCES users (id),
  CONSTRAINT fk_farms_area  FOREIGN KEY (area_id)       REFERENCES areas (id),
  CONSTRAINT ck_farms_verif CHECK (verification_status IN ('unsubmitted','pending','verified','rejected'))
) ENGINE=InnoDB;

CREATE TABLE rafts (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id             BIGINT UNSIGNED NOT NULL,
  code                VARCHAR(30) NOT NULL,
  name                VARCHAR(120) NULL,
  area_id             INT UNSIGNED NOT NULL,
  latitude            DECIMAL(10,7) NULL,            -- RIÊNG TƯ: không trả ra API công khai
  longitude           DECIMAL(10,7) NULL,
  location_visibility VARCHAR(15) NOT NULL DEFAULT 'area_only',  -- area_only | exact (NFR15)
  status              VARCHAR(15) NOT NULL DEFAULT 'active',     -- active | inactive (FR08 "ngừng sử dụng")
  note                VARCHAR(500) NULL,
  created_at          TIMESTAMP NULL,
  updated_at          TIMESTAMP NULL,
  deleted_at          TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rafts_farm_code (farm_id, code),
  KEY idx_rafts_area (area_id),
  CONSTRAINT fk_rafts_farm FOREIGN KEY (farm_id) REFERENCES farms (id),
  CONSTRAINT fk_rafts_area FOREIGN KEY (area_id) REFERENCES areas (id),
  CONSTRAINT ck_rafts_vis    CHECK (location_visibility IN ('area_only','exact')),
  CONSTRAINT ck_rafts_status CHECK (status IN ('active','inactive')),
  CONSTRAINT ck_rafts_exact  CHECK (location_visibility = 'area_only' OR (latitude IS NOT NULL AND longitude IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE verification_requests (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id       BIGINT UNSIGNED NOT NULL,
  status        VARCHAR(15) NOT NULL DEFAULT 'pending',      -- pending | approved | rejected
  submitted_at  DATETIME NOT NULL,
  reviewed_by   BIGINT UNSIGNED NULL,
  reviewed_at   DATETIME NULL,
  review_note   VARCHAR(500) NULL,                           -- lý do từ chối (FR11)
  -- đảm bảo mỗi hộ chỉ có tối đa 1 hồ sơ đang chờ duyệt
  pending_farm_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'pending', farm_id, NULL)) STORED,
  created_at    TIMESTAMP NULL,
  updated_at    TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_verif_one_pending (pending_farm_id),
  KEY idx_verif_queue (status, submitted_at),
  CONSTRAINT fk_verif_farm     FOREIGN KEY (farm_id)     REFERENCES farms (id),
  CONSTRAINT fk_verif_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id),
  CONSTRAINT ck_verif_status   CHECK (status IN ('pending','approved','rejected'))
) ENGINE=InnoDB;

CREATE TABLE verification_documents (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id    BIGINT UNSIGNED NOT NULL,
  doc_type      VARCHAR(30) NOT NULL,                        -- id_card | license | raft_photo | other
  storage_disk  VARCHAR(20) NOT NULL DEFAULT 'private',      -- KHÔNG để ở bucket công khai (NFR05)
  storage_path  VARCHAR(500) NOT NULL,
  original_name VARCHAR(255) NULL,
  mime_type     VARCHAR(100) NULL,
  size_bytes    INT UNSIGNED NULL,
  created_at    TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_vdoc_request (request_id),
  CONSTRAINT fk_vdoc_request FOREIGN KEY (request_id) REFERENCES verification_requests (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. NGUỒN CUNG  (FR13-18, BR05-08)
-- ---------------------------------------------------------------------
CREATE TABLE supply_listings (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id                BIGINT UNSIGNED NOT NULL,
  raft_id                BIGINT UNSIGNED NULL,
  species_id             SMALLINT UNSIGNED NOT NULL,
  size_grade_id          SMALLINT UNSIGNED NOT NULL,
  area_id                INT UNSIGNED NOT NULL,              -- denormalize từ bè/hộ để lọc nhanh (FR23)
  title                  VARCHAR(200) NOT NULL,
  description            TEXT NULL,
  reference_price        DECIMAL(15,0) NULL,                 -- GIÁ THAM KHẢO VNĐ/kg (BR08) – không phải giá giao dịch
  expected_quantity_kg   DECIMAL(12,3) NOT NULL,
  available_quantity_kg  DECIMAL(12,3) NOT NULL,             -- BR07: >= 0
  expected_harvest_date  DATE NULL,
  status                 VARCHAR(20) NOT NULL DEFAULT 'draft',
  rejected_reason        VARCHAR(500) NULL,
  published_at           DATETIME NULL,
  closed_at              DATETIME NULL,
  created_at             TIMESTAMP NULL,
  updated_at             TIMESTAMP NULL,
  deleted_at             TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_listing_search (status, species_id, size_grade_id, area_id),
  KEY idx_listing_qty    (status, available_quantity_kg),
  KEY idx_listing_farm   (farm_id, status),
  FULLTEXT KEY ft_listing_text (title, description) WITH PARSER ngram,
  CONSTRAINT fk_listing_farm    FOREIGN KEY (farm_id)       REFERENCES farms (id),
  CONSTRAINT fk_listing_raft    FOREIGN KEY (raft_id)       REFERENCES rafts (id),
  CONSTRAINT fk_listing_species FOREIGN KEY (species_id)    REFERENCES lobster_species (id),
  CONSTRAINT fk_listing_size    FOREIGN KEY (size_grade_id) REFERENCES size_grades (id),
  CONSTRAINT fk_listing_area    FOREIGN KEY (area_id)       REFERENCES areas (id),
  CONSTRAINT ck_listing_status  CHECK (status IN ('draft','pending_review','open','sold_out','closed','rejected','hidden')),
  CONSTRAINT ck_listing_qty     CHECK (expected_quantity_kg > 0 AND available_quantity_kg >= 0),
  CONSTRAINT ck_listing_price   CHECK (reference_price IS NULL OR reference_price >= 0)
) ENGINE=InnoDB;

CREATE TABLE supply_images (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  listing_id            BIGINT UNSIGNED NOT NULL,
  url                   VARCHAR(500) NOT NULL,
  cloudinary_public_id  VARCHAR(255) NULL,
  sort_order            SMALLINT NOT NULL DEFAULT 0,
  is_cover              TINYINT(1) NOT NULL DEFAULT 0,
  created_at            TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_simg_listing (listing_id, sort_order),
  CONSTRAINT fk_simg_listing FOREIGN KEY (listing_id) REFERENCES supply_listings (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE listing_reviews (                              -- lịch sử kiểm duyệt (FR18, FR49)
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  listing_id  BIGINT UNSIGNED NOT NULL,
  admin_id    BIGINT UNSIGNED NOT NULL,
  action      VARCHAR(15) NOT NULL,                          -- approve | reject | hide | unhide
  reason      VARCHAR(500) NULL,
  created_at  TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_lrev_listing (listing_id, created_at),
  CONSTRAINT fk_lrev_listing FOREIGN KEY (listing_id) REFERENCES supply_listings (id),
  CONSTRAINT fk_lrev_admin   FOREIGN KEY (admin_id)   REFERENCES users (id),
  CONSTRAINT ck_lrev_action  CHECK (action IN ('approve','reject','hide','unhide'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. RFQ – BÁO GIÁ – THƯƠNG LƯỢNG  (FR26-32, BR10-14)
-- ---------------------------------------------------------------------
CREATE TABLE rfqs (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                VARCHAR(30) NOT NULL,
  listing_id          BIGINT UNSIGNED NOT NULL,
  buyer_id            BIGINT UNSIGNED NOT NULL,              -- users (TRADER)
  seller_farm_id      BIGINT UNSIGNED NOT NULL,              -- = listing.farm_id (denormalize để phân quyền/truy vấn)
  species_id          SMALLINT UNSIGNED NOT NULL,
  size_grade_id       SMALLINT UNSIGNED NULL,
  requested_quantity_kg DECIMAL(12,3) NOT NULL,              -- BR11
  target_unit_price   DECIMAL(15,0) NULL,
  needed_by_date      DATE NULL,
  expires_at          DATETIME NULL,
  note                VARCHAR(1000) NULL,
  status              VARCHAR(15) NOT NULL DEFAULT 'new',
  active_buyer_listing_key VARCHAR(45) GENERATED ALWAYS AS (IF(status IN ('sent','responding','quoted'), CONCAT(buyer_id, ':', listing_id), NULL)) STORED NULL, -- bổ sung S4-01b (ADR-0006, migration 2026_12_17_000001)
  sent_at             DATETIME NULL,
  closed_by           BIGINT UNSIGNED NULL,                  -- bổ sung S4-05a (ADR-0006, migration 2026_12_19_000001); NULL khi expired do hệ thống hoặc accepted
  close_reason        VARCHAR(500) NULL,                     -- bổ sung S4-05a (ADR-0006, migration 2026_12_19_000001)
  closed_at           DATETIME NULL,                         -- bổ sung S4-05a (ADR-0006, migration 2026_12_19_000001)
  created_at          TIMESTAMP NULL,
  updated_at          TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rfq_code (code),
  UNIQUE KEY uq_rfq_active_buyer_listing (active_buyer_listing_key), -- bổ sung S4-01b (ADR-0006, migration 2026_12_17_000001)
  KEY idx_rfq_buyer  (buyer_id, status, created_at),
  KEY idx_rfq_seller (seller_farm_id, status, created_at),
  KEY idx_rfq_listing (listing_id),
  KEY idx_rfq_admin  (status, created_at),                   -- bổ sung S4-A1 (ADR-0006 §19, migration 2026_12_20_000001)
  CONSTRAINT fk_rfq_listing FOREIGN KEY (listing_id)     REFERENCES supply_listings (id),
  CONSTRAINT fk_rfq_buyer   FOREIGN KEY (buyer_id)       REFERENCES users (id),
  CONSTRAINT fk_rfq_farm    FOREIGN KEY (seller_farm_id) REFERENCES farms (id),
  CONSTRAINT fk_rfq_species FOREIGN KEY (species_id)     REFERENCES lobster_species (id),
  CONSTRAINT fk_rfq_size    FOREIGN KEY (size_grade_id)  REFERENCES size_grades (id),
  CONSTRAINT fk_rfq_closer  FOREIGN KEY (closed_by)      REFERENCES users (id), -- bổ sung S4-05a (ADR-0006, migration 2026_12_19_000001)
  CONSTRAINT ck_rfq_status  CHECK (status IN ('new','sent','responding','quoted','accepted','rejected','expired','cancelled')),
  CONSTRAINT ck_rfq_qty     CHECK (requested_quantity_kg > 0),
  CONSTRAINT ck_rfq_target_price CHECK (target_unit_price IS NULL OR target_unit_price > 0)  -- bổ sung S4-01 (đã đồng bộ migration 2026_12_16_000001)
) ENGINE=InnoDB;

-- Mỗi dòng = 1 đề xuất (báo giá / counter-offer). BẤT BIẾN sau khi gửi => lịch sử thương lượng (BR12, BR13)
CREATE TABLE quotations (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rfq_id            BIGINT UNSIGNED NOT NULL,
  version_no        SMALLINT UNSIGNED NOT NULL,              -- 1,2,3... trong cùng RFQ
  proposed_by       BIGINT UNSIGNED NOT NULL,
  proposer_side     VARCHAR(10) NOT NULL,                    -- seller | buyer
  unit_price        DECIMAL(15,0) NOT NULL,
  quantity_kg       DECIMAL(12,3) NOT NULL,
  delivery_terms    VARCHAR(500) NULL,
  payment_terms     VARCHAR(500) NULL,                       -- mô tả điều kiện, KHÔNG xử lý tiền (BR18)
  delivery_date     DATE NULL,
  note              VARCHAR(1000) NULL,
  valid_until       DATETIME NULL,
  status            VARCHAR(15) NOT NULL DEFAULT 'sent',     -- sent | countered | accepted | rejected | expired | withdrawn
  accepted_rfq_id   BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'accepted', rfq_id, NULL)) STORED NULL, -- bổ sung S4-03a (ADR-0006, Q-S4-10, migration 2026_12_17_000002)
  responded_by      BIGINT UNSIGNED NULL,
  responded_at      DATETIME NULL,
  reject_reason     VARCHAR(500) NULL,                       -- bổ sung S4-05a (ADR-0006, Q-S4-9, migration 2026_12_19_000001)
  created_at        TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_quote_version (rfq_id, version_no),
  UNIQUE KEY uq_quote_one_accepted (accepted_rfq_id),        -- bổ sung S4-03a (ADR-0006, Q-S4-10, migration 2026_12_17_000002)
  KEY idx_quote_status (rfq_id, status),
  CONSTRAINT fk_quote_rfq       FOREIGN KEY (rfq_id)       REFERENCES rfqs (id),
  CONSTRAINT fk_quote_proposer  FOREIGN KEY (proposed_by)  REFERENCES users (id),
  CONSTRAINT fk_quote_responder FOREIGN KEY (responded_by) REFERENCES users (id),
  CONSTRAINT ck_quote_side   CHECK (proposer_side IN ('seller','buyer')),
  CONSTRAINT ck_quote_status CHECK (status IN ('sent','countered','accepted','rejected','expired','withdrawn')),
  CONSTRAINT ck_quote_vals   CHECK (unit_price > 0 AND quantity_kg > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. ĐƠN HÀNG – CÂN THỰC TẾ – THANH TOÁN NGOẠI TUYẾN – ĐỐI SOÁT (FR33-41, BR14-22, BR26)
-- ---------------------------------------------------------------------
CREATE TABLE orders (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                 VARCHAR(30) NOT NULL,
  rfq_id               BIGINT UNSIGNED NOT NULL,
  quotation_id         BIGINT UNSIGNED NOT NULL,             -- đề xuất đã được chấp nhận (BR14)
  listing_id           BIGINT UNSIGNED NOT NULL,
  buyer_id             BIGINT UNSIGNED NOT NULL,
  seller_farm_id       BIGINT UNSIGNED NOT NULL,
  seller_user_id       BIGINT UNSIGNED NOT NULL,
  species_id           SMALLINT UNSIGNED NOT NULL,
  size_grade_id        SMALLINT UNSIGNED NULL,
  -- SNAPSHOT điều kiện đã thống nhất (không đổi dù listing/báo giá sau này thay đổi) (BR15)
  agreed_quantity_kg   DECIMAL(12,3) NOT NULL,
  agreed_unit_price    DECIMAL(15,0) NOT NULL,
  delivery_terms       VARCHAR(500) NULL,
  payment_terms        VARCHAR(500) NULL,
  expected_delivery_date DATE NULL,
  -- 3 trục trạng thái ĐỘC LẬP (BR20)
  order_status         VARCHAR(25) NOT NULL DEFAULT 'pending_confirmation',
  payment_status       VARCHAR(15) NOT NULL DEFAULT 'unpaid',
  settlement_status    VARCHAR(25) NOT NULL DEFAULT 'not_started',
  cancelled_by         BIGINT UNSIGNED NULL,
  cancel_reason        VARCHAR(500) NULL,
  cancelled_at         DATETIME NULL,
  completed_at         DATETIME NULL,
  row_version          INT UNSIGNED NOT NULL DEFAULT 1,      -- optimistic locking (NFR12)
  created_at           TIMESTAMP NULL,
  updated_at           TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_code (code),
  UNIQUE KEY uq_orders_quotation (quotation_id),             -- 1 thỏa thuận chỉ sinh 1 đơn
  KEY idx_orders_buyer  (buyer_id, order_status, created_at),
  KEY idx_orders_seller (seller_farm_id, order_status, created_at),
  KEY idx_orders_admin  (order_status, payment_status, settlement_status),
  CONSTRAINT fk_ord_rfq       FOREIGN KEY (rfq_id)         REFERENCES rfqs (id),
  CONSTRAINT fk_ord_quote     FOREIGN KEY (quotation_id)   REFERENCES quotations (id),
  CONSTRAINT fk_ord_listing   FOREIGN KEY (listing_id)     REFERENCES supply_listings (id),
  CONSTRAINT fk_ord_buyer     FOREIGN KEY (buyer_id)       REFERENCES users (id),
  CONSTRAINT fk_ord_farm      FOREIGN KEY (seller_farm_id) REFERENCES farms (id),
  CONSTRAINT fk_ord_seller    FOREIGN KEY (seller_user_id) REFERENCES users (id),
  CONSTRAINT fk_ord_species   FOREIGN KEY (species_id)     REFERENCES lobster_species (id),
  CONSTRAINT fk_ord_size      FOREIGN KEY (size_grade_id)  REFERENCES size_grades (id),
  CONSTRAINT fk_ord_canceller FOREIGN KEY (cancelled_by)   REFERENCES users (id),
  CONSTRAINT ck_ord_status CHECK (order_status IN ('pending_confirmation','confirmed','in_progress','delivered','completed','cancelled')),
  CONSTRAINT ck_ord_pay    CHECK (payment_status IN ('unpaid','partial','paid','disputed')),
  CONSTRAINT ck_ord_settle CHECK (settlement_status IN ('not_started','pending_confirmation','confirmed','disputed')),
  CONSTRAINT ck_ord_vals   CHECK (agreed_quantity_kg > 0 AND agreed_unit_price > 0)
) ENGINE=InnoDB;

-- Kết quả cân & giá cuối (1-1 với đơn). final_amount do DB tự tính => không thể sai công thức (BR17, AC13)
CREATE TABLE order_settlements (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id           BIGINT UNSIGNED NOT NULL,
  actual_weight_kg   DECIMAL(12,3) NULL,
  final_unit_price   DECIMAL(15,0) NULL,
  adjustment_amount  DECIMAL(15,0) NOT NULL DEFAULT 0,       -- điều chỉnh đã thoả thuận (có thể âm)
  adjustment_note    VARCHAR(500) NULL,
  final_amount       DECIMAL(17,0) GENERATED ALWAYS AS
                       (ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount) STORED,
  weighed_at         DATETIME NULL,
  recorded_by        BIGINT UNSIGNED NULL,
  revision_no        SMALLINT UNSIGNED NOT NULL DEFAULT 1,   -- tăng khi sửa sau khi đã có xác nhận (BR26)
  created_at         TIMESTAMP NULL,
  updated_at         TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_settle_order (order_id),
  CONSTRAINT fk_settle_order    FOREIGN KEY (order_id)    REFERENCES orders (id),
  CONSTRAINT fk_settle_recorder FOREIGN KEY (recorded_by) REFERENCES users (id),
  CONSTRAINT ck_settle_vals CHECK ((actual_weight_kg IS NULL OR actual_weight_kg >= 0)
                               AND (final_unit_price IS NULL OR final_unit_price >= 0))
) ENGINE=InnoDB;

CREATE TABLE settlement_confirmations (                      -- BR22: hoàn tất khi CẢ HAI bên xác nhận cùng revision
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  settlement_id  BIGINT UNSIGNED NOT NULL,
  revision_no    SMALLINT UNSIGNED NOT NULL,
  party          VARCHAR(10) NOT NULL,                       -- buyer | seller
  user_id        BIGINT UNSIGNED NOT NULL,
  decision       VARCHAR(10) NOT NULL,                       -- confirmed | disputed
  note           VARCHAR(500) NULL,
  created_at     TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sconf (settlement_id, revision_no, party),
  CONSTRAINT fk_sconf_settle FOREIGN KEY (settlement_id) REFERENCES order_settlements (id),
  CONSTRAINT fk_sconf_user   FOREIGN KEY (user_id)       REFERENCES users (id),
  CONSTRAINT ck_sconf_party    CHECK (party IN ('buyer','seller')),
  CONSTRAINT ck_sconf_decision CHECK (decision IN ('confirmed','disputed'))
) ENGINE=InnoDB;

-- Khai báo thanh toán NGOẠI TUYẾN. Không lưu số thẻ / số tài khoản (BR19, BR27)
CREATE TABLE order_payments (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id      BIGINT UNSIGNED NOT NULL,
  declared_by   BIGINT UNSIGNED NOT NULL,
  method        VARCHAR(15) NOT NULL,                        -- cash | bank_transfer | other
  amount        DECIMAL(15,0) NOT NULL,
  paid_at       DATETIME NULL,
  note          VARCHAR(500) NULL,
  status        VARCHAR(10) NOT NULL DEFAULT 'declared',     -- declared | confirmed | disputed
  confirmed_by  BIGINT UNSIGNED NULL,
  confirmed_at  DATETIME NULL,
  created_at    TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_pay_order (order_id, status),
  CONSTRAINT fk_pay_order     FOREIGN KEY (order_id)     REFERENCES orders (id),
  CONSTRAINT fk_pay_declarer  FOREIGN KEY (declared_by)  REFERENCES users (id),
  CONSTRAINT fk_pay_confirmer FOREIGN KEY (confirmed_by) REFERENCES users (id),
  CONSTRAINT ck_pay_method CHECK (method IN ('cash','bank_transfer','other')),
  CONSTRAINT ck_pay_status CHECK (status IN ('declared','confirmed','disputed')),
  CONSTRAINT ck_pay_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE order_events (                                  -- lịch sử bất biến (FR41, BR26, NFR14)
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id       BIGINT UNSIGNED NOT NULL,
  dimension      VARCHAR(12) NOT NULL,                       -- order | payment | settlement
  event_type     VARCHAR(40) NOT NULL,
  from_status    VARCHAR(30) NULL,
  to_status      VARCHAR(30) NULL,
  actor_user_id  BIGINT UNSIGNED NULL,
  payload        JSON NULL,                                  -- giá trị cũ/mới (vd: sửa khối lượng cân)
  note           VARCHAR(500) NULL,
  created_at     TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_oevt_order (order_id, created_at),
  CONSTRAINT fk_oevt_order FOREIGN KEY (order_id)      REFERENCES orders (id),
  CONSTRAINT fk_oevt_actor FOREIGN KEY (actor_user_id) REFERENCES users (id),
  CONSTRAINT ck_oevt_dim CHECK (dimension IN ('order','payment','settlement'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. B2C – YÊU CẦU MUA (luồng riêng, không dùng RFQ) (FR42-46, BR25)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_requests (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code             VARCHAR(30) NOT NULL,
  customer_id      BIGINT UNSIGNED NOT NULL,
  listing_id       BIGINT UNSIGNED NOT NULL,
  seller_farm_id   BIGINT UNSIGNED NOT NULL,
  quantity_kg      DECIMAL(12,3) NOT NULL,
  contact_name     VARCHAR(120) NOT NULL,
  contact_phone    VARCHAR(20)  NOT NULL,
  note             VARCHAR(1000) NULL,
  status           VARCHAR(15) NOT NULL DEFAULT 'new',       -- new | viewed | responded | closed | cancelled
  response_note    VARCHAR(1000) NULL,
  responded_by     BIGINT UNSIGNED NULL,
  responded_at     DATETIME NULL,
  created_at       TIMESTAMP NULL,
  updated_at       TIMESTAMP NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_preq_code (code),
  KEY idx_preq_customer (customer_id, created_at),
  KEY idx_preq_seller   (seller_farm_id, status, created_at),
  CONSTRAINT fk_preq_customer FOREIGN KEY (customer_id)    REFERENCES users (id),
  CONSTRAINT fk_preq_listing  FOREIGN KEY (listing_id)     REFERENCES supply_listings (id),
  CONSTRAINT fk_preq_farm     FOREIGN KEY (seller_farm_id) REFERENCES farms (id),
  CONSTRAINT fk_preq_resp     FOREIGN KEY (responded_by)   REFERENCES users (id),
  CONSTRAINT ck_preq_status CHECK (status IN ('new','viewed','responded','closed','cancelled')),
  CONSTRAINT ck_preq_qty    CHECK (quantity_kg > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. THÔNG BÁO & NHẬT KÝ HỆ THỐNG (US26, NFR14)
-- ---------------------------------------------------------------------
-- Dùng đúng cấu trúc bảng `notifications` mặc định của Laravel (php artisan notifications:table)
CREATE TABLE notifications (
  id              CHAR(36) NOT NULL,
  type            VARCHAR(255) NOT NULL,
  notifiable_type VARCHAR(255) NOT NULL,
  notifiable_id   BIGINT UNSIGNED NOT NULL,
  data            TEXT NOT NULL,
  read_at         TIMESTAMP NULL,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_notif_notifiable (notifiable_type, notifiable_id, read_at)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id  BIGINT UNSIGNED NULL,
  action         VARCHAR(60) NOT NULL,                       -- vd: farm.verify.approve, listing.hide, user.lock
  entity_type    VARCHAR(60) NOT NULL,
  entity_id      BIGINT UNSIGNED NOT NULL,
  old_values     JSON NULL,
  new_values     JSON NULL,
  ip_address     VARCHAR(45) NULL,
  created_at     TIMESTAMP NULL,
  PRIMARY KEY (id),
  KEY idx_audit_entity (entity_type, entity_id, created_at),
  KEY idx_audit_actor  (actor_user_id, created_at),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
) ENGINE=InnoDB;

-- Bảng hạ tầng Laravel (Sanctum): personal_access_tokens, jobs, failed_jobs, sessions...
-- => sinh bằng migration mặc định, không thiết kế lại ở đây.

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- SEED TỐI THIỂU
-- ---------------------------------------------------------------------
INSERT INTO roles (code, name) VALUES
  ('FARMER','Hộ nuôi'), ('TRADER','Thương lái / Người mua sỉ'),
  ('CUSTOMER','Khách hàng cá nhân'), ('ADMIN','Quản trị viên');

-- ---------------------------------------------------------------------
-- GHI CHÚ MỞ RỘNG PHASE 2 (không tạo bảng trong MVP)
--   Nhật ký nuôi / QR truy xuất : raft_logs, harvest_batches(raft_id) -> supply_listings.harvest_batch_id
--   Đánh giá người bán          : reviews(order_id UNIQUE, reviewer_id, farm_id, rating, comment)
--   Thanh toán online           : payment_transactions(order_id, gateway, ref, status) – tách khỏi order_payments
--   Khiếu nại / tranh chấp      : disputes(order_id, raised_by, status, resolution)
-- ---------------------------------------------------------------------
