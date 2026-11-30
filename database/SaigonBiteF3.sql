DROP DATABASE IF EXISTS saigonbitef3;
CREATE DATABASE saigonbitef3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE saigonbitef3;
SET time_zone = '+07:00';      -- Ho Chi Minh City: NOW() in the sample data and the application use the same clock

-- table
CREATE TABLE Hub (
    hub_id              BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    hub_name            VARCHAR(120) NOT NULL UNIQUE,
    location            VARCHAR(255) NOT NULL,
    latitude            DECIMAL(9,6) NOT NULL CHECK (latitude  BETWEEN -90  AND 90),
    longitude           DECIMAL(9,6) NOT NULL CHECK (longitude BETWEEN -180 AND 180),
    capacity_limit      INT NOT NULL CHECK (capacity_limit > 0),
    busy_threshold      INT NOT NULL CHECK (busy_threshold > 0),
    reopening_threshold INT NOT NULL CHECK (reopening_threshold >= 0),
    current_load        INT NOT NULL DEFAULT 0,
    load_status         VARCHAR(10) NOT NULL DEFAULT 'OPEN'
                        CHECK (load_status IN ('OPEN','BUSY','CLOSED')),
    max_delivery_km     DECIMAL(5,2) NOT NULL DEFAULT 5.00 CHECK (max_delivery_km > 0),
    CHECK (busy_threshold <= capacity_limit),
    CHECK (reopening_threshold < busy_threshold),
    CHECK (current_load BETWEEN 0 AND capacity_limit)      -- NFR2: never above capacity
) ENGINE=InnoDB;

CREATE TABLE StaffAccount (
    staff_id      BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(150) NOT NULL,
    email         VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          VARCHAR(14) NOT NULL
                  CHECK (role IN ('KITCHEN_STAFF','SHIPPER','OFFICE_STAFF','ADMIN','MANAGER')),
    hub_id        BIGINT NULL,
    status        VARCHAR(12) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','INACTIVE')),
    FOREIGN KEY (hub_id) REFERENCES Hub(hub_id),
    CHECK (role <> 'KITCHEN_STAFF' OR hub_id IS NOT NULL)  -- A-08: one hub per kitchen account
) ENGINE=InnoDB;

CREATE TABLE Customer (
    customer_id   BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_type VARCHAR(10) NOT NULL CHECK (customer_type IN ('LOCAL','TOURIST')),
    full_name     VARCHAR(150) NOT NULL,
    phone         VARCHAR(30)  NULL UNIQUE,
    email         VARCHAR(254) NULL UNIQUE,
    passport_ref  VARCHAR(80)  NULL UNIQUE,      -- reference only, never written to logs (NFR4)
    password_hash VARCHAR(255) NOT NULL,
    status        VARCHAR(12) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','INACTIVE')),
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (
        (customer_type = 'LOCAL'   AND phone IS NOT NULL) OR
        (customer_type = 'TOURIST' AND email IS NOT NULL AND passport_ref IS NOT NULL)
    )
) ENGINE=InnoDB;

CREATE TABLE Address (
    address_id   BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id  BIGINT NOT NULL,
    recipient    VARCHAR(150) NOT NULL,
    address_type VARCHAR(10) NOT NULL DEFAULT 'HOME' CHECK (address_type IN ('HOME','OFFICE','HOTEL')),
    street       VARCHAR(255) NOT NULL,
    city         VARCHAR(100) NOT NULL DEFAULT 'Ho Chi Minh City',
    latitude     DECIMAL(9,6) NOT NULL CHECK (latitude  BETWEEN -90  AND 90),
    longitude    DECIMAL(9,6) NOT NULL CHECK (longitude BETWEEN -180 AND 180),
    status       VARCHAR(12) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','ARCHIVED')),
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES Customer(customer_id)
) ENGINE=InnoDB;

CREATE TABLE Brand (
    brand_id   BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    brand_name VARCHAR(120) NOT NULL UNIQUE,
    status     VARCHAR(12) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','ARCHIVED'))
) ENGINE=InnoDB;

CREATE TABLE MenuItem (
    item_id      BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    brand_id     BIGINT NOT NULL,
    item_name    VARCHAR(150) NOT NULL,
    price        DECIMAL(12,2) NOT NULL CHECK (price > 0),
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    status       VARCHAR(12) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','ARCHIVED')),
    UNIQUE (brand_id, item_name),
    FOREIGN KEY (brand_id) REFERENCES Brand(brand_id)
) ENGINE=InnoDB;

