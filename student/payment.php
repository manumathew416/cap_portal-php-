<?php
require_once __DIR__ . '/../includes/auth_check.php';
$auth = require_student();
$student = $auth['student'];
$studentId = (int)$student['id'];
$pdo = getDB();
$settings = get_settings();

$appStmt = $pdo->prepare('SELECT * FROM applications WHERE student_id = ? LIMIT 1');
$appStmt->execute([$studentId]);
$app = $appStmt->fetch();
$appId = (int)$app['id'];

$fee = get_application_fee($student['category'], $settings);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if ($app['payment_status'] === 'paid') {
        set_flash('info', 'Application fee has already been paid.');
        redirect('student/payment.php');
    }

    $method = clean_input($_POST['payment_method'] ?? 'Simulated UPI');
    if (!in_array($method, ['Simulated UPI', 'Simulated Card', 'Simulated NetBanking'], true)) {
        $method = 'Simulated UPI';
    }
    $outcome = clean_input($_POST['simulate_outcome'] ?? 'success');
    $txnRef = generate_txn_ref();

    try {
        $pdo->beginTransaction();

        if ($outcome === 'success') {
            $pdo->prepare(
                "INSERT INTO payments (application_id, student_id, transaction_ref, amount, fee_category, payment_method, status, is_simulated, remarks, paid_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'success', 1, 'Simulated development transaction — no real money charged.', NOW())"
            )->execute([$appId, $studentId, $txnRef, $fee['amount'], $fee['fee_category'], $method]);

            $pdo->prepare("UPDATE applications SET payment_status = 'paid' WHERE id = ?")->execute([$appId]);

            create_notification(
                (int)$auth['id'],
                'student',
                'Simulated Payment Confirmed',
                "Your simulated application fee payment of " . format_currency($fee['amount']) . " (Ref: {$txnRef}) has been recorded successfully. You may now complete final application submission.",
                'success',
                false,
                null
            );

            $pdo->commit();
            set_flash('success', "Simulated payment successful! Transaction Reference: {$txnRef}");
        } else {
            $pdo->prepare(
                "INSERT INTO payments (application_id, student_id, transaction_ref, amount, fee_category, payment_method, status, is_simulated, remarks)
                 VALUES (?, ?, ?, ?, ?, ?, 'failed', 1, 'Simulated failure test — retry payment.')"
            )->execute([$appId, $studentId, $txnRef, $fee['amount'], $fee['fee_category'], $method]);
            $pdo->commit();
            set_flash('danger', "Simulated payment failed (Ref: {$txnRef}). Please retry.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[CAP Payment Error] ' . $e->getMessage());
        set_flash('danger', 'Payment processing failed. Please try again.');
    }
    redirect('student/payment.php');
}

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE application_id = ? ORDER BY created_at DESC');
$payStmt->execute([$appId]);
$payments = $payStmt->fetchAll();

$latestSuccess = null;
foreach ($payments as $p) {
    if ($p['status'] === 'success') {
        $latestSuccess = $p;
        break;
    }
}

$pageTitle = 'Application Fee Payment';
$activeNav = 'payment';
include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-warning small shadow-sm no-print">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <strong>Development Mode — Simulated Payment Gateway:</strong>
    No real banking transaction or money transfer occurs on this page. Payments recorded here are strictly simulated for testing and demonstration of the MG University CAP workflow.
</div>

<?php if ($latestSuccess): ?>
    <div class="print-sheet mb-4">
        <div class="print-header d-flex justify-content-between align-items-center">
            <div>
                <h5 class="fw-bold mb-0"><?= e(UNIVERSITY_NAME) ?></h5>
                <div class="small text-muted">CAP Application Fee Receipt <span class="badge bg-warning text-dark ms-1">SIMULATED</span></div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-dark no-print" data-print><i class="bi bi-printer me-1"></i>Print Receipt</button>
        </div>
        <div class="row g-3 small">
            <div class="col-md-4"><span class="text-muted d-block">Transaction Reference</span><code class="fw-bold"><?= e($latestSuccess['transaction_ref']) ?></code></div>
            <div class="col-md-4"><span class="text-muted d-block">Application Number</span><strong><?= e($student['application_number']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Payment Date</span><strong><?= e(format_datetime($latestSuccess['paid_at'])) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Candidate Name</span><strong><?= e($student['full_name']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Fee Category</span><strong><?= e($latestSuccess['fee_category']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Payment Method</span><strong><?= e($latestSuccess['payment_method']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Amount Paid (Simulated)</span><strong class="text-success fs-6"><?= e(format_currency($latestSuccess['amount'])) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Status</span><?= status_badge('success') ?></div>
        </div>
        <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center no-print">
            <span class="small text-muted">Proceed to final submission to lock your application.</span>
            <a href="<?= e(url('student/application.php')) ?>" class="btn btn-primary">Next: Final Submission &rarr;</a>
        </div>
    </div>
<?php else: ?>
    <div class="row justify-content-center mb-4">
        <div class="col-lg-7">
            <div class="cap-card p-4">
                <h5 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-credit-card-2-front-fill me-2"></i>Step 5: Pay Application Fee (Simulated)</h5>
                <div class="bg-light border rounded p-3 mb-4 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted">Candidate Category: <strong><?= e($student['category']) ?></strong></div>
                        <div class="small text-muted">Fee Slab: <strong><?= e($fee['fee_category']) ?></strong></div>
                    </div>
                    <div class="text-end">
                        <div class="small text-muted">Payable Fee</div>
                        <div class="fs-3 fw-bold text-primary"><?= e(format_currency($fee['amount'])) ?></div>
                    </div>
                </div>
                <form method="post" data-loading>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Simulated Payment Method</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach (['Simulated UPI', 'Simulated Card', 'Simulated NetBanking'] as $i => $m): ?>
                                <label class="border rounded px-3 py-2 flex-fill small" style="cursor:pointer">
                                    <input class="form-check-input me-2" type="radio" name="payment_method" value="<?= e($m) ?>" <?= $i === 0 ? 'checked' : '' ?>>
                                    <?= e($m) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Test Outcome (For Demonstration)</label>
                        <select name="simulate_outcome" class="form-select">
                            <option value="success">Simulate Successful Payment</option>
                            <option value="failed">Simulate Failed Payment</option>
                        </select>
                    </div>
                    <div class="d-flex justify-content-between">
                        <a href="<?= e(url('student/documents.php')) ?>" class="btn btn-outline-secondary">&larr; Back</a>
                        <button type="submit" class="btn btn-success px-4"><i class="bi bi-shield-lock me-2"></i>Proceed Simulated Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($payments)): ?>
    <div class="cap-card no-print">
        <div class="card-header">Transaction History</div>
        <div class="table-responsive">
            <table class="table table-cap table-sm">
                <thead><tr><th>Transaction Ref</th><th>Method</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><code><?= e($p['transaction_ref']) ?></code></td>
                            <td><?= e($p['payment_method']) ?></td>
                            <td><?= e(format_currency($p['amount'])) ?></td>
                            <td><?= status_badge($p['status']) ?></td>
                            <td class="small"><?= e(format_datetime($p['paid_at'] ?? $p['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
