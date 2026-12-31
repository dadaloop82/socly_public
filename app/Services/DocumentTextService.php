<?php

declare(strict_types=1);

namespace Socly\Services;

use Socly\Core\Database;

/**
 * Full-text index of the document archive: reads the text of every PDF (the native text layer
 * first, OCR when the file is a scan) and stores it in `document_texts`, so the search in
 * “Verbali e Documenti” looks inside the files and not only at the title and the notes.
 *
 * The reading happens in the background, never on upload: the periodic job
 * `documents.text_index` (MaintenanceService, or `php bin/maintenance.php run-due` from a system
 * cron) drains the queue a few documents at a time. A document with no row in `document_texts` is
 * a document still to read, so an archive created before this feature indexes itself with no
 * manual step, and a replaced file (different `content_hash`) is read again on its own.
 */
final class DocumentTextService
{
    public const STATUS_PENDING = 'pending';
    /** Native text layer missing: the file waits for an OCR run (CLI cron or “run now”). */
    public const STATUS_PENDING_OCR = 'pending_ocr';
    public const STATUS_DONE = 'done';
    public const STATUS_EMPTY = 'empty';
    public const STATUS_FAILED = 'failed';

    /** Pages a single OCR run may read: a scanned book must not hold the queue hostage. */
    private const MAX_OCR_PAGES = 40;

    /** Seconds a single document may spend in OCR. */
    private const MAX_OCR_SECONDS = 45;

    /** Stored text cap: a 400-page PDF is not a search target. */
    private const MAX_TEXT_CHARS = 200_000;

    /** Attempts before a document is parked as failed (a broken file is not retried forever). */
    private const MAX_ATTEMPTS = 3;

    /** @var list<string> errors that mean “no readable text”, not “it went wrong” */
    private const EMPTY_ERRORS = ['no_text_layer', 'ocr_empty', 'ocr_unavailable'];

    public function __construct(
        private readonly Database $db,
        private readonly PdfTextExtractor $extractor
    ) {
    }

    /**
     * Read a bounded batch of documents. Returns how many documents were processed (read, empty or
     * failed), so the maintenance job can report a meaningful count.
     *
     * `$allowOcr` is false when the check was triggered by a page load: OCR is slow (seconds per
     * page) and must never show up as a slow page, so in that case only the PDFs with a real text
     * layer are read and the scans stay queued for the CLI cron or the “run now” button.
     */
    public function processPending(int $limit = 3, int $maxSeconds = 90, bool $allowOcr = true): int
    {
        $limit = max(1, $limit);
        $deadline = microtime(true) + max(10, $maxSeconds);

        $this->requeueWhenOcrAppears();

        // A wider window of candidates: without OCR the first ones may all be scans to defer.
        $processed = 0;
        foreach ($this->pendingIds($limit * 4, $allowOcr) as $documentId) {
            if ($processed >= $limit || ($processed > 0 && microtime(true) >= $deadline)) {
                break;
            }
            if ($this->indexDocument($documentId, $allowOcr)) {
                $processed++;
            }
            if (microtime(true) >= $deadline) {
                break;
            }
        }

        return $processed;
    }

