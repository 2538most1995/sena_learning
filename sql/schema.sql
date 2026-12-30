CREATE DATABASE IF NOT EXISTS sena_learning CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sena_learning;

CREATE TABLE IF NOT EXISTS sena_schema_migrations (
    migration_key VARCHAR(96) CHARACTER SET ascii PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tambon_areas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    UNIQUE KEY tambon_areas_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'lifelong',
    cover_url VARCHAR(500) NULL,
    pass_percent DECIMAL(5,2) NOT NULL DEFAULT 80,
    allow_retake TINYINT(1) NOT NULL DEFAULT 0,
    shuffle_pre_choices TINYINT(1) NOT NULL DEFAULT 0,
    shuffle_post_choices TINYINT(1) NOT NULL DEFAULT 0,
    certificate_title VARCHAR(255) NOT NULL DEFAULT 'เกียรติบัตรการผ่านหลักสูตร',
    access_mode VARCHAR(20) NOT NULL DEFAULT 'login_required',
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    tambon_id INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT courses_tambon_fk FOREIGN KEY (tambon_id) REFERENCES tambon_areas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lessons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    content_type ENUM('html','video','embed','link','google_drive') NOT NULL DEFAULT 'html',
    content MEDIUMTEXT NOT NULL,
    allow_seek TINYINT(1) NOT NULL DEFAULT 1,
    video_duration_seconds INT UNSIGNED NULL,
    sort_order INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT lessons_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    quiz_type ENUM('pre','post') NOT NULL,
    question_type ENUM('single_choice','multiple_choice','true_false','short_answer') NOT NULL DEFAULT 'single_choice',
    prompt TEXT NOT NULL,
    choices JSON NULL,
    correct_answers JSON NOT NULL,
    explanation TEXT NULL,
    sort_order INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT questions_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_type ENUM('general','student') NOT NULL DEFAULT 'general',
    role ENUM('learner','admin','tambon_admin') NOT NULL DEFAULT 'learner',
    tambon_id INT UNSIGNED NULL,
    username VARCHAR(100) NULL,
    email VARCHAR(255) NULL,
    password_hash VARCHAR(255) NULL,
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    google_id VARCHAR(100) NULL,
    line_id VARCHAR(100) NULL,
    student_id VARCHAR(20) NULL,
    citizen_id_masked VARCHAR(13) NULL,
    display_name VARCHAR(255) NOT NULL,
    name_confirmed TINYINT(1) NOT NULL DEFAULT 1,
    avatar_url VARCHAR(500) NULL,
    skr_group_code VARCHAR(20) NULL,
    skr_class_name VARCHAR(255) NULL,
    skr_district_id INT NULL,
    skr_district_name VARCHAR(100) NULL,
    skr_level VARCHAR(10) NULL,
    skr_level_name VARCHAR(100) NULL,
    last_login_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY users_username_unique (username),
    UNIQUE KEY users_email_unique (email),
    UNIQUE KEY users_google_id_unique (google_id),
    UNIQUE KEY users_line_id_unique (line_id),
    UNIQUE KEY users_student_id_unique (student_id),
    CONSTRAINT users_tambon_fk FOREIGN KEY (tambon_id) REFERENCES tambon_areas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    learner_name VARCHAR(255) NOT NULL,
    access_token VARCHAR(64) NOT NULL UNIQUE,
    pre_score INT NULL,
    pre_total INT NULL,
    post_score INT NULL,
    post_total INT NULL,
    certificate_code VARCHAR(80) NULL,
    status ENUM('registered','pretest_done','learning','posttest_done','passed') NOT NULL DEFAULT 'registered',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY attempts_certificate_code_unique (certificate_code),
    KEY attempts_user_course_created (user_id, course_id, created_at, id),
    CONSTRAINT attempts_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT attempts_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quiz_sets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    shuffle_questions TINYINT(1) NOT NULL DEFAULT 0,
    shuffle_choices TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT quiz_sets_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quiz_set_questions (
    quiz_set_id INT UNSIGNED NOT NULL,
    question_id INT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 1,
    PRIMARY KEY (quiz_set_id, question_id),
    KEY quiz_set_question_lookup (question_id),
    CONSTRAINT quiz_set_questions_set_fk FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id) ON DELETE CASCADE,
    CONSTRAINT quiz_set_questions_question_fk FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS public_quiz_shares (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quiz_set_id INT UNSIGNED NOT NULL UNIQUE,
    share_token VARCHAR(64) NOT NULL UNIQUE,
    public_title VARCHAR(255) NOT NULL,
    welcome_message TEXT NULL,
    pass_percent DECIMAL(5,2) NOT NULL DEFAULT 80,
    certificate_enabled TINYINT(1) NOT NULL DEFAULT 1,
    certificate_mode VARCHAR(20) NOT NULL DEFAULT 'course',
    theme VARCHAR(30) NOT NULL DEFAULT 'ocean',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT public_quiz_shares_set_fk FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS public_quiz_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    share_id INT UNSIGNED NOT NULL,
    learner_name VARCHAR(255) NOT NULL,
    access_token VARCHAR(64) NOT NULL UNIQUE,
    score INT NULL,
    total INT NULL,
    percent DECIMAL(5,2) NULL,
    status ENUM('started','submitted','passed') NOT NULL DEFAULT 'started',
    certificate_code VARCHAR(80) NULL UNIQUE,
    certificate_template_mode VARCHAR(20) NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    submitted_at TIMESTAMP NULL,
    KEY public_quiz_attempts_share_lookup (share_id, started_at),
    CONSTRAINT public_quiz_attempts_share_fk FOREIGN KEY (share_id) REFERENCES public_quiz_shares(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS public_quiz_answers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id INT UNSIGNED NOT NULL,
    question_id INT UNSIGNED NOT NULL,
    submitted_answers JSON NULL,
    is_correct TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY public_quiz_answer_unique (attempt_id, question_id),
    KEY public_quiz_answer_question_lookup (question_id),
    CONSTRAINT public_quiz_answers_attempt_fk FOREIGN KEY (attempt_id) REFERENCES public_quiz_attempts(id) ON DELETE CASCADE,
    CONSTRAINT public_quiz_answers_question_fk FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS public_quiz_certificate_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    share_id INT UNSIGNED NOT NULL UNIQUE,
    background_image VARCHAR(500) NULL,
    logo_image VARCHAR(500) NULL,
    signature_image VARCHAR(500) NULL,
    issuer_name VARCHAR(255) NOT NULL DEFAULT 'SENA Learning Center',
    signature_name VARCHAR(255) NOT NULL DEFAULT 'ผู้รับรองผลการทดสอบ',
    title_text VARCHAR(255) NOT NULL DEFAULT 'เกียรติบัตรการผ่านแบบทดสอบ',
    body_text TEXT NULL,
    positions JSON NULL,
    schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT public_quiz_certificate_settings_share_fk FOREIGN KEY (share_id) REFERENCES public_quiz_shares(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_sections (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    sort_order INT NOT NULL DEFAULT 10,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY curriculum_sections_course_order (course_id, sort_order, id),
    CONSTRAINT curriculum_sections_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    section_id INT UNSIGNED NOT NULL,
    item_type ENUM('lesson','quiz_set') NOT NULL,
    lesson_id INT UNSIGNED NULL,
    quiz_set_id INT UNSIGNED NULL,
    sort_order INT NOT NULL DEFAULT 10,
    requires_previous TINYINT(1) NOT NULL DEFAULT 1,
    quiz_role ENUM('auto','pre','post') NOT NULL DEFAULT 'auto',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY curriculum_lesson_unique (lesson_id),
    KEY curriculum_quiz_set_lookup (quiz_set_id),
    KEY curriculum_course_order (course_id, sort_order, id),
    CONSTRAINT curriculum_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT curriculum_section_fk FOREIGN KEY (section_id) REFERENCES curriculum_sections(id) ON DELETE CASCADE,
    CONSTRAINT curriculum_lesson_fk FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
    CONSTRAINT curriculum_quiz_set_fk FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lesson_progress (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    completed_at TIMESTAMP NULL,
    completion_source VARCHAR(20) NOT NULL DEFAULT 'legacy',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY lesson_progress_unique (attempt_id, lesson_id),
    CONSTRAINT lesson_progress_attempt_fk FOREIGN KEY (attempt_id) REFERENCES attempts(id) ON DELETE CASCADE,
    CONSTRAINT lesson_progress_lesson_fk FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS question_progress (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id INT UNSIGNED NOT NULL,
    curriculum_item_id INT UNSIGNED NULL,
    question_id INT UNSIGNED NOT NULL,
    submitted_answers JSON NULL,
    is_correct TINYINT(1) NOT NULL DEFAULT 0,
    completed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY question_progress_item_unique (attempt_id, curriculum_item_id, question_id),
    KEY question_progress_attempt_lookup (attempt_id),
    KEY question_progress_item_lookup (curriculum_item_id),
    KEY question_progress_question_lookup (question_id),
    CONSTRAINT question_progress_attempt_fk FOREIGN KEY (attempt_id) REFERENCES attempts(id) ON DELETE CASCADE,
    CONSTRAINT question_progress_item_fk FOREIGN KEY (curriculum_item_id) REFERENCES curriculum_items(id) ON DELETE CASCADE,
    CONSTRAINT question_progress_question_fk FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS certificate_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL UNIQUE,
    background_image VARCHAR(500) NULL,
    logo_image VARCHAR(500) NULL,
    signature_image VARCHAR(500) NULL,
    issuer_name VARCHAR(255) NOT NULL DEFAULT 'SENA Learning Center',
    signature_name VARCHAR(255) NOT NULL DEFAULT 'ผู้อำนวยการหลักสูตร',
    title_text VARCHAR(255) NOT NULL DEFAULT 'เกียรติบัตรการผ่านหลักสูตร',
    body_text TEXT NULL,
    positions JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT certificate_settings_course_fk FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_login_limits (
    rate_key CHAR(64) NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (rate_key, window_start),
    KEY login_limits_window (window_start)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_rate_limits (
    rate_key CHAR(64) NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until BIGINT UNSIGNED NULL,
    PRIMARY KEY (rate_key, window_start),
    KEY login_rate_limits_window (window_start)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id INT UNSIGNED NULL,
    actor_name VARCHAR(255) NOT NULL DEFAULT '',
    actor_role VARCHAR(32) NOT NULL DEFAULT '',
    action VARCHAR(80) NOT NULL,
    target_type VARCHAR(60) NOT NULL,
    target_id INT UNSIGNED NULL,
    summary VARCHAR(500) NOT NULL,
    metadata JSON NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY admin_audit_created (created_at, id),
    KEY admin_audit_target (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS homepage_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    settings JSON NOT NULL,
    action ENUM('initial','draft','publish','rollback') NOT NULL,
    editor_user_id INT UNSIGNED NULL,
    editor_name VARCHAR(255) NULL,
    source_revision_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS homepage_state (
    id TINYINT UNSIGNED PRIMARY KEY,
    draft_id BIGINT UNSIGNED NULL,
    published_id BIGINT UNSIGNED NULL,
    CONSTRAINT homepage_draft_fk FOREIGN KEY (draft_id) REFERENCES homepage_revisions(id),
    CONSTRAINT homepage_published_fk FOREIGN KEY (published_id) REFERENCES homepage_revisions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Help Center tables (additive, non-destructive; mirrored in sql/help_center.sql)
CREATE TABLE IF NOT EXISTS help_center_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    title VARCHAR(160) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    audience ENUM('public','student','general','tambon_admin','admin') NOT NULL DEFAULT 'public',
    status ENUM('draft','published','deleted') NOT NULL DEFAULT 'draft',
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY help_center_category_slug (slug),
    KEY help_center_category_listing (status, audience, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS help_center_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    slug VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    kind ENUM('article','faq') NOT NULL,
    title VARCHAR(220) NOT NULL,
    summary VARCHAR(1000) NOT NULL DEFAULT '',
    body_html MEDIUMTEXT NOT NULL,
    body_search MEDIUMTEXT NOT NULL,
    video_url VARCHAR(2048) NULL,
    audience ENUM('public','student','general','tambon_admin','admin') NOT NULL DEFAULT 'public',
    status ENUM('draft','published','deleted') NOT NULL DEFAULT 'draft',
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY help_center_entry_slug (slug),
    KEY help_center_entry_listing (category_id, status, kind, sort_order),
    CONSTRAINT help_center_entry_category_fk FOREIGN KEY (category_id) REFERENCES help_center_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS help_center_assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entry_id INT UNSIGNED NOT NULL,
    kind ENUM('image','attachment') NOT NULL,
    label VARCHAR(200) NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    mime VARCHAR(50) CHARACTER SET ascii NOT NULL,
    byte_size INT UNSIGNED NOT NULL,
    data MEDIUMBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY help_center_entry_assets (entry_id, kind, id),
    CONSTRAINT help_center_asset_entry_fk FOREIGN KEY (entry_id) REFERENCES help_center_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS help_center_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_kind ENUM('category','entry') NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    action ENUM('seed','create','update','publish','unpublish','delete') NOT NULL,
    actor_id INT UNSIGNED NULL,
    actor_name VARCHAR(255) NULL,
    snapshot JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY help_center_entity_version (entity_kind, entity_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
