<?php
declare(strict_types=1);

namespace Bookstore\Services;

use PDO;
use DomainException;
use Throwable;

final class SellerMarketplace
{
    public function __construct(private PDO $pdo)
    {
    }

    public function sellerForUser(int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT s.id, s.user_id, s.store_name, s.seller_type, s.description, s.business_logo,
                    s.phone, s.region, s.city, s.business_address, s.verification_status,
                    s.verified_at, s.created_at, sa.status AS application_status,
                    sa.admin_notes, sa.rejection_reason, sa.submitted_at, sa.reviewed_at
             FROM sellers s
             LEFT JOIN seller_applications sa ON sa.id = (
                 SELECT MAX(current_application.id) FROM seller_applications current_application
                 WHERE current_application.seller_id = s.id
             )
             WHERE s.user_id = :user_id
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);
        $seller = $statement->fetch();

        return $seller === false ? null : $seller;
    }

    public function dashboard(int $sellerId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM books WHERE seller_id = :seller_id_1) AS submitted_books,
                (SELECT COUNT(*) FROM books WHERE seller_id = :seller_id_2 AND status = \'active\') AS approved_books,
                (SELECT COUNT(*) FROM books WHERE seller_id = :seller_id_3 AND status IN (\'pending_review\', \'under_review\')) AS pending_books,
                (SELECT COUNT(*) FROM books WHERE seller_id = :seller_id_4 AND status = \'rejected\') AS rejected_books,
                (SELECT COUNT(*) FROM books WHERE seller_id = :seller_id_5 AND status = \'revision_requested\') AS revision_requested,
                (SELECT COALESCE(SUM(stock_quantity), 0) FROM books WHERE seller_id = :seller_id_6 AND status = \'approved\') AS available_stock,
                (SELECT COUNT(DISTINCT oi.order_id) FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id
                 WHERE oi.seller_id = :seller_id_7 AND o.order_status <> \'cancelled\') AS total_orders,
                (SELECT COUNT(DISTINCT oi.order_id) FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id
                 WHERE oi.seller_id = :seller_id_8 AND o.order_status = \'delivered\') AS completed_sales,
                (SELECT COALESCE(SUM(oi.line_total), 0) FROM order_items oi INNER JOIN orders o ON o.id = oi.order_id
                 WHERE oi.seller_id = :seller_id_9 AND o.order_status <> \'cancelled\') AS gross_sales,
                (SELECT COALESCE(SUM(sc.seller_net_amount), 0) FROM seller_commissions sc
                 WHERE sc.seller_id = :seller_id_10 AND sc.status IN (\'pending\', \'available\')) AS estimated_earnings,
                (SELECT COUNT(*) FROM seller_notifications WHERE seller_id = :seller_id_11 AND is_read = 0) AS unread_notifications'
        );
        $parameters = [];
        for ($index = 1; $index <= 11; $index++) {
            $parameters['seller_id_' . $index] = $sellerId;
        }
        $statement->execute($parameters);

        return $statement->fetch() ?: [];
    }

    public function recentNotifications(int $sellerId, int $limit = 5): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, title, message, notification_type, is_read, created_at
             FROM seller_notifications WHERE seller_id = :seller_id
             ORDER BY created_at DESC LIMIT :result_limit'
        );
        $statement->bindValue(':seller_id', $sellerId, PDO::PARAM_INT);
        $statement->bindValue(':result_limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function books(int $sellerId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT b.id, b.title, b.isbn, b.status, b.price, b.discount_price,
                    b.stock_quantity, b.submitted_at, b.review_reason, b.updated_at,
                    c.name AS category_name
             FROM books b
             LEFT JOIN categories c ON c.id = b.category_id
             WHERE b.seller_id = :seller_id
             ORDER BY b.updated_at DESC, b.id DESC'
        );
        $statement->execute(['seller_id' => $sellerId]);

        return $statement->fetchAll();
    }

    public function categories(): array
    {
        return $this->pdo->query(
            'SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name'
        )->fetchAll();
    }

    public function submitBook(int $sellerId, array $data): int
    {
        $seller = $this->pdo->prepare(
            'SELECT verification_status FROM sellers WHERE id = :seller_id LIMIT 1'
        );
        $seller->execute(['seller_id' => $sellerId]);
        $status = $seller->fetchColumn();
        if ($status !== 'approved') {
            throw new DomainException('Your seller account must be approved before you can submit books.');
        }

        $slug = $this->slug((string) $data['title']);
        $this->pdo->beginTransaction();
        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO books
                    (seller_id, category_id, isbn, title, slug, description, author_text,
                     publication_date, edition, condition_label, language, page_count,
                     price, discount_price, stock_quantity, low_stock_threshold,
                     cover_image, supporting_document, sample_pdf, full_pdf, status, submitted_at)
                 VALUES
                    (:seller_id, :category_id, :isbn, :title, :slug, :description, :author_text,
                     :publication_date, :edition, :condition_label, :language, :page_count,
                     :price, :discount_price, :stock_quantity, :low_stock_threshold,
                     :cover_image, :supporting_document, :sample_pdf, :full_pdf, \'pending_review\', CURRENT_TIMESTAMP)'
            );
            $insert->execute([
                'seller_id' => $sellerId,
                'category_id' => (int) $data['category_id'],
                'isbn' => $data['isbn'],
                'title' => $data['title'],
                'slug' => $slug,
                'description' => $data['description'],
                'author_text' => $data['author_text'],
                'publication_date' => $data['publication_date'] ?: null,
                'edition' => $data['edition'] ?: null,
                'condition_label' => $data['condition_label'],
                'language' => $data['language'],
                'page_count' => $data['page_count'] ?: null,
                'price' => $data['price'],
                'discount_price' => $data['discount_price'] ?: null,
                'stock_quantity' => (int) $data['stock_quantity'],
                'low_stock_threshold' => (int) $data['low_stock_threshold'],
                'cover_image' => $data['cover_image'] ?: null,
                'supporting_document' => $data['supporting_document'] ?: null,
                'sample_pdf' => $data['sample_pdf'] ?: null,
                'full_pdf' => $data['full_pdf'] ?: null,
            ]);
            $bookId = (int) $this->pdo->lastInsertId();
            $sellerUser = $this->pdo->prepare('SELECT user_id FROM sellers WHERE id = :seller_id');
            $sellerUser->execute(['seller_id' => $sellerId]);
            $ownerId = $sellerUser->fetchColumn();
            if ($ownerId === false) {
                throw new DomainException('The seller account could not be found.');
            }
            $audit = $this->pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, details, ip_address)
                 VALUES (:user_id, \'book.uploaded\', :details, :ip_address)'
            );
            $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
            $ipAddress = is_string($remoteAddress) ? inet_pton($remoteAddress) : false;
            $audit->bindValue(':user_id', (int) $ownerId, PDO::PARAM_INT);
            $audit->bindValue(':details', json_encode(['book_id' => $bookId, 'title' => (string) $data['title']], JSON_THROW_ON_ERROR), PDO::PARAM_STR);
            $audit->bindValue(':ip_address', $ipAddress === false ? null : $ipAddress, $ipAddress === false ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $audit->execute();
            $this->pdo->commit();

            return $bookId;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function updateBookStock(int $sellerId, int $bookId, int $stockQuantity): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE books SET stock_quantity = :stock_quantity
             WHERE id = :book_id AND seller_id = :seller_id
               AND status IN (\'active\', \'approved\')'
        );
        $statement->execute([
            'stock_quantity' => $stockQuantity,
            'book_id' => $bookId,
            'seller_id' => $sellerId,
        ]);
        if ($statement->rowCount() !== 1) {
            throw new DomainException('This listing could not be updated.');
        }
    }

    private function slug(string $title): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
        $slug = $slug !== '' ? $slug : 'book';
        $candidate = $slug;
        $suffix = 2;
        while (true) {
            $statement = $this->pdo->prepare('SELECT COUNT(*) FROM books WHERE slug = :slug');
            $statement->execute(['slug' => $candidate]);
            if ((int) $statement->fetchColumn() === 0) {
                return $candidate;
            }
            $candidate = $slug . '-' . $suffix++;
        }
    }
}
