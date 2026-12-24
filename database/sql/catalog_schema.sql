-- !! OUT OF DATE - DO NOT IMPORT !!
-- This was an early design. The real tables are created by the Laravel
-- migrations in database/migrations (2026_12_23_*): run `php artisan migrate`.

-- Product catalog: categories > sub-categories > products > variants
-- For MySQL / MariaDB. Tables are listed in the order they must be created.

-- 1. Categories AND sub-categories.
--    parent_id is NULL  = main category
--    parent_id has an id = sub-category of that category
CREATE TABLE categories (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    parent_id   BIGINT UNSIGNED NULL,
    name        VARCHAR(150) NOT NULL,
    slug        VARCHAR(180) NOT NULL UNIQUE,
    description TEXT NULL,
    image       VARCHAR(255) NULL,
    sort_order  INT UNSIGNED NOT NULL DEFAULT 0,
    is_active   BOOLEAN NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    CONSTRAINT categories_parent_id_foreign
        FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Products: what the customer sees. Price and stock live on the variant.
CREATE TABLE products (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(255) NOT NULL,
    slug        VARCHAR(255) NOT NULL UNIQUE,
    brand       VARCHAR(150) NULL,
    description TEXT NULL,
    image       VARCHAR(255) NULL,
    status      VARCHAR(20) NOT NULL DEFAULT 'draft', -- draft, active, archived
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    INDEX products_status_index (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Link table: one product can be in many categories.
CREATE TABLE category_product (
    category_id BIGINT UNSIGNED NOT NULL,
    product_id  BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (category_id, product_id),
    CONSTRAINT category_product_category_id_foreign
        FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE,
    CONSTRAINT category_product_product_id_foreign
        FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Variants: what the customer buys. Every product needs at least one.
CREATE TABLE product_variants (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id  BIGINT UNSIGNED NOT NULL,
    sku         VARCHAR(100) NOT NULL UNIQUE,
    price       DECIMAL(12,2) UNSIGNED NOT NULL,
    sale_price  DECIMAL(12,2) UNSIGNED NULL,
    stock       INT UNSIGNED NOT NULL DEFAULT 0,
    image       VARCHAR(255) NULL,
    is_active   BOOLEAN NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    CONSTRAINT product_variants_product_id_foreign
        FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Options: Size, Colour, Vehicle ...
CREATE TABLE options (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Option values: Small, Large, Black ...
CREATE TABLE option_values (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    option_id   BIGINT UNSIGNED NOT NULL,
    value       VARCHAR(100) NOT NULL,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    UNIQUE KEY option_values_option_id_value_unique (option_id, value),
    CONSTRAINT option_values_option_id_foreign
        FOREIGN KEY (option_id) REFERENCES options (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Link table: which option values make up each variant.
CREATE TABLE option_value_product_variant (
    product_variant_id BIGINT UNSIGNED NOT NULL,
    option_value_id    BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (product_variant_id, option_value_id),
    CONSTRAINT ovpv_product_variant_id_foreign
        FOREIGN KEY (product_variant_id) REFERENCES product_variants (id) ON DELETE CASCADE,
    CONSTRAINT ovpv_option_value_id_foreign
        FOREIGN KEY (option_value_id) REFERENCES option_values (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
