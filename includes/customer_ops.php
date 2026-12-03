<?php
/**
 * Shared helpers for Customers module.
 */
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * @return array<string, mixed>|null
 */
function fetch_customer(PDO $pdo, int $id): ?array
{
    $statement = $pdo->prepare(
        'SELECT uid, CustomerCode, FullName, MobileNo, AlternateMobileNo, Email, CNIC,
                Address, Area, City, Notes, IsActive, created_at, updated_at
           FROM Customers
          WHERE uid = ?'
    );
    $statement->execute([$id]);
    $row = $statement->fetch();
    return $row === false ? null : $row;
}

/**
 * Recent service requests for a customer.
 *
 * @return array<int, array<string, mixed>>
 */
function customer_service_requests(PDO $pdo, int $customerId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    $statement = $pdo->prepare(
        'SELECT sr.uid, sr.RequestNo, sr.RequestDateTime, sr.RequestStatus, sr.FinalAmount,
                sr.Priority, st.ServiceName
           FROM ServiceRequests sr
           INNER JOIN ServiceTypes st ON st.uid = sr.ServiceTypeId
          WHERE sr.CustomerId = ?
          ORDER BY sr.RequestDateTime DESC
          LIMIT ' . $limit
    );
    $statement->execute([$customerId]);
    return $statement->fetchAll();
}

/**
 * Recent payments for a customer.
 *
 * @return array<int, array<string, mixed>>
 */
function customer_payments_history(PDO $pdo, int $customerId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    $statement = $pdo->prepare(
        'SELECT cp.uid, cp.ReceiptNo, cp.PaymentDateTime, cp.Amount, cp.PaymentType,
                cp.PaymentMethod, sr.RequestNo
           FROM CustomerPayments cp
           LEFT JOIN ServiceRequests sr ON sr.uid = cp.ServiceRequestId
          WHERE cp.CustomerId = ?
          ORDER BY cp.PaymentDateTime DESC
          LIMIT ' . $limit
    );
    $statement->execute([$customerId]);
    return $statement->fetchAll();
}

/**
 * @return array{requests: int, payments: float, open_balance: float}
 */
function customer_activity_summary(PDO $pdo, int $customerId): array
{
    $requests = 0;
    $payments = 0.0;
    $finalTotal = 0.0;

    $statement = $pdo->prepare(
        "SELECT COUNT(*) AS request_count,
                COALESCE(SUM(FinalAmount), 0) AS final_total
           FROM ServiceRequests
          WHERE CustomerId = ?
            AND RequestStatus <> 'Cancelled'"
    );
    $statement->execute([$customerId]);
    $row = $statement->fetch();
    if ($row !== false) {
        $requests = (int) $row['request_count'];
        $finalTotal = (float) $row['final_total'];
    }

    $statement = $pdo->prepare(
        "SELECT COALESCE(SUM(
                    CASE
                        WHEN PaymentType = 'Refund' THEN -Amount
                        ELSE Amount
                    END
                ), 0)
           FROM CustomerPayments
          WHERE CustomerId = ?"
    );
    $statement->execute([$customerId]);
    $payments = (float) $statement->fetchColumn();

    return [
        'requests'     => $requests,
        'payments'     => $payments,
        'open_balance' => round($finalTotal - $payments, 2),
    ];
}

/**
 * True when another customer already uses this mobile number.
 */
function customer_mobile_exists(PDO $pdo, string $mobileNo, ?int $excludeId = null): bool
{
    if ($excludeId !== null && $excludeId > 0) {
        $statement = $pdo->prepare(
            'SELECT uid FROM Customers WHERE MobileNo = ? AND uid <> ? LIMIT 1'
        );
        $statement->execute([$mobileNo, $excludeId]);
    } else {
        $statement = $pdo->prepare(
            'SELECT uid FROM Customers WHERE MobileNo = ? LIMIT 1'
        );
        $statement->execute([$mobileNo]);
    }

    return (bool) $statement->fetchColumn();
}
