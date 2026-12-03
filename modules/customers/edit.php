<?php
/**
 * Edit a customer.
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

$activeMenu   = 'customers';
$pageTitle    = 'Edit Customer';
$pageSubtitle = 'Update ' . (string) $customer['CustomerCode'] . '.';

$form = [
    'FullName'          => (string) $customer['FullName'],
    'MobileNo'          => (string) $customer['MobileNo'],
    'AlternateMobileNo' => (string) ($customer['AlternateMobileNo'] ?? ''),
    'Email'             => (string) ($customer['Email'] ?? ''),
    'CNIC'              => (string) ($customer['CNIC'] ?? ''),
    'Address'           => (string) ($customer['Address'] ?? ''),
    'Area'              => (string) ($customer['Area'] ?? ''),
    'City'              => (string) ($customer['City'] ?? ''),
    'Notes'             => (string) ($customer['Notes'] ?? ''),
    'IsActive'          => (int) $customer['IsActive'] === 1 ? '1' : '0',
];
$errors = [];

if (is_post_request()) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Invalid security token. Please try again.');
        redirect('modules/customers/edit.php?id=' . $id);
    }

    $form['FullName']          = post_string('FullName', 150);
    $form['MobileNo']          = post_string('MobileNo', 20);
    $form['AlternateMobileNo'] = post_string('AlternateMobileNo', 20);
    $form['Email']             = post_string('Email', 150);
    $form['CNIC']              = post_string('CNIC', 20);
    $form['Address']           = post_string('Address', 500);
    $form['Area']              = post_string('Area', 100);
    $form['City']              = post_string('City', 100);
    $form['Notes']             = post_string('Notes', 1000);
    $form['IsActive']          = post_string('IsActive', 5) === '1' ? '1' : '0';

    if (trim($form['FullName']) === '') {
        $errors[] = 'Full name is required.';
    }
    if (trim($form['MobileNo']) === '') {
        $errors[] = 'Mobile number is required.';
    }
    if ($form['Email'] !== '' && filter_var($form['Email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Email address is not valid.';
    }

    if ($errors === []) {
        try {
            if (customer_mobile_exists($pdo, $form['MobileNo'], $id)) {
                $errors[] = 'Another customer already uses this mobile number.';
            }
        } catch (PDOException $exception) {
            error_log('[ServiceManagement] customer mobile check failed: ' . $exception->getMessage());
            $errors[] = 'Could not validate mobile number.';
        }
    }

    if ($errors === []) {
        try {
            $update = $pdo->prepare(
                'UPDATE Customers
                    SET FullName = ?, MobileNo = ?, AlternateMobileNo = ?, Email = ?, CNIC = ?,
                        Address = ?, Area = ?, City = ?, Notes = ?, IsActive = ?
                  WHERE uid = ?'
            );
            $update->execute([
                trim($form['FullName']),
                trim($form['MobileNo']),
                $form['AlternateMobileNo'] !== '' ? $form['AlternateMobileNo'] : null,
                $form['Email'] !== '' ? $form['Email'] : null,
                $form['CNIC'] !== '' ? $form['CNIC'] : null,
                $form['Address'] !== '' ? $form['Address'] : null,
                $form['Area'] !== '' ? $form['Area'] : null,
                $form['City'] !== '' ? $form['City'] : null,
                $form['Notes'] !== '' ? $form['Notes'] : null,
                (int) $form['IsActive'],
                $id,
            ]);
            regenerate_csrf_token();
            flash('success', 'Customer updated.');
            redirect('modules/customers/view.php?id=' . $id);
        } catch (PDOException $exception) {
            error_log('[ServiceManagement] customer update failed: ' . $exception->getMessage());
            $errors[] = 'Could not update the customer. Please try again.';
        }
    }
}

require __DIR__ . '/../../includes/header.php';
?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" class="app-card card" autocomplete="off">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Edit <?= e((string) $customer['CustomerCode']) ?></strong>
        <a href="<?= e(url('modules/customers/view.php?id=' . $id)) ?>" class="btn btn-sm btn-outline-secondary">Cancel</a>
    </div>
    <div class="card-body form-grid-blue">
        <?= csrf_field() ?>
        <div class="form-row-blue">
            <div class="form-field span-2">
                <label class="form-label" for="FullName">Full name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="FullName" name="FullName"
                       value="<?= e($form['FullName']) ?>" maxlength="150" required>
            </div>
            <div class="form-field">
                <label class="form-label" for="MobileNo">Mobile no <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="MobileNo" name="MobileNo"
                       value="<?= e($form['MobileNo']) ?>" maxlength="20" required>
            </div>
            <div class="form-field">
                <label class="form-label" for="AlternateMobileNo">Alternate mobile</label>
                <input type="text" class="form-control" id="AlternateMobileNo" name="AlternateMobileNo"
                       value="<?= e($form['AlternateMobileNo']) ?>" maxlength="20">
            </div>
        </div>
        <div class="form-row-blue">
            <div class="form-field">
                <label class="form-label" for="Email">Email</label>
                <input type="email" class="form-control" id="Email" name="Email"
                       value="<?= e($form['Email']) ?>" maxlength="150">
            </div>
            <div class="form-field">
                <label class="form-label" for="CNIC">CNIC</label>
                <input type="text" class="form-control" id="CNIC" name="CNIC"
                       value="<?= e($form['CNIC']) ?>" maxlength="20">
            </div>
            <div class="form-field">
                <label class="form-label" for="City">City</label>
                <input type="text" class="form-control" id="City" name="City"
                       value="<?= e($form['City']) ?>" maxlength="100">
            </div>
            <div class="form-field">
                <label class="form-label" for="Area">Area</label>
                <input type="text" class="form-control" id="Area" name="Area"
                       value="<?= e($form['Area']) ?>" maxlength="100">
            </div>
        </div>
        <div class="form-row-blue">
            <div class="form-field span-3">
                <label class="form-label" for="Address">Address</label>
                <input type="text" class="form-control" id="Address" name="Address"
                       value="<?= e($form['Address']) ?>" maxlength="500">
            </div>
            <div class="form-field">
                <label class="form-label" for="IsActive">Status</label>
                <select class="form-select" id="IsActive" name="IsActive">
                    <option value="1" <?= $form['IsActive'] === '1' ? 'selected' : '' ?>>Active</option>
                    <option value="0" <?= $form['IsActive'] === '0' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
        </div>
        <div class="form-row-blue">
            <div class="form-field span-4">
                <label class="form-label" for="Notes">Notes</label>
                <textarea class="form-control" id="Notes" name="Notes" rows="3" maxlength="1000"><?= e($form['Notes']) ?></textarea>
            </div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a href="<?= e(url('modules/customers/view.php?id=' . $id)) ?>" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2-circle me-1"></i>Save changes
        </button>
    </div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
