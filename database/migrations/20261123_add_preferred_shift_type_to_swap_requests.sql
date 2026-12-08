USE `hotel_online_shifting_management`;

ALTER TABLE swap_requests
    ADD COLUMN preferred_shift_type ENUM('morning','afternoon','night') NULL DEFAULT NULL AFTER shift_id;
