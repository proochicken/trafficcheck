-- =====================================================================
--  TRAFFICCHECK - Hệ thống tra cứu phương tiện vi phạm giao thông
--  File này tạo database + 6 bảng + dữ liệu mẫu.
--  Cách dùng: mở phpMyAdmin -> tab "Import" -> chọn file này -> "Go".
--  (Chạy lại file sẽ XÓA database cũ và tạo lại từ đầu.)
-- =====================================================================

SET NAMES utf8mb4;   -- đảm bảo tiếng Việt có dấu được import đúng

DROP DATABASE IF EXISTS trafficcheck;
CREATE DATABASE trafficcheck CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE trafficcheck;

-- ---------------------------------------------------------------------
-- 1. users: tài khoản quản trị viên / cán bộ
--    role = 'admin' : toàn quyền (quản lý loại vi phạm, tài khoản, được xóa)
--    role = 'staff' : cán bộ nhập hồ sơ, quản lý phương tiện, xác nhận thanh toán
--    is_active = 0  : tài khoản bị khóa, không đăng nhập được
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,          -- lưu bản băm bcrypt, KHÔNG lưu mật khẩu thật
    full_name     VARCHAR(100) NOT NULL,
    role          ENUM('admin','staff') NOT NULL DEFAULT 'staff',
    is_active     BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. vehicles: thông tin phương tiện