CREATE TABLE Voucher (
    voucher_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code             VARCHAR(40) NOT NULL UNIQUE,
    discount_type    VARCHAR(8)  NOT NULL CHECK (discount_type IN ('PERCENT','FIXED')),
    discount_value   DECIMAL(12,2) NOT NULL CHECK (discount_value > 0),
    max_discount     DECIMAL(12,2) NULL CHECK (max_discount > 0),
    min_order_amount DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (min_order_amount >= 0),
    valid_from       DATETIME NOT NULL,
    valid_to         DATETIME NOT NULL,
    status           VARCHAR(10) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','DISABLED')),
    CHECK (valid_to > valid_from),
    CHECK (discount_type <> 'PERCENT' OR discount_value <= 100)
) ENGINE=InnoDB;

CREATE TABLE CustomerOrder (            -- "Order" is a reserved word, so the table is CustomerOrder
    order_id      BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id   BIGINT NOT NULL,
    hub_id        BIGINT NOT NULL,
    address_id    BIGINT NOT NULL,
    voucher_id    BIGINT NULL,                                 -- NULL or exactly one voucher
    status        VARCHAR(16) NOT NULL DEFAULT 'PENDING_REVIEW'
                  CHECK (status IN ('PENDING_PAYMENT','PAYMENT_FAILED','PENDING_REVIEW','OVERDUE',
                                    'ACCEPTED','REJECTED','CANCELLED',
                                    'PREPARING','READY','PICKED_UP','DELIVERED','DELIVERY_FAILED')),
    distance_km   DECIMAL(5,2)  NOT NULL CHECK (distance_km >= 0),
    subtotal      DECIMAL(12,2) NOT NULL CHECK (subtotal >= 0),
    delivery_fee  DECIMAL(12,2) NOT NULL CHECK (delivery_fee >= 0),
    surcharge     DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (surcharge >= 0),
    discount      DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (discount >= 0),
    total         DECIMAL(12,2) NOT NULL CHECK (total >= 0),
    load_units    INT NOT NULL DEFAULT 1 CHECK (load_units > 0),   -- kitchen capacity held
    reject_reason VARCHAR(255) NULL,
    cancel_reason VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES Customer(customer_id),
    FOREIGN KEY (hub_id)      REFERENCES Hub(hub_id),
    FOREIGN KEY (address_id)  REFERENCES Address(address_id),
    FOREIGN KEY (voucher_id)  REFERENCES Voucher(voucher_id),
    CHECK (discount <= subtotal),
    CHECK (total = subtotal + delivery_fee + surcharge - discount),
    CHECK (status <> 'REJECTED' OR reject_reason IS NOT NULL),
    CHECK (voucher_id IS NOT NULL OR discount = 0)
) ENGINE=InnoDB;

CREATE TABLE OrderLine (
    order_line_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id      BIGINT NOT NULL,
    item_id       BIGINT NOT NULL,
    quantity      INT NOT NULL CHECK (quantity > 0),
    unit_price    DECIMAL(12,2) NOT NULL CHECK (unit_price > 0),   -- price snapshot at order time
    line_total    DECIMAL(12,2) AS (quantity * unit_price) STORED,
    UNIQUE (order_id, item_id),
    FOREIGN KEY (order_id) REFERENCES CustomerOrder(order_id),
    FOREIGN KEY (item_id)  REFERENCES MenuItem(item_id)
) ENGINE=InnoDB;

CREATE TABLE Payment (
    payment_id    BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id      BIGINT NOT NULL UNIQUE,                          -- 1 : 0..1
    method        VARCHAR(14) NOT NULL CHECK (method IN ('CASH','ONLINE_LOCAL','ONLINE_TOURIST')),
    amount        DECIMAL(12,2) NOT NULL CHECK (amount >= 0),
    status        VARCHAR(14) NOT NULL DEFAULT 'PENDING'
                  CHECK (status IN ('PENDING','AUTHORIZED','DECLINED','TIMEOUT','CASH_DUE','COLLECTED',
                                    'VOIDED','REFUND_PENDING','REFUNDED','REFUND_FAILED')),
    gateway_ref   VARCHAR(80) NULL,
    refund_amount DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (refund_amount >= 0),
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES CustomerOrder(order_id),
    CHECK (refund_amount <= amount),
    -- a cash refund (complaint decision) is paid out by the office, not by the payment service (A-13)
    CHECK (method <> 'CASH' OR status IN ('CASH_DUE','COLLECTED','VOIDED','REFUNDED'))
) ENGINE=InnoDB;

