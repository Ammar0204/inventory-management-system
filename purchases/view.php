<?php
/**
 * Purchase Management — View Purchase Details, Receive Stock (Once-Only Guard), or Cancel
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$id = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('purchases/view.php?id=' . $id);
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'receive') {
        try {
            $pdo->beginTransaction();

            // Row lock purchase to strictly prevent receiving the same purchase more than once
            $poStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? FOR UPDATE');
            $poStmt->execute([$id]);
            $po = $poStmt->fetch();

            if (!$po) {
                throw new RuntimeException('Purchase order not found.');
            }
            if ($po['status'] === 'received') {
                throw new RuntimeException('This purchase order has already been received. Duplicate stock receipt is prevented.');
            }
            if ($po['status'] !== 'pending') {
                throw new RuntimeException('Only pending purchase orders can be marked as received.');
            }

            $itemStmt = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id = ? ORDER BY product_id ASC');
            $itemStmt->execute([$id]);
            $poItems = $itemStmt->fetchAll();

            if (empty($poItems)) {
                throw new RuntimeException('Purchase order has no items to receive.');
            }

            $userId = (int) current_user()['id'];
            $upd = $pdo->prepare("UPDATE purchases SET status = 'received', received_by = ?, received_at = NOW() WHERE id = ? AND status = 'pending'");
            $upd->execute([$userId, $id]);

            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('Purchase status changed concurrently. Please reload.');
            }

            foreach ($poItems as $it) {
                record_stock_movement($pdo, (int) $it['product_id'], 'purchase', (int) $it['quantity'], [
                    'unit_price'       => (float) $it['unit_cost'],
                    'supplier_id'      => (int) $po['supplier_id'],
                    'reason'           => 'Purchase received',
                    'reference_number' => $po['reference_number'],
                    'notes'            => 'Received from purchase order #' . $po['id'],
                    'transaction_date' => date('Y-m-d H:i:s'),
                    'user_id'          => $userId,
                ]);
            }

            log_activity($pdo, 'receive_purchase', 'purchases', "Received purchase order {$po['reference_number']} and increased stock for " . count($poItems) . ' item(s).');
            $pdo->commit();

            set_flash('success', "Purchase {$po['reference_number']} marked as Received. Inventory stock has been updated.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('purchases/view.php?id=' . $id);
    }

    if ($action === 'cancel') {
        require_admin('purchases/view.php?id=' . $id);
        try {
            $pdo->beginTransaction();
            $poStmt = $pdo->prepare('SELECT id, reference_number, status FROM purchases WHERE id = ? FOR UPDATE');
            $poStmt->execute([$id]);
            $po = $poStmt->fetch();

            if (!$po) {
                throw new RuntimeException('Purchase order not found.');
            }
            if ($po['status'] !== 'pending') {
                throw new RuntimeException('Only pending purchase orders can be cancelled.');
            }

            $pdo->prepare("UPDATE purchases SET status = 'cancelled' WHERE id = ?")->execute([$id]);
            log_activity($pdo, 'cancel_purchase', 'purchases', "Cancelled purchase order {$po['reference_number']}.");
            $pdo->commit();
            set_flash('warning', "Purchase {$po['reference_number']} has been cancelled.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', $e->getMessage());
        }
        redirect('purchases/view.php?id=' . $id);
    }
}

$stmt = $pdo->prepare("
    SELECT pu.*, s.name AS supplier_name, s.company_name, s.phone AS supplier_phone, s.email AS supplier_email,
           u1.full_name AS created_by_name, u2.full_name AS received_by_name
    FROM purchases pu
    JOIN suppliers s ON s.id = pu.supplier_id
    LEFT JOIN users u1 ON u1.id = pu.created_by
    LEFT JOIN users u2 ON u2.id = pu.received_by
    WHERE pu.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$purchase = $stmt->fetch();

if (!$purchase) {
    set_flash('danger', 'Purchase order not found.');
    redirect('purchases/index.php');
}

$itemStmt = $pdo->prepare("
    SELECT pi.*, p.sku, p.name AS product_name, p.quantity AS current_stock
    FROM purchase_items pi
    JOIN products p ON p.id = pi.product_id
    WHERE pi.purchase_id = ?
    ORDER BY pi.id ASC
");
$itemStmt->execute([$id]);
$items = $itemStmt->fetchAll();

$statusBadge = match ($purchase['status']) {
    'received' => 'badge-soft-success',
    'pending'  => 'badge-soft-warning',
    default    => 'badge-soft-danger',
};

$pageTitle = 'Purchase ' . $purchase['reference_number'];
$activePage = 'purchases';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">
            Purchase Order <?= e($purchase['reference_number']) ?>
            <span class="badge <?= $statusBadge ?> text-uppercase ms-2" style="font-size: 0.72rem;"><?= e($purchase['status']) ?></span>
        </h2>
        <p class="text-muted small mb-0">Created <?= e(format_datetime($purchase['created_at'])) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($purchase['status'] === 'pending'): ?>
            <form method="POST" action="<?= e(url('purchases/view.php?id=' . $id)) ?>" id="receivePoForm" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="receive">
                <button type="button"
                        class="btn btn-success btn-sm"
                        data-confirm-form="receivePoForm"
                        data-confirm-title="Confirm Stock Receipt"
                        data-confirm-message="Mark <?= e($purchase['reference_number']) ?> as Received and increase inventory quantities? This can only be done once."
                        data-confirm-btn-class="btn-success"
                        data-confirm-btn-text="Mark as Received">
                    <i class="fa-solid fa-check-double me-1"></i> Mark as Received
                </button>
            </form>
            <?php if (is_admin()): ?>
                <form method="POST" action="<?= e(url('purchases/view.php?id=' . $id)) ?>" id="cancelPoForm" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <button type="button"
                            class="btn btn-outline-danger btn-sm"
                            data-confirm-form="cancelPoForm"
                            data-confirm-title="Cancel Purchase Order"
                            data-confirm-message="Cancel purchase order <?= e($purchase['reference_number']) ?>? Stock will not be affected."
                            data-confirm-btn-text="Cancel Order">
                        <i class="fa-solid fa-ban me-1"></i> Cancel PO
                    </button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <button type="button" class="btn btn-light border btn-sm" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i> Print
        </button>
        <a href="<?= e(url('purchases/index.php')) ?>" class="btn btn-light border btn-sm">Back</a>
    </div>
</div>

<div class="invoice-box">
    <div class="row g-4 mb-4 pb-3 border-bottom">
        <div class="col-md-6">
            <h5 class="fw-bold text-primary-green mb-1"><?= e(APP_NAME) ?></h5>
            <div class="small text-muted">Purchase Order Reference: <strong class="text-dark"><?= e($purchase['reference_number']) ?></strong></div>
            <div class="small text-muted">Purchase Date: <strong class="text-dark"><?= e(format_date($purchase['purchase_date'])) ?></strong></div>
            <div class="small text-muted">Created By: <strong class="text-dark"><?= e($purchase['created_by_name'] ?: 'System') ?></strong></div>
            <?php if ($purchase['status'] === 'received'): ?>
                <div class="small text-success mt-1">
                    <i class="fa-solid fa-circle-check me-1"></i>
                    Received on <?= e(format_datetime($purchase['received_at'])) ?>
                    <?= !empty($purchase['received_by_name']) ? 'by ' . e($purchase['received_by_name']) : '' ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="col-md-6 text-md-end">
            <div class="text-uppercase small fw-bold text-muted mb-1">Supplier</div>
            <div class="fw-bold fs-6"><?= e($purchase['supplier_name']) ?></div>
            <div class="small text-muted"><?= e($purchase['company_name']) ?></div>
            <div class="small text-muted"><?= e($purchase['supplier_phone']) ?> &bull; <?= e($purchase['supplier_email']) ?></div>
        </div>
    </div>

    <div class="table-responsive mb-4">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>#</th>
                    <th>SKU</th>
                    <th>Product</th>
                    <th class="text-end">Ordered Qty</th>
                    <th class="text-end">Unit Cost</th>
                    <th class="text-end">Line Total</th>
                </tr>
            </thead>
            <tbody>
                <?php $totalUnits = 0; foreach ($items as $idx => $it): $totalUnits += (int) $it['quantity']; ?>
                    <tr>
                        <td class="text-muted"><?= $idx + 1 ?></td>
                        <td><code><?= e($it['sku']) ?></code></td>
                        <td>
                            <a href="<?= e(url('products/view.php?id=' . (int) $it['product_id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                <?= e($it['product_name']) ?>
                            </a>
                        </td>
                        <td class="text-end fw-semibold"><?= number_format((int) $it['quantity']) ?></td>
                        <td class="text-end"><?= e(format_currency($it['unit_cost'])) ?></td>
                        <td class="text-end fw-bold"><?= e(format_currency($it['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-light">
                    <td colspan="3" class="text-end fw-semibold">Total Units: <?= number_format($totalUnits) ?></td>
                    <td colspan="2" class="text-end fw-bold">Total Amount:</td>
                    <td class="text-end fw-bold fs-5 text-primary-green"><?= e(format_currency($purchase['total_amount'])) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <?php if (!empty($purchase['notes'])): ?>
        <div class="p-3 bg-light rounded small">
            <strong>Notes:</strong> <?= nl2br(e($purchase['notes'])) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

