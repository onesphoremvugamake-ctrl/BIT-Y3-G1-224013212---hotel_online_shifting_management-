USE `hotel_online_shifting_management`;

ALTER TABLE shifts
    ADD COLUMN position VARCHAR(80) NULL AFTER staff_id;

UPDATE shifts sh
JOIN staff st ON st.staff_id = sh.staff_id
SET sh.position = st.role;

ALTER TABLE shifts
    MODIFY COLUMN position VARCHAR(80) NOT NULL;
