-- SmartAttend class schedule source of truth.
-- Run once after taking a database backup.
CREATE TABLE IF NOT EXISTS class_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_date DATE NOT NULL,
    title VARCHAR(120) NOT NULL DEFAULT 'Regular Class',
    status ENUM('scheduled', 'cancelled') NOT NULL DEFAULT 'scheduled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_class_date (class_date),
    KEY idx_class_date_status (class_date, status)
) ENGINE=InnoDB;

-- Preserve every class date that can be confirmed from existing attendance.
INSERT IGNORE INTO class_sessions (class_date, title, status)
SELECT DISTINCT attendance_date, 'Imported Existing Class', 'scheduled'
FROM attendance;
