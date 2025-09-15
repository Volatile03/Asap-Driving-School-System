-- Create the database
CREATE DATABASE IF NOT EXISTS `asap_driving_school` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `asap_driving_school`;

-- Users table (for students, instructors, and admins)
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `dob` date NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','instructor','admin','super_admin') NOT NULL DEFAULT 'student',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Instructors table (extends users)
CREATE TABLE `instructors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `license_number` varchar(50) NOT NULL,
  `specialization` varchar(100) DEFAULT NULL,
  `years_experience` int(11) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `instructors_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Admins table (extends users)
CREATE TABLE `admins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `is_super_admin` tinyint(1) NOT NULL DEFAULT 0,
  `twofa_method` enum('none','email','sms') NOT NULL DEFAULT 'none',
  `twofa_code` varchar(10) DEFAULT NULL,
  `twofa_expiry` datetime DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `admins_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Courses table
CREATE TABLE `courses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `duration_hours` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Appointments table
CREATE TABLE `appointments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `instructor_id` int(11) DEFAULT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `message` text DEFAULT NULL,
  `status` enum('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
  `payment_status` enum('pending','paid','unpaid','refunded') NOT NULL DEFAULT 'unpaid',
  `progress` int(11) DEFAULT 0 COMMENT 'Percentage completed',
  `instructor_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `course_id` (`course_id`),
  KEY `instructor_id` (`instructor_id`),
  CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `appointments_ibfk_2` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`),
  CONSTRAINT `appointments_ibfk_3` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Payments table
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` enum('mpesa','card','bank','cash') NOT NULL,
  `transaction_code` varchar(100) NOT NULL,
  `status` enum('pending','confirmed','failed') NOT NULL DEFAULT 'pending',
  `payment_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `appointment_id` (`appointment_id`),
  KEY `verified_by` (`verified_by`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`),
  CONSTRAINT `payments_ibfk_3` FOREIGN KEY (`verified_by`) REFERENCES `admins` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Messages table
CREATE TABLE `messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `is_instructor_message` tinyint(1) NOT NULL DEFAULT 0,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `sender_id` (`sender_id`),
  KEY `receiver_id` (`receiver_id`),
  CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`),
  CONSTRAINT `messages_ibfk_2` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Contacts table (for contact form submissions)
CREATE TABLE `contacts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `subject` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `status` enum('new','read','responded') NOT NULL DEFAULT 'new',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `contacts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Admin access logs
CREATE TABLE `admin_access_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `admin_id` (`admin_id`),
  CONSTRAINT `admin_access_logs_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Password reset tokens
CREATE TABLE `password_reset_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token` varchar(100) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `password_reset_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert sample data
INSERT INTO `users` (`id`, `first_name`, `last_name`, `email`, `phone`, `dob`, `password`, `role`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Admin', 'User', 'admin@asapdrivingschool.com', '254791532156', '1980-01-01', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super_admin', 1, NOW(), NOW()),
(2, 'John', 'Instructor', 'instructor@asapdrivingschool.com', '254712345678', '1985-05-15', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'instructor', 1, NOW(), NOW()),
(3, 'Jane', 'Student', 'student@example.com', '254700000000', '1995-08-20', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 1, NOW(), NOW());

INSERT INTO `instructors` (`id`, `user_id`, `license_number`, `specialization`, `years_experience`, `bio`, `is_available`) VALUES
(1, 2, 'NTSA-123456', 'Defensive Driving, Beginner Courses', 8, 'Certified driving instructor with 8 years of experience', 1);

INSERT INTO `admins` (`id`, `user_id`, `is_super_admin`, `twofa_method`, `email`, `phone`, `last_login`) VALUES
(1, 1, 1, 'email', 'admin@asapdrivingschool.com', '254791532156', NOW());

INSERT INTO `courses` (`id`, `name`, `description`, `duration_hours`, `price`, `is_active`, `created_at`) VALUES
(1, 'Beginner Driving Course', 'Comprehensive course for new drivers', 30, 15000.00, 1, NOW()),
(2, 'Refresher Course', 'For drivers who need to refresh their skills', 15, 10000.00, 1, NOW()),
(3, 'Defensive Driving', 'Advanced defensive driving techniques', 20, 20000.00, 1, NOW()),
(4, 'License Test Preparation', 'Preparation for the driving license test', 10, 8000.00, 1, NOW());

-- Create views for common queries
CREATE VIEW `student_appointments_view` AS
SELECT 
    a.id, 
    u.first_name, 
    u.last_name, 
    c.name AS course_name, 
    a.appointment_date, 
    a.appointment_time, 
    a.status, 
    a.payment_status,
    a.progress,
    CONCAT(i.first_name, ' ', i.last_name) AS instructor_name
FROM 
    appointments a
JOIN 
    users u ON a.user_id = u.id
JOIN 
    courses c ON a.course_id = c.id
LEFT JOIN 
    instructors ins ON a.instructor_id = ins.id
LEFT JOIN 
    users i ON ins.user_id = i.id;

CREATE VIEW `instructor_schedule_view` AS
SELECT 
    a.id,
    CONCAT(u.first_name, ' ', u.last_name) AS student_name,
    c.name AS course_name,
    a.appointment_date,
    a.appointment_time,
    a.status,
    a.progress
FROM 
    appointments a
JOIN 
    users u ON a.user_id = u.id
JOIN 
    courses c ON a.course_id = c.id
WHERE 
    a.instructor_id IS NOT NULL;

-- Create stored procedures
DELIMITER //

CREATE PROCEDURE `create_appointment`(
    IN p_user_id INT,
    IN p_course_id INT,
    IN p_appointment_date DATE,
    IN p_appointment_time TIME,
    IN p_message TEXT
)
BEGIN
    INSERT INTO appointments (user_id, course_id, appointment_date, appointment_time, message)
    VALUES (p_user_id, p_course_id, p_appointment_date, p_appointment_time, p_message);
    
    SELECT LAST_INSERT_ID() AS new_appointment_id;
END //

CREATE PROCEDURE `process_payment`(
    IN p_user_id INT,
    IN p_appointment_id INT,
    IN p_amount DECIMAL(10,2),
    IN p_method VARCHAR(20),
    IN p_transaction_code VARCHAR(100)
)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    
    START TRANSACTION;
    
    -- Insert payment record
    INSERT INTO payments (user_id, appointment_id, amount, method, transaction_code)
    VALUES (p_user_id, p_appointment_id, p_amount, p_method, p_transaction_code);
    
    -- Update appointment payment status
    UPDATE appointments 
    SET payment_status = 'paid' 
    WHERE id = p_appointment_id AND user_id = p_user_id;
    
    COMMIT;
    
    SELECT 'Payment processed successfully' AS message;
END //

CREATE PROCEDURE `get_user_dashboard_data`(IN p_user_id INT)
BEGIN
    -- Get user info
    SELECT first_name, last_name, email, phone, dob 
    FROM users 
    WHERE id = p_user_id;
    
    -- Get upcoming appointments
    SELECT 
        a.id, 
        c.name AS course_name, 
        a.appointment_date, 
        a.appointment_time, 
        a.status,
        a.payment_status
    FROM 
        appointments a
    JOIN 
        courses c ON a.course_id = c.id
    WHERE 
        a.user_id = p_user_id 
        AND a.appointment_date >= CURDATE()
    ORDER BY 
        a.appointment_date, a.appointment_time;
    
    -- Get payment history
    SELECT 
        p.id,
        c.name AS course_name,
        p.amount,
        p.method,
        p.status AS payment_status,
        p.payment_date
    FROM 
        payments p
    JOIN 
        appointments a ON p.appointment_id = a.id
    JOIN 
        courses c ON a.course_id = c.id
    WHERE 
        p.user_id = p_user_id
    ORDER BY 
        p.payment_date DESC;
END //

DELIMITER ;

-- Create triggers for logging and data integrity
DELIMITER //

CREATE TRIGGER `after_admin_login`
AFTER UPDATE ON `admins`
FOR EACH ROW
BEGIN
    IF NEW.last_login <> OLD.last_login THEN
        INSERT INTO admin_access_logs (admin_id, ip_address, action, details)
        VALUES (NEW.id, '127.0.0.1', 'login', 'Admin logged in');
    END IF;
END //

CREATE TRIGGER `before_appointment_insert`
BEFORE INSERT ON `appointments`
FOR EACH ROW
BEGIN
    -- Ensure appointment is during business hours (8AM-4PM)
    IF TIME(NEW.appointment_time) < '08:00:00' OR TIME(NEW.appointment_time) > '16:00:00' THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Appointments must be between 8:00 AM and 4:00 PM';
    END IF;
    
    -- Ensure appointment is not in the past
    IF NEW.appointment_date < CURDATE() OR 
       (NEW.appointment_date = CURDATE() AND NEW.appointment_time < CURTIME()) THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Cannot schedule appointments in the past';
    END IF;
END //

DELIMITER ;
ALTER TABLE courses CHANGE duration_hours duration_months INT;
CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE remember_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
-- Create remember_tokens table if it doesn't exist
CREATE TABLE IF NOT EXISTS `remember_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `selector` varchar(32) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `selector` (`selector`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `remember_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Add instructor users
INSERT INTO `users` (`first_name`, `last_name`, `email`, `phone`, `dob`, `password`, `role`, `is_active`) VALUES
('John Albert', 'Kamau', 'john.kamau@asapdrivingschool.com', '254712345678', '1980-05-15', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'instructor', 1),
('Sarah Dine', 'Chao', 'sarah.chao@asapdrivingschool.com', '254712345679', '1985-08-22', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'instructor', 1),
('David Kebaso', 'Ochieng', 'david.ochieng@asapdrivingschool.com', '254712345680', '1988-03-10', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'instructor', 1),
('Grace Maxine', 'Wabosha', 'grace.wabosha@asapdrivingschool.com', '254712345681', '1990-11-25', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 1);
-- Add instructor details
INSERT INTO `instructors` (`user_id`, `license_number`, `specialization`, `years_experience`, `bio`, `is_available`) VALUES
((SELECT id FROM users WHERE email = 'john.kamau@asapdrivingschool.com'), 'NTSA-123456', 'Senior Instructor, Defensive Driving', 10, 'Certified driving instructor with 10+ years of experience. Specializes in defensive driving techniques and advanced maneuvers.', 1),
((SELECT id FROM users WHERE email = 'sarah.chao@asapdrivingschool.com'), 'NTSA-123457', 'Defensive Driving Expert', 7, 'Expert in defensive driving with 7+ years experience. Focuses on safety and accident prevention.', 1),
((SELECT id FROM users WHERE email = 'david.ochieng@asapdrivingschool.com'), 'NTSA-123458', 'Beginner Specialist', 8, 'Specializes in working with new drivers, helping them build confidence and master basic skills.', 1);
CREATE TABLE `instructor_vehicles` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `instructor_id` INT NOT NULL,
  `vehicle_type` ENUM('manual','automatic') NOT NULL,
  `vehicle_model` VARCHAR(100) NOT NULL,
  `license_plate` VARCHAR(20) NOT NULL,
  `year` INT NOT NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE `users` ADD COLUMN `profile_picture` VARCHAR(255) DEFAULT NULL AFTER `gender`;
-- Add Grace as an admin
INSERT INTO `admins` (`user_id`, `is_admin`, `twofa_method`, `email`, `phone`) VALUES
((SELECT id FROM users WHERE email = 'grace.wabosha@asapdrivingschool.com'), 0, 'email', 'grace.wabosha@asapdrivingschool.com', '254712345681');
-- Deleting new John Kamau record if it exists
DELETE FROM instructors WHERE user_id = (SELECT id FROM users WHERE email = 'john.kamau@asapdrivingschool.com');
DELETE FROM users WHERE email = 'john.kamau@asapdrivingschool.com';

-- Update the existing John Kamau record
UPDATE users 
SET first_name = 'John', 
    last_name = 'Kamau',
    email = 'john.kamau@asapdrivingschool.com'
WHERE email = 'instructor@asapdrivingschool.com';

-- Update the instructor details
UPDATE instructors 
SET specialization = 'Senior Instructor, Defensive Driving',
    years_experience = 10,
    bio = 'Certified driving instructor with 10+ years of experience. Specializes in defensive driving techniques and advanced maneuvers.'
WHERE user_id = (SELECT id FROM users WHERE email = 'john.kamau@asapdrivingschool.com');
-- Add middle_name column
ALTER TABLE `users` ADD COLUMN `middle_name` VARCHAR(50) DEFAULT NULL AFTER `first_name`;

-- Update existing records with proper name structure
UPDATE users SET 
    first_name = 'John',
    middle_name = 'Albert',
    last_name = 'Kamau'
WHERE email = 'john.kamau@asapdrivingschool.com';

UPDATE users SET 
    first_name = 'Sarah',
    middle_name = 'Dine',
    last_name = 'Chao'
WHERE email = 'sarah.chao@asapdrivingschool.com';

UPDATE users SET 
    first_name = 'David',
    middle_name = 'Kebaso',
    last_name = 'Ochieng'
WHERE email = 'david.ochieng@asapdrivingschool.com';

UPDATE users SET 
    first_name = 'Grace',
    middle_name = 'Maxine',
    last_name = 'Wabosha'
WHERE email = 'grace.wabosha@asapdrivingschool.com';
SELECT SUM(years_experience) FROM instructors;
-- Add Grace as an admin
INSERT INTO `admins` (`user_id`, `is_super_admin`, `twofa_method`, `email`, `phone`) VALUES
((SELECT id FROM users WHERE email = 'grace.wabosha@asapdrivingschool.com'), 0, 'email', 'grace.wabosha@asapdrivingschool.com', '254712345681');
UPDATE users 
SET profile_picture = 'john-kamau.jpg' 
WHERE email = 'john.kamau@asapdrivingschool.com';
ALTER TABLE users DROP COLUMN profile_picture;
-- Find the user record for Mercy Chelimo
SELECT * FROM users WHERE email = 'chelimomercy2@gmail.com';

-- Find the active appointments for this user
SELECT a.id, a.appointment_date, a.appointment_time, c.name AS course_name, a.status, a.payment_status
FROM appointments a
JOIN courses c ON a.course_id = c.id
WHERE a.user_id = (SELECT id FROM users WHERE email = 'chelimomercy2@gmail.com')
AND a.status IN ('pending', 'confirmed');
-- Cancel the specific appointment 
UPDATE appointments 
SET status = 'cancelled' 
WHERE id = 123 
AND user_id = (SELECT id FROM users WHERE email = 'chelimomercy2@gmail.com');
-- Add this to your SQL changes file
ALTER TABLE `users` ADD COLUMN `account_status` ENUM('pending','active','rejected') NOT NULL DEFAULT 'active' AFTER `is_active`;
SELECT email, password FROM users WHERE email = 'david.ochieng@asapdrivingschool.com';
UPDATE users SET password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi' 
WHERE email = 'david.ochieng@asapdrivingschool.com';
SELECT email, role, is_active FROM users WHERE email = 'david.ochieng@asapdrivingschool.com';
CREATE TABLE IF NOT EXISTS `payment_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `phone` varchar(20) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `checkout_request_id` varchar(100) NOT NULL,
  `merchant_request_id` varchar(100) DEFAULT NULL,
  `response_code` varchar(20) DEFAULT NULL,
  `response_description` varchar(255) DEFAULT NULL,
  `status` enum('pending','confirmed','failed') NOT NULL DEFAULT 'pending',
  `mpesa_receipt_number` varchar(50) DEFAULT NULL,
  `transaction_date` varchar(50) DEFAULT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `failure_reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `checkout_request_id` (`checkout_request_id`),
  KEY `appointment_id` (`appointment_id`),
  CONSTRAINT `payment_requests_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `payment_callbacks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `checkout_request_id` varchar(100) NOT NULL,
  `result_code` varchar(20) NOT NULL,
  `result_description` varchar(255) NOT NULL,
  `raw_data` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `checkout_request_id` (`checkout_request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Add columns to appointments table for lesson tracking
ALTER TABLE `appointments` 
ADD COLUMN `lesson_type` ENUM('theory', 'practical') NULL AFTER `instructor_notes`,
ADD COLUMN `lesson_content` TEXT NULL AFTER `lesson_type`;

-- Create a table for standardized lesson content templates
CREATE TABLE `lesson_templates` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `course_id` INT NOT NULL,
  `lesson_number` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `theory_content` TEXT NULL,
  `practical_content` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`course_id`) REFERENCES `courses`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `appointments` 
ADD COLUMN `lesson_title` VARCHAR(255) NULL AFTER `lesson_content`,
ADD COLUMN `skills_covered` TEXT NULL AFTER `lesson_title`,
ADD COLUMN `homework_assigned` TEXT NULL AFTER `skills_covered`,
ADD COLUMN `next_lesson_focus` TEXT NULL AFTER `homework_assigned`;
-- Create vehicles table
CREATE TABLE IF NOT EXISTS `vehicles` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `make` VARCHAR(50) NOT NULL,
  `model` VARCHAR(50) NOT NULL,
  `year` INT NOT NULL,
  `license_plate` VARCHAR(20) NOT NULL,
  `vehicle_type` ENUM('manual', 'automatic') NOT NULL,
  `status` ENUM('available', 'assigned', 'maintenance') NOT NULL DEFAULT 'available',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `license_plate` (`license_plate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert the 3 available vehicles
INSERT INTO `vehicles` (`make`, `model`, `year`, `license_plate`, `vehicle_type`) VALUES
('Toyota', 'Corolla', 2020, 'KCA 123A', 'automatic'),
('Subaru', 'Impreza', 2019, 'KCB 456B', 'manual'),
('Honda', 'Civic', 2021, 'KCC 789C', 'manual');

-- Create vehicle_assignments table
CREATE TABLE IF NOT EXISTS `vehicle_assignments` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `vehicle_id` INT NOT NULL,
  `instructor_id` INT NULL,
  `appointment_id` INT NULL,
  `assignment_type` ENUM('instructor', 'appointment') NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NULL,
  `status` ENUM('active', 'completed', 'cancelled') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`instructor_id`) REFERENCES `instructors`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add vehicle_id to appointments table
ALTER TABLE `appointments` ADD COLUMN `vehicle_id` INT NULL AFTER `instructor_id`;
ALTER TABLE `appointments` ADD FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE SET NULL;
-- Add vehicle_id to instructors table
ALTER TABLE `instructors` ADD COLUMN `vehicle_id` int(11) DEFAULT NULL AFTER `is_available`;
ALTER TABLE `instructors` ADD CONSTRAINT `instructors_ibfk_2` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`);

-- Update existing instructors with vehicle assignments
UPDATE `instructors` SET `vehicle_id` = 1 WHERE `id` = 1;
UPDATE `instructors` SET `vehicle_id` = 2 WHERE `id` = 4;
UPDATE `instructors` SET `vehicle_id` = 3 WHERE `id` = 3;
-- Add a trigger to update vehicle status when assigned to instructor
DELIMITER //

CREATE TRIGGER `after_instructor_vehicle_assignment`
AFTER UPDATE ON `instructors`
FOR EACH ROW
BEGIN
    IF NEW.vehicle_id IS NOT NULL AND (OLD.vehicle_id IS NULL OR OLD.vehicle_id != NEW.vehicle_id) THEN
        UPDATE vehicles SET status = 'assigned' WHERE id = NEW.vehicle_id;
    END IF;
    
    IF NEW.vehicle_id IS NULL AND OLD.vehicle_id IS NOT NULL THEN
        UPDATE vehicles SET status = 'available' WHERE id = OLD.vehicle_id;
    END IF;
END //

DELIMITER ;

-- Update existing vehicle status based on current assignments
UPDATE vehicles v 
SET v.status = 'assigned' 
WHERE v.id IN (SELECT vehicle_id FROM instructors WHERE vehicle_id IS NOT NULL);
UPDATE vehicles v 
SET v.status = 'assigned' 
WHERE v.id IN (SELECT vehicle_id FROM instructors WHERE vehicle_id IS NOT NULL);
-- Create instructor_availability table
CREATE TABLE IF NOT EXISTS `instructor_availability` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `instructor_id` int(11) NOT NULL,
  `day_of_week` varchar(20) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `instructor_id` (`instructor_id`),
  CONSTRAINT `instructor_availability_ibfk_1` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- prerequisite
ALTER TABLE `appointments` 
ADD COLUMN `is_active_course` TINYINT(1) NOT NULL DEFAULT 1 
COMMENT 'Indicates if this appointment represents an active course enrollment' AFTER `next_lesson_focus`;
-- course tracking
ALTER TABLE `courses` 
ADD COLUMN `max_concurrent_students` INT NOT NULL DEFAULT 1 
COMMENT 'Maximum number of students that can take this course simultaneously' AFTER `price`;

ALTER TABLE `appointments` 
ADD COLUMN `course_completed` TINYINT(1) NOT NULL DEFAULT 0 
COMMENT 'Indicates if the entire course is completed' AFTER `is_active_course`;

-- Update existing courses to allow only one student at a time
UPDATE `courses` SET `max_concurrent_students` = 1;
ALTER TABLE `payments` MODIFY COLUMN `method` ENUM('mpesa','card','bank','cash') NOT NULL;
ALTER TABLE payments ADD COLUMN phone_number VARCHAR(15) AFTER transaction_code;
ALTER TABLE appointments ADD COLUMN payment_status ENUM('pending', 'paid', 'unpaid') DEFAULT 'unpaid';
-- payment connection
ALTER TABLE `payments` 
ADD COLUMN `rejection_reason` TEXT NULL AFTER `verified_at`;

-- Update the process_payment stored procedure
DROP PROCEDURE IF EXISTS `process_payment`;
DELIMITER //
CREATE PROCEDURE `process_payment`(
    IN p_user_id INT,
    IN p_appointment_id INT,
    IN p_amount DECIMAL(10,2),
    IN p_method VARCHAR(20),
    IN p_transaction_code VARCHAR(100),
    IN p_phone_number VARCHAR(20)
)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    
    START TRANSACTION;
    
    -- Insert payment record
    INSERT INTO payments (user_id, appointment_id, amount, method, transaction_code, phone_number)
    VALUES (p_user_id, p_appointment_id, p_amount, p_method, p_transaction_code, p_phone_number);
    
    -- Update appointment payment status
    UPDATE appointments 
    SET payment_status = 'pending' 
    WHERE id = p_appointment_id AND user_id = p_user_id;
    
    COMMIT;
    
    SELECT 'Payment processed successfully' AS message;
END //
DELIMITER ;
-- To track course completion and lesson progress
ALTER TABLE `courses` 
ADD COLUMN `total_lessons` INT NOT NULL DEFAULT 30 
COMMENT 'Total number of lessons in this course' AFTER `max_concurrent_students`;

-- Update existing courses with default 30 lessons
UPDATE `courses` SET `total_lessons` = 30;

-- Create a table to track individual lesson completion
CREATE TABLE `lesson_completion` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `appointment_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `instructor_id` INT NOT NULL,
  `lesson_number` INT NOT NULL,
  `lesson_title` VARCHAR(255) NOT NULL,
  `lesson_type` ENUM('theory','practical') NOT NULL,
  `progress_percentage` INT NOT NULL DEFAULT 0,
  `skills_covered` TEXT,
  `notes` TEXT,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `appointment_id` (`appointment_id`),
  KEY `user_id` (`user_id`),
  KEY `instructor_id` (`instructor_id`),
  CONSTRAINT `lesson_completion_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_completion_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_completion_ibfk_3` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE `appointments` MODIFY `instructor_id` INT(11) NULL;
CREATE TABLE IF NOT EXISTS `lesson_completion` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `appointment_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `instructor_id` INT NOT NULL,
  `lesson_number` INT NOT NULL,
  `lesson_title` VARCHAR(255) NOT NULL,
  `lesson_type` ENUM('theory','practical') NOT NULL,
  `progress_percentage` INT NOT NULL DEFAULT 0,
  `skills_covered` TEXT,
  `notes` TEXT,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `appointment_id` (`appointment_id`),
  KEY `user_id` (`user_id`),
  KEY `instructor_id` (`instructor_id`),
  CONSTRAINT `lesson_completion_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_completion_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_completion_ibfk_3` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `progress_updates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `instructor_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `lesson_title` varchar(255) NOT NULL,
  `skills_covered` text NOT NULL,
  `progress_percentage` int(11) NOT NULL,
  `notes` text,
  `homework_assigned` text,
  `next_lesson_focus` text,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `appointment_id` (`appointment_id`),
  KEY `instructor_id` (`instructor_id`),
  KEY `student_id` (`student_id`),
  CONSTRAINT `progress_updates_ibfk_1` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`),
  CONSTRAINT `progress_updates_ibfk_2` FOREIGN KEY (`instructor_id`) REFERENCES `instructors` (`id`),
  CONSTRAINT `progress_updates_ibfk_3` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
DROP TABLE IF EXISTS `lesson_completion`;