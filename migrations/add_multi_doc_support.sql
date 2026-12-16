-- Additive migration for Multi-Document Intelligence (does not alter existing tables)
USE `notice2action`;

CREATE TABLE IF NOT EXISTS `document_insights` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `document_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `doc_type` varchar(50) NOT NULL DEFAULT 'Notices',
  `classification_confidence` decimal(4,3) NOT NULL DEFAULT 0.000,
  `needs_confirmation` tinyint(1) NOT NULL DEFAULT 0,
  `is_sensitive` tinyint(1) NOT NULL DEFAULT 0,
  `file_path` varchar(255) DEFAULT NULL,
  `file_size` bigint(20) DEFAULT 0,
  `mime_type` varchar(100) DEFAULT NULL,
  `analysis_json` mediumtext DEFAULT NULL,
  `evidence_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_doc_insights_user` (`user_id`),
  KEY `idx_doc_insights_doc` (`document_id`),
  KEY `idx_doc_insights_type` (`doc_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
