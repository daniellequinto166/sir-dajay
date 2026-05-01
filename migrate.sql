-- ============================================================
-- RTS DATABASE MIGRATION — Run this if you already have rts_db
-- Safe to run multiple times (uses IF NOT EXISTS / IGNORE)
-- ============================================================

USE rts_db;

-- 1. Add year_level and section to teacher_assignments
ALTER TABLE teacher_assignments
    ADD COLUMN IF NOT EXISTS year_level VARCHAR(20) AFTER school,
    ADD COLUMN IF NOT EXISTS section    VARCHAR(50) AFTER year_level;

-- 2. Drop old unique key that didn't include year_level/section
ALTER TABLE teacher_assignments
    DROP INDEX IF EXISTS unique_assignment;

-- 3. Recreate unique key with new columns
ALTER TABLE teacher_assignments
    ADD UNIQUE IF NOT EXISTS unique_assignment (teacher_id, request_type, year_level, section);

-- 4. Messages table (registrar <-> teacher)
CREATE TABLE IF NOT EXISTS messages (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    sender_id   INT NOT NULL,
    receiver_id INT NOT NULL,
    ticket_id   INT DEFAULT NULL,
    subject     VARCHAR(255),
    body        TEXT NOT NULL,
    is_read     TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id)   REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 5. Ensure school column exists on users
ALTER TABLE users ADD COLUMN IF NOT EXISTS school VARCHAR(20) AFTER year_level;

-- Done!
SELECT 'Migration complete.' AS status;