CREATE TABLE Delivery (
    delivery_id    BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id       BIGINT NOT NULL UNIQUE,                         -- 1 : 0..1
    shipper_id     BIGINT NULL,
    status         VARCHAR(10) NOT NULL DEFAULT 'ASSIGNED'
                   CHECK (status IN ('ASSIGNED','PICKED_UP','DELIVERED','FAILED')),
    picked_up_at   DATETIME NULL,
    delivered_at   DATETIME NULL,
    failure_reason VARCHAR(255) NULL,
    FOREIGN KEY (order_id)   REFERENCES CustomerOrder(order_id),
    FOREIGN KEY (shipper_id) REFERENCES StaffAccount(staff_id),
    CHECK (delivered_at IS NULL OR picked_up_at IS NOT NULL),
    CHECK (delivered_at IS NULL OR delivered_at >= picked_up_at)
) ENGINE=InnoDB;

CREATE TABLE Rating (                   -- "Rate an order": one rating per delivered order
    rating_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id        BIGINT NOT NULL UNIQUE,                        -- 1 : 0..1
    customer_id     BIGINT NOT NULL,
    food_rating     TINYINT NOT NULL CHECK (food_rating BETWEEN 1 AND 5),
    delivery_rating TINYINT NOT NULL CHECK (delivery_rating BETWEEN 1 AND 5),
    comment         VARCHAR(500) NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)    REFERENCES CustomerOrder(order_id),
    FOREIGN KEY (customer_id) REFERENCES Customer(customer_id)
) ENGINE=InnoDB;

CREATE TABLE Complaint (                -- "Handle a complaint and decide on a refund": one complaint per order
    complaint_id   BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id       BIGINT NOT NULL UNIQUE,                         -- 1 : 0..1
    customer_id    BIGINT NOT NULL,
    reason         VARCHAR(14) NOT NULL
                   CHECK (reason IN ('WRONG_ITEM','MISSING_ITEM','LATE','QUALITY','NOT_DELIVERED','OTHER')),
    description    VARCHAR(500) NOT NULL,
    status         VARCHAR(10) NOT NULL DEFAULT 'OPEN' CHECK (status IN ('OPEN','RESOLVED')),
    decision       VARCHAR(10) NULL CHECK (decision IN ('NO_REFUND','PARTIAL','FULL')),
    refund_amount  DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (refund_amount >= 0),
    decision_note  VARCHAR(255) NULL,
    decided_by     BIGINT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at     DATETIME NULL,
    FOREIGN KEY (order_id)    REFERENCES CustomerOrder(order_id),
    FOREIGN KEY (customer_id) REFERENCES Customer(customer_id),
    FOREIGN KEY (decided_by)  REFERENCES StaffAccount(staff_id),
    CHECK (status = 'OPEN' OR (decision IS NOT NULL AND decided_by IS NOT NULL AND decided_at IS NOT NULL)),
    CHECK (decision IS NULL OR decision <> 'NO_REFUND' OR refund_amount = 0),
    CHECK (decision IS NULL OR decision = 'NO_REFUND' OR refund_amount > 0)
) ENGINE=InnoDB;

