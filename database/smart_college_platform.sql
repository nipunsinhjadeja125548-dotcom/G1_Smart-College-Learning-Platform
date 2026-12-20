-- ============================================================
--  Smart College Learning Platform – Database Schema + Seed Data
--  MySQL 8.0 / MariaDB 10.4+  |  Charset: utf8mb4
--  Import through phpMyAdmin (Import tab) or: mysql -u root < file.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS `smart_college_platform` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `smart_college_platform`;

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

DROP TABLE IF EXISTS `bus_maintenance`;
DROP TABLE IF EXISTS `transport_fees`;
DROP TABLE IF EXISTS `bus_passes`;
DROP TABLE IF EXISTS `bus_pass_requests`;
DROP TABLE IF EXISTS `drivers`;
DROP TABLE IF EXISTS `buses`;
DROP TABLE IF EXISTS `route_stops`;
DROP TABLE IF EXISTS `routes`;
DROP TABLE IF EXISTS `fines`;
DROP TABLE IF EXISTS `book_requests`;
DROP TABLE IF EXISTS `book_issues`;
DROP TABLE IF EXISTS `books`;
DROP TABLE IF EXISTS `book_categories`;
DROP TABLE IF EXISTS `role_permissions`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `leave_requests`;
DROP TABLE IF EXISTS `notices_read`;
DROP TABLE IF EXISTS `feedback`;
DROP TABLE IF EXISTS `notices`;
DROP TABLE IF EXISTS `fees`;
DROP TABLE IF EXISTS `results`;
DROP TABLE IF EXISTS `marks`;
DROP TABLE IF EXISTS `exams`;
DROP TABLE IF EXISTS `submissions`;
DROP TABLE IF EXISTS `assignments`;
DROP TABLE IF EXISTS `study_material`;
DROP TABLE IF EXISTS `attendance`;
DROP TABLE IF EXISTS `timetable`;
DROP TABLE IF EXISTS `faculty_subjects`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `subjects`;
DROP TABLE IF EXISTS `courses`;
DROP TABLE IF EXISTS `departments`;

-- ------------------------------------------------------------
-- 1. Academic structure
-- ------------------------------------------------------------
CREATE TABLE `departments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `code` VARCHAR(20) NOT NULL UNIQUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `courses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `department_id` INT NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `code` VARCHAR(30) NOT NULL UNIQUE,
    `semesters` TINYINT NOT NULL DEFAULT 8,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_courses_dept` FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `subjects` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `department_id` INT NOT NULL,
    `semester` TINYINT NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `code` VARCHAR(30) NOT NULL UNIQUE,
    `syllabus` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_subjects_dept` FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. Users (all five panels)
-- ------------------------------------------------------------
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `role` ENUM('admin','student','faculty','library','transport') NOT NULL DEFAULT 'student',
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `mobile` VARCHAR(20) NOT NULL UNIQUE,
    `identifier` VARCHAR(60) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `department_id` INT NULL,
    `semester` TINYINT NULL,
    `photo` VARCHAR(255) NULL,
    `status` ENUM('active','blocked') NOT NULL DEFAULT 'active',
    `last_login` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_users_role` (`role`),
    KEY `idx_users_status` (`status`),
    CONSTRAINT `fk_users_dept` FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `faculty_subjects` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_fac_sub` (`faculty_id`, `subject_id`),
    CONSTRAINT `fk_fs_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fs_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. Timetable & attendance
-- ------------------------------------------------------------
CREATE TABLE `timetable` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `department_id` INT NOT NULL,
    `semester` TINYINT NOT NULL,
    `day_of_week` TINYINT NOT NULL COMMENT '1=Monday ... 7=Sunday',
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `subject_id` INT NOT NULL,
    `faculty_id` INT NULL,
    `room` VARCHAR(40) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_tt_class` (`department_id`, `semester`, `day_of_week`),
    CONSTRAINT `fk_tt_dept` FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tt_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tt_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attendance` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `subject_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `faculty_id` INT NULL,
    `att_date` DATE NOT NULL,
    `status` ENUM('present','absent') NOT NULL DEFAULT 'present',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_attendance` (`subject_id`, `student_id`, `att_date`),
    CONSTRAINT `fk_att_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_att_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. Study material, assignments & submissions
-- ------------------------------------------------------------
CREATE TABLE `study_material` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `subject_id` INT NOT NULL,
    `faculty_id` INT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NULL,
    `file_path` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_sm_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sm_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `assignments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `subject_id` INT NOT NULL,
    `faculty_id` INT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NULL,
    `file_path` VARCHAR(255) NULL,
    `due_date` DATETIME NOT NULL,
    `max_marks` INT NOT NULL DEFAULT 20,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_asg_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_asg_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `submissions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `assignment_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `file_path` VARCHAR(255) NULL,
    `submitted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `marks` DECIMAL(5,2) NULL,
    `remark` TEXT NULL,
    `status` ENUM('submitted','graded') NOT NULL DEFAULT 'submitted',
    UNIQUE KEY `uq_submission` (`assignment_id`, `student_id`),
    CONSTRAINT `fk_sub_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `assignments`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sub_student` FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. Exams, marks & results
-- ------------------------------------------------------------
CREATE TABLE `exams` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `exam_type` ENUM('internal','midterm','final','practical') NOT NULL DEFAULT 'midterm',
    `department_id` INT NOT NULL,
    `semester` TINYINT NOT NULL,
    `subject_id` INT NOT NULL,
    `faculty_id` INT NULL,
    `exam_date` DATE NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NULL,
    `room` VARCHAR(40) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_exam_dept` FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_exam_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_exam_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `marks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `exam_id` INT NOT NULL,
    `subject_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `faculty_id` INT NULL,
    `internal_marks` DECIMAL(5,2) NOT NULL DEFAULT 0,
    `exam_marks` DECIMAL(5,2) NOT NULL DEFAULT 0,
    `total` DECIMAL(5,2) NOT NULL DEFAULT 0,
    `grade` VARCHAR(4) NULL,
    `status` ENUM('draft','submitted','approved') NOT NULL DEFAULT 'draft',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_marks` (`exam_id`, `subject_id`, `student_id`),
    CONSTRAINT `fk_marks_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_marks_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_marks_student` FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_marks_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `results` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `exam_id` INT NOT NULL,
    `sgpa` DECIMAL(4,2) NOT NULL DEFAULT 0,
    `cgpa` DECIMAL(4,2) NOT NULL DEFAULT 0,
    `status` ENUM('draft','published') NOT NULL DEFAULT 'published',
    `published_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_result` (`student_id`, `exam_id`),
    CONSTRAINT `fk_result_student` FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_result_exam` FOREIGN KEY (`exam_id`) REFERENCES `exams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. Fees
