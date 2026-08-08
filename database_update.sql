USE gaza_sync_db;

CREATE TABLE IF NOT EXISTS complaints (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_number VARCHAR(20) NOT NULL,
  email VARCHAR(150) NOT NULL,
  complaint_text TEXT NOT NULL,
  status ENUM('pending','reviewed','resolved','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- تحسينات اختيارية على الجداول الحالية
ALTER TABLE shipments ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
CREATE INDEX IF NOT EXISTS idx_shipments_supplier ON shipments (supplier_id);
CREATE INDEX IF NOT EXISTS idx_beneficiaries_user ON beneficiaries (user_id);

-- إصلاح مهم: إذا كان حساب نور عاطف ديب حجازي مربوطاً بصفحة المورد بالخطأ
-- هذا الاستعلام يجعل الحساب المرتبط بملفها مستفيداً، حتى لا يدخل إلى لوحة الموردين.
UPDATE users u
JOIN beneficiaries b ON b.user_id = u.id
SET u.role = 'beneficiary'
WHERE b.full_name = 'نور عاطف ديب حجازي';



-- ===== Gaza Sync additional safety schema =====
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role VARCHAR(50) NOT NULL DEFAULT 'beneficiary',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS beneficiaries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  full_name VARCHAR(255) NOT NULL,
  national_id VARCHAR(50) NOT NULL,
  phone VARCHAR(50) NULL,
  zone VARCHAR(255) NULL,
  status VARCHAR(50) DEFAULT 'pending',
  last_received_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id),
  INDEX (national_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS family_members (
  id INT AUTO_INCREMENT PRIMARY KEY,
  beneficiary_id INT NOT NULL,
  member_name VARCHAR(255) NOT NULL,
  member_national_id VARCHAR(50) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (beneficiary_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shipments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT NULL,
  item_type VARCHAR(255) NOT NULL,
  quantity INT NOT NULL DEFAULT 0,
  target_zone VARCHAR(255) NOT NULL,
  status VARCHAR(50) DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS complaints (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_number VARCHAR(50) NOT NULL,
  email VARCHAR(255) NOT NULL,
  complaint_text TEXT NOT NULL,
  status VARCHAR(50) DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
