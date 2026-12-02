<?php
declare(strict_types=1);

namespace Bookstore\Services;

use PDO;

final class DigitalLibrary
{
    public function __construct(private PDO $pdo)
    {
    }

    public function booksForReader(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT b.id, b.title, b.slug, b.author_text, b.cover_image, b.sample_pdf,
                    p.purchased_at,
                    CASE WHEN o.id IS NULL THEN 0 ELSE 1 END AS is_owned
             FROM books b
             LEFT JOIN purchases p ON p.book_id = b.id AND p.user_id = :user_id
             LEFT JOIN orders o ON o.id = p.order_id
                 AND o.user_id = p.user_id
                 AND o.payment_status = \'paid\'
                 AND o.order_status <> \'cancelled\'
             WHERE b.status = \'active\' AND (b.sample_pdf IS NOT NULL OR o.id IS NOT NULL)
             ORDER BY CASE WHEN o.id IS NOT NULL THEN 0 ELSE 1 END, b.title
             LIMIT 100'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function accessiblePdf(int $userId, int $bookId, string $type): ?string
    {
        if (!in_array($type, ['sample', 'full'], true)) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT b.sample_pdf, b.full_pdf,
                    EXISTS (
                        SELECT 1
                        FROM purchases p
                        INNER JOIN orders o ON o.id = p.order_id
                        WHERE p.user_id = :purchase_user_id AND p.book_id = b.id
                          AND o.user_id = p.user_id AND o.payment_status = \'paid\'
                          AND o.order_status <> \'cancelled\'
                    ) AS is_owned
             FROM books b
             WHERE b.id = :book_id AND b.status = \'active\'
             LIMIT 1'
        );
        $statement->execute(['purchase_user_id' => $userId, 'book_id' => $bookId]);
        $book = $statement->fetch();
        if ($book === false || ($type === 'full' && (int) $book['is_owned'] !== 1)) {
            return null;
        }

        $relativePath = $book[$type . '_pdf'];
        if (!is_string($relativePath) || preg_match('#\Aebooks/[a-f0-9]{32}\.pdf\z#D', $relativePath) !== 1) {
            return null;
        }

        $storageRoot = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads');
        $filePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $resolvedPath = realpath($filePath);
        if ($storageRoot === false || $resolvedPath === false || !str_starts_with($resolvedPath, $storageRoot . DIRECTORY_SEPARATOR) || !is_file($resolvedPath)) {
            return null;
        }

        return $resolvedPath;
    }
}
