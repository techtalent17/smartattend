-- Expand student names to match register.php validation (2-30 characters).
-- Safe for existing rows: this migration widens columns and does not discard data.
ALTER TABLE users
    MODIFY first_name VARCHAR(30) NOT NULL,
    MODIFY last_name VARCHAR(30) NOT NULL;
