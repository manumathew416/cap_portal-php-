-- ============================================================================
-- Centralized Admission Portal (CAP) - Mahatma Gandhi University (MG University)
-- Complete Normalized MySQL Database Schema + Seed Data
-- Compatible with MySQL 5.7+ / MySQL 8.0+ / MariaDB 10.4+ (XAMPP / phpMyAdmin)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `cap_mgu`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `cap_mgu`;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:30";

-- ----------------------------------------------------------------------------
-- 1. users (Central authentication table for Admin, College, and Student)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'college', 'student') NOT NULL,
  `status` ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. admission_settings (Global portal configuration & round management)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admission_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `academic_year` VARCHAR(20) NOT NULL DEFAULT '2026-27',
  `portal_title` VARCHAR(150) NOT NULL DEFAULT 'Centralized Admission Portal (CAP) – MG University',
  `registration_open` TINYINT(1) NOT NULL DEFAULT 1,
  `registration_start_date` DATE NULL DEFAULT NULL,
  `registration_end_date` DATE NULL DEFAULT NULL,
  `application_start_date` DATE NULL DEFAULT NULL,
  `application_end_date` DATE NULL DEFAULT NULL,
  `allow_edit_after_submission` TINYINT(1) NOT NULL DEFAULT 0,
  `current_round` INT UNSIGNED NOT NULL DEFAULT 0,
  `max_rounds` INT UNSIGNED NOT NULL DEFAULT 4,
  `max_preferences` INT UNSIGNED NOT NULL DEFAULT 10,
  `application_fee_general` DECIMAL(10,2) NOT NULL DEFAULT 450.00,
  `application_fee_scst` DECIMAL(10,2) NOT NULL DEFAULT 200.00,
  `max_grace_marks` DECIMAL(5,2) NOT NULL DEFAULT 15.00,
  `cap_seat_percentage` DECIMAL(5,2) NOT NULL DEFAULT 50.00,
  `allotment_published_round` INT UNSIGNED NOT NULL DEFAULT 0,
  `admission_instructions` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. colleges (Colleges affiliated with MG University)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `colleges` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `college_code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(200) NOT NULL,
  `college_type` ENUM('Government', 'Aided', 'Self-Financing', 'Autonomous') NOT NULL DEFAULT 'Aided',
  `district` VARCHAR(80) NOT NULL,
  `address` TEXT NOT NULL,
  `pincode` VARCHAR(10) NULL DEFAULT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `website` VARCHAR(200) NULL DEFAULT NULL,
  `principal_name` VARCHAR(120) NULL DEFAULT NULL,
  `accreditation` VARCHAR(50) NULL DEFAULT NULL,
  `description` TEXT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_colleges_user_id` (`user_id`),
  UNIQUE KEY `uq_colleges_code` (`college_code`),
  KEY `idx_colleges_district_status` (`district`, `status`),
  CONSTRAINT `fk_colleges_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. courses (Undergraduate programmes offered under CAP)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `courses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(180) NOT NULL,
  `stream` ENUM('Arts', 'Science', 'Commerce', 'Management', 'Computer Applications', 'Social Work', 'Other') NOT NULL,
  `degree_type` VARCHAR(40) NOT NULL DEFAULT 'B.Sc / UG Honours',
  `duration_years` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `min_percentage` DECIMAL(5,2) NOT NULL DEFAULT 45.00,
  `eligible_boards` VARCHAR(255) NOT NULL DEFAULT 'Kerala HSE,VHSE,CBSE,ICSE,Other',
  `required_subjects` VARCHAR(255) NULL DEFAULT NULL,
  `eligibility_description` TEXT NULL,
  `description` TEXT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_courses_code` (`course_code`),
  KEY `idx_courses_stream_status` (`stream`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. college_courses (Mapping of courses assigned to each college)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `college_courses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `college_id` INT UNSIGNED NOT NULL,
  `course_id` INT UNSIGNED NOT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_college_course` (`college_id`, `course_id`),
  KEY `idx_cc_course` (`course_id`),
  CONSTRAINT `fk_cc_college` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cc_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. seat_matrix (College-wise & Course-wise seat matrix; 50% CAP rule)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `seat_matrix` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `college_id` INT UNSIGNED NOT NULL,
  `course_id` INT UNSIGNED NOT NULL,
  `total_seats` INT UNSIGNED NOT NULL DEFAULT 0,
  `cap_seats` INT UNSIGNED NOT NULL DEFAULT 0,
  `remaining_seats` INT UNSIGNED NOT NULL DEFAULT 0,
  `allotted_cap_seats` INT UNSIGNED NOT NULL DEFAULT 0,
  `confirmed_cap_seats` INT UNSIGNED NOT NULL DEFAULT 0,
  `available_cap_seats` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_seat_matrix_cc` (`college_id`, `course_id`),
  KEY `idx_sm_available` (`available_cap_seats`),
  CONSTRAINT `fk_sm_college` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sm_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. students (Student personal & registration profile)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `application_number` VARCHAR(30) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `dob` DATE NOT NULL,
  `gender` ENUM('Male', 'Female', 'Transgender', 'Other') NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `address` TEXT NOT NULL,
  `district` VARCHAR(80) NULL DEFAULT NULL,
  `pincode` VARCHAR(10) NULL DEFAULT NULL,
  `guardian_name` VARCHAR(150) NULL DEFAULT NULL,
  `guardian_mobile` VARCHAR(15) NULL DEFAULT NULL,
  `religion` VARCHAR(60) NOT NULL,
  `category` ENUM('General', 'OBC', 'SEBC', 'EWS', 'SC', 'ST') NOT NULL,
  `caste_community` VARCHAR(100) NULL DEFAULT NULL,
  `reservation_details` VARCHAR(255) NULL DEFAULT NULL,
  `plus_two_board` ENUM('Kerala HSE', 'VHSE', 'CBSE', 'ICSE', 'Other') NOT NULL,
  `plus_two_register_number` VARCHAR(50) NOT NULL,
  `plus_two_passing_year` YEAR NOT NULL,
  `plus_two_stream` VARCHAR(80) NULL DEFAULT NULL,
  `school_name` VARCHAR(200) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_user_id` (`user_id`),
  UNIQUE KEY `uq_students_app_no` (`application_number`),
  UNIQUE KEY `uq_students_email` (`email`),
  KEY `idx_students_category` (`category`),
  KEY `idx_students_board` (`plus_two_board`),
  CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. student_academic_details (Plus Two marks & calculated index mark)
--    Index mark = ((4 core subjects sum) / (4 core max sum)) * 100 + grace marks
--    Languages 1 & 2 are excluded from index mark calculation.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_academic_details` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `board` VARCHAR(60) NOT NULL,
  `register_number` VARCHAR(50) NOT NULL,
  `passing_year` YEAR NOT NULL,
  `exam_attempt` ENUM('First Chance', 'SAY / Improvement', 'Compartment') NOT NULL DEFAULT 'First Chance',
  `language_1_name` VARCHAR(80) NOT NULL,
  `language_1_mark` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `language_1_max` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  `language_2_name` VARCHAR(80) NOT NULL,
  `language_2_mark` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `language_2_max` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  `subject_1_name` VARCHAR(80) NOT NULL,
  `subject_1_mark` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `subject_1_max` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  `subject_2_name` VARCHAR(80) NOT NULL,
  `subject_2_mark` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `subject_2_max` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  `subject_3_name` VARCHAR(80) NOT NULL,
  `subject_3_mark` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `subject_3_max` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  `subject_4_name` VARCHAR(80) NOT NULL,
  `subject_4_mark` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `subject_4_max` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  `grace_mark_category` VARCHAR(100) NULL DEFAULT NULL,
  `grace_marks_claimed` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `grace_marks_approved` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `grace_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `total_marks` DECIMAL(7,2) NOT NULL DEFAULT 0.00,
  `total_max_marks` DECIMAL(7,2) NOT NULL DEFAULT 600.00,
  `core_percentage` DECIMAL(6,3) NOT NULL DEFAULT 0.000,
  `index_mark` DECIMAL(7,3) NOT NULL DEFAULT 0.000,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_academic_student` (`student_id`),
  KEY `idx_academic_index_mark` (`index_mark`),
  CONSTRAINT `fk_academic_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. student_documents (Uploaded certificates with verification status)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_documents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `document_type` ENUM('plus_two_certificate', 'mark_sheet', 'sslc_certificate', 'community_certificate', 'income_certificate', 'grace_certificate', 'photo', 'other') NOT NULL,
  `document_label` VARCHAR(120) NULL DEFAULT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `stored_filename` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `verification_status` ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
  `remarks` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_docs_student_type` (`student_id`, `document_type`),
  CONSTRAINT `fk_docs_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. applications (Main application record for each student)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `applications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `application_number` VARCHAR(30) NOT NULL,
  `status` ENUM('draft', 'submitted', 'under_verification', 'verified', 'returned', 'rejected') NOT NULL DEFAULT 'draft',
  `is_submitted` TINYINT(1) NOT NULL DEFAULT 0,
  `allow_edit` TINYINT(1) NOT NULL DEFAULT 0,
  `payment_status` ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
  `index_mark_snapshot` DECIMAL(7,3) NULL DEFAULT NULL,
  `merit_rank` INT UNSIGNED NULL DEFAULT NULL,
  `submitted_at` DATETIME NULL DEFAULT NULL,
  `verified_by` INT UNSIGNED NULL DEFAULT NULL,
  `verified_at` DATETIME NULL DEFAULT NULL,
  `verification_remarks` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_applications_student` (`student_id`),
  UNIQUE KEY `uq_applications_number` (`application_number`),
  KEY `idx_applications_status_submit` (`status`, `is_submitted`),
  KEY `idx_applications_merit` (`index_mark_snapshot`),
  CONSTRAINT `fk_applications_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_applications_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. application_preferences (Priority-ordered college + course preferences)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `application_preferences` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `application_id` INT UNSIGNED NOT NULL,
  `college_id` INT UNSIGNED NOT NULL,
  `course_id` INT UNSIGNED NOT NULL,
  `priority_order` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pref_app_college_course` (`application_id`, `college_id`, `course_id`),
  UNIQUE KEY `uq_pref_app_priority` (`application_id`, `priority_order`),
  KEY `idx_pref_college_course` (`college_id`, `course_id`),
  CONSTRAINT `fk_pref_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pref_college` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pref_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. payments (Simulated development payment records)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `application_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `transaction_ref` VARCHAR(60) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `fee_category` VARCHAR(50) NOT NULL DEFAULT 'General',
  `payment_method` ENUM('Simulated UPI', 'Simulated Card', 'Simulated NetBanking') NOT NULL DEFAULT 'Simulated UPI',
  `status` ENUM('pending', 'success', 'failed') NOT NULL DEFAULT 'pending',
  `is_simulated` TINYINT(1) NOT NULL DEFAULT 1,
  `remarks` VARCHAR(255) NULL DEFAULT NULL,
  `paid_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_txn` (`transaction_ref`),
  KEY `idx_payments_app` (`application_id`),
  KEY `idx_payments_student` (`student_id`),
  CONSTRAINT `fk_payments_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. allotments (Current active allotment per student - prevents duplicates)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `allotments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `application_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `college_id` INT UNSIGNED NOT NULL,
  `course_id` INT UNSIGNED NOT NULL,
  `round_number` INT UNSIGNED NOT NULL,
  `preference_order` INT UNSIGNED NOT NULL,
  `index_mark` DECIMAL(7,3) NOT NULL,
  `merit_position` INT UNSIGNED NOT NULL,
  `memo_number` VARCHAR(40) NOT NULL,
  `status` ENUM('allotted', 'upgraded', 'confirmed', 'declined', 'cancelled') NOT NULL DEFAULT 'allotted',
  `is_published` TINYINT(1) NOT NULL DEFAULT 0,
  `allotted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_allotments_student` (`student_id`),
  UNIQUE KEY `uq_allotments_application` (`application_id`),
  UNIQUE KEY `uq_allotments_memo` (`memo_number`),
  KEY `idx_allotments_college_course` (`college_id`, `course_id`),
  KEY `idx_allotments_round_pub` (`round_number`, `is_published`),
  CONSTRAINT `fk_allot_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_allot_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_allot_college` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_allot_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. allotment_history (Immutable audit trail for every allotment round)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `allotment_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `round_number` INT UNSIGNED NOT NULL,
  `application_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `college_id` INT UNSIGNED NOT NULL,
  `course_id` INT UNSIGNED NOT NULL,
  `previous_college_id` INT UNSIGNED NULL DEFAULT NULL,
  `previous_course_id` INT UNSIGNED NULL DEFAULT NULL,
  `action_type` ENUM('fresh_allotment', 'upgraded', 'retained', 'cancelled') NOT NULL DEFAULT 'fresh_allotment',
  `preference_order` INT UNSIGNED NOT NULL,
  `index_mark` DECIMAL(7,3) NOT NULL,
  `merit_position` INT UNSIGNED NOT NULL,
  `memo_number` VARCHAR(40) NOT NULL,
  `is_published` TINYINT(1) NOT NULL DEFAULT 0,
  `processed_by` INT UNSIGNED NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ah_round` (`round_number`),
  KEY `idx_ah_student` (`student_id`),
  KEY `idx_ah_college_course` (`college_id`, `course_id`),
  CONSTRAINT `fk_ah_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ah_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ah_college` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ah_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ah_user` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. admissions (Final college admission confirmation records)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `allotment_id` INT UNSIGNED NOT NULL,
  `application_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `college_id` INT UNSIGNED NOT NULL,
  `course_id` INT UNSIGNED NOT NULL,
  `admission_number` VARCHAR(40) NULL DEFAULT NULL,
  `status` ENUM('pending', 'confirmed', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
  `remarks` TEXT NULL,
  `confirmed_by` INT UNSIGNED NULL DEFAULT NULL,
  `confirmed_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admissions_allotment` (`allotment_id`),
  UNIQUE KEY `uq_admissions_student` (`student_id`),
  UNIQUE KEY `uq_admissions_number` (`admission_number`),
  KEY `idx_admissions_college_status` (`college_id`, `status`),
  CONSTRAINT `fk_adm_allotment` FOREIGN KEY (`allotment_id`) REFERENCES `allotments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_adm_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_adm_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_adm_college` FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_adm_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_adm_user` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. notifications (Targeted and broadcast internal notifications)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `target_role` ENUM('all', 'admin', 'college', 'student') NOT NULL DEFAULT 'all',
  `title` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `category` ENUM('info', 'success', 'warning', 'danger', 'announcement') NOT NULL DEFAULT 'info',
  `is_public` TINYINT(1) NOT NULL DEFAULT 0,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`, `is_read`),
  KEY `idx_notif_role_public` (`target_role`, `is_public`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notif_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- Default Admin Login:
--   Username: admin
--   Email:    admin@mgu-cap.edu.in
--   Password: Admin@123
-- (Stored as bcrypt hash via password_hash('Admin@123', PASSWORD_DEFAULT))
-- ============================================================================

INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `role`, `status`) VALUES
(1, 'admin', 'admin@mgu-cap.edu.in', '$2y$10$GPYLwMyehbZppbDi5lXmruh2nIFiZLB09CCoJscvFTaLdeXFwbQea', 'admin', 'active'),
(2, 'MGUCLG101', 'principal@sbcollege.edu.in', '$2y$10$.eA4FLcc8tIsrK9KiHIG8eUfCZ1TF0jXv60kDJB2rywlCQqrOcaEC', 'college', 'active'),
(3, 'MGUCLG102', 'principal@maharajas.ac.in', '$2y$10$.eA4FLcc8tIsrK9KiHIG8eUfCZ1TF0jXv60kDJB2rywlCQqrOcaEC', 'college', 'active'),
(4, 'MGUCLG103', 'principal@cmskottayam.edu.in', '$2y$10$.eA4FLcc8tIsrK9KiHIG8eUfCZ1TF0jXv60kDJB2rywlCQqrOcaEC', 'college', 'active'),
(5, 'MGUCLG104', 'principal@shcollege.ac.in', '$2y$10$.eA4FLcc8tIsrK9KiHIG8eUfCZ1TF0jXv60kDJB2rywlCQqrOcaEC', 'college', 'active');

