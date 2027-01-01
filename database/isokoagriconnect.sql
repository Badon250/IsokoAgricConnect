-- IsokoAgriconnect database. The website creates these tables by itself the first time it is opened.
-- You only need this file if you ever want to import them by hand in phpMyAdmin.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('super_admin','editor','marketplace_manager','enquiries_manager','viewer') NOT NULL DEFAULT 'editor',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(80) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  image VARCHAR(255) NULL,
  status ENUM('published','draft','archived') NOT NULL DEFAULT 'published',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_product_slug (slug),
  KEY idx_products_category_status (category,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS articles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(80) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  title VARCHAR(190) NOT NULL,
  excerpt TEXT NULL,
  content MEDIUMTEXT NOT NULL,
  featured_image VARCHAR(255) NULL,
  image_caption VARCHAR(200) NULL,
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  publish_at DATETIME NULL,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_article_slug (slug),
  KEY idx_articles_category_status (category,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS testimonials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  role VARCHAR(150) NULL,
  quote TEXT NOT NULL,
  photo VARCHAR(255) NULL,
  status ENUM('pending','published','rejected') NOT NULL DEFAULT 'pending',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enquiries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference_no VARCHAR(40) NOT NULL UNIQUE,
  product_id INT UNSIGNED NULL,
  product_name VARCHAR(190) NULL,
  category VARCHAR(100) NULL,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(60) NOT NULL,
  quantity VARCHAR(120) NULL,
  address TEXT NULL,
  message TEXT NULL,
  status ENUM('new','in_progress','completed','cancelled') NOT NULL DEFAULT 'new',
  admin_notes TEXT NULL,
  source VARCHAR(100) DEFAULT 'website',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_enquiries_status_date (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(60) NULL,
  subject VARCHAR(190) NULL,
  message TEXT NOT NULL,
  status ENUM('unread','read','archived') NOT NULL DEFAULT 'unread',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_messages_status_date (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visitors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_key CHAR(36) NOT NULL UNIQUE,
  first_seen DATETIME NOT NULL,
  last_seen DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_views (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id BIGINT UNSIGNED NOT NULL,
  page_path VARCHAR(255) NOT NULL,
  page_title VARCHAR(255) NULL,
  referrer VARCHAR(500) NULL,
  device VARCHAR(30) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_page_views_date (created_at),
  KEY idx_page_views_path (page_path),
  CONSTRAINT fk_page_views_visitor FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analytics_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id BIGINT UNSIGNED NOT NULL,
  event_name VARCHAR(80) NOT NULL,
  event_label VARCHAR(190) NULL,
  page_path VARCHAR(255) NULL,
  metadata TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_events_date (created_at),
  KEY idx_events_name (event_name),
  CONSTRAINT fk_events_visitor FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(80) NULL,
  entity_id BIGINT NULL,
  details TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_activity_date (created_at),
  CONSTRAINT fk_activity_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key,setting_value) VALUES
('ga4_measurement_id',''),
('site_name','IsokoAgriconnect Ltd'),
('timezone','Africa/Kigali'),
('analytics_retention_days','365'),
('email_notifications_enabled','1'),
('customer_confirmation_enabled','1'),
('notification_email','isokoagriconnect@gmail.com'),
('whatsapp_notifications_enabled','0'),
('whatsapp_recipient','250788600498');


-- Editable website copy and image fields managed from the admin dashboard.
CREATE TABLE IF NOT EXISTS site_content (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  page_key VARCHAR(80) NOT NULL,
  section_key VARCHAR(100) NOT NULL,
  field_key VARCHAR(100) NOT NULL,
  field_label VARCHAR(160) NOT NULL,
  field_type ENUM('text','textarea','image','url') NOT NULL DEFAULT 'text',
  field_value MEDIUMTEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_site_content_field (page_key,section_key,field_key),
  KEY idx_site_content_page (page_key,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media_assets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  file_path VARCHAR(255) NOT NULL UNIQUE,
  original_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(80) NOT NULL,
  file_size INT UNSIGNED NOT NULL DEFAULT 0,
  alt_text VARCHAR(255) NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_media_created (created_at),
  CONSTRAINT fk_media_admin FOREIGN KEY (uploaded_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO site_content(page_key,section_key,field_key,field_label,field_type,field_value,sort_order) VALUES
('home','hero','eyebrow','Hero eyebrow','text','Better markets. Stronger agribusiness.',10),
('home','hero','heading','Hero heading','text','Connecting farmers to markets, buyers & suppliers.',20),
('home','hero','description','Hero description','textarea','We connect farmers, buyers and suppliers to create stronger agricultural markets and lasting business opportunities.',30),
('home','hero','image','Hero image','image','assets/home/hero.webp',40),
('home','about','heading','About heading','text','Building stronger connections across agriculture.',10),
('home','about','description','About description','textarea','IsokoAgriconnect Ltd is focused on connecting farmers to markets, buyers and suppliers. We also support agricultural development through training, extension services, access to quality inputs, agribusiness development and market opportunities.',20),
('home','services','heading','Services heading','text','Services that support agricultural growth',10),
('home','services','description','Services introduction','textarea','Practical connections and support for farmers, buyers and agricultural businesses.',20),
('home','how','heading','How it works heading','text','How it works',10),
('home','marketplace','heading','Marketplace heading','text','Find what you need. Connect with the right people.',10),
('home','knowledge','heading','Knowledge Hub heading','text','Knowledge Hub',10),
('home','contact','heading','Get connected heading','text','Let’s create better agricultural connections.',10),
('home','contact','description','Get connected description','textarea','Whether you are a farmer, buyer, supplier or agricultural business, start a conversation with IsokoAgriconnect.',20)
ON DUPLICATE KEY UPDATE field_label=VALUES(field_label);


CREATE TABLE IF NOT EXISTS notification_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel ENUM('email','whatsapp') NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  recipient VARCHAR(190) NULL,
  status ENUM('sent','failed') NOT NULL,
  detail TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notification_created (created_at),
  KEY idx_notification_channel_status (channel,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categories and article comments
CREATE TABLE IF NOT EXISTS content_categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, content_type ENUM('knowledge','marketplace') NOT NULL, slug VARCHAR(100) NOT NULL, title VARCHAR(190) NOT NULL, caption TEXT NULL, image VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_category_type_slug(content_type,slug)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS article_comments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, article_id INT UNSIGNED NOT NULL, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL, comment TEXT NOT NULL, status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY idx_article_comment_status(article_id,status), CONSTRAINT fk_article_comments_article FOREIGN KEY(article_id) REFERENCES articles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO content_categories(content_type,slug,title,caption,image,sort_order) VALUES
('knowledge','farming-tips','Farming tips and techniques','Explore practical ideas on crop care, soil preparation, farm management and improving day-to-day farming practices.','assets/pages/farming-tips.webp',1),
('knowledge','market-insights','Agricultural market updates','Follow market information, demand trends and insights that can help farmers and businesses make informed decisions.','assets/pages/market-insights.webp',2),
('knowledge','crop-production-guides','Crop production guides','Discover learning resources on planting, crop management, harvesting and post-harvest handling.','assets/pages/crop-production-guides.webp',3),
('knowledge','agricultural-news','Agricultural news','Stay informed about developments, initiatives and topics shaping the agricultural sector.','assets/pages/agricultural-news.webp',4),
('knowledge','agribusiness-opportunities','Business and investment opportunities','Explore agribusiness ideas, value-chain opportunities and investment topics across agriculture.','assets/pages/agribusiness-opportunities.webp',5),
('marketplace','agricultural-produce','Agricultural Produce','Explore available fruits, vegetables, grains and other fresh farm produce.','assets/pages/agricultural-produce.webp',1),
('marketplace','seeds-seedlings','Seeds & Seedlings','Explore crop seeds, seedlings and planting materials available through IsokoAgriconnect.','assets/pages/seeds-seedlings.webp',2),
('marketplace','fertilizers-crop-inputs','Fertilizers & Crop Inputs','Explore fertilizers and crop inputs available from agricultural suppliers.','assets/pages/fertilizers-crop-inputs.webp',3),
('marketplace','farming-tools-equipment','Farming Tools & Equipment','Explore tools and equipment that support farming and agricultural production.','assets/pages/farming-tools-equipment.webp',4);

-- Partner logos that scroll across the homepage
CREATE TABLE IF NOT EXISTS partners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  logo VARCHAR(255) NOT NULL,
  website VARCHAR(255) NULL,
  status ENUM('published','draft') NOT NULL DEFAULT 'published',
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_partners_status_order (status,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Answers sent to customers from the dashboard. kind says which list item_id belongs to.
CREATE TABLE IF NOT EXISTS replies (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('enquiries','messages') NOT NULL,
  item_id BIGINT UNSIGNED NOT NULL,
  admin_name VARCHAR(120) NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_replies_item (kind,item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Form passes that were already used, so each one sends a single enquiry. Cleared after a day.
CREATE TABLE IF NOT EXISTS form_passes (
  pass CHAR(32) PRIMARY KEY,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_form_passes_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Links sent by "Forgot your password?"
CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  account_print CHAR(64) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_resets_admin (admin_id),
  CONSTRAINT fk_resets_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
