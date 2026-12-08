USE `hotel_online_shifting_management`;

ALTER TABLE shifts
    ADD COLUMN shift_type ENUM('morning','afternoon','night') NOT NULL DEFAULT 'morning' AFTER staff_id;

UPDATE shifts
SET shift_type = CASE
    WHEN start_time >= '17:00:00' OR start_time < '05:00:00' THEN 'night'
    WHEN start_time >= '12:00:00' THEN 'afternoon'
    ELSE 'morning'
END;