INSERT INTO `admission_settings` (
  `id`, `academic_year`, `portal_title`, `registration_open`,
  `registration_start_date`, `registration_end_date`,
  `application_start_date`, `application_end_date`,
  `allow_edit_after_submission`, `current_round`, `max_rounds`,
  `max_preferences`, `application_fee_general`, `application_fee_scst`,
  `max_grace_marks`, `cap_seat_percentage`, `allotment_published_round`,
  `admission_instructions`
) VALUES (
  1, '2026-27', 'Centralized Admission Portal (CAP) – MG University', 1,
  '2026-05-01', '2027-08-31',
  '2026-05-01', '2027-09-15',
  0, 0, 4,
  10, 450.00, 200.00,
  15.00, 50.00, 0,
  '1. Download and print the Allotment Memo.\n2. Report to the allotted college on or before the notified admission deadline.\n3. Carry original Plus Two certificate, Mark Sheet, SSLC certificate, Transfer Certificate (TC), Conduct Certificate, Community/Income certificate (if applicable), Grace Mark certificate (if claimed), and passport-size photographs.\n4. Students allotted a seat may retain eligibility for higher-preference upgrades in subsequent rounds only until admission is confirmed.'
);

INSERT INTO `colleges` (`id`, `user_id`, `college_code`, `name`, `college_type`, `district`, `address`, `pincode`, `email`, `phone`, `website`, `principal_name`, `accreditation`, `description`, `status`) VALUES
(1, 2, 'MGUCLG101', 'St. Berchmans College (Autonomous), Changanassery', 'Autonomous', 'Kottayam', 'Changanassery P.O., Kottayam District, Kerala', '686101', 'principal@sbcollege.edu.in', '0481-2420025', 'https://sbcollege.ac.in', 'Dr. Jose Thomas', 'NAAC A+', 'Premier autonomous college affiliated to Mahatma Gandhi University offering UG and PG programmes.', 'active'),
(2, 3, 'MGUCLG102', 'Maharaja''s College, Ernakulam', 'Government', 'Ernakulam', 'Park Avenue Road, Ernakulam, Kochi, Kerala', '682011', 'principal@maharajas.ac.in', '0484-2352838', 'https://maharajas.ac.in', 'Dr. Meera Nair', 'NAAC A', 'Historic government autonomous institution offering undergraduate honours across Arts, Science, and Commerce.', 'active'),
(3, 4, 'MGUCLG103', 'CMS College, Kottayam', 'Aided', 'Kottayam', 'College Road, Kottayam, Kerala', '686001', 'principal@cmskottayam.edu.in', '0481-2566002', 'https://cmscollege.ac.in', 'Dr. Anju Varghese', 'NAAC A', 'One of Kerala''s oldest higher education institutions affiliated to MG University.', 'active'),
(4, 5, 'MGUCLG104', 'Sacred Heart College, Thevara', 'Autonomous', 'Ernakulam', 'Thevara, Kochi, Ernakulam District, Kerala', '682013', 'principal@shcollege.ac.in', '0484-2870500', 'https://shcollege.ac.in', 'Dr. Prakash Mathew', 'NAAC A+', 'Autonomous aided institution known for academic excellence and undergraduate research.', 'active');