CREATE TABLE AuditLog (                 -- actor + time of each audited change (tests T-23, T-24)
    audit_id    BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    actor_type  VARCHAR(10) NOT NULL CHECK (actor_type IN ('CUSTOMER','STAFF','SYSTEM')),
    actor_id    BIGINT NULL,
    entity_name VARCHAR(30) NOT NULL,
    entity_id   BIGINT NULL,
    action      VARCHAR(30) NOT NULL,
    details     VARCHAR(255) NULL,      -- never store passport, phone or address data here (NFR4)
    changed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- indexes for the frequent look-ups of UC1-UC6
CREATE INDEX idx_address_customer ON Address(customer_id);
CREATE INDEX idx_menuitem_brand   ON MenuItem(brand_id);
CREATE INDEX idx_order_customer   ON CustomerOrder(customer_id);
CREATE INDEX idx_order_hub_status ON CustomerOrder(hub_id, status);
CREATE INDEX idx_order_created    ON CustomerOrder(created_at);
CREATE INDEX idx_delivery_shipper ON Delivery(shipper_id);
CREATE INDEX idx_audit_entity     ON AuditLog(entity_name, entity_id);
CREATE INDEX idx_complaint_status ON Complaint(status);

-- Hub load rule (events S1 and S2): BUSY at the busy threshold, OPEN again at the reopening level;
-- between the two levels the previous status is kept. CLOSED is set manually.
CREATE TRIGGER trg_hub_load_insert BEFORE INSERT ON Hub FOR EACH ROW
    SET NEW.load_status = CASE
        WHEN NEW.load_status = 'CLOSED' THEN 'CLOSED'
        WHEN NEW.current_load >= NEW.busy_threshold THEN 'BUSY'
        WHEN NEW.current_load <= NEW.reopening_threshold THEN 'OPEN'
        ELSE NEW.load_status END;

CREATE TRIGGER trg_hub_load_update BEFORE UPDATE ON Hub FOR EACH ROW
    SET NEW.load_status = CASE
        WHEN NEW.load_status = 'CLOSED' THEN 'CLOSED'
        WHEN NEW.current_load >= NEW.busy_threshold THEN 'BUSY'
        WHEN NEW.current_load <= NEW.reopening_threshold THEN 'OPEN'
        ELSE NEW.load_status END;

-- data, account password: demo1234

INSERT INTO Hub (hub_name, location, latitude, longitude, capacity_limit,
                 busy_threshold, reopening_threshold, max_delivery_km) VALUES
 ('Hub District 1', '25 Le Thanh Ton, District 1',   10.779000, 106.703000, 30, 24, 15, 5.00),
 ('Hub Binh Thanh', '120 Dien Bien Phu, Binh Thanh', 10.797000, 106.707000, 25, 20, 12, 5.00),
 ('Hub Thu Duc',    '8 Vo Van Ngan, Thu Duc City',   10.850000, 106.758000, 20, 16, 10, 5.00);

INSERT INTO StaffAccount (full_name, email, password_hash, role, hub_id) VALUES
 ('Le Minh Khoa',  'khoa@saigonbite.example', '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa', 'KITCHEN_STAFF', 1),
 ('Pham Thu Ha',   'ha@saigonbite.example',   '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa', 'KITCHEN_STAFF', 2),
 ('Vo Quoc Dat',   'dat@saigonbite.example',  '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa', 'SHIPPER',       2),
 ('Do Thanh Mai',  'mai@saigonbite.example',  '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa', 'ADMIN',         NULL),
 ('Hoang Gia Bao', 'bao@saigonbite.example',  '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa', 'MANAGER',       NULL),
 ('Tran Van Son',  'son@saigonbite.example',  '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa', 'SHIPPER',       1),     -- 6
 ('Nguyen Thu Lan','lan@saigonbite.example',  '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa', 'OFFICE_STAFF',  NULL);  -- 7

INSERT INTO Customer (customer_type, full_name, phone, email, passport_ref, password_hash) VALUES
 ('LOCAL',   'Nguyen Van An', '0901234567', 'an@example.com',   NULL,           '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa'),
 ('LOCAL',   'Tran Thi Binh', '0912345678', NULL,               NULL,           '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa'),
 ('TOURIST', 'John Miller',   NULL,         'john@example.com', 'PASSREF-0001', '$2y$10$d5nqmj4naX3ovswWAa.oBOCqFqFiruqd.C6NI4eEySPSw79yqaNDa');

INSERT INTO Address (customer_id, recipient, address_type, street, latitude, longitude) VALUES
 (1, 'Nguyen Van An', 'HOME',   '45 Nguyen Hue, District 1',        10.774000, 106.704000),   -- 1
 (1, 'Nguyen Van An', 'OFFICE', '72 Le Lai, District 1',            10.771000, 106.692000),   -- 2
 (2, 'Tran Thi Binh', 'HOME',   '15 Xo Viet Nghe Tinh, Binh Thanh', 10.801000, 106.711000),   -- 3
 (3, 'John Miller',   'HOTEL',  'Hotel Majestic, 1 Dong Khoi, D1',  10.773000, 106.706000);   -- 4

INSERT INTO Brand (brand_name) VALUES ('Pho Saigon'), ('Banh Mi Express'), ('Green Bowl Salad');

INSERT INTO MenuItem (brand_id, item_name, price, is_available, status) VALUES
 (1, 'Pho Bo Tai (rare beef)',  65000, 1, 'ACTIVE'),   
 (1, 'Pho Ga (chicken)',        60000, 1, 'ACTIVE'),   
 (1, 'Quay (fried dough)',      10000, 1, 'ACTIVE'),   
 (2, 'Banh Mi Thit Nuong',      35000, 1, 'ACTIVE'),   
 (2, 'Banh Mi Op La',           30000, 1, 'ACTIVE'),   
 (2, 'Banh Mi Cha Lua',         28000, 1, 'ACTIVE'),   
 (2, 'Banh Mi Pate (retired)',  25000, 0, 'ARCHIVED'), 
 (3, 'Chicken Caesar Salad',    55000, 1, 'ACTIVE'),   
 (3, 'Papaya Salad',            45000, 1, 'ACTIVE'),   
 (3, 'Quinoa Veggie Bowl',      60000, 0, 'ACTIVE');

INSERT INTO Voucher (code, discount_type, discount_value, max_discount, min_order_amount,
                     valid_from, valid_to) VALUES
 ('WELCOME10',   'PERCENT', 10,    30000, 100000, '2026-01-01 00:00:00', '2036-12-31 23:59:59'),
 ('FREESHIP15K', 'FIXED',   15000, NULL,   80000, '2026-01-01 00:00:00', '2036-12-31 23:59:59'),
 ('SAIGON20',    'PERCENT', 20,    40000, 150000, '2026-01-01 00:00:00', '2036-12-31 23:59:59'),
 ('LUNCH10K',    'FIXED',   10000, NULL,   60000, '2026-01-01 00:00:00', '2036-12-31 23:59:59'),
 ('BITE25',      'PERCENT', 25,    50000, 200000, '2026-01-01 00:00:00', '2036-12-31 23:59:59'),
 ('SUMMER5',     'PERCENT', 5,     20000,  50000, '2026-06-01 00:00:00', '2026-06-30 23:59:59');  -- expired

-- 11 orders: one for each state of the order state machine (placing, kitchen and delivery)
INSERT INTO CustomerOrder (customer_id, hub_id, address_id, voucher_id, status, distance_km, subtotal,
                           delivery_fee, discount, total, load_units, reject_reason, cancel_reason,
                           created_at, updated_at) VALUES
 (1, 1, 1, 1,    'PENDING_REVIEW',  2.40, 150000, 15000, 15000, 150000, 4, NULL, NULL,
     NOW() - INTERVAL 5 MINUTE,  NOW() - INTERVAL 5 MINUTE),                      -- 1 UC2/UC4, % voucher
 (2, 2, 3, 2,    'ACCEPTED',        1.20, 105000, 15000, 15000, 105000, 3, NULL, NULL,
     NOW() - INTERVAL 20 MINUTE, NOW() - INTERVAL 15 MINUTE),                     -- 2 UC4 accepted
 (3, 1, 4, NULL, 'CANCELLED',       1.10, 100000, 15000, 0,     115000, 2, NULL, 'Customer changed plans',
     NOW() - INTERVAL 50 MINUTE, NOW() - INTERVAL 45 MINUTE),                     -- 3 UC3 cancelled
 (1, 1, 2, NULL, 'REJECTED',        3.10, 60000,  15000, 0,     75000,  1, 'Ingredient sold out', NULL,
     NOW() - INTERVAL 1 DAY,     NOW() - INTERVAL 1 DAY),                         -- 4 UC4 rejected
 (2, 2, 3, NULL, 'DELIVERED',       3.80, 81000,  20000, 0,     101000, 3, NULL, NULL,
     NOW() - INTERVAL 1 DAY,     NOW() - INTERVAL 1 DAY),                         -- 5 delivered, archived item
 (3, 1, 4, NULL, 'PENDING_PAYMENT', 1.10, 120000, 15000, 0,     135000, 2, NULL, NULL,
     NOW() - INTERVAL 2 MINUTE,  NOW() - INTERVAL 2 MINUTE),                      -- 6 UC2 online payment
 (2, 2, 3, NULL, 'OVERDUE',         1.20, 60000,  15000, 0,     75000,  1, NULL, NULL,
     NOW() - INTERVAL 40 MINUTE, NOW() - INTERVAL 20 MINUTE),                     -- 7 T1 kitchen too slow
 (1, 1, 1, NULL, 'PAYMENT_FAILED',  2.40, 120000, 15000, 0,     135000, 2, NULL, NULL,
     NOW() - INTERVAL 1 MINUTE,  NOW() - INTERVAL 1 MINUTE),                      -- 8 UC2 card declined
 (2, 2, 3, NULL, 'PREPARING',       1.20, 60000,  15000, 0,     75000,  2, NULL, NULL,
     NOW() - INTERVAL 18 MINUTE, NOW() - INTERVAL 10 MINUTE),                     -- 9 kitchen is cooking
 (2, 2, 3, NULL, 'READY',           1.20, 65000,  15000, 0,     80000,  1, NULL, NULL,
     NOW() - INTERVAL 30 MINUTE, NOW() - INTERVAL 5 MINUTE),                      -- 10 waiting for a shipper
 (2, 2, 3, NULL, 'PICKED_UP',       1.20, 100000, 15000, 0,     115000, 3, NULL, NULL,
     NOW() - INTERVAL 45 MINUTE, NOW() - INTERVAL 12 MINUTE);                     -- 11 on the way

INSERT INTO OrderLine (order_id, item_id, quantity, unit_price) VALUES
 (1, 1, 2, 65000), (1, 3, 2, 10000),
 (2, 4, 3, 35000),
 (3, 9, 1, 45000), (3, 8, 1, 55000),
 (4, 2, 1, 60000),
 (5, 6, 2, 28000), (5, 7, 1, 25000),
 (6, 1, 1, 65000), (6, 8, 1, 55000),
 (7, 10, 1, 60000),
 (8, 2, 2, 60000),
 (9, 5, 2, 30000),
 (10, 1, 1, 65000),
 (11, 4, 2, 35000), (11, 5, 1, 30000);

INSERT INTO Payment (order_id, method, amount, status, gateway_ref, refund_amount) VALUES
 (1, 'ONLINE_LOCAL',   150000, 'AUTHORIZED',     'GW-0001', 0),
 (2, 'CASH',           105000, 'CASH_DUE',       NULL,      0),
 (3, 'ONLINE_TOURIST', 115000, 'REFUND_PENDING', 'GW-0002', 115000),
 (4, 'CASH',           75000,  'VOIDED',         NULL,      0),
 (5, 'CASH',           101000, 'COLLECTED',      NULL,      0),
 (6, 'ONLINE_TOURIST', 135000, 'PENDING',        NULL,      0),
 (7, 'CASH',           75000,  'CASH_DUE',       NULL,      0),
 (8, 'ONLINE_LOCAL',   135000, 'DECLINED',       'GW-0003', 0),
 (9, 'CASH',           75000,  'CASH_DUE',       NULL,      0),
 (10, 'ONLINE_LOCAL',  80000,  'AUTHORIZED',     'GW-0004', 0),
 (11, 'CASH',          115000, 'CASH_DUE',       NULL,      0);

INSERT INTO Delivery (order_id, shipper_id, status, picked_up_at, delivered_at)
SELECT order_id, 3, 'DELIVERED', created_at + INTERVAL 25 MINUTE, created_at + INTERVAL 55 MINUTE
FROM CustomerOrder WHERE order_id = 5;

-- order 10 is ready and waits for any shipper; order 11 is on the way with shipper 3
INSERT INTO Delivery (order_id, shipper_id, status, picked_up_at) VALUES
 (10, NULL, 'ASSIGNED',  NULL),
 (11, 3,    'PICKED_UP', NOW() - INTERVAL 12 MINUTE);

-- hub load = capacity held by orders that have not yet left the kitchen
UPDATE Hub h SET current_load = COALESCE((
    SELECT SUM(o.load_units) FROM CustomerOrder o
    WHERE o.hub_id = h.hub_id
      AND o.status IN ('PENDING_PAYMENT','PAYMENT_FAILED','PENDING_REVIEW','OVERDUE',
                       'ACCEPTED','PREPARING','READY')), 0);

INSERT INTO AuditLog (actor_type, actor_id, entity_name, entity_id, action, details)
VALUES ('STAFF', 1, 'CustomerOrder', 4, 'REJECT', 'Ingredient sold out');

-- a complaint waiting for the office staff: delivered order 5 arrived late
INSERT INTO Complaint (order_id, customer_id, reason, description, created_at)
VALUES (5, 2, 'LATE', 'The food arrived almost an hour after I ordered and the banh mi was cold.', NOW() - INTERVAL 20 HOUR);