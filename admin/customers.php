<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';

// Use the customer's profile phone when available. Older accounts may have
// no profile phone, so show the phone from their most recent booking instead.
$rows = page_rows(
    "SELECT
        u.id,
        u.full_name,
        u.email,
        COALESCE(
            NULLIF(TRIM(u.phone), ''),
            (SELECT NULLIF(TRIM(b2.phone), '')
             FROM bookings b2
             WHERE b2.user_id = u.id
               AND NULLIF(TRIM(b2.phone), '') IS NOT NULL
             ORDER BY b2.id DESC
             LIMIT 1)
        ) AS display_phone,
        u.is_active,
        u.created_at,
        (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS booking_count
     FROM users u
     WHERE u.role = 'customer'
     ORDER BY u.id DESC
     LIMIT 200"
);

$pageTitle = 'Customers';
require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Bookings</th>
                    <th>Active</th>
                    <th>Joined</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= esc((string)$r['full_name']) ?></td>
                        <td><?= esc((string)$r['email']) ?></td>
                        <td><?= esc((string)($r['display_phone'] ?? 'Not provided')) ?></td>
                        <td><?= esc((string)$r['booking_count']) ?></td>
                        <td><?= !empty($r['is_active']) ? 'Yes' : 'No' ?></td>
                        <td><?= esc((string)$r['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
