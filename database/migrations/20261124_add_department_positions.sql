USE `hotel_online_shifting_management`;

ALTER TABLE staff
    ADD COLUMN department VARCHAR(100) NULL AFTER role;

CREATE TABLE staff_positions (
    position_id INT AUTO_INCREMENT PRIMARY KEY,
    department VARCHAR(100) NOT NULL,
    position_name VARCHAR(80) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_staff_position UNIQUE (department, position_name)
);