INSERT INTO `courses` (`id`, `course_code`, `name`, `stream`, `degree_type`, `duration_years`, `min_percentage`, `eligible_boards`, `required_subjects`, `eligibility_description`, `description`, `status`) VALUES
(1, 'BSC-CS', 'B.Sc Computer Science', 'Computer Applications', 'B.Sc Honours', 4, 50.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', 'Mathematics/Computer Science', 'Pass in Plus Two with at least 50% in the 4 core subjects and Mathematics or Computer Science.', 'Undergraduate programme covering programming, data structures, databases, networking, and AI.', 'active'),
(2, 'BCA', 'Bachelor of Computer Applications (BCA)', 'Computer Applications', 'BCA Honours', 4, 45.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', 'Mathematics/Computer Science/Informatics Practices', 'Pass in Plus Two with Mathematics, Computer Science, or Informatics Practices and minimum 45%.', 'Industry-aligned undergraduate programme in software engineering and web technologies.', 'active'),
(3, 'BCOM-FIN', 'B.Com Finance & Taxation', 'Commerce', 'B.Com Honours', 4, 45.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', '', 'Pass in Plus Two from a recognized board with minimum 45% in core subjects.', 'Core commerce programme specializing in financial accounting, taxation, and corporate law.', 'active'),
(4, 'BSC-PHY', 'B.Sc Physics', 'Science', 'B.Sc Honours', 4, 50.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', 'Physics,Mathematics', 'Pass in Plus Two Science stream with Physics and Mathematics and minimum 50% core marks.', 'Foundational and applied physics curriculum with laboratory and project work.', 'active'),
(5, 'BA-ECO', 'B.A. Economics', 'Arts', 'B.A. Honours', 4, 45.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', '', 'Pass in Plus Two from any recognized board with minimum 45% in core subjects.', 'Comprehensive study of micro/macroeconomics, econometrics, and public policy.', 'active'),
(6, 'BA-ENG', 'B.A. English Language & Literature', 'Arts', 'B.A. Honours', 4, 45.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', '', 'Pass in Plus Two from any recognized board with minimum 45% in core subjects.', 'Literary criticism, linguistics, world literature, and communication skills.', 'active'),
(7, 'BBA', 'Bachelor of Business Administration (BBA)', 'Management', 'BBA Honours', 4, 45.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', '', 'Pass in Plus Two from any recognized board with minimum 45% in core subjects.', 'Management foundations covering marketing, HR, finance, and entrepreneurship.', 'active'),
(8, 'BSC-MAT', 'B.Sc Mathematics', 'Science', 'B.Sc Honours', 4, 50.00, 'Kerala HSE,VHSE,CBSE,ICSE,Other', 'Mathematics', 'Pass in Plus Two with Mathematics as a core subject and minimum 50% core marks.', 'Pure and applied mathematics including calculus, algebra, statistics, and computing.', 'active');

INSERT INTO `college_courses` (`college_id`, `course_id`, `status`) VALUES
(1, 1, 'active'), (1, 3, 'active'), (1, 4, 'active'), (1, 5, 'active'), (1, 8, 'active'),
(2, 1, 'active'), (2, 3, 'active'), (2, 4, 'active'), (2, 5, 'active'), (2, 6, 'active'),
(3, 2, 'active'), (3, 3, 'active'), (3, 5, 'active'), (3, 6, 'active'), (3, 7, 'active'),
(4, 1, 'active'), (4, 2, 'active'), (4, 3, 'active'), (4, 6, 'active'), (4, 7, 'active');

-- Seat Matrix (50% strictly allocated as CAP seats; remaining 50% tracked separately)
INSERT INTO `seat_matrix` (`college_id`, `course_id`, `total_seats`, `cap_seats`, `remaining_seats`, `allotted_cap_seats`, `confirmed_cap_seats`, `available_cap_seats`) VALUES
(1, 1, 40, 20, 20, 0, 0, 20),
(1, 3, 60, 30, 30, 0, 0, 30),
(1, 4, 40, 20, 20, 0, 0, 20),
(1, 5, 50, 25, 25, 0, 0, 25),
(1, 8, 40, 20, 20, 0, 0, 20),
(2, 1, 30, 15, 15, 0, 0, 15),
(2, 3, 60, 30, 30, 0, 0, 30),
(2, 4, 48, 24, 24, 0, 0, 24),
(2, 5, 60, 30, 30, 0, 0, 30),
(2, 6, 50, 25, 25, 0, 0, 25),
(3, 2, 40, 20, 20, 0, 0, 20),
(3, 3, 60, 30, 30, 0, 0, 30),
(3, 5, 50, 25, 25, 0, 0, 25),
(3, 6, 40, 20, 20, 0, 0, 20),
(3, 7, 40, 20, 20, 0, 0, 20),
(4, 1, 40, 20, 20, 0, 0, 20),
(4, 2, 40, 20, 20, 0, 0, 20),
(4, 3, 60, 30, 30, 0, 0, 30),
(4, 6, 40, 20, 20, 0, 0, 20),
(4, 7, 50, 25, 25, 0, 0, 25);

INSERT INTO `notifications` (`user_id`, `target_role`, `title`, `message`, `category`, `is_public`, `created_by`) VALUES
(NULL, 'all', 'UG CAP 2026-27 Online Registration Open', 'Online registration and application submission for Mahatma Gandhi University Undergraduate Programmes (2026-27) under the Centralized Admission Portal (CAP) are now open. Review course eligibility and upload clear scanned certificates before final submission.', 'announcement', 1, 1),
(NULL, 'student', 'Index Mark Calculation Notice', 'Your CAP Index Mark is calculated as the percentage of your four specified Plus Two core subjects out of their maximum marks plus approved grace marks. Language 1 and Language 2 marks are excluded from index mark calculation.', 'info', 1, 1),
(NULL, 'college', 'CAP Seat Matrix Verification', 'Affiliated colleges are requested to review their assigned UG programmes and 50% CAP seat availability in the College Portal prior to allotment publication.', 'info', 0, 1);

-- Default Sample Credentials Reference:
--   Administrator: username `admin`       / password `Admin@123`
--   Colleges:      username `MGUCLG101`..`MGUCLG104` / password `College@123`
--   (All passwords are stored securely using bcrypt $2y$10$ hashes.)
