-- Keep the legacy user_id field used by the original Smart Attendance data model.
ALTER TABLE users ADD COLUMN user_id TEXT;

UPDATE users
SET user_id = student_id
WHERE user_id IS NULL;

CREATE UNIQUE INDEX IF NOT EXISTS idx_users_user_id ON users(user_id);
