<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
if ($id < 1) {
    http_response_code(404);
    exit('Booking not found');
}

$stmt = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
$stmt->execute([$id]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$r) {
    http_response_code(404);
    exit('Booking not found');
}

$statuses = ['pending', 'confirmed', 'completed', 'cancelled'];

if (is_post()) {
    check_token();
    $status = field('status');
    if (!in_array($status, $statuses, true)) {
        http_response_code(422);
        exit('Invalid booking status');
    }

    // Payment status is intentionally never accepted from this form.
    // It must be changed only by a future verified payment workflow.
    if ($status !== (string)$r['status']) {
        $update = $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?');
        $update->execute([$status, $id]);
        audit((int)$admin['id'], 'booking_status_updated', 'booking', $id);
    }
    flash('Booking status saved. Payment status was not changed.');
    go('booking-details.php?id=' . $id);
}

$pageTitle = 'Booking details';
require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <h2><?= esc($r['booking_reference']) ?></h2>
    <div class="details">
        <?php foreach ([
            'full_name' => 'Customer',
            'phone' => 'Phone',
            'test_type' => 'Test type',
            'test_name' => 'Test',
            'patient_count' => 'Patients',
            'collection_type' => 'Collection',
            'preferred_date' => 'Date',
            'preferred_time' => 'Time',
            'address' => 'Address',
            'additional_message' => 'Notes',
            'payment_reference' => 'Payment reference'
        ] as $key => $label): ?>
            <div><small><?= esc($label) ?></small><p><?= esc((string)($r[$key] ?? '')) ?></p></div>
        <?php endforeach; ?>
        <div><small>Payment status (read-only)</small><p><?= esc(ucfirst((string)$r['payment_status'])) ?></p></div>
    </div>
    <h2>Update booking status</h2>
    <p>Payment status cannot be changed here until verified payment processing is implemented.</p>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <label>Booking status
            <select name="status">
                <?php foreach ($statuses as $v): ?>
                    <option value="<?= esc($v) ?>" <?= $r['status'] === $v ? 'selected' : '' ?>><?= esc(ucfirst($v)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Save changes</button>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
