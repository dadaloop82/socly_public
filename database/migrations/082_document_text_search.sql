/*
 * SOCLY Project Header
 *
 *   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
 *   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
 *   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
 *   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
 *   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
 *   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
 *
 *   SOCLY — https://socly.it/
 *   Open-source project for association management.
 *   Independent project by Stimpfl Daniel. Free software.
 *   Repository: https://github.com/dadaloop82/socly_public
 *   License: Socly Source-Available License (Community / Base Edition)
 *   Copyright (c) 2026 Socly. All rights reserved.
 *
 *   This header is part of the project identity. Keep it in derived files.
 *
 */

-- Full-text search inside the documents themselves: the plain text read from each PDF (native
-- text layer first, OCR when the file is a scan) lives here, one row per document, so the archive
-- list never carries the weight of the extracted text and the search can MATCH on it.
-- The row is written by the background job `documents.text_index` (DocumentTextService): a
-- document without a row is a document still waiting to be read, so an archive created before
-- this feature indexes itself with no manual step.
CREATE TABLE IF NOT EXISTS document_texts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    document_id INT UNSIGNED NOT NULL,
    text LONGTEXT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'pending',
    method VARCHAR(16) NULL DEFAULT NULL,
    pages SMALLINT UNSIGNED NULL DEFAULT NULL,
    truncated TINYINT(1) NOT NULL DEFAULT 0,
    content_hash CHAR(64) NULL DEFAULT NULL,
    error VARCHAR(80) NULL DEFAULT NULL,
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    extracted_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_document_texts_document (document_id),
    INDEX idx_document_texts_status (status),
    CONSTRAINT fk_document_texts_document FOREIGN KEY (document_id) REFERENCES association_documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FULLTEXT index on its own statement: the word search inside the file content is the whole point
-- of the table (the LIKE branches stay for short tokens and for installations without the index).
SET @doc_text_ft := (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'document_texts' AND index_name = 'ft_document_texts_text'
);
SET @s := IF(@doc_text_ft = 0, 'ALTER TABLE document_texts ADD FULLTEXT INDEX ft_document_texts_text (text)', 'SELECT 1');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