--    license_plate lưu dạng CHUẨN HÓA: chữ in hoa, bỏ dấu '-', '.', khoảng trắng
--    ví dụ người dùng nhập "51a-123.45" -> lưu "51A12345"
-- ---------------------------------------------------------------------
CREATE TABLE vehicles (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    license_plate VARCHAR(20)  NOT NULL UNIQUE,
    vehicle_type  ENUM('car','motorbike','truck') NOT NULL,
    brand         VARCHAR(100) NULL,
    color         VARCHAR(50)  NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. violation_types: danh mục loại vi phạm
--    reference_fine: mức phạt tham khảo -> tự điền vào form khi tạo hồ sơ
-- ---------------------------------------------------------------------
CREATE TABLE violation_types (
        id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code           VARCHAR(20)  NOT NULL UNIQUE,
        name           VARCHAR(255) NOT NULL,
        description    TEXT NULL,
        reference_fine DECIMAL(12,0) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. violations: hồ sơ vi phạm (bảng trung tâm)
--    status:
--      pending   = chờ xác minh (cán bộ mới ghi nhận, người dân CHƯA thấy)
--      unpaid    = đã xác minh, chưa nộp phạt
--      paid      = đã nộp phạt
--      cancelled = hồ sơ bị hủy (ghi nhận nhầm...)
--    ON DELETE RESTRICT: không cho xóa xe / loại vi phạm / user đang có hồ sơ
-- ---------------------------------------------------------------------
CREATE TABLE violations (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id        INT UNSIGNED NOT NULL,
    violation_type_id INT UNSIGNED NOT NULL,
    created_by        INT UNSIGNED NOT NULL,
    occurred_at       DATETIME      NOT NULL,
    location          VARCHAR(255)  NOT NULL,
    latitude          DECIMAL(10,7) NULL,       -- vĩ độ  (để hiện bản đồ)
    longitude         DECIMAL(10,7) NULL,       -- kinh độ
    fine_amount       DECIMAL(12,0) NOT NULL,
    status            ENUM('pending','unpaid','paid','cancelled') NOT NULL DEFAULT 'pending',
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id)        REFERENCES vehicles(id)        ON DELETE RESTRICT,
    FOREIGN KEY (violation_type_id) REFERENCES violation_types(id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by)        REFERENCES users(id)           ON DELETE RESTRICT,
    INDEX idx_status (status),
    INDEX idx_occurred (occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. violation_evidence: ảnh bằng chứng của hồ sơ (1 hồ sơ - nhiều ảnh)
--    ON DELETE CASCADE: xóa hồ sơ thì tự xóa các dòng ảnh của nó
-- ---------------------------------------------------------------------
CREATE TABLE violation_evidence (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    violation_id INT UNSIGNED NOT NULL,
    file_path    VARCHAR(255) NOT NULL,          -- vd: uploads/evidence/ab12cd34.jpg
    uploaded_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (violation_id) REFERENCES violations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. payments: các lần thanh toán của 1 hồ sơ (1 hồ sơ - nhiều lần thử)
--    method  : bank_transfer (quét QR chuyển khoản) | gateway (ví MoMo/VNPay)
--    status  : pending -> succeeded | failed | expired | cancelled
--    expires_at: mã QR chỉ có hiệu lực 15 phút
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    id                      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    violation_id            INT UNSIGNED NOT NULL,
    payment_code            VARCHAR(50)   NOT NULL UNIQUE,  -- nội dung chuyển khoản, vd TC1234567890
    amount                  DECIMAL(12,0) NOT NULL,
    method                  ENUM('bank_transfer','gateway') NOT NULL,
    provider                VARCHAR(50)  NULL,              -- VietQR / MoMo / VNPay
    provider_transaction_id VARCHAR(100) NULL,              -- mã giao dịch phía ngân hàng trả về
    status                  ENUM('pending','succeeded','failed','expired','cancelled') NOT NULL DEFAULT 'pending',
    created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at              DATETIME NULL,
    paid_at                 DATETIME NULL,
    FOREIGN KEY (violation_id) REFERENCES violations(id) ON DELETE CASCADE,
    INDEX idx_pay_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
--  DỮ LIỆU MẪU
--  Tài khoản:  admin / admin123   (quản trị viên)
--              canbo / canbo123   (cán bộ)
--  Ngày giờ được tính lùi từ hôm nay (CURDATE() - INTERVAL n DAY)
--  để biểu đồ trên trang quản trị luôn có số liệu.
-- =====================================================================

INSERT INTO users (id, username, password_hash, full_name, role, is_active) VALUES
(1, 'admin', '$2y$10$xj.J0S9oNj/1B9oVh.4g3OnOOoWZdP2FYiOIzw2GWSIDCkrqaPxa6', 'Nguyễn Quản Trị', 'admin', 1),
(2, 'canbo', '$2y$10$2PunznjDBWlpJKEDSCI1Fu6XsAWsWY.hSlMZhgA5aZgtMoEOL68ZS', 'Trần Văn Cán Bộ', 'staff', 1);

INSERT INTO vehicles (id, license_plate, vehicle_type, brand, color) VALUES
(1,  '51A12345',  'car',       'Toyota Vios',     'Trắng'),
(2,  '59B123456', 'motorbike', 'Honda Wave Alpha','Đỏ đen'),
(3,  '30H67890',  'car',       'Mazda CX-5',      'Xanh đậm'),
(4,  '51C24680',  'truck',     'Hyundai Mighty',  'Xanh dương'),
(5,  '29X156789', 'motorbike', 'Yamaha Exciter',  'Xanh GP'),
(6,  '43A55555',  'car',       'Kia Morning',     'Bạc'),
(7,  '59P234567', 'motorbike', 'Honda Vision',    'Trắng'),
(8,  '30K11223',  'car',       'VinFast VF8',     'Đen'),
(9,  '29C98765',  'truck',     'Isuzu QKR',       'Trắng'),
(10, '59D145678', 'motorbike', 'Honda SH 125i',   'Đen nhám');

-- Mức phạt dưới đây là DỮ LIỆU MẪU phục vụ bài tập, không phải văn bản pháp luật.
INSERT INTO violation_types (id, code, name, description, reference_fine) VALUES
(1, 'VP01', 'Không chấp hành hiệu lệnh đèn tín hiệu', 'Vượt đèn đỏ hoặc đèn vàng khi đã chuyển tín hiệu.', 4000000),
(2, 'VP02', 'Chạy quá tốc độ quy định', 'Điều khiển xe chạy quá tốc độ cho phép trên đoạn đường.', 5000000),
(3, 'VP03', 'Không đội mũ bảo hiểm', 'Người điều khiển hoặc người ngồi sau xe máy không đội mũ bảo hiểm.', 400000),
(4, 'VP04', 'Đi không đúng làn đường', 'Đi vào làn đường không dành cho loại phương tiện đang điều khiển.', 1000000),
(5, 'VP05', 'Dừng, đỗ xe sai quy định', 'Dừng đỗ tại nơi có biển cấm hoặc trên vạch kẻ đường.', 600000),
(6, 'VP06', 'Đi ngược chiều', 'Đi ngược chiều của đường một chiều hoặc đường có biển cấm đi ngược chiều.', 2000000),
(7, 'VP07', 'Sử dụng điện thoại khi lái xe', 'Dùng tay cầm và sử dụng điện thoại khi đang điều khiển phương tiện.', 2000000),
(8, 'VP08', 'Nồng độ cồn vượt mức cho phép', 'Điều khiển phương tiện mà trong máu hoặc hơi thở có nồng độ cồn.', 8000000);


INSERT INTO violations (id, vehicle_id, violation_type_id, created_by, occurred_at, location, latitude, longitude, fine_amount, status, created_at) VALUES
(1, 1, 4, 1, (CURDATE() - INTERVAL 39 DAY + INTERVAL 1121 MINUTE), 'Ngã tư Hàng Xanh, Bình Thạnh, TP.HCM', 10.8013851, 106.7103928, 1000000, 'unpaid', (CURDATE() - INTERVAL 39 DAY + INTERVAL 1121 MINUTE)),
(2, 1, 1, 2, (CURDATE() - INTERVAL 23 DAY + INTERVAL 1166 MINUTE), 'Vòng xoay Lăng Cha Cả, Tân Bình, TP.HCM', 10.7980946, 106.6603047, 4000000, 'unpaid', (CURDATE() - INTERVAL 23 DAY + INTERVAL 1166 MINUTE)),
(3, 1, 7, 1, (CURDATE() - INTERVAL 161 DAY + INTERVAL 456 MINUTE), 'Đường Cầu Giấy, Hà Nội', 21.0325745, 105.7995735, 2000000, 'unpaid', (CURDATE() - INTERVAL 161 DAY + INTERVAL 456 MINUTE)),
(4, 1, 6, 1, (CURDATE() - INTERVAL 19 DAY + INTERVAL 743 MINUTE), 'Vòng xoay Lăng Cha Cả, Tân Bình, TP.HCM', 10.7989030, 106.6603904, 2000000, 'paid', (CURDATE() - INTERVAL 19 DAY + INTERVAL 743 MINUTE)),
(5, 1, 4, 1, (CURDATE() - INTERVAL 77 DAY + INTERVAL 830 MINUTE), 'Ngã sáu Phù Đổng, Quận 1, TP.HCM', 10.7705310, 106.6931804, 1000000, 'paid', (CURDATE() - INTERVAL 77 DAY + INTERVAL 830 MINUTE)),
(6, 2, 3, 1, (CURDATE() - INTERVAL 88 DAY + INTERVAL 659 MINUTE), 'Kim Mã - Nguyễn Thái Học, Ba Đình, Hà Nội', 21.0307233, 105.8308168, 400000, 'unpaid', (CURDATE() - INTERVAL 88 DAY + INTERVAL 659 MINUTE)),
(7, 2, 6, 2, (CURDATE() - INTERVAL 88 DAY + INTERVAL 1058 MINUTE), 'Kim Mã - Nguyễn Thái Học, Ba Đình, Hà Nội', 21.0296100, 105.8300498, 2000000, 'paid', (CURDATE() - INTERVAL 88 DAY + INTERVAL 1058 MINUTE)),
(8, 2, 7, 1, (CURDATE() - INTERVAL 3 DAY + INTERVAL 1021 MINUTE), 'Kim Mã - Nguyễn Thái Học, Ba Đình, Hà Nội', 21.0302899, 105.8302491, 2000000, 'unpaid', (CURDATE() - INTERVAL 3 DAY + INTERVAL 1021 MINUTE)),
(9, 2, 5, 2, (CURDATE() - INTERVAL 34 DAY + INTERVAL 805 MINUTE), 'Đường Cầu Giấy, Hà Nội', NULL, NULL, 600000, 'pending', (CURDATE() - INTERVAL 34 DAY + INTERVAL 805 MINUTE)),
(10, 3, 6, 2, (CURDATE() - INTERVAL 72 DAY + INTERVAL 652 MINUTE), 'Đường Cầu Giấy, Hà Nội', 21.0336302, 105.7997783, 2000000, 'pending', (CURDATE() - INTERVAL 72 DAY + INTERVAL 652 MINUTE)),
(11, 3, 7, 1, (CURDATE() - INTERVAL 98 DAY + INTERVAL 789 MINUTE), 'Vòng xoay Lăng Cha Cả, Tân Bình, TP.HCM', 10.7990536, 106.6594193, 2000000, 'unpaid', (CURDATE() - INTERVAL 98 DAY + INTERVAL 789 MINUTE)),
(12, 3, 2, 2, (CURDATE() - INTERVAL 9 DAY + INTERVAL 900 MINUTE), 'Ngã sáu Phù Đổng, Quận 1, TP.HCM', 10.7713757, 106.6932098, 5000000, 'unpaid', (CURDATE() - INTERVAL 9 DAY + INTERVAL 900 MINUTE)),
(13, 4, 5, 2, (CURDATE() - INTERVAL 175 DAY + INTERVAL 1105 MINUTE), 'Đường Cầu Giấy, Hà Nội', 21.0335149, 105.7982996, 600000, 'unpaid', (CURDATE() - INTERVAL 175 DAY + INTERVAL 1105 MINUTE)),
(14, 4, 4, 1, (CURDATE() - INTERVAL 154 DAY + INTERVAL 426 MINUTE), 'Ngã tư Hàng Xanh, Bình Thạnh, TP.HCM', 10.8023183, 106.7112820, 1000000, 'paid', (CURDATE() - INTERVAL 154 DAY + INTERVAL 426 MINUTE)),
(15, 4, 8, 1, (CURDATE() - INTERVAL 125 DAY + INTERVAL 1230 MINUTE), 'Kim Mã - Nguyễn Thái Học, Ba Đình, Hà Nội', 21.0296635, 105.8304482, 8000000, 'unpaid', (CURDATE() - INTERVAL 125 DAY + INTERVAL 1230 MINUTE)),
(16, 5, 6, 1, (CURDATE() - INTERVAL 1 DAY + INTERVAL 408 MINUTE), 'Cầu Rồng, Sơn Trà, Đà Nẵng', 16.0614139, 108.2274178, 2000000, 'unpaid', (CURDATE() - INTERVAL 1 DAY + INTERVAL 408 MINUTE)),
(17, 5, 3, 2, (CURDATE() - INTERVAL 92 DAY + INTERVAL 814 MINUTE), 'Cầu Rồng, Sơn Trà, Đà Nẵng', 16.0613183, 108.2279812, 400000, 'paid', (CURDATE() - INTERVAL 92 DAY + INTERVAL 814 MINUTE)),
(18, 5, 1, 2, (CURDATE() - INTERVAL 72 DAY + INTERVAL 1276 MINUTE), 'Cầu Sài Gòn, Bình Thạnh, TP.HCM', NULL, NULL, 4000000, 'paid', (CURDATE() - INTERVAL 72 DAY + INTERVAL 1276 MINUTE)),
(19, 6, 4, 2, (CURDATE() - INTERVAL 53 DAY + INTERVAL 1299 MINUTE), 'Ngã tư Hàng Xanh, Bình Thạnh, TP.HCM', 10.8020794, 106.7104356, 1000000, 'paid', (CURDATE() - INTERVAL 53 DAY + INTERVAL 1299 MINUTE)),
(20, 6, 7, 1, (CURDATE() - INTERVAL 11 DAY + INTERVAL 531 MINUTE), 'Đường Cầu Giấy, Hà Nội', 21.0336597, 105.7984720, 2000000, 'paid', (CURDATE() - INTERVAL 11 DAY + INTERVAL 531 MINUTE)),
(21, 7, 3, 1, (CURDATE() - INTERVAL 157 DAY + INTERVAL 1302 MINUTE), 'Ngã tư Sở, Đống Đa, Hà Nội', 21.0023342, 105.8203790, 400000, 'unpaid', (CURDATE() - INTERVAL 157 DAY + INTERVAL 1302 MINUTE)),
(22, 7, 3, 1, (CURDATE() - INTERVAL 112 DAY + INTERVAL 772 MINUTE), 'Cầu Sài Gòn, Bình Thạnh, TP.HCM', 10.7979687, 106.7281849, 400000, 'unpaid', (CURDATE() - INTERVAL 112 DAY + INTERVAL 772 MINUTE)),
(23, 7, 7, 2, (CURDATE() - INTERVAL 34 DAY + INTERVAL 478 MINUTE), 'Ngã tư Sở, Đống Đa, Hà Nội', 21.0036234, 105.8205051, 2000000, 'pending', (CURDATE() - INTERVAL 34 DAY + INTERVAL 478 MINUTE)),
(24, 8, 2, 1, (CURDATE() - INTERVAL 3 DAY + INTERVAL 1321 MINUTE), 'Kim Mã - Nguyễn Thái Học, Ba Đình, Hà Nội', 21.0307417, 105.8301397, 5000000, 'paid', (CURDATE() - INTERVAL 3 DAY + INTERVAL 1321 MINUTE)),
(25, 8, 6, 1, (CURDATE() - INTERVAL 143 DAY + INTERVAL 1310 MINUTE), 'Vòng xoay Lăng Cha Cả, Tân Bình, TP.HCM', 10.7983976, 106.6598431, 2000000, 'pending', (CURDATE() - INTERVAL 143 DAY + INTERVAL 1310 MINUTE)),
(26, 9, 6, 1, (CURDATE() - INTERVAL 116 DAY + INTERVAL 408 MINUTE), 'Vòng xoay Lăng Cha Cả, Tân Bình, TP.HCM', 10.7991084, 106.6601238, 2000000, 'unpaid', (CURDATE() - INTERVAL 116 DAY + INTERVAL 408 MINUTE)),
(27, 9, 2, 1, (CURDATE() - INTERVAL 134 DAY + INTERVAL 899 MINUTE), 'Cầu Rồng, Sơn Trà, Đà Nẵng', NULL, NULL, 5000000, 'pending', (CURDATE() - INTERVAL 134 DAY + INTERVAL 899 MINUTE)),
(28, 10, 8, 1, (CURDATE() - INTERVAL 11 DAY + INTERVAL 522 MINUTE), 'Cầu Sài Gòn, Bình Thạnh, TP.HCM', 10.7985712, 106.7290543, 8000000, 'unpaid', (CURDATE() - INTERVAL 11 DAY + INTERVAL 522 MINUTE)),
(29, 10, 6, 1, (CURDATE() - INTERVAL 37 DAY + INTERVAL 896 MINUTE), 'Ngã sáu Phù Đổng, Quận 1, TP.HCM', 10.7715947, 106.6928506, 2000000, 'cancelled', (CURDATE() - INTERVAL 37 DAY + INTERVAL 896 MINUTE)),
(30, 10, 3, 2, (CURDATE() - INTERVAL 171 DAY + INTERVAL 790 MINUTE), 'Đường Cầu Giấy, Hà Nội', 21.0330426, 105.7985132, 400000, 'cancelled', (CURDATE() - INTERVAL 171 DAY + INTERVAL 790 MINUTE));

INSERT INTO payments (violation_id, payment_code, amount, method, provider, provider_transaction_id, status, created_at, expires_at, paid_at) VALUES
(3, 'TC1776213899', 2000000, 'bank_transfer', 'VietQR', NULL, 'expired', ((CURDATE() - INTERVAL 161 DAY + INTERVAL 456 MINUTE) + INTERVAL 3 DAY), ((CURDATE() - INTERVAL 161 DAY + INTERVAL 456 MINUTE) + INTERVAL 3 DAY + INTERVAL 15 MINUTE), NULL),
(4, 'TC7578688354', 2000000, 'gateway', 'VNPay', 'FT9261117831', 'succeeded', ((CURDATE() - INTERVAL 19 DAY + INTERVAL 743 MINUTE) + INTERVAL 9 DAY), (((CURDATE() - INTERVAL 19 DAY + INTERVAL 743 MINUTE) + INTERVAL 9 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 19 DAY + INTERVAL 743 MINUTE) + INTERVAL 9 DAY) + INTERVAL 4 MINUTE)),
(5, 'TC7222695482', 1000000, 'bank_transfer', 'VietQR', 'FT7493702076', 'succeeded', ((CURDATE() - INTERVAL 77 DAY + INTERVAL 830 MINUTE) + INTERVAL 1 DAY), (((CURDATE() - INTERVAL 77 DAY + INTERVAL 830 MINUTE) + INTERVAL 1 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 77 DAY + INTERVAL 830 MINUTE) + INTERVAL 1 DAY) + INTERVAL 4 MINUTE)),
(7, 'TC6454347649', 2000000, 'bank_transfer', 'VietQR', 'FT7208979824', 'succeeded', ((CURDATE() - INTERVAL 88 DAY + INTERVAL 1058 MINUTE) + INTERVAL 0 DAY), (((CURDATE() - INTERVAL 88 DAY + INTERVAL 1058 MINUTE) + INTERVAL 0 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 88 DAY + INTERVAL 1058 MINUTE) + INTERVAL 0 DAY) + INTERVAL 4 MINUTE)),
(12, 'TC4177351297', 5000000, 'bank_transfer', 'VietQR', NULL, 'expired', ((CURDATE() - INTERVAL 9 DAY + INTERVAL 900 MINUTE) + INTERVAL 3 DAY), ((CURDATE() - INTERVAL 9 DAY + INTERVAL 900 MINUTE) + INTERVAL 3 DAY + INTERVAL 15 MINUTE), NULL),
(13, 'TC6191598346', 600000, 'bank_transfer', 'VietQR', NULL, 'expired', ((CURDATE() - INTERVAL 175 DAY + INTERVAL 1105 MINUTE) + INTERVAL 3 DAY), ((CURDATE() - INTERVAL 175 DAY + INTERVAL 1105 MINUTE) + INTERVAL 3 DAY + INTERVAL 15 MINUTE), NULL),
(14, 'TC2615892810', 1000000, 'gateway', 'VNPay', 'FT6859037352', 'succeeded', ((CURDATE() - INTERVAL 154 DAY + INTERVAL 426 MINUTE) + INTERVAL 9 DAY), (((CURDATE() - INTERVAL 154 DAY + INTERVAL 426 MINUTE) + INTERVAL 9 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 154 DAY + INTERVAL 426 MINUTE) + INTERVAL 9 DAY) + INTERVAL 4 MINUTE)),
(15, 'TC1099195379', 8000000, 'bank_transfer', 'VietQR', NULL, 'expired', ((CURDATE() - INTERVAL 125 DAY + INTERVAL 1230 MINUTE) + INTERVAL 3 DAY), ((CURDATE() - INTERVAL 125 DAY + INTERVAL 1230 MINUTE) + INTERVAL 3 DAY + INTERVAL 15 MINUTE), NULL),
(17, 'TC4450259197', 400000, 'bank_transfer', 'VietQR', 'FT7411449194', 'succeeded', ((CURDATE() - INTERVAL 92 DAY + INTERVAL 814 MINUTE) + INTERVAL 8 DAY), (((CURDATE() - INTERVAL 92 DAY + INTERVAL 814 MINUTE) + INTERVAL 8 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 92 DAY + INTERVAL 814 MINUTE) + INTERVAL 8 DAY) + INTERVAL 4 MINUTE)),
(18, 'TC9538558444', 4000000, 'gateway', 'MoMo', 'FT1438761609', 'succeeded', ((CURDATE() - INTERVAL 72 DAY + INTERVAL 1276 MINUTE) + INTERVAL 3 DAY), (((CURDATE() - INTERVAL 72 DAY + INTERVAL 1276 MINUTE) + INTERVAL 3 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 72 DAY + INTERVAL 1276 MINUTE) + INTERVAL 3 DAY) + INTERVAL 4 MINUTE)),
(19, 'TC3837193785', 1000000, 'gateway', 'MoMo', 'FT4818273214', 'succeeded', ((CURDATE() - INTERVAL 53 DAY + INTERVAL 1299 MINUTE) + INTERVAL 7 DAY), (((CURDATE() - INTERVAL 53 DAY + INTERVAL 1299 MINUTE) + INTERVAL 7 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 53 DAY + INTERVAL 1299 MINUTE) + INTERVAL 7 DAY) + INTERVAL 4 MINUTE)),
(20, 'TC1545625652', 2000000, 'bank_transfer', 'VietQR', 'FT9181277449', 'succeeded', ((CURDATE() - INTERVAL 11 DAY + INTERVAL 531 MINUTE) + INTERVAL 9 DAY), (((CURDATE() - INTERVAL 11 DAY + INTERVAL 531 MINUTE) + INTERVAL 9 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 11 DAY + INTERVAL 531 MINUTE) + INTERVAL 9 DAY) + INTERVAL 4 MINUTE)),
(24, 'TC5902958448', 5000000, 'bank_transfer', 'VietQR', 'FT5560204234', 'succeeded', ((CURDATE() - INTERVAL 3 DAY + INTERVAL 1321 MINUTE) + INTERVAL 2 DAY), (((CURDATE() - INTERVAL 3 DAY + INTERVAL 1321 MINUTE) + INTERVAL 2 DAY) + INTERVAL 15 MINUTE), (((CURDATE() - INTERVAL 3 DAY + INTERVAL 1321 MINUTE) + INTERVAL 2 DAY) + INTERVAL 4 MINUTE));

