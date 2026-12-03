<?php
/**
 * Customer detail — profile, requests and payments.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/service_ops.php';
require_once __DIR__ . '/../../includes/customer_ops.php';
require_login();

$pdo = db();
$id  = get_int('id');
if ($id <= 0) {
    flash('danger', 'Invalid customer.');
    redirect('modules/customers/index.php');
}

$customer = fetch_customer($pdo, $id);
if ($customer === null) {
    flash('danger', 'Customer not found.');
    redirect('modules/customers/index.php');
}

if (is_post_request()) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Invalid security token. Please try again.');
        redirect('modules/customers/view.php?id=' . $id);
    }

    $action = post_string('action', 30);
    try {
        if ($action === 'deactivate') {
            $pdo->prepare('UPDATE Customers SET IsActive = 0 WHERE uid = ?')->execute([$id]);
            regenerate_csrf_token();
            flash('success', 'Customer deactivated.');
            redirect('modules/customers/view.php?id=' . $id);
        }
        if ($action === 'activate') {
            $pdo->prepare('UPDATE Customers SET IsActive = 1 WHERE uid = ?')->execute([$id]);
            regenerate_csrf_token();
            flash('success', 'Customer activated.');
            redirect('modules/customers/view.php?id=' . $id);
        }
        if ($action === 'delete') {
            if ((int) $customer['IsActive'] === 1) {
                flash('warning', 'Deactivate the customer before deleting.');
                redirect('modules/customers/view.php?id=' . $id);
            }
            $pdo->prepare('DELETE FROM Customers WHERE uid = ? AND IsActive = 0')->execute([$id]);
            regenerate_csrf_token();
            flash('success', 'Customer deleted.');
            redirect('modules/customers/index.php');
        }
    } catch (PDOException $exception) {
        error_log('[ServiceManagement] customer view action failed: ' . $exception->getMessage());
        if ($exception->getCode() === '23000') {
            flash('danger', 'Cannot delete this customer because related records exist.');
        } else {
            flash('danger', 'Could not update the customer.');
        }
        redirect('modules/customers/view.php?id=' . $id);
    }
}

$customer = fetch_customer($pdo, $id);
if ($customer === null) {
    flash('danger', 'Customer not found.');
    redirect('modules/customers/index.php');
}

$activeMenu   = 'customers';
$pageTitle    = (string) $customer['FullName'];
$pageSubtitle = 'Customer detail — ' . (string) $customer['CustomerCode'];

$summary = ['requests' => 0, 'payments' => 0.0, 'open_balance' => 0.0];
$requests = [];
$payments = [];
try {
    $summary = customer_activity_summary($pdo, $id);
    $requests = customer_service_requests($pdo, $id);
    $payments = customer_payments_history($pdo, $id);
} catch (PDOException $exception) {
    error_log('[ServiceManagement] customer history failed: ' . $exception->getMessage());
}

$isActive = (int) $customer['IsActive'] === 1;

require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('modules/customers/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back
        </a>
        <a href="<?= e(url('modules/customers/edit.php?id=' . $id)) ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-pencil me-1"></i>Edit
        </a>
        <a href="<?= e(url('modules/service_requests/create.php?customer_id=' . $id)) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>New request
        </a>
        <a href="<?= e(url('modules/payments/create.php?customer_id=' . $id)) ?>" class="theme-link-btn btn-sm">
            Record payment
        </a>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <?php if ($isActive): ?>
            <span class="badge badge-soft-success">Active</span>
            <form method="post" onsubmit="return confirm('Deactivate this customer?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="deactivate">
                <button type="submit" class="btn btn-outline-warning btn-sm">Deactivate</button>
            </form>
        <?php else: ?>
            <span class="badge badge-soft-secondary">Inactive</span>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="activate">
                <button type="submit" class="btn btn-outline-success btn-sm">Activate</button>
            </form>
            <form method="post" onsubmit="return confirm('Permanently delete this inactive customer?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="app-card card h-100">
            <div class="card-body">
                <div class="text-muted small">Service requests</div>
                <div class="fs-4 fw-semibold"><?= e(format_number($summary['requests'])) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="app-card card h-100">
            <div class="card-body">
                <div class="text-muted small">Payments received</div>
                <div class="fs-4 fw-semibold"><?= e(format_money($summary['payments'])) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="app-card card h-100">
            <div class="card-body">
                <div class="text-muted small">Open balance (approx.)</div>
                <div class="fs-4 fw-semibold <?= $summary['open_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                    <?= e(format_money($summary['open_balance'])) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="app-card card">
            <div class="card-header"><strong>Profile</strong></div>
            <div class="card-body detail-rows">
                <div class="detail-row">
                    <div class="text-muted small">Customer code</div>
                    <div class="fw-semibold"><?= e((string) $customer['CustomerCode']) ?></div>
                </div>
                <div class="detail-row">
                    <div class="text-muted small">Full name</div>
                    <div><?= e((string) $customer['FullName']) ?></div>
                </div>
                <div class="detail-row">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="text-muted small">Mobile</div>
                            <div><?= e((string) $customer['MobileNo']) ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted small">Alternate mobile</div>
                            <div><?= e((string) ($customer['AlternateMobileNo'] ?: '—')) ?></div>
                        </div>
                    </div>
                </div>
                <div class="detail-row">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="text-muted small">Email</div>
                            <div><?= e((string) ($customer['Email'] ?: '—')) ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted small">CNIC</div>
                            <div><?= e((string) ($customer['CNIC'] ?: '—')) ?></div>
                        </div>
                    </div>
                </div>
                <div class="detail-row">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="text-muted small">City</div>
                            <div><?= e((string) ($customer['City'] ?: '—')) ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted small">Area</div>
                            <div><?= e((string) ($customer['Area'] ?: '—')) ?></div>
                        </div>
                    </div>
                </div>
                <div class="detail-row">
                    <div class="text-muted small">Address</div>
                    <div><?= e((string) ($customer['Address'] ?: '—')) ?></div>
                </div>
                <div class="detail-row">
                    <div class="text-muted small">Notes</div>
                    <div><?= e((string) ($customer['Notes'] ?: '—')) ?></div>
                </div>
                <div class="detail-row">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="text-muted small">Created</div>
                            <div><?= e(format_datetime((string) $customer['created_at'])) ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted small">Updated</div>
                            <div><?= e(format_datetime((string) $customer['updated_at'])) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="app-card card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Service requests</strong>
                <a class="theme-link-btn" href="<?= e(url('modules/service_requests/create.php?customer_id=' . $id)) ?>">Add</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead class="table-light">
                        <tr>
                            <th>Request</th>
                            <th>Service</th>
                            <th>Status</th>
                            <th class="text-end">Amount</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if ($requests === []): ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">No service requests yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e((string) $request['RequestNo']) ?></div>
                                        <div class="small text-muted"><?= e(format_datetime((string) $request['RequestDateTime'])) ?></div>
                                    </td>
                                    <td><?= e((string) $request['ServiceName']) ?></td>
                                    <td><?= status_badge((string) $request['RequestStatus']) ?></td>
                                    <td class="text-end text-nowrap"><?= e(format_money($request['FinalAmount'])) ?></td>
                                    <td class="text-end">
                                        <a class="theme-link-btn" href="<?= e(url('modules/service_requests/view.php?id=' . (int) $request['uid'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="app-card card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Payments</strong>
                <a class="theme-link-btn" href="<?= e(url('modules/payments/create.php?customer_id=' . $id)) ?>">Add</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead class="table-light">
                        <tr>
                            <th>Receipt</th>
                            <th>Date</th>
                            <th>Type</th>
                            <th class="text-end">Amount</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if ($payments === []): ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">No payments recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e((string) $payment['ReceiptNo']) ?></div>
                                        <?php if (!empty($payment['RequestNo'])): ?>
                                            <div class="small text-muted"><?= e((string) $payment['RequestNo']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap"><?= e(format_datetime((string) $payment['PaymentDateTime'])) ?></td>
                                    <td><?= e((string) $payment['PaymentType']) ?></td>
                                    <td class="text-end text-nowrap <?= (string) $payment['PaymentType'] === 'Refund' ? 'text-danger' : '' ?>">
                                        <?= (string) $payment['PaymentType'] === 'Refund' ? '-' : '' ?><?= e(format_money($payment['Amount'])) ?>
                                    </td>
                                    <td class="text-end">
                                        <a class="theme-link-btn" href="<?= e(url('modules/payments/view.php?id=' . (int) $payment['uid'])) ?>">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
