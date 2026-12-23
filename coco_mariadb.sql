-- COCO MariaDB Migration Dump
-- Generated from PostgreSQL coco_db

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;


CREATE TABLE IF NOT EXISTS coco_school_meta (
  id INT PRIMARY KEY DEFAULT 1,
  name TEXT NOT NULL,
  director TEXT NOT NULL,
  school_year VARCHAR(16) NOT NULL DEFAULT '2026-2027',
  currency VARCHAR(10) NOT NULL DEFAULT 'XOF',
  address TEXT NOT NULL,
  phone TEXT NOT NULL,
  email TEXT NOT NULL,
  schema_version INT NOT NULL DEFAULT 4,
  updated_at DATETIME NULL,
  attendance_date VARCHAR(20) NULL,
  initial_seed_done TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_users (
  id VARCHAR(100) PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  name VARCHAR(255) NOT NULL,
  role ENUM('admin', 'parent') NOT NULL,
  password_hash TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_classes (
  id VARCHAR(100) PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  level VARCHAR(255) NOT NULL DEFAULT '',
  room VARCHAR(100) NOT NULL DEFAULT '',
  lead_teacher VARCHAR(255) NOT NULL DEFAULT '',
  monthly_tuition INT NOT NULL DEFAULT 0,
  canteen_fee INT NOT NULL DEFAULT 0,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_teachers (
  id VARCHAR(100) PRIMARY KEY,
  civility VARCHAR(50) NOT NULL DEFAULT 'Madame',
  first_name VARCHAR(255) NOT NULL,
  last_name VARCHAR(255) NOT NULL,
  full_name VARCHAR(255) NOT NULL,
  phone VARCHAR(100) NOT NULL DEFAULT '',
  email VARCHAR(255) NOT NULL DEFAULT '',
  address TEXT NOT NULL,
  national_id VARCHAR(100) NOT NULL DEFAULT '',
  photo LONGTEXT NULL,
  status VARCHAR(50) NOT NULL DEFAULT 'Actif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_parents (
  id VARCHAR(100) PRIMARY KEY,
  full_name VARCHAR(255) NOT NULL,
  relationship VARCHAR(100) NOT NULL DEFAULT 'Parent',
  phone VARCHAR(100) NOT NULL DEFAULT '',
  email VARCHAR(255) NOT NULL DEFAULT '',
  address TEXT NOT NULL,
  account_status VARCHAR(100) NOT NULL DEFAULT 'Invitation envoyée',
  last_invited_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_students (
  id VARCHAR(100) PRIMARY KEY,
  matricule VARCHAR(100) NOT NULL UNIQUE,
  first_name VARCHAR(255) NOT NULL,
  last_name VARCHAR(255) NOT NULL,
  gender VARCHAR(10) NULL DEFAULT 'F',
  birth_date VARCHAR(20) NOT NULL DEFAULT '',
  birth_place VARCHAR(255) NOT NULL DEFAULT '',
  class_id VARCHAR(100) NULL,
  parent_id VARCHAR(100) NULL,
  school_year VARCHAR(16) NOT NULL DEFAULT '2026-2027',
  enrollment_type ENUM('inscription', 'reinscription') NOT NULL DEFAULT 'inscription',
  canteen TINYINT(1) NOT NULL DEFAULT 0,
  address TEXT NOT NULL,
  doctor_info TEXT NOT NULL,
  blood_group VARCHAR(20) NOT NULL DEFAULT '',
  dietary_regime TEXT NOT NULL,
  present_today TINYINT(1) NOT NULL DEFAULT 1,
  monthly_attendance_rate INT NOT NULL DEFAULT 100,
  documents JSON NOT NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  payment_element_ids TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_students_class_id (class_id),
  INDEX idx_students_parent_id (parent_id),
  CONSTRAINT fk_students_class FOREIGN KEY (class_id) REFERENCES coco_classes(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_students_parent FOREIGN KEY (parent_id) REFERENCES coco_parents(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_student_absences (
  student_id VARCHAR(100) NOT NULL,
  absence_date VARCHAR(20) NOT NULL,
  PRIMARY KEY (student_id, absence_date),
  INDEX idx_student_absences_date (absence_date),
  CONSTRAINT fk_absences_student FOREIGN KEY (student_id) REFERENCES coco_students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_invoices (
  id VARCHAR(100) PRIMARY KEY,
  number VARCHAR(100) NOT NULL UNIQUE,
  student_id VARCHAR(100) NOT NULL,
  parent_id VARCHAR(100) NULL,
  class_id VARCHAR(100) NULL,
  month VARCHAR(10) NOT NULL,
  due_date VARCHAR(20) NOT NULL,
  items JSON NOT NULL,
  total INT NOT NULL DEFAULT 0,
  status ENUM('Payée', 'Impayée') NOT NULL DEFAULT 'Impayée',
  payment_method VARCHAR(100) NULL,
  paid_at VARCHAR(30) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_invoices_student_month (student_id, month),
  INDEX idx_invoices_month (month),
  INDEX idx_invoices_parent_id (parent_id),
  CONSTRAINT fk_invoices_student FOREIGN KEY (student_id) REFERENCES coco_students(id) ON DELETE CASCADE,
  CONSTRAINT fk_invoices_parent FOREIGN KEY (parent_id) REFERENCES coco_parents(id) ON DELETE SET NULL,
  CONSTRAINT fk_invoices_class FOREIGN KEY (class_id) REFERENCES coco_classes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_payment_elements (
  id VARCHAR(100) PRIMARY KEY,
  label VARCHAR(255) NOT NULL,
  price INT NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coco_events (
  id VARCHAR(100) PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  date VARCHAR(20) NOT NULL,
  time VARCHAR(20) NOT NULL DEFAULT '',
  category VARCHAR(100) NOT NULL DEFAULT 'Événement',
  variant VARCHAR(50) NOT NULL DEFAULT 'info',
  description TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- school_meta (1 rows)
INSERT INTO coco_school_meta (id, name, director, school_year, currency, address, phone, email, schema_version, updated_at, attendance_date, initial_seed_done) VALUES (1, 'COCO', 'Vinia', '2026-2027', 'XOF', 'Dakar, Sénégal', '+221 33 824 15 00', 'direction@coco-lacreche.com', 4, '2026-12-10 18:41:44', '2026-12-10', 1);

-- users (1 rows)
INSERT INTO coco_users (id, email, name, role, password_hash, created_at) VALUES ('usr-admin-vinia', 'commercial@mottali.com', 'Vinia', 'admin', 'scrypt$4c9cf9acd019704f82d29e7bbeafc3e1$0f7689932579e7be67feb42c65eeeb5d541a8d9db1c8989e7eeb70f48ecf20bab4e673ae2309398a302ba43463ddf9e19ade2ace9dc054e8f5bb24acbf29869e', '2026-12-03 10:29:23');

-- classes (4 rows)
INSERT INTO coco_classes (id, name, level, room, lead_teacher, monthly_tuition, canteen_fee, created_at) VALUES ('cls-creche', 'Crèche', 'Crèche', '', '', 0, 0, '2026-12-10 13:07:20');
INSERT INTO coco_classes (id, name, level, room, lead_teacher, monthly_tuition, canteen_fee, created_at) VALUES ('cls-ps', 'Petite Section', 'Petite Section', '', '', 0, 0, '2026-12-10 13:07:20');
INSERT INTO coco_classes (id, name, level, room, lead_teacher, monthly_tuition, canteen_fee, created_at) VALUES ('cls-ms', 'Moyenne Section', 'Moyenne Section', '', '', 0, 0, '2026-12-10 13:07:20');
INSERT INTO coco_classes (id, name, level, room, lead_teacher, monthly_tuition, canteen_fee, created_at) VALUES ('cls-gs', 'Grande Section', 'Grande Section', '', '', 0, 0, '2026-12-10 13:07:20');

-- parents (31 rows)
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-kamara-mouhamet', 'Mouhamet / Ndeye Sira Ndiaye', 'Parents', '+33761774552 / 774898298', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-diop-ibrahima', 'Ibrahima / Dior Diop', 'Parents', '776583459 / 772712373', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-thiam-oumar-dimitry', 'Oumar Dimitry / Sokhna Badiane', 'Parents', '776240268 / 772626557', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-wane-souleymane', 'Souleymane / Maimouna Kane', 'Parents', '775222353 / 775211868', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-bablani-deepak', 'Deepak / Achenani Zaynab', 'Parents', '771007031 / 772319590', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-ly-oumar-aminata-fall', 'Oumar / Aminata Fall', 'Parents', '772089850 / 771687638', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-mall-ibrahima', 'Ibrahima / Abibatou Camara', 'Parents', '775251036 / 776106787', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-jallow-abdul-aziz', 'Abdul Aziz / Ngoné Ndoumbé Fall', 'Parents', '771131198 / 774367640', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-sarr-abdou-aziz', 'Abdou Aziz / Fama Ndiaye', 'Parents', '771859208 / 771576634', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-anasside-maximin', 'Maximin / Tahiratou Diallo', 'Parents', '0022377918971 / 773677033', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-bourji-mohammad', 'Mohammad / Kiram Bourji', 'Parents', '778871980', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-bourji-ismain', 'Ismain / Roudainah Bourji', 'Parents', '772339090 / 778871980', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-ennaji-youssef', 'Youssef / Safae Boukhada', 'Parents', '706390304 / 785815458', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-gassama-cherif', 'Chérif / Jaalilatlou Boni-Kaya', 'Parents', '777512454 / 781554340', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-khatri-zuber', 'Zuber / Kausarbanu Khatri', 'Parents', '772634728 / 777016236', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-diallo-youga', 'Youga / Fatma Zahra Anne', 'Parents', '777161840 / 772934441', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-diaw-amadou-sylla-sarr', 'Amadou Sylla Sarr / Mariyeu B. Samb', 'Parents', '773881030 / 774746737', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-hamed-ahmed', 'Ahmed / Rakicha Moussa', 'Parents', '786358888 / 771299514', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-shahood-mozammir', 'Mozammir / Shazia Perween', 'Parents', '764174223 / +918809602228', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-lofti-adil', 'Adil / Sanaa Ouzmane', 'Parents', '787951079 / 770952054', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-raghvani-harish', 'Harish / Dhanlaxmi Raghvani', 'Parents', '778513465 / 775722935', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-fall-cheikh', 'Cheikh / Seyni Diagne', 'Parents', '775659478 / 781343103', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-ba-alassane', 'Alassane / Aissatou Diallo', 'Parents', '772210093 / 776687856', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-sodji-martin', 'Martin / Severine Klebe', 'Parents', '775291879 / 86664665', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-tall-mamadou-lamine', 'Mamadou Lamine / Mariama Diallo', 'Parents', '777496378 / 786819098', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-niang-souleymane', 'Souleymane / Bineta Oulimata Dia', 'Parents', '775454811 / 773662396', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-belghyti-brahim', 'Brahim / Souad Biadi', 'Parents', '771124017', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-mbaye-seydina-ousmane', 'Seydina Ousmane / Codou Senghor', 'Parents', '777857055 / 777141183', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-ndecky-norman', 'Norman / Emilien Diouf', 'Parents', '773719470 / 773447521', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-ghali-mohamed', 'Mohamed / Atiate Ghali', 'Parents', '776654805 / 781103756', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');
INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at, created_at) VALUES ('par-sayez-luc', 'Luc / Katy Mbaye', 'Parents', '772124881', '', 'Dakar', 'Invitation envoyée', NULL, '2026-12-10 13:07:20');

-- students (33 rows)
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0001', 'COCO-2026-0001', 'Aida Abdallah', 'Kamara', NULL, '2024-06-02', 'Dakar', 'cls-creche', 'par-kamara-mouhamet', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0002', 'COCO-2026-0002', 'Maleeya Fatma Mintou I.', 'Diop', NULL, '2024-09-20', 'Dakar', 'cls-creche', 'par-diop-ibrahima', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0003', 'COCO-2026-0003', 'Ndeye Maryam Naima', 'Thiam', NULL, '2024-07-19', 'Montreuil', 'cls-creche', 'par-thiam-oumar-dimitry', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0004', 'COCO-2026-0004', 'Mamadou Racine', 'Wane', NULL, '2024-10-03', 'Dakar', 'cls-creche', 'par-wane-souleymane', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0005', 'COCO-2026-0005', 'Aaliya', 'Bablani', NULL, '2024-12-31', 'Maroc', 'cls-creche', 'par-bablani-deepak', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0006', 'COCO-2026-0006', 'Rokhaya Rassoul', 'Ly', NULL, '2025-01-04', 'Saint-Louis', 'cls-creche', 'par-ly-oumar-aminata-fall', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0007', 'COCO-2026-0007', 'Ndeye Diakher', 'Mall', NULL, '2025-02-24', 'Dakar', 'cls-creche', 'par-mall-ibrahima', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0008', 'COCO-2026-0008', 'Mariama Fatima', 'Jallow', NULL, '2025-10-08', 'Dakar', 'cls-creche', 'par-jallow-abdul-aziz', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0009', 'COCO-2026-0009', 'Awa', 'Sarr', NULL, '2026-02-04', 'Keur Massar', 'cls-creche', 'par-sarr-abdou-aziz', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0010', 'COCO-2026-0010', 'Neyla Sissi Kai', 'Anassidé', NULL, '2024-02-12', 'Dakar', 'cls-ps', 'par-anasside-maximin', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0011', 'COCO-2026-0011', 'Fatima Al', 'Bourji', NULL, '2023-12-07', 'Dakar', 'cls-ps', 'par-bourji-mohammad', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0012', 'COCO-2026-0012', 'Wael', 'Bourji', NULL, '2023-11-29', 'Dakar', 'cls-ps', 'par-bourji-ismain', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0013', 'COCO-2026-0013', 'Karim', 'Ennaji', NULL, '2024-02-15', 'Dakar', 'cls-ps', 'par-ennaji-youssef', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0014', 'COCO-2026-0014', 'Sofyan Ahnaf', 'Gassama', NULL, '2023-10-26', 'Bordeaux', 'cls-ps', 'par-gassama-cherif', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0015', 'COCO-2026-0015', 'Zain', 'Zuber Khatri', NULL, '2023-10-22', 'Inde', 'cls-ps', 'par-khatri-zuber', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0016', 'COCO-2026-0016', 'Marie Youga', 'Diallo', NULL, '2024-02-10', 'Saint-Louis', 'cls-ps', 'par-diallo-youga', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0017', 'COCO-2026-0017', 'Khadijatou', 'Diaw', NULL, '2023-05-31', 'Saint-Louis', 'cls-ps', 'par-diaw-amadou-sylla-sarr', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0018', 'COCO-2026-0018', 'Habibou Saloum', 'Hamed', NULL, '2024-03-14', 'Keur Nd. Lo', 'cls-ps', 'par-hamed-ahmed', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0019', 'COCO-2026-0019', 'Anabia', 'Shahood', NULL, '2024-03-13', 'Inde', 'cls-ps', 'par-shahood-mozammir', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0020', 'COCO-2026-0020', 'Yassine', 'Lofti', NULL, '2023-03-19', 'Maroc', 'cls-ps', 'par-lofti-adil', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0021', 'COCO-2026-0021', 'Harini Harish', 'Raghvani', NULL, '2023-03-05', 'Inde', 'cls-ps', 'par-raghvani-harish', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0022', 'COCO-2026-0022', 'Papa Mouhamadou', 'Fall', NULL, '2022-08-31', 'Dakar', 'cls-ms', 'par-fall-cheikh', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0023', 'COCO-2026-0023', 'Ndella', 'Ba', NULL, '2023-02-13', 'Rufisque', 'cls-ms', 'par-ba-alassane', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0024', 'COCO-2026-0024', 'Uriel Prosper Djidjo', 'Sodji', NULL, '2022-04-06', 'Cotonou', 'cls-ms', 'par-sodji-martin', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0025', 'COCO-2026-0025', 'Thierno Ousmane', 'Tall', NULL, '2021-01-11', 'Chambray-L', 'cls-gs', 'par-tall-mamadou-lamine', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0026', 'COCO-2026-0026', 'Anaelle Fatou Sédami', 'Anassidé', NULL, '2023-03-04', 'Abidjan', 'cls-gs', 'par-anasside-maximin', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0027', 'COCO-2026-0027', 'Aichatou', 'Niang', NULL, '2021-08-14', 'Dakar', 'cls-gs', 'par-niang-souleymane', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0028', 'COCO-2026-0028', 'Quossay', 'Belghyti', NULL, '2021-04-07', 'Ouedja', 'cls-gs', 'par-belghyti-brahim', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0029', 'COCO-2026-0029', 'Mohamed Taha Ramadan', 'Mbaye', NULL, '2021-05-05', 'Maroc', 'cls-gs', 'par-mbaye-seydina-ousmane', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0030', 'COCO-2026-0030', 'Anoura Fata Alana', 'Ndecky', NULL, '2022-03-18', 'Dakar', 'cls-gs', 'par-ndecky-norman', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0031', 'COCO-2026-0031', 'Fehd', 'Ghali', NULL, '2021-09-29', 'Sébikotane', 'cls-gs', 'par-ghali-mohamed', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0032', 'COCO-2026-0032', 'Mouhamed Rassoul', 'Ly', NULL, '2022-03-26', 'Saint-Louis', 'cls-gs', 'par-ly-oumar-aminata-fall', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');
INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents, created_at, enrollment_type) VALUES ('stu-2026-0033', 'COCO-2026-0033', 'Nelson Bassirou', 'Sayez', NULL, '2021-11-11', 'Dakar', 'cls-gs', 'par-sayez-luc', '2026-2027', 0, '', '', '', '', 1, 100, '{}', '2026-12-10 13:07:20', 'inscription');

-- payment_elements (28 rows)
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-01', 'Aide aux devoirs', 30000, 1, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-02', 'Blouse', 5000, 2, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-03', 'Bus - Bargny et environs', 45000, 3, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-04', 'Bus - Diamniadio', 35000, 4, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-05', 'Camp de vacances - Session Aout', 80000, 5, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-06', 'Camp de vacances - Session Juillet', 80000, 6, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-07', 'Cantine', 20000, 7, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-08', 'Cours Particuliers Coran - Enfant', 20000, 8, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-09', 'Demi-journée garderie', 3500, 9, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-10', 'Forfait 1 semaine - Camp de vacances', 50000, 10, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-11', 'Forfait 1 semaine cantine', 5000, 11, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-12', 'Forfait Mois Heures Supp Garderie', 15000, 12, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-13', 'Fournitures', 50000, 13, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-14', 'Heure Supp Garderie', 1000, 14, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-15', 'Inscription Annuelle', 60000, 15, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-16', 'Inscription Cours particuliers', 10000, 16, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-17', 'Journée entière garderie', 5000, 17, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-18', 'Réinscription', 50000, 18, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-19', 'Scolarité Crèche DJ', 50000, 19, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-20', 'Scolarité Crèche JE', 65000, 20, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-21', 'Scolarité Prescolaire DJ', 35000, 21, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-22', 'Scolarité Prescolaire JE', 50000, 22, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-23', 'Scolarité Prescolaire Juillet 2026 - DJ', 35000, 23, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-24', 'Scolarité Prescolaire Juillet 2026 - JE', 50000, 24, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-25', 'Scolarité Prescolaire Novembre 2025 - JE', 50000, 25, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-26', 'Scolarité Prescolaire Octobre 2025 - DJ', 35000, 26, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-27', 'Scolarité Prescolaire Octobre 2025 - JE', 50000, 27, '2026-12-07 11:37:19', '2026-12-07 11:37:19');
INSERT INTO coco_payment_elements (id, label, price, sort_order, created_at, updated_at) VALUES ('pe-28', 'T-shirt Camp de vacances', 5000, 28, '2026-12-07 11:37:19', '2026-12-07 11:37:19');

-- events (2 rows)
INSERT INTO coco_events (id, title, date, time, category, variant, description, created_at) VALUES ('evt-1796300518416-8142ec', 'Atelier éveil musical & parents', '2026-12-18', '09:30', 'Activité', 'success', 'Séance découverte avec les familles de Crèche et Petite Section.', '2026-12-03 12:21:58');
INSERT INTO coco_events (id, title, date, time, category, variant, description, created_at) VALUES ('evt-1796300518417-8505dc', 'Clôture des encaissements du mois', '2026-12-28', '16:00', 'Administration', 'warning', 'Point mensuel de facturation avec Vinia.', '2026-12-03 12:21:58');

SET FOREIGN_KEY_CHECKS = 1;
