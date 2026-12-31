-- Every file of “Verbali e Documenti” must be reachable through `document_links`: the archive is
-- the only repository for attachments, and `document_links` is how a file says where it is used.
-- Documents uploaded before the repository existed (or seeded without a link) had no row of their
-- own, so the “Collegato a” list stayed empty. Idempotent: only documents with no link are touched.

INSERT INTO document_links (document_id, section, context_ref, linked_by_type, linked_by_name)
SELECT d.id,
       COALESCE(NULLIF(d.source_section, ''), 'documents'),
       COALESCE(d.source_ref, ''),
       'system',
       'repository backfill'
  FROM association_documents d
 WHERE d.deleted_at IS NULL
   AND TRIM(COALESCE(d.file_path, '')) <> ''
   AND NOT EXISTS (SELECT 1 FROM document_links l WHERE l.document_id = d.id);