-- ------------------------------------------------------------
CREATE TABLE `fees` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `fee_type` VARCHAR(100) NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `due_date` DATE NULL,
    `status` ENUM('pending','partial','paid') NOT NULL DEFAULT 'pending',
    `receipt_no` VARCHAR(40) NULL,
    `paid_on` DATE NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_fees_student` FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. Notices, feedback, leave, logs, settings, permissions
-- ------------------------------------------------------------
CREATE TABLE `notices` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(200) NOT NULL,
    `content` TEXT NOT NULL,
    `audience` ENUM('all','student','faculty','library','transport') NOT NULL DEFAULT 'all',
    `priority` ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
    `attachment` VARCHAR(255) NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_notices_aud` (`audience`),
    CONSTRAINT `fk_notices_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notices_read` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `notice_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `read_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_notice_read` (`notice_id`, `user_id`),
    CONSTRAINT `fk_nr_notice` FOREIGN KEY (`notice_id`) REFERENCES `notices`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_nr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `feedback` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `role` VARCHAR(20) NOT NULL,
    `category` ENUM('college','faculty','library','transport','complaint') NOT NULL DEFAULT 'college',
    `target_user_id` INT NULL,
    `subject` VARCHAR(180) NOT NULL,
    `message` TEXT NOT NULL,
    `rating` TINYINT NULL,
    `status` ENUM('open','resolved') NOT NULL DEFAULT 'open',
    `reply` TEXT NULL,
    `replied_by` INT NULL,
    `replied_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_fb_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fb_target` FOREIGN KEY (`target_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_fb_replier` FOREIGN KEY (`replied_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `leave_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` INT NOT NULL,
    `leave_type` VARCHAR(50) NOT NULL DEFAULT 'Casual Leave',
    `from_date` DATE NOT NULL,
    `to_date` DATE NOT NULL,
    `reason` TEXT NOT NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `admin_remark` TEXT NULL,
    `reviewed_by` INT NULL,
    `reviewed_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_leave_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_leave_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `activity_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `role` VARCHAR(20) NULL,
    `action` VARCHAR(80) NOT NULL,
    `description` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_logs_user` (`user_id`),
    KEY `idx_logs_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `settings` (
    `setting_key` VARCHAR(60) PRIMARY KEY,
    `setting_value` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_permissions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `role` VARCHAR(20) NOT NULL,
    `module_key` VARCHAR(60) NOT NULL,
    `module_label` VARCHAR(100) NOT NULL,
    `enabled` TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY `uq_role_module` (`role`, `module_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. Library
-- ------------------------------------------------------------
CREATE TABLE `book_categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `rack_no` VARCHAR(30) NULL,
    `description` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `books` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(200) NOT NULL,
    `author` VARCHAR(150) NOT NULL,
    `isbn` VARCHAR(30) NULL UNIQUE,
    `publisher` VARCHAR(150) NULL,
    `publish_year` SMALLINT NULL,
    `category_id` INT NULL,
    `rack_no` VARCHAR(30) NULL,
    `total_copies` INT NOT NULL DEFAULT 1,
    `available_copies` INT NOT NULL DEFAULT 1,
    `description` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_books_title` (`title`),
    CONSTRAINT `fk_books_category` FOREIGN KEY (`category_id`) REFERENCES `book_categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `book_issues` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `book_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `issue_date` DATE NOT NULL,
    `due_date` DATE NOT NULL,
    `return_date` DATE NULL,
    `status` ENUM('issued','returned') NOT NULL DEFAULT 'issued',
    `fine_amount` DECIMAL(8,2) NOT NULL DEFAULT 0,
    `fine_paid` TINYINT(1) NOT NULL DEFAULT 0,
    `issued_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_bi_user` (`user_id`),
    KEY `idx_bi_book` (`book_id`),
    CONSTRAINT `fk_bi_book` FOREIGN KEY (`book_id`) REFERENCES `books`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bi_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bi_issuer` FOREIGN KEY (`issued_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `book_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `book_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `reason` VARCHAR(255) NULL,
    `requested_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `processed_by` INT NULL,
    `processed_at` DATETIME NULL,
    CONSTRAINT `fk_br_book` FOREIGN KEY (`book_id`) REFERENCES `books`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_br_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_br_processor` FOREIGN KEY (`processed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `fines` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `issue_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `amount` DECIMAL(8,2) NOT NULL DEFAULT 0,
    `paid` TINYINT(1) NOT NULL DEFAULT 0,
    `paid_date` DATE NULL,
    `receipt_no` VARCHAR(40) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_fine_issue` FOREIGN KEY (`issue_id`) REFERENCES `book_issues`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fine_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. Transportation
-- ------------------------------------------------------------
CREATE TABLE `routes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `start_point` VARCHAR(120) NOT NULL,
    `end_point` VARCHAR(120) NOT NULL,
    `distance_km` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `route_stops` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `route_id` INT NOT NULL,
    `stop_name` VARCHAR(120) NOT NULL,
    `pickup_time` TIME NULL,
    `drop_time` TIME NULL,
    `stop_order` INT NOT NULL DEFAULT 1,
    CONSTRAINT `fk_stop_route` FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `buses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `bus_number` VARCHAR(30) NOT NULL UNIQUE,
    `model` VARCHAR(100) NULL,
    `capacity` INT NOT NULL DEFAULT 40,
    `route_id` INT NULL,
    `insurance_expiry` DATE NULL,
    `fitness_expiry` DATE NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_bus_route` FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `drivers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `designation` ENUM('driver','conductor') NOT NULL DEFAULT 'driver',
    `license_no` VARCHAR(60) NULL UNIQUE,
    `license_expiry` DATE NULL,
    `mobile` VARCHAR(20) NULL,
    `bus_id` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_driver_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bus_pass_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `route_id` INT NOT NULL,
    `stop_id` INT NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `reason` VARCHAR(255) NULL,
    `requested_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `processed_by` INT NULL,
    `processed_at` DATETIME NULL,
    CONSTRAINT `fk_bpr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bpr_route` FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bpr_stop` FOREIGN KEY (`stop_id`) REFERENCES `route_stops`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bpr_processor` FOREIGN KEY (`processed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bus_passes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `pass_no` VARCHAR(40) NOT NULL UNIQUE,
    `user_id` INT NOT NULL,
    `route_id` INT NOT NULL,
    `valid_from` DATE NOT NULL,
    `valid_to` DATE NOT NULL,
    `fee_paid` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `status` ENUM('active','expired') NOT NULL DEFAULT 'active',
    `issued_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pass_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pass_route` FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pass_issuer` FOREIGN KEY (`issued_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `transport_fees` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `route_id` INT NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `status` ENUM('pending','paid') NOT NULL DEFAULT 'pending',
    `receipt_no` VARCHAR(40) NULL,
    `paid_date` DATE NULL,
    `due_date` DATE NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_tf_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tf_route` FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bus_maintenance` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `bus_id` INT NOT NULL,
    `type` ENUM('service','repair','fuel') NOT NULL DEFAULT 'service',
    `description` VARCHAR(255) NULL,
    `cost` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `service_date` DATE NOT NULL,
    `next_due_date` DATE NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_maint_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  SEED DATA
-- ============================================================

-- ---------- Settings ----------
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('college_name', 'Smart College of Engineering & Technology'),
('college_tagline', 'Learn. Innovate. Lead.'),
('admin_setup_code', 'ADMIN2026'),
('fine_per_day', '2'),
('library_loan_days', '14'),
('academic_year', '2026-27'),
('address', 'Campus Road, Surat, Gujarat 395007'),
('contact_email', 'info@smartcollege.edu'),
('contact_phone', '+91 261 123 4567');

-- ---------- Departments & courses ----------
INSERT INTO `departments` (`id`, `name`, `code`) VALUES
(1, 'Computer Engineering', 'CE'),
(2, 'Information Technology', 'IT'),
(3, 'Mechanical Engineering', 'ME'),
(4, 'Electrical Engineering', 'EE'),
(5, 'Business Administration', 'MBA'),
(6, 'Civil Engineering', 'CV');

INSERT INTO `courses` (`id`, `department_id`, `name`, `code`, `semesters`) VALUES
(1, 1, 'B.E. Computer Engineering', 'BE-CE', 8),
(2, 2, 'B.E. Information Technology', 'BE-IT', 8),
(3, 3, 'B.E. Mechanical Engineering', 'BE-ME', 8),
(4, 4, 'B.E. Electrical Engineering', 'BE-EE', 8),
(5, 5, 'Master of Business Administration', 'MBA', 4),
(6, 6, 'B.E. Civil Engineering', 'BE-CV', 8);

-- ---------- Subjects ----------
INSERT INTO `subjects` (`id`, `department_id`, `semester`, `name`, `code`, `syllabus`) VALUES
(1, 1, 5, 'Database Management Systems', 'CE501', 'Unit 1: Introduction to DBMS & Architecture\nUnit 2: ER Modelling & Relational Model\nUnit 3: SQL & Normalization (1NF-BCNF)\nUnit 4: Transactions, Concurrency Control & Recovery\nUnit 5: Indexing, Hashing & NoSQL Overview'),
(2, 1, 5, 'Web Development with PHP', 'CE502', 'Unit 1: HTML5, CSS3 & Bootstrap 5\nUnit 2: JavaScript, jQuery & AJAX\nUnit 3: PHP Fundamentals, Forms & Sessions\nUnit 4: PHP & MySQL (PDO), CRUD Operations\nUnit 5: MVC Basics, Security & Mini Project'),
(3, 1, 5, 'Operating Systems', 'CE503', 'Unit 1: OS Structure & Services\nUnit 2: Process Management & Scheduling\nUnit 3: Synchronization & Deadlock\nUnit 4: Memory Management & Virtual Memory\nUnit 5: File Systems & I/O Management'),
(4, 1, 5, 'Computer Networks', 'CE504', 'Unit 1: Network Models (OSI & TCP/IP)\nUnit 2: Physical & Data Link Layer\nUnit 3: MAC, Ethernet & Switching\nUnit 4: Network Layer – IP Addressing & Routing\nUnit 5: Transport Layer (TCP/UDP) & Application Layer'),
(5, 1, 6, 'Software Engineering', 'CE601', 'Unit 1: SDLC Models\nUnit 2: Requirements Engineering\nUnit 3: Software Design & Architecture\nUnit 4: Testing Strategies\nUnit 5: Project Management & DevOps Basics'),
(6, 1, 6, 'Data Mining', 'CE602', 'Unit 1: Data Warehousing & OLAP\nUnit 2: Data Preprocessing\nUnit 3: Association Rule Mining\nUnit 4: Classification & Clustering\nUnit 5: Web Mining & Applications'),
(7, 3, 5, 'Design of Machine Elements', 'ME501', 'Unit 1: Design Philosophy & Materials\nUnit 2: Design for Static Strength\nUnit 3: Design for Fatigue\nUnit 4: Shafts, Keys & Couplings\nUnit 5: Bearings & Gears'),
(8, 3, 5, 'Heat Transfer', 'ME502', 'Unit 1: Conduction\nUnit 2: Convection\nUnit 3: Radiation\nUnit 4: Heat Exchangers\nUnit 5: Boiling & Condensation'),
(9, 5, 1, 'Principles of Management', 'MBA101', 'Unit 1: Management Thought\nUnit 2: Planning & Decision Making\nUnit 3: Organising & Staffing\nUnit 4: Leadership & Motivation\nUnit 5: Controlling & Coordination'),
(10, 5, 1, 'Financial Accounting', 'MBA102', 'Unit 1: Accounting Concepts\nUnit 2: Journal, Ledger & Trial Balance\nUnit 3: Final Accounts\nUnit 4: Ratio Analysis\nUnit 5: Cost & Management Accounting');

-- ---------- Users ----------
-- Demo Passwords:  Admin@123  (admin)   |   Password@123  (everyone else)
INSERT INTO `users` (`id`, `role`, `full_name`, `email`, `mobile`, `identifier`, `password`, `department_id`, `semester`, `status`, `last_login`) VALUES
(1, 'admin', 'Dr. Rajesh Patel', 'admin@college.edu', '9876543210', 'ADM001', '$2y$10$ToS2MYJO5PRzYhOr5IYadePePvjUWvs5k45FsP4bADb9wJLKf4sam', NULL, NULL, 'active', NULL),
(2, 'faculty', 'Prof. Meera Shah', 'meera.shah@college.edu', '9825012345', 'FAC001', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, NULL, 'active', NULL),
(3, 'faculty', 'Prof. Amit Desai', 'amit.desai@college.edu', '9825012346', 'FAC002', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, NULL, 'active', NULL),
(4, 'faculty', 'Prof. Kavita Joshi', 'kavita.joshi@college.edu', '9825012347', 'FAC003', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 3, NULL, 'active', NULL),
(5, 'faculty', 'Prof. Nilesh Rana', 'nilesh.rana@college.edu', '9825012348', 'FAC004', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 5, NULL, 'active', NULL),
(6, 'library', 'Mrs. Sneha Mehta', 'sneha.mehta@college.edu', '9825012349', 'LIB001', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', NULL, NULL, 'active', NULL),
(7, 'library', 'Mr. Paresh Solanki', 'paresh.solanki@college.edu', '9825012350', 'LIB002', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', NULL, NULL, 'active', NULL),
(8, 'transport', 'Mr. Vikram Chauhan', 'vikram.chauhan@college.edu', '9825012351', 'TRN001', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', NULL, NULL, 'active', NULL),
(9, 'student', 'Aarav Patel', 'aarav.patel@college.edu', '9825012352', '22CE045', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 5, 'active', NULL),
(10, 'student', 'Diya Sharma', 'diya.sharma@college.edu', '9825012353', '22CE012', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 5, 'active', NULL),
(11, 'student', 'Vivaan Shah', 'vivaan.shah@college.edu', '9825012354', '22CE078', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 5, 'active', NULL),
(12, 'student', 'Ananya Desai', 'ananya.desai@college.edu', '9825012355', '22CE023', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 5, 'active', NULL),
(13, 'student', 'Rohan Mehta', 'rohan.mehta@college.edu', '9825012356', '22CE091', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 5, 'active', NULL),
(14, 'student', 'Ishita Joshi', 'ishita.joshi@college.edu', '9825012357', '22CE034', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 5, 'active', NULL),
(15, 'student', 'Kabir Trivedi', 'kabir.trivedi@college.edu', '9825012358', '22CE056', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 6, 'active', NULL),
(16, 'student', 'Riya Bhatt', 'riya.bhatt@college.edu', '9825012359', '22CE067', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 1, 6, 'active', NULL),
(17, 'student', 'Arjun Rathod', 'arjun.rathod@college.edu', '9825012360', '22ME015', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 3, 5, 'active', NULL),
(18, 'student', 'Krishna Panchal', 'krishna.panchal@college.edu', '9825012361', '22ME028', '$2y$10$xZTaiBmn4sow.WUwPmqUVOYpZtjDcwQ6UN8989AhwxSdnJWCIxkJS', 3, 5, 'active', NULL);

UPDATE `users` SET `created_at` = DATE_SUB(NOW(), INTERVAL ((18 - id) * 9 + (id % 4)) DAY) WHERE `id` <= 18;

-- ---------- Faculty subject assignments ----------
INSERT INTO `faculty_subjects` (`faculty_id`, `subject_id`) VALUES
(2, 1), (2, 3), (2, 5),
(3, 2), (3, 4), (3, 6),
(4, 7), (4, 8),
(5, 9), (5, 10);

-- ---------- Timetable (CE Sem 5, CE Sem 6, ME Sem 5) ----------
INSERT INTO `timetable` (`department_id`, `semester`, `day_of_week`, `start_time`, `end_time`, `subject_id`, `faculty_id`, `room`) VALUES
-- CE Sem 5
(1, 5, 1, '09:00:00', '10:00:00', 1, 2, 'Room 301'),
(1, 5, 1, '10:00:00', '11:00:00', 2, 3, 'Room 301'),
(1, 5, 1, '11:15:00', '12:15:00', 3, 2, 'Room 301'),
(1, 5, 2, '09:00:00', '10:00:00', 4, 3, 'Room 301'),
(1, 5, 2, '10:00:00', '11:00:00', 1, 2, 'Lab 2'),
(1, 5, 2, '11:15:00', '12:15:00', 2, 3, 'Room 301'),
(1, 5, 3, '09:00:00', '10:00:00', 3, 2, 'Room 301'),
(1, 5, 3, '10:00:00', '11:00:00', 4, 3, 'Lab 1'),
(1, 5, 3, '11:15:00', '12:15:00', 1, 2, 'Room 301'),
(1, 5, 4, '09:00:00', '10:00:00', 2, 3, 'Room 301'),
(1, 5, 4, '10:00:00', '11:00:00', 3, 2, 'Room 301'),
(1, 5, 4, '11:15:00', '12:15:00', 4, 3, 'Room 301'),
(1, 5, 5, '09:00:00', '10:00:00', 1, 2, 'Room 301'),
(1, 5, 5, '10:00:00', '11:00:00', 2, 3, 'Lab 2'),
(1, 5, 5, '11:15:00', '12:15:00', 3, 2, 'Room 301'),
-- CE Sem 6
(1, 6, 1, '10:00:00', '11:00:00', 5, 2, 'Room 302'),
(1, 6, 3, '10:00:00', '11:00:00', 6, 3, 'Room 302'),
(1, 6, 5, '10:00:00', '11:00:00', 5, 2, 'Room 302'),
-- ME Sem 5
(3, 5, 1, '09:00:00', '10:00:00', 7, 4, 'Room 105'),
(3, 5, 2, '09:00:00', '10:00:00', 8, 4, 'Room 105'),
(3, 5, 4, '10:00:00', '11:00:00', 7, 4, 'Room 105');

-- ---------- Attendance (last 14 days, weekdays only) ----------
INSERT INTO `attendance` (`subject_id`, `student_id`, `faculty_id`, `att_date`, `status`)
SELECT s.id, u.id, fs.faculty_id, d.att_date,
       IF(RAND() < CASE WHEN u.id = 13 THEN 0.35 WHEN u.id = 11 THEN 0.62 ELSE 0.88 END, 'present', 'absent')
FROM `subjects` s
JOIN `faculty_subjects` fs ON fs.subject_id = s.id
JOIN `users` u ON u.role = 'student' AND u.department_id = s.department_id AND u.semester = s.semester
JOIN (
    SELECT DATE_SUB(CURDATE(), INTERVAL n DAY) AS att_date
    FROM (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6
          UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13) nums
    WHERE WEEKDAY(DATE_SUB(CURDATE(), INTERVAL n DAY)) < 5
) d ON 1 = 1;

-- ---------- Study material ----------
INSERT INTO `study_material` (`id`, `subject_id`, `faculty_id`, `title`, `description`, `file_path`, `created_at`) VALUES
(1, 1, 2, 'DBMS Unit 1 – Introduction to Database Systems', 'Covers DBMS architecture, data models, DBMS vs file system and database users.', 'uploads/material/dbms_unit1.pdf', NOW() - INTERVAL 9 DAY),
(2, 1, 2, 'SQL Queries Cheat Sheet', 'Quick reference of SELECT, JOIN, GROUP BY, subqueries and DDL/DML commands.', 'uploads/material/sql_cheatsheet.pdf', NOW() - INTERVAL 5 DAY),
(3, 2, 3, 'PHP Basics – Variables, Loops & Functions', 'Lecture notes for Unit 3 with syntax examples and practice programs.', 'uploads/material/php_basics.pdf', NOW() - INTERVAL 6 DAY),
(4, 3, 2, 'Operating Systems – Unit 1 Notes', 'OS structure, services, system calls and operating system types.', 'uploads/material/os_unit1.pdf', NOW() - INTERVAL 2 DAY);

-- ---------- Assignments & submissions ----------
INSERT INTO `assignments` (`id`, `subject_id`, `faculty_id`, `title`, `description`, `file_path`, `due_date`, `max_marks`, `created_at`) VALUES
(1, 1, 2, 'ER Diagram – Library Management System', 'Draw a complete ER diagram for a college library (Books, Members, Issues, Fines). Convert it into relational tables and mention primary/foreign keys.', NULL, DATE_ADD(NOW(), INTERVAL 5 DAY), 20, NOW() - INTERVAL 3 DAY),
(2, 2, 3, 'Student Registration Form using PHP', 'Build a registration form with HTML, Bootstrap 5, jQuery validation and PHP server-side validation. Store records in MySQL using PDO.', NULL, DATE_ADD(NOW(), INTERVAL 7 DAY), 25, NOW() - INTERVAL 2 DAY),
(3, 1, 2, 'Normalization Worksheet', 'Normalize the given unnormalized table up to BCNF and explain each step.', NULL, DATE_SUB(NOW(), INTERVAL 2 DAY), 15, NOW() - INTERVAL 9 DAY),
(4, 3, 2, 'CPU Scheduling Algorithms', 'Implement FCFS, SJF, Round Robin (quantum = 4) and compute average waiting time and turnaround time for the given processes.', NULL, DATE_ADD(NOW(), INTERVAL 9 DAY), 20, NOW() - INTERVAL 1 DAY),
(5, 5, 2, 'SRS Document for Mini Project', 'Prepare a Software Requirement Specification document for your mini project including use cases and data flow diagrams.', NULL, DATE_ADD(NOW(), INTERVAL 12 DAY), 25, NOW());

INSERT INTO `submissions` (`assignment_id`, `student_id`, `file_path`, `submitted_at`, `marks`, `remark`, `status`) VALUES
(1, 9, 'uploads/submissions/sample_submission.pdf', NOW() - INTERVAL 1 DAY, NULL, NULL, 'submitted'),
(1, 10, 'uploads/submissions/sample_submission.pdf', NOW() - INTERVAL 2 DAY, 17.50, 'Well structured ER diagram. Add cardinality notation clearly.', 'graded'),
(2, 11, 'uploads/submissions/sample_submission.pdf', NOW() - INTERVAL 6 HOUR, NULL, NULL, 'submitted');

-- ---------- Exams ----------
INSERT INTO `exams` (`id`, `name`, `exam_type`, `department_id`, `semester`, `subject_id`, `faculty_id`, `exam_date`, `start_time`, `end_time`, `room`) VALUES
(1, 'Mid Semester Examination', 'midterm', 1, 5, 1, 2, DATE_ADD(CURDATE(), INTERVAL 10 DAY), '10:00:00', '11:30:00', 'Room 301'),
(2, 'Mid Semester Examination', 'midterm', 1, 5, 2, 3, DATE_ADD(CURDATE(), INTERVAL 11 DAY), '10:00:00', '11:30:00', 'Room 301'),
(3, 'Mid Semester Examination', 'midterm', 1, 5, 3, 2, DATE_ADD(CURDATE(), INTERVAL 12 DAY), '10:00:00', '11:30:00', 'Room 301'),
(4, 'Mid Semester Examination', 'midterm', 1, 5, 4, 3, DATE_ADD(CURDATE(), INTERVAL 13 DAY), '10:00:00', '11:30:00', 'Room 301'),
(5, 'Mid Semester Examination', 'midterm', 1, 6, 5, 2, DATE_ADD(CURDATE(), INTERVAL 10 DAY), '10:00:00', '11:30:00', 'Room 302'),
(6, 'Mid Semester Examination', 'midterm', 1, 6, 6, 3, DATE_ADD(CURDATE(), INTERVAL 11 DAY), '10:00:00', '11:30:00', 'Room 302');

-- ---------- Marks (internal out of 30 + exam out of 70 = total out of 100) ----------
INSERT INTO `marks` (`exam_id`, `subject_id`, `student_id`, `faculty_id`, `internal_marks`, `exam_marks`, `total`, `grade`, `status`)
SELECT exam_id, subject_id, student_id, faculty_id, internal_marks, exam_marks,
       ROUND(internal_marks + exam_marks, 1),
       CASE
           WHEN internal_marks + exam_marks >= 90 THEN 'AA'
           WHEN internal_marks + exam_marks >= 80 THEN 'AB'
           WHEN internal_marks + exam_marks >= 70 THEN 'BB'
           WHEN internal_marks + exam_marks >= 60 THEN 'BC'
           WHEN internal_marks + exam_marks >= 50 THEN 'CC'
           WHEN internal_marks + exam_marks >= 40 THEN 'CD'
           WHEN internal_marks + exam_marks >= 35 THEN 'DD'
           ELSE 'FF'
       END,
       CASE WHEN exam_id IN (1, 2, 5, 6) THEN 'approved' ELSE 'submitted' END
FROM (
    SELECT e.id AS exam_id, e.subject_id, u.id AS student_id, e.faculty_id,
           ROUND(12 + ((u.id * 3 + e.id * 2) % 16) + (u.id % 3) * 0.5, 1) AS internal_marks,
           ROUND(40 + ((u.id * 7 + e.id * 5) % 28) + ((u.id + e.id) % 2) * 0.5, 1) AS exam_marks
    FROM `exams` e
    JOIN `users` u ON u.role = 'student' AND u.department_id = e.department_id AND u.semester = e.semester
) t;

-- ---------- Results (published for approved exams) ----------
INSERT INTO `results` (`student_id`, `exam_id`, `sgpa`, `cgpa`, `status`, `published_at`)
SELECT student_id, exam_id,
       ROUND(AVG(CASE grade WHEN 'AA' THEN 10 WHEN 'AB' THEN 9 WHEN 'BB' THEN 8 WHEN 'BC' THEN 7 WHEN 'CC' THEN 6 WHEN 'CD' THEN 5 WHEN 'DD' THEN 4 ELSE 0 END), 2),
       ROUND(AVG(CASE grade WHEN 'AA' THEN 10 WHEN 'AB' THEN 9 WHEN 'BB' THEN 8 WHEN 'BC' THEN 7 WHEN 'CC' THEN 6 WHEN 'CD' THEN 5 WHEN 'DD' THEN 4 ELSE 0 END), 2),
       'published', NOW() - INTERVAL 1 DAY
FROM `marks`
WHERE `status` = 'approved'
GROUP BY student_id, exam_id;

-- ---------- Fees ----------
INSERT INTO `fees` (`student_id`, `fee_type`, `amount`, `paid_amount`, `due_date`, `status`, `receipt_no`, `paid_on`)
SELECT u.id, 'Tuition Fee (Semester 5)', 45000,
       CASE WHEN u.id IN (9, 10) THEN 45000 ELSE 0 END,
       DATE_ADD(CURDATE(), INTERVAL 20 DAY),
       CASE WHEN u.id IN (9, 10) THEN 'paid' ELSE 'pending' END,
       CASE WHEN u.id IN (9, 10) THEN CONCAT('FEE-', 1000 + u.id) ELSE NULL END,
       CASE WHEN u.id IN (9, 10) THEN DATE_SUB(CURDATE(), INTERVAL 8 DAY) ELSE NULL END
FROM `users` u WHERE u.role = 'student' AND u.department_id = 1 AND u.semester = 5;

INSERT INTO `fees` (`student_id`, `fee_type`, `amount`, `paid_amount`, `due_date`, `status`, `receipt_no`, `paid_on`)
SELECT u.id, 'Examination Fee (Semester 5)', 3500,
       CASE WHEN u.id IN (9, 10, 11, 12, 14) THEN 3500 WHEN u.id = 13 THEN 1500 ELSE 0 END,
       DATE_ADD(CURDATE(), INTERVAL 5 DAY),
       CASE WHEN u.id IN (9, 10, 11, 12, 14) THEN 'paid' WHEN u.id = 13 THEN 'partial' ELSE 'pending' END,
       CASE WHEN u.id IN (9, 10, 11, 12, 14) THEN CONCAT('FEE-', 1100 + u.id) ELSE NULL END,
       CASE WHEN u.id IN (9, 10, 11, 12, 14) THEN DATE_SUB(CURDATE(), INTERVAL 3 DAY) ELSE NULL END
FROM `users` u WHERE u.role = 'student' AND u.department_id = 1 AND u.semester = 5;

INSERT INTO `fees` (`student_id`, `fee_type`, `amount`, `paid_amount`, `due_date`, `status`) VALUES
(15, 'Tuition Fee (Semester 6)', 45000, 20000, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'partial'),
(16, 'Tuition Fee (Semester 6)', 45000, 45000, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'paid'),
(17, 'Tuition Fee (Semester 5)', 42000, 0, DATE_ADD(CURDATE(), INTERVAL 25 DAY), 'pending'),
(18, 'Tuition Fee (Semester 5)', 42000, 42000, DATE_ADD(CURDATE(), INTERVAL 25 DAY), 'paid');
UPDATE `fees` SET `receipt_no` = 'FEE-1016', `paid_on` = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE `student_id` IN (16, 18) AND `fee_type` = 'Tuition Fee (Semester 6)';
UPDATE `fees` SET `receipt_no` = 'FEE-1018', `paid_on` = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE `student_id` = 18 AND `fee_type` = 'Tuition Fee (Semester 5)';

-- ---------- Notices ----------
INSERT INTO `notices` (`id`, `title`, `content`, `audience`, `priority`, `attachment`, `created_by`, `created_at`) VALUES
(1, 'Welcome to the Smart College Learning Platform', 'Dear Students, Faculty and Staff, our new digital campus portal is now live. You can view your timetable, attendance, study material, results, library records and bus pass details from a single place. Please login using your registered email and password. For any issues, contact the Admin office.', 'all', 'normal', NULL, 1, NOW() - INTERVAL 12 DAY),
(2, 'Mid Semester Examination Schedule Released', 'The Mid Semester Examination timetable for all departments is now available in the Exams & Results section of your dashboard. Exams begin next week. Students must carry their college ID card to the examination hall. Seating arrangement will be displayed on the notice board one day before each exam.', 'student', 'high', NULL, 1, NOW() - INTERVAL 4 DAY),
(3, 'Library Timings Extended During Exams', 'The Central Library will remain open from 8:00 AM to 9:00 PM on all working days during the examination period. Reading hall seats can be booked at the library counter. Please maintain silence in the reading area.', 'all', 'normal', NULL, 1, NOW() - INTERVAL 3 DAY),
(4, 'Faculty Meeting – Academic Calendar Review', 'All faculty members are requested to attend a meeting on Saturday at 11:00 AM in the Seminar Hall to review the academic calendar, internal assessment schedule and result approval process.', 'faculty', 'normal', NULL, 1, NOW() - INTERVAL 2 DAY),
(5, 'Bus Route 4 Timing Change', 'Due to road work near Udhna Darwaja, Bus Route 4 (GJ-05-BT-1004) will start 10 minutes earlier from tomorrow. Morning pickup from Udhna Darwaja will be at 7:05 AM. Passengers are requested to reach their stops on time.', 'all', 'high', NULL, 1, NOW() - INTERVAL 1 DAY),
(6, 'TechNova 2026 – Annual Tech Fest Registrations Open', 'Registrations for TechNova 2026 are now open! Events include Hackathon, Project Expo, Coding Relay, Robo Race and Technical Quiz. Register at the Student Activity Centre before the last date. Exciting prizes and certificates for winners.', 'student', 'urgent', NULL, 1, NOW() - INTERVAL 6 HOUR);

-- ---------- Feedback ----------
INSERT INTO `feedback` (`user_id`, `role`, `category`, `target_user_id`, `subject`, `message`, `rating`, `status`, `reply`, `replied_by`, `replied_at`, `created_at`) VALUES
(9, 'student', 'college', NULL, 'Canteen food quality', 'The canteen has improved a lot this semester, but more healthy options would be appreciated.', NULL, 'open', NULL, NULL, NULL, NOW() - INTERVAL 2 DAY),
(10, 'student', 'faculty', 2, 'Excellent DBMS lectures', 'Prof. Meera Shah explains database concepts with real examples. The SQL lab sessions are very helpful.', 5, 'open', NULL, NULL, NULL, NOW() - INTERVAL 3 DAY),
(11, 'student', 'transport', NULL, 'Bus is consistently late in the morning', 'Route 2 bus reaches Varachha Chowk 10-15 minutes late almost every day. Please look into the schedule.', NULL, 'open', NULL, NULL, NULL, NOW() - INTERVAL 1 DAY),
(12, 'student', 'library', NULL, 'More reference books needed', 'Please add more copies of Clean Code and Head First Design Patterns to the library.', NULL, 'resolved', 'Thank you for your suggestion. 5 additional copies have been ordered and will arrive next week.', 6, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 5 DAY),
(13, 'student', 'complaint', NULL, 'Wi-Fi speed is slow in Block A', 'Internet speed in Block A computer lab drops significantly during practical sessions.', NULL, 'open', NULL, NULL, NULL, NOW() - INTERVAL 8 HOUR),
(14, 'student', 'faculty', 3, 'Great web development practicals', 'Prof. Amit Desai makes PHP practicals very interesting and clears every doubt patiently.', 4, 'open', NULL, NULL, NULL, NOW() - INTERVAL 1 DAY),
(17, 'student', 'transport', NULL, 'Request for an additional stop', 'Many students from Palanpur need a stop on Route 4. Please consider adding it.', NULL, 'open', NULL, NULL, NULL, NOW() - INTERVAL 4 DAY);

-- ---------- Leave requests ----------
INSERT INTO `leave_requests` (`faculty_id`, `leave_type`, `from_date`, `to_date`, `reason`, `status`, `admin_remark`, `reviewed_by`, `reviewed_at`, `created_at`) VALUES
(4, 'Casual Leave', DATE_ADD(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'Attending a national conference on Thermal Engineering at IIT Gandhinagar.', 'pending', NULL, NULL, NULL, NOW() - INTERVAL 1 DAY),
(3, 'Medical Leave', DATE_SUB(CURDATE(), INTERVAL 6 DAY), DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'Fever and viral infection. Doctor advised rest for two days.', 'approved', 'Get well soon. Classes will be adjusted.', 1, NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 6 DAY),
(2, 'Casual Leave', DATE_ADD(CURDATE(), INTERVAL 8 DAY), DATE_ADD(CURDATE(), INTERVAL 8 DAY), 'Family function at native place.', 'pending', NULL, NULL, NULL, NOW() - INTERVAL 5 HOUR);

-- ---------- Activity logs (sample) ----------
INSERT INTO `activity_logs` (`user_id`, `role`, `action`, `description`, `ip_address`, `created_at`) VALUES
(1, 'admin', 'Notice Published', 'Published notice: Welcome to the Smart College Learning Platform', '127.0.0.1', NOW() - INTERVAL 12 DAY),
(1, 'admin', 'Notice Published', 'Published notice: Mid Semester Examination Schedule Released', '127.0.0.1', NOW() - INTERVAL 4 DAY),
(1, 'admin', 'Exam Created', 'Created exam schedule: Mid Semester Examination (DBMS, Sem 5)', '127.0.0.1', NOW() - INTERVAL 7 DAY),
(1, 'admin', 'Result Published', 'Published Mid Semester results for CE Sem 5 & Sem 6', '127.0.0.1', NOW() - INTERVAL 1 DAY),
(1, 'admin', 'Fees Updated', 'Recorded fee payment for 6 students', '127.0.0.1', NOW() - INTERVAL 3 DAY),
(6, 'library', 'Book Issued', 'Issued "Database System Concepts" to Aarav Patel (22CE045)', '127.0.0.1', NOW() - INTERVAL 5 DAY),
(8, 'transport', 'Pass Approved', 'Approved bus pass request of Vivaan Shah', '127.0.0.1', NOW() - INTERVAL 9 DAY);

-- ---------- Role module permissions (all enabled by default) ----------
INSERT INTO `role_permissions` (`role`, `module_key`, `module_label`, `enabled`) VALUES
-- Student
('student', 'dashboard', 'Dashboard', 1), ('student', 'subjects', 'My Subjects', 1), ('student', 'timetable', 'Timetable', 1),
('student', 'attendance', 'My Attendance', 1), ('student', 'material', 'Study Material', 1), ('student', 'assignments', 'Assignments', 1),
('student', 'exams', 'Exams & Results', 1), ('student', 'fees', 'Fees', 1), ('student', 'library', 'Library', 1),
('student', 'transport', 'Transportation', 1), ('student', 'notices', 'Notices', 1), ('student', 'feedback', 'Feedback', 1),
('student', 'profile', 'My Profile', 1),
-- Faculty
('faculty', 'dashboard', 'Dashboard', 1), ('faculty', 'classes', 'My Classes', 1), ('faculty', 'timetable', 'Timetable', 1),
('faculty', 'attendance', 'Mark Attendance', 1), ('faculty', 'material', 'Study Material', 1), ('faculty', 'assignments', 'Assignments', 1),
('faculty', 'marks', 'Marks Entry', 1), ('faculty', 'performance', 'Student Performance', 1), ('faculty', 'leave', 'Leave Application', 1),
('faculty', 'notices', 'Notices', 1), ('faculty', 'feedback', 'Student Feedback', 1), ('faculty', 'library', 'Library', 1),
('faculty', 'profile', 'My Profile', 1),
-- Library
('library', 'dashboard', 'Dashboard', 1), ('library', 'books', 'Book Catalogue', 1), ('library', 'categories', 'Categories & Racks', 1),
('library', 'arrivals', 'New Arrivals', 1), ('library', 'issue', 'Issue Book', 1), ('library', 'returns', 'Return Book', 1),
('library', 'requests', 'Issue Requests', 1), ('library', 'overdue', 'Overdue & Reminders', 1), ('library', 'fines', 'Fines', 1),
('library', 'members', 'Members', 1), ('library', 'reports', 'Reports', 1), ('library', 'notices', 'Notices', 1),
('library', 'profile', 'My Profile', 1),
-- Transport
('transport', 'dashboard', 'Dashboard', 1), ('transport', 'routes', 'Routes', 1), ('transport', 'stops', 'Bus Stops', 1),
('transport', 'buses', 'Buses', 1), ('transport', 'drivers', 'Drivers & Conductors', 1), ('transport', 'schedule', 'Schedule & Timetable', 1),
('transport', 'pass_requests', 'Pass Requests', 1), ('transport', 'passes', 'Bus Pass Issue', 1), ('transport', 'fees', 'Transport Fees', 1),
('transport', 'riders', 'Riders List', 1), ('transport', 'maintenance', 'Maintenance & Fuel', 1), ('transport', 'complaints', 'Complaints & Feedback', 1),
('transport', 'reports', 'Reports', 1), ('transport', 'notices', 'Notices', 1), ('transport', 'profile', 'My Profile', 1);

-- ============================================================
--  LIBRARY SEED DATA
-- ============================================================
INSERT INTO `book_categories` (`id`, `name`, `rack_no`, `description`) VALUES
(1, 'Computer Science & Engineering', 'R-01', 'Programming, DBMS, OS, Networks and Software Engineering titles.'),
(2, 'Information Technology', 'R-02', 'Web technologies, networking and data science books.'),
(3, 'Mechanical Engineering', 'R-03', 'Thermal, design, manufacturing and fluid mechanics titles.'),
(4, 'Fiction & Literature', 'R-04', 'Novels, short stories and general reading.'),
(5, 'Competitive Exams', 'R-05', 'Aptitude, reasoning and placement preparation books.'),
(6, 'Business & Management', 'R-06', 'Management, finance and entrepreneurship titles.');

INSERT INTO `books` (`id`, `title`, `author`, `isbn`, `publisher`, `publish_year`, `category_id`, `rack_no`, `total_copies`, `available_copies`, `description`, `created_at`) VALUES
(1, 'Database System Concepts', 'Abraham Silberschatz, Henry Korth, S. Sudarshan', '9780078022159', 'McGraw Hill', 2019, 1, 'R-01', 6, 5, 'Comprehensive textbook covering database design, SQL, transactions and storage.', NOW() - INTERVAL 60 DAY),
(2, 'PHP & MySQL: Novice to Ninja', 'Kevin Yank', '9780995382690', 'SitePoint', 2021, 1, 'R-01', 5, 4, 'Beginner-friendly guide to building dynamic web applications with PHP and MySQL.', NOW() - INTERVAL 45 DAY),
(3, 'Clean Code: A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', '9780132350884', 'Prentice Hall', 2008, 1, 'R-01', 4, 4, 'Practical advice on writing readable, maintainable and testable code.', NOW() - INTERVAL 30 DAY),
(4, 'Computer Networking: A Top-Down Approach', 'James Kurose, Keith Ross', '9780136681557', 'Pearson', 2021, 2, 'R-02', 5, 4, 'Modern introduction to computer networking starting from the application layer.', NOW() - INTERVAL 22 DAY),
(5, 'Operating System Concepts', 'Abraham Silberschatz, Peter Galvin, Greg Gagne', '9781119800361', 'Wiley', 2021, 1, 'R-01', 6, 5, 'Classic OS textbook covering processes, memory, file systems and virtualization.', NOW() - INTERVAL 18 DAY),
(6, 'Engineering Mechanics: Statics and Dynamics', 'R. C. Hibbeler', '9789353066763', 'Pearson', 2019, 3, 'R-03', 4, 4, 'Principles of statics and dynamics with engineering applications.', NOW() - INTERVAL 15 DAY),
(7, 'The Alchemist', 'Paulo Coelho', '9780062315007', 'HarperOne', 2014, 4, 'R-04', 3, 2, 'A philosophical novel about following your dreams.', NOW() - INTERVAL 12 DAY),
(8, 'Quantitative Aptitude for Competitive Examinations', 'R. S. Aggarwal', '9789352534026', 'S. Chand', 2020, 5, 'R-05', 5, 5, 'Topic-wise practice for campus placements and competitive exams.', NOW() - INTERVAL 8 DAY),
(9, 'Principles of Management', 'Harold Koontz, Heinz Weihrich', '9789339222862', 'McGraw Hill', 2015, 6, 'R-06', 3, 3, 'Foundations of planning, organising, leading and controlling.', NOW() - INTERVAL 3 DAY),
(10, 'Head First Design Patterns', 'Eric Freeman, Elisabeth Robson', '9781492078005', 'O\'Reilly Media', 2020, 1, 'R-01', 3, 3, 'A brain-friendly guide to object-oriented design patterns.', NOW() - INTERVAL 1 DAY),
(11, 'Web Development with Bootstrap 5', 'Sanjib Sinha', '9781484286098', 'Apress', 2022, 2, 'R-02', 3, 3, 'Responsive layouts and modern components using Bootstrap 5.', NOW() - INTERVAL 6 HOUR);

INSERT INTO `book_issues` (`id`, `book_id`, `user_id`, `issue_date`, `due_date`, `return_date`, `status`, `fine_amount`, `fine_paid`, `issued_by`, `created_at`) VALUES
(1, 1, 9, DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL 9 DAY), NULL, 'issued', 0, 0, 6, NOW() - INTERVAL 5 DAY),
(2, 2, 10, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), NULL, 'issued', 12.00, 0, 6, NOW() - INTERVAL 20 DAY),
(3, 7, 11, DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL, 'issued', 4.00, 0, 7, NOW() - INTERVAL 16 DAY),
(4, 3, 12, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_SUB(CURDATE(), INTERVAL 16 DAY), DATE_SUB(CURDATE(), INTERVAL 18 DAY), 'returned', 0, 0, 6, NOW() - INTERVAL 30 DAY),
(5, 8, 3, DATE_SUB(CURDATE(), INTERVAL 25 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), DATE_SUB(CURDATE(), INTERVAL 8 DAY), 'returned', 6.00, 1, 6, NOW() - INTERVAL 25 DAY),
(6, 4, 13, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 11 DAY), NULL, 'issued', 0, 0, 6, NOW() - INTERVAL 3 DAY),
(7, 5, 2, DATE_SUB(CURDATE(), INTERVAL 6 DAY), DATE_ADD(CURDATE(), INTERVAL 8 DAY), NULL, 'issued', 0, 0, 7, NOW() - INTERVAL 6 DAY);

INSERT INTO `book_requests` (`book_id`, `user_id`, `status`, `reason`, `requested_at`, `processed_by`, `processed_at`) VALUES
(6, 9, 'pending', NULL, NOW() - INTERVAL 1 DAY, NULL, NULL),
(9, 10, 'pending', NULL, NOW() - INTERVAL 5 HOUR, NULL, NULL),
(8, 3, 'pending', NULL, NOW() - INTERVAL 2 HOUR, NULL, NULL),
(10, 12, 'rejected', 'Reference copy only – available for reading in the library.', NOW() - INTERVAL 2 DAY, 6, NOW() - INTERVAL 1 DAY);

INSERT INTO `fines` (`id`, `issue_id`, `user_id`, `amount`, `paid`, `paid_date`, `receipt_no`, `created_at`) VALUES
(1, 2, 10, 12.00, 0, NULL, NULL, NOW() - INTERVAL 6 DAY),
(2, 3, 11, 4.00, 0, NULL, NULL, NOW() - INTERVAL 2 DAY),
(3, 5, 3, 6.00, 1, DATE_SUB(CURDATE(), INTERVAL 8 DAY), 'FIN-1001', NOW() - INTERVAL 8 DAY);

-- ============================================================
--  TRANSPORT SEED DATA
-- ============================================================
INSERT INTO `routes` (`id`, `name`, `start_point`, `end_point`, `distance_km`, `fee`) VALUES
(1, 'Route 1 – Adajan', 'Adajan Char Rasta', 'College Campus', 8.50, 1200.00),
(2, 'Route 2 – Varachha', 'Varachha Chowk', 'College Campus', 12.00, 1500.00),
(3, 'Route 3 – Katargam', 'Katargam Darwaja', 'College Campus', 10.00, 1400.00),
(4, 'Route 4 – Udhna', 'Udhna Darwaja', 'College Campus', 9.00, 1300.00),
(5, 'Route 5 – Vesu', 'Vesu Circle', 'College Campus', 7.00, 1100.00);

INSERT INTO `route_stops` (`id`, `route_id`, `stop_name`, `pickup_time`, `drop_time`, `stop_order`) VALUES
(1, 1, 'Adajan Char Rasta', '07:25:00', '17:10:00', 1), (2, 1, 'Pal RTO', '07:35:00', '17:20:00', 2), (3, 1, 'Piplod Circle', '07:45:00', '17:30:00', 3), (4, 1, 'College Campus', '08:00:00', '17:45:00', 4),
(5, 2, 'Varachha Chowk', '07:10:00', '17:15:00', 1), (6, 2, 'Sarthana Jakat Naka', '07:20:00', '17:25:00', 2), (7, 2, 'Simada', '07:30:00', '17:32:00', 3), (8, 2, 'College Campus', '08:00:00', '17:45:00', 4),
(9, 3, 'Katargam Darwaja', '07:20:00', '17:15:00', 1), (10, 3, 'Singanpor Circle', '07:30:00', '17:25:00', 2), (11, 3, 'Dabholi Road', '07:40:00', '17:30:00', 3), (12, 3, 'College Campus', '08:00:00', '17:45:00', 4),
(13, 4, 'Udhna Darwaja', '07:15:00', '17:10:00', 1), (14, 4, 'Bhestan', '07:25:00', '17:20:00', 2), (15, 4, 'Pandesara', '07:35:00', '17:30:00', 3), (16, 4, 'College Campus', '08:00:00', '17:45:00', 4),
(17, 5, 'Vesu Circle', '07:30:00', '17:15:00', 1), (18, 5, 'VIP Circle', '07:40:00', '17:25:00', 2), (19, 5, 'Palanpur', '07:50:00', '17:32:00', 3), (20, 5, 'College Campus', '08:05:00', '17:45:00', 4);

INSERT INTO `buses` (`id`, `bus_number`, `model`, `capacity`, `route_id`, `insurance_expiry`, `fitness_expiry`) VALUES
(1, 'GJ-05-BT-1001', 'Tata Starbus', 52, 1, DATE_ADD(CURDATE(), INTERVAL 120 DAY), DATE_ADD(CURDATE(), INTERVAL 200 DAY)),
(2, 'GJ-05-BT-1002', 'Ashok Leyland Lynx', 48, 2, DATE_ADD(CURDATE(), INTERVAL 45 DAY), DATE_ADD(CURDATE(), INTERVAL 90 DAY)),
(3, 'GJ-05-BT-1003', 'Tata Starbus', 52, 3, DATE_ADD(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 25 DAY)),
(4, 'GJ-05-BT-1004', 'Eicher Skyline', 40, 4, DATE_ADD(CURDATE(), INTERVAL 200 DAY), DATE_ADD(CURDATE(), INTERVAL 300 DAY)),
(5, 'GJ-05-BT-1005', 'Force Traveller', 48, 5, DATE_ADD(CURDATE(), INTERVAL 60 DAY), DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
(6, 'GJ-05-BT-1006', 'Tata Mini Bus (Spare)', 32, NULL, DATE_ADD(CURDATE(), INTERVAL 15 DAY), DATE_ADD(CURDATE(), INTERVAL 40 DAY));

INSERT INTO `drivers` (`id`, `name`, `designation`, `license_no`, `license_expiry`, `mobile`, `bus_id`) VALUES
(1, 'Ramesh Bhai Patel', 'driver', 'DL-GJ05-2001001', DATE_ADD(CURDATE(), INTERVAL 400 DAY), '9904012345', 1),
(2, 'Suresh Bhai Yadav', 'driver', 'DL-GJ05-2002002', DATE_ADD(CURDATE(), INTERVAL 350 DAY), '9904012346', 2),
(3, 'Mahesh Bhai Solanki', 'driver', 'DL-GJ05-2003003', DATE_ADD(CURDATE(), INTERVAL 90 DAY), '9904012347', 3),
(4, 'Dinesh Bhai Parmar', 'driver', 'DL-GJ05-2004004', DATE_ADD(CURDATE(), INTERVAL 20 DAY), '9904012348', 4),
(5, 'Jayesh Bhai Patel', 'driver', 'DL-GJ05-2005005', DATE_ADD(CURDATE(), INTERVAL 500 DAY), '9904012349', 5),
(6, 'Kiran Bhai Makwana', 'conductor', NULL, NULL, '9904012350', 1),
(7, 'Alpesh Bhai Gajera', 'conductor', NULL, NULL, '9904012351', 2),
(8, 'Bharat Bhai Vaghela', 'conductor', NULL, NULL, '9904012352', 3);

INSERT INTO `bus_pass_requests` (`id`, `user_id`, `route_id`, `stop_id`, `status`, `reason`, `requested_at`, `processed_by`, `processed_at`) VALUES
(1, 9, 1, 1, 'pending', NULL, NOW() - INTERVAL 1 DAY, NULL, NULL),
(2, 10, 2, 5, 'pending', NULL, NOW() - INTERVAL 4 HOUR, NULL, NULL),
(3, 11, 3, 9, 'approved', NULL, NOW() - INTERVAL 10 DAY, 8, NOW() - INTERVAL 9 DAY),
(4, 17, 4, 13, 'approved', NULL, NOW() - INTERVAL 12 DAY, 8, NOW() - INTERVAL 11 DAY),
(5, 3, 5, 17, 'pending', NULL, NOW() - INTERVAL 2 HOUR, NULL, NULL),
(6, 14, 1, 2, 'rejected', 'Seat capacity on Route 1 is full. Please choose another route.', NOW() - INTERVAL 8 DAY, 8, NOW() - INTERVAL 7 DAY),
(7, 12, 1, 1, 'approved', NULL, NOW() - INTERVAL 190 DAY, 8, NOW() - INTERVAL 189 DAY);

INSERT INTO `bus_passes` (`id`, `pass_no`, `user_id`, `route_id`, `valid_from`, `valid_to`, `fee_paid`, `status`, `issued_by`, `created_at`) VALUES
(1, 'BUSP-2026-0001', 11, 3, DATE_SUB(CURDATE(), INTERVAL 9 DAY), DATE_ADD(CURDATE(), INTERVAL 171 DAY), 1400.00, 'active', 8, NOW() - INTERVAL 9 DAY),
(2, 'BUSP-2026-0002', 17, 4, DATE_SUB(CURDATE(), INTERVAL 11 DAY), DATE_ADD(CURDATE(), INTERVAL 169 DAY), 1300.00, 'active', 8, NOW() - INTERVAL 11 DAY),
(3, 'BUSP-2025-0198', 12, 1, DATE_SUB(CURDATE(), INTERVAL 189 DAY), DATE_SUB(CURDATE(), INTERVAL 9 DAY), 1200.00, 'expired', 8, NOW() - INTERVAL 189 DAY);

INSERT INTO `transport_fees` (`user_id`, `route_id`, `amount`, `paid_amount`, `status`, `receipt_no`, `paid_date`, `due_date`, `created_at`) VALUES
(11, 3, 1400.00, 1400.00, 'paid', 'TRF-1001', DATE_SUB(CURDATE(), INTERVAL 9 DAY), DATE_SUB(CURDATE(), INTERVAL 9 DAY), NOW() - INTERVAL 9 DAY),
(17, 4, 1300.00, 1300.00, 'paid', 'TRF-1002', DATE_SUB(CURDATE(), INTERVAL 11 DAY), DATE_SUB(CURDATE(), INTERVAL 11 DAY), NOW() - INTERVAL 11 DAY),
(12, 1, 1200.00, 1200.00, 'paid', 'TRF-0998', DATE_SUB(CURDATE(), INTERVAL 189 DAY), DATE_SUB(CURDATE(), INTERVAL 189 DAY), NOW() - INTERVAL 189 DAY),
(9, 1, 1200.00, 0.00, 'pending', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 10 DAY), NOW() - INTERVAL 1 DAY),
(10, 2, 1500.00, 0.00, 'pending', NULL, NULL, DATE_ADD(CURDATE(), INTERVAL 7 DAY), NOW() - INTERVAL 4 HOUR);

INSERT INTO `bus_maintenance` (`bus_id`, `type`, `description`, `cost`, `service_date`, `next_due_date`, `created_at`) VALUES
(1, 'service', 'Oil change, brake inspection and wheel balancing', 4500.00, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_ADD(CURDATE(), INTERVAL 40 DAY), NOW() - INTERVAL 20 DAY),
(2, 'repair', 'Clutch plate replacement', 12500.00, DATE_SUB(CURDATE(), INTERVAL 12 DAY), DATE_ADD(CURDATE(), INTERVAL 30 DAY), NOW() - INTERVAL 12 DAY),
(3, 'fuel', 'Diesel refill – 120 litres', 10800.00, DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL, NOW() - INTERVAL 2 DAY),
(4, 'fuel', 'Diesel refill – 90 litres', 8100.00, DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL, NOW() - INTERVAL 1 DAY),
(5, 'service', 'Tyre rotation and alignment', 2600.00, DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL 20 DAY), NOW() - INTERVAL 5 DAY),
(1, 'fuel', 'Diesel refill – 110 litres', 9900.00, DATE_SUB(CURDATE(), INTERVAL 4 DAY), NULL, NOW() - INTERVAL 4 DAY);

-- Done.
