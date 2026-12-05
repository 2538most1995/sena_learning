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