INSERT INTO violation_evidence (violation_id, file_path, uploaded_at) VALUES
(1, 'uploads/evidence/demo_2.jpg', (CURDATE() - INTERVAL 39 DAY + INTERVAL 1121 MINUTE)),
(2, 'uploads/evidence/demo_3.jpg', (CURDATE() - INTERVAL 23 DAY + INTERVAL 1166 MINUTE)),
(3, 'uploads/evidence/demo_4.jpg', (CURDATE() - INTERVAL 161 DAY + INTERVAL 456 MINUTE)),
(4, 'uploads/evidence/demo_5.jpg', (CURDATE() - INTERVAL 19 DAY + INTERVAL 743 MINUTE)),
(5, 'uploads/evidence/demo_6.jpg', (CURDATE() - INTERVAL 77 DAY + INTERVAL 830 MINUTE)),
(6, 'uploads/evidence/demo_1.jpg', (CURDATE() - INTERVAL 88 DAY + INTERVAL 659 MINUTE)),
(7, 'uploads/evidence/demo_2.jpg', (CURDATE() - INTERVAL 88 DAY + INTERVAL 1058 MINUTE)),
(8, 'uploads/evidence/demo_3.jpg', (CURDATE() - INTERVAL 3 DAY + INTERVAL 1021 MINUTE)),
(9, 'uploads/evidence/demo_4.jpg', (CURDATE() - INTERVAL 34 DAY + INTERVAL 805 MINUTE)),
(10, 'uploads/evidence/demo_5.jpg', (CURDATE() - INTERVAL 72 DAY + INTERVAL 652 MINUTE)),
(11, 'uploads/evidence/demo_6.jpg', (CURDATE() - INTERVAL 98 DAY + INTERVAL 789 MINUTE)),
(12, 'uploads/evidence/demo_1.jpg', (CURDATE() - INTERVAL 9 DAY + INTERVAL 900 MINUTE)),
(13, 'uploads/evidence/demo_2.jpg', (CURDATE() - INTERVAL 175 DAY + INTERVAL 1105 MINUTE)),
(14, 'uploads/evidence/demo_3.jpg', (CURDATE() - INTERVAL 154 DAY + INTERVAL 426 MINUTE)),
(21, 'uploads/evidence/demo_4.jpg', (CURDATE() - INTERVAL 157 DAY + INTERVAL 1302 MINUTE)),
(22, 'uploads/evidence/demo_5.jpg', (CURDATE() - INTERVAL 112 DAY + INTERVAL 772 MINUTE)),
(23, 'uploads/evidence/demo_6.jpg', (CURDATE() - INTERVAL 34 DAY + INTERVAL 478 MINUTE)),
(27, 'uploads/evidence/demo_4.jpg', (CURDATE() - INTERVAL 134 DAY + INTERVAL 899 MINUTE)),
(28, 'uploads/evidence/demo_5.jpg', (CURDATE() - INTERVAL 11 DAY + INTERVAL 522 MINUTE)),
(30, 'uploads/evidence/demo_1.jpg', (CURDATE() - INTERVAL 171 DAY + INTERVAL 790 MINUTE));
