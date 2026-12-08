USE `hotel_online_shifting_management`;

ALTER TABLE staff
    ADD COLUMN profile_image VARCHAR(255) NULL AFTER email;