    /** Read one document and store its text. Returns false when it was not read (deferred). */
    public function indexDocument(int $documentId, bool $allowOcr = true): bool
    {
        $row = $this->db->fetch(
            'SELECT id, file_path, file_mime, content_hash
               FROM association_documents
              WHERE id = :id AND deleted_at IS NULL',
            ['id' => $documentId]
        );
        if ($row === null || !$this->isReadable($row)) {
            return false;
        }

        $documentId = (int) $row['id'];
        $hash = trim((string) ($row['content_hash'] ?? ''));
        $absolute = resolve_upload_absolute_path((string) ($row['file_path'] ?? ''));
        if ($absolute === null) {
            $this->persist($documentId, self::STATUS_FAILED, [
                'error' => 'file_missing',
                'content_hash' => $hash,
            ]);
            return true;
        }

        $result = $this->extractor->extract($absolute, ['ocr' => false]);
        $error = trim((string) ($result['error'] ?? ''));

        if (empty($result['ok']) && !$allowOcr && $error === 'no_text_layer') {
            // A scan: it needs OCR, which only the CLI cron or the “run now” button may start.
            $this->persist($documentId, self::STATUS_PENDING_OCR, [
                'content_hash' => $hash,
                'error' => null,
                'keep_text' => true,
            ]);
            return false;
        }

        if (empty($result['ok']) && $allowOcr) {
            // `ocr => true` even when tesseract is missing: the extractor answers `ocr_unavailable`,
            // which is the flag `requeueWhenOcrAppears()` looks for once OCR is installed.
            $result = $this->extractor->extract($absolute, [
                'ocr' => true,
                'max_pages' => self::MAX_OCR_PAGES,
                'max_seconds' => self::MAX_OCR_SECONDS,
            ]);
        }

        $text = $this->trimText((string) ($result['text'] ?? ''));
        $pages = isset($result['pages']) ? max(0, (int) $result['pages']) : null;
        $method = trim((string) ($result['method'] ?? ''));
        $base = [
            'method' => $method === '' ? null : $method,
            'pages' => $pages,
            'content_hash' => $hash,
        ];

        if (!empty($result['ok'])) {
            $this->persist($documentId, $text === '' ? self::STATUS_EMPTY : self::STATUS_DONE, $base + [
                'text' => $text === '' ? null : $text,
                'truncated' => !empty($result['truncated']) || ($result['complete'] ?? true) === false,
                'error' => null,
                'attempts' => 0,
            ]);
            return true;
        }

        $error = trim((string) ($result['error'] ?? 'extract_failed'));
        if (in_array($error, self::EMPTY_ERRORS, true)) {
            // Nothing useful to search, but the file is fine: keep whatever short text came out.
            $this->persist($documentId, self::STATUS_EMPTY, $base + [
                'text' => $text === '' ? null : $text,
                'truncated' => false,
                'error' => $error,
                'keep_text' => true,
                'attempts' => 0,
            ]);
            return true;
        }

        $attempts = $this->attempts($documentId) + 1;
        $this->persist(
            $documentId,
            $attempts >= self::MAX_ATTEMPTS ? self::STATUS_FAILED : self::STATUS_PENDING,
            $base + [
                'text' => $text === '' ? null : $text,
                'truncated' => false,
                'error' => mb_substr($error, 0, 80),
                'attempts' => $attempts,
            ]
        );
        app('logger')->warning('documents.text_extract_failed', [
            'document_id' => $documentId,
            'error' => $error,
            'attempts' => $attempts,
        ]);

        return true;
    }

