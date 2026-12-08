-- Compatibility fields for the legacy Smart Attendance student ID model.
-- Firebase UID remains the immutable primary key in users.id.
ALTER TABLE users ADD COLUMN user_id TEXT;
UPDATE users
SET user_id = student_id
WHERE user_id IS NULL OR trim(user_id) = '';

CREATE UNIQUE INDEX IF NOT EXISTS idx_users_user_id
ON users(user_id);

CREATE INDEX IF NOT EXISTS idx_users_role_created
ON users(role, created_at);

-- Keep face-photo metadata in D1; binary image objects will be stored in R2.
ALTER TABLE users ADD COLUMN face_photo_mime TEXT;
ALTER TABLE users ADD COLUMN face_photo_updated_at TEXT;
