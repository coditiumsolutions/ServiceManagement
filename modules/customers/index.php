<?php
/**
 * Customers — list with search, city and status filters.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/service_ops.php';
require_once __DIR__ . '/../../includes/customer_ops.php';
require_login();

$activeMenu   = 'customers';
$pageTitle    = 'Customers';
$pageSubtitle = 'Manage customer profiles and contact details.';

$pdo          = db();
$search       = get_string('q', 100);
$cityFilter   = get_string('city', 100);
$statusFilter = get_string('status', 20);

if ($statusFilter !== '' && !in_array($statusFilter, ['active', 'inactive'], true)) {
    $statusFilter = '';
}

if (is_post_request()) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Invalid security token. Please try again.');
        redirect('modules/customers/index.php');
    }

    $action = post_string('action', 30);
    $id     = post_int('customer_id');
    $target = $id > 0 ? fetch_customer($pdo, $id) : null;

    if ($target === null) {
        flash('danger', 'Customer not found.');
        redirect('modules/customers/index.php');
    }

    try {
        if ($action === 'deactivate') {
            $pdo->prepare('UPDATE Customers SET IsActive = 0 WHERE uid = ?')->execute([$id]);
            regenerate_csrf_token();
            flash('success', 'Customer deactivated.');
            redirect('modules/customers/index.php');
        }
        if ($action === 'activate') {
            $pdo->prepare('UPDATE Customers SET IsActive = 1 WHERE uid = ?')->execute([$id]);
            regenerate_csrf_token();
            flash('success', 'Customer activated.');
            redirect('modules/customers/index.php');
        }
        if ($action === 'delete') {
            if ((int) $target['IsActive'] === 1) {
                flash('warning', 'Deactivate the customer before deleting.');
                redirect('modules/customers/index.php');
            }
            $pdo->prepare('DELETE FROM Customers WHERE uid = ? AND IsActive = 0')->execute([$id]);
            regenerate_csrf_token();
            flash('success', 'Customer deleted.');
            redirect('modules/customers/index.php');
        }
        flash('warning', 'Unknown action.');
        redirect('modules/customers/index.php');
    } catch (PDOException $exception) {
        error_log('[ServiceManagement] customer action failed: ' . $exception->getMessage());
        if ($exception->getCode() === '23000') {
            flash('danger', 'Cannot delete this customer because related records exist. Keep them inactive instead.');
        } else {
            flash('danger', 'Could not update the customer.');
        }
        redirect('modules/customers/index.php');
    }
}

$where  = ['1=1'];
$params = [];

if ($search !== '') {
    $where[] = '(c.FullName LIKE ? OR c.CustomerCode LIKE ? OR c.MobileNo LIKE ?
                 OR c.AlternateMobileNo LIKE ? OR c.Email LIKE ? OR c.CNIC LIKE ?
                 OR c.Area LIKE ? OR c.Address LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
}
if ($cityFilter !== '') {
    $where[]  = 'c.City = ?';
    $params[] = $cityFilter;
}
if ($statusFilter === 'active') {
    $where[] = 'c.IsActive = 1';
} elseif ($statusFilter === 'inactive') {
    $where[] = 'c.IsActive = 0';
}

$sql = 'SELECT c.uid, c.CustomerCode, c.FullName, c.MobileNo, c.Email, c.Area, c.City, c.IsActive,
               c.created_at
          FROM Customers c
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY c.FullName ASC
         LIMIT 300';

$rows = [];
try {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $rows = $statement->fetchAll();
} catch (PDOException $exception) {
    error_log('[ServiceManagement] customers list failed: ' . $exception->getMessage());
    flash('danger', 'Unable to load customers right now.');
}

$cities = [];
try {
    $cities = $pdo->query(
        "SELECT DISTINCT City
           FROM Customers
          WHERE City IS NOT NULL AND City <> ''
          ORDER BY City"
    )->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $exception) {
    error_log('[ServiceManagement] customer cities failed: ' . $exception->getMessage());
}

require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
    <form method="get" class="row g-2 align-items-end flex-grow-1">
        <div class="col-md-4">
            <label class="form-label mb-1" for="q">Search</label>
            <input type="text" class="form-control" id="q" name="q" value="<?= e($search) ?>"
                   placeholder="Name, code, mobile, email, area">
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1" for="city">City</label>
            <select class="form-select" id="city" name="city">
                <option value="">All</option>
                <?php foreach ($cities as $city): ?>
                    <option value="<?= e((string) $city) ?>" <?= $cityFilter === (string) $city ? 'selected' : '' ?>>
                        <?= e((string) $city) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <option value="">All</option>
                <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?= e(url('modules/customers/index.php')) ?>" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>
    <div>
        <a href="<?= e(url('modules/customers/create.php')) ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Add customer
        </a>
    </div>
</div>

<?php if ($rows !== []): ?>
    <div class="mb-2 text-muted small">
        Showing <?= count($rows) ?> customer<?= count($rows) === 1 ? '' : 's' ?>
    </div>
<?php endif; ?>

<div class="app-card card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th>Code</th>
                    <th>Customer</th>
                    <th>Mobile</th>
                    <th>City / Area</th>
                    <th>Status</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No customers found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php $isActive = (int) $row['IsActive'] === 1; ?>
                        <tr>
                            <td class="text-nowrap"><?= e((string) $row['CustomerCode']) ?></td>
                            <td>
                                <div><?= e((string) $row['FullName']) ?></div>
                                <?php if (!empty($row['Email'])): ?>
                                    <div class="small text-muted"><?= e((string) $row['Email']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?= e((string) $row['MobileNo']) ?></td>
                            <td>
                                <?= e((string) ($row['City'] ?: '—')) ?>
                                <?php if (!empty($row['Area'])): ?>
                                    <div class="small text-muted"><?= e((string) $row['Area']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="badge badge-soft-success">Active</span>
                                <?php else: ?>
                                    <span class="badge badge-soft-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a class="theme-link-btn" href="<?= e(url('modules/customers/view.php?id=' . (int) $row['uid'])) ?>">View</a>
                                <a class="theme-link-btn ms-2" href="<?= e(url('modules/customers/edit.php?id=' . (int) $row['uid'])) ?>">Edit</a>
                                <?php if ($isActive): ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Deactivate this customer?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="deactivate">
                                        <input type="hidden" name="customer_id" value="<?= (int) $row['uid'] ?>">
                                        <button type="submit" class="btn btn-link btn-sm text-warning p-0 ms-2">Deactivate</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="activate">
                                        <input type="hidden" name="customer_id" value="<?= (int) $row['uid'] ?>">
                                        <button type="submit" class="btn btn-link btn-sm text-success p-0 ms-2">Activate</button>
                                    </form>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Permanently delete this inactive customer?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="customer_id" value="<?= (int) $row['uid'] ?>">
                                        <button type="submit" class="btn btn-link btn-sm text-danger p-0 ms-2">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