    /**
     * Counters for the archive panel.
     *
     * @return array{pending:int,done:int,empty:int,failed:int,total:int}
     */
    public function stats(): array
    {
        $stats = ['pending' => 0, 'done' => 0, 'empty' => 0, 'failed' => 0];
        $rows = $this->db->fetchAll(
            "SELECT COALESCE(t.status, 'pending') AS status, COUNT(*) AS total
               FROM association_documents d
               LEFT JOIN document_texts t ON t.document_id = d.id
              WHERE " . $this->readableWhere('d') . "
              GROUP BY COALESCE(t.status, 'pending')"
        );
        $total = 0;
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? 'pending');
            $count = (int) ($row['total'] ?? 0);
            if (isset($stats[$status])) {
                $stats[$status] += $count;
            } else {
                $stats['pending'] += $count;
            }
            $total += $count;
        }
        $stats['total'] = $total;

        return $stats;
    }

    /**
     * Extracted text of one document, for the document page.
     *
     * @return array{text:string,status:string,method:string,pages:int,error:string,extracted_at:string}
     */
    public function textFor(int $documentId): array
    {
        $row = $this->db->fetch(
            'SELECT text, status, method, pages, error, extracted_at
               FROM document_texts
              WHERE document_id = :id',
            ['id' => $documentId]
        );
        if ($row === null) {
            return [
                'text' => '',
                'status' => self::STATUS_PENDING,
                'method' => '',
                'pages' => 0,
                'error' => '',
                'extracted_at' => '',
            ];
        }

        return [
            'text' => (string) ($row['text'] ?? ''),
            'status' => (string) ($row['status'] ?? self::STATUS_PENDING),
            'method' => (string) ($row['method'] ?? ''),
            'pages' => (int) ($row['pages'] ?? 0),
            'error' => (string) ($row['error'] ?? ''),
            'extracted_at' => (string) ($row['extracted_at'] ?? ''),
        ];
    }

    /** @return list<int> */
    private function pendingIds(int $limit, bool $allowOcr): array
    {
        // Only the placeholders that are really in the statement: PDO rejects the extra ones.
        $params = ['pending' => self::STATUS_PENDING];
        $statuses = ':pending';
        if ($allowOcr) {
            $params['pending_ocr'] = self::STATUS_PENDING_OCR;
            $statuses .= ', :pending_ocr';
        }
        $rows = $this->db->fetchAll(
            'SELECT d.id
               FROM association_documents d
               LEFT JOIN document_texts t ON t.document_id = d.id
              WHERE ' . $this->readableWhere('d') . '
                AND (t.document_id IS NULL OR t.status IN (' . $statuses . ') OR ' . $this->staleWhere() . ')
              ORDER BY d.id ASC
              LIMIT ' . max(1, $limit),
            $params
        );

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /** Documents the extractor can read: PDFs only (pictures and links stay out of the queue). */
    private function readableWhere(string $alias): string
    {
        return "{$alias}.deleted_at IS NULL
                AND TRIM(COALESCE({$alias}.file_path, '')) <> ''
                AND (LOWER(COALESCE({$alias}.file_mime, '')) = 'application/pdf'
                     OR LOWER({$alias}.file_path) LIKE '%.pdf')";
    }

    /** A file that changed on disk (different `content_hash`) invalidates the text already read. */
    private function staleWhere(): string
    {
        return "(t.status = 'done' AND t.content_hash IS NOT NULL
                 AND d.content_hash IS NOT NULL AND t.content_hash <> d.content_hash)";
    }

    /** @param array<string,mixed> $row */
    private function isReadable(array $row): bool
    {
        $mime = strtolower(trim((string) ($row['file_mime'] ?? '')));
        $path = trim((string) ($row['file_path'] ?? ''));

        return $path !== '' && ($mime === 'application/pdf' || preg_match('/\.pdf$/i', $path) === 1);
    }

    /** When tesseract is installed after the fact, the scans read as “empty” are queued again. */
    private function requeueWhenOcrAppears(): void
    {
        if (!$this->extractor->ocrAvailable()) {
            return;
        }
        $requeued = $this->db->query(
            "UPDATE document_texts
                SET status = :pending, error = NULL, attempts = 0, updated_at = NOW()
              WHERE status = :empty AND error = 'ocr_unavailable'",
            ['pending' => self::STATUS_PENDING, 'empty' => self::STATUS_EMPTY]
        )->rowCount();
        if ($requeued > 0) {
            app('logger')->info('documents.text_requeued', ['documents' => $requeued]);
        }
    }

    private function attempts(int $documentId): int
    {
        $row = $this->db->fetch('SELECT attempts FROM document_texts WHERE document_id = :id', ['id' => $documentId]);

        return (int) ($row['attempts'] ?? 0);
    }

    private function trimText(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        if (mb_strlen($text) > self::MAX_TEXT_CHARS) {
            $text = mb_substr($text, 0, self::MAX_TEXT_CHARS);
        }

        return $text;
    }

    /**
     * Write (or refresh) the text row of a document.
     *
     * @param array<string,mixed> $data
     */
    private function persist(int $documentId, string $status, array $data): void
    {
        $now = date('Y-m-d H:i:s');
        $text = isset($data['text']) ? (string) $data['text'] : null;
        $keepText = !empty($data['keep_text']);
        $hash = trim((string) ($data['content_hash'] ?? ''));
        $existing = $this->db->fetch(
            'SELECT id, attempts FROM document_texts WHERE document_id = :id',
            ['id' => $documentId]
        );
        $params = [
            'status' => $status,
            'method' => isset($data['method']) ? (string) $data['method'] : null,
            'pages' => isset($data['pages']) ? (int) $data['pages'] : null,
            'truncated' => !empty($data['truncated']) ? 1 : 0,
            'content_hash' => $hash !== '' ? $hash : null,
            'error' => isset($data['error']) ? (string) $data['error'] : null,
            'attempts' => (int) ($data['attempts'] ?? ($existing['attempts'] ?? 0)),
        ];

        if ($existing === null) {
            $this->db->insert('document_texts', $params + [
                'document_id' => $documentId,
                'text' => $text,
                'extracted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return;
        }

        // A failed attempt without new text must not wipe the text already stored.
        $keepText = $keepText && $text === null;
        $sql = "UPDATE document_texts
                   SET status = :status, method = :method, pages = :pages, truncated = :truncated,
                       content_hash = :content_hash, error = :error, attempts = :attempts,
                       extracted_at = :extracted_at, updated_at = :updated_at"
            . ($keepText ? '' : ', text = :text')
            . ' WHERE document_id = :id';
        $updateParams = $params + [
            'extracted_at' => $now,
            'updated_at' => $now,
            'id' => $documentId,
        ];
        if (!$keepText) {
            $updateParams['text'] = $text;
        }
        $this->db->query($sql, $updateParams);
    }
}
