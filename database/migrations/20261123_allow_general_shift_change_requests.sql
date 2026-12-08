USE `hotel_online_shifting_management`;

ALTER TABLE swap_requests
    MODIFY COLUMN shift_id INT NULL;
