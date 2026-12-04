<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
vrStartSession();
require_once __DIR__.'/includes/enquiry_store.php';
if (empty($_SESSION['user_id']) || (int) $_SESSION['user_id'] < 1) {
    header('Location: login.php');
    exit;
}
require __DIR__ . '/includes/db.php';
$accountStmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = ? AND is_active = 1 LIMIT 1');
$accountStmt->execute([(int) $_SESSION['user_id'], 'customer']);
if (!$accountStmt->fetch()) {
    http_response_code(403);
    exit('Customer account access required.');
}
if(vrEnquiriesCloud()) { $enquiries=vrEnquiryList((int)$_SESSION['user_id']); } else {
$stmt = $pdo->prepare('SELECT id, subject, message, status, admin_reply, replied_at, created_at FROM contact_enquiries WHERE user_id = ? ORDER BY id DESC');
$stmt->execute([(int) $_SESSION['user_id']]);
$enquiries = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function enquiryEsc($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$pageTitle = 'My Enquiries | VR Pathlabs';
?>
<!DOCTYPE html>
<html lang="en">
<?php include __DIR__ . '/includes/head.php'; ?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main class="contactpage" style="min-height:65vh;">
    <h1 class="welcome">My Enquiries</h1>
    <p class="contactintro">Track your enquiries and read replies from VR Pathlabs.</p>
    <div class="contactlayout" style="display:block;max-width:1000px;margin:20px auto;">
        <?php if (!$enquiries): ?>
            <section class="contactenquiry">
                <p>You haven't submitted any enquiries while logged in yet.</p>
                <a class="booktest" href="contact.php">Send an Enquiry</a>
            </section>
        <?php else: ?>
            <?php foreach ($enquiries as $e): ?>
                <section class="contactenquiry" style="margin-bottom:20px;">
                    <h2><?= enquiryEsc($e['subject']) ?></h2>
                    <p><strong>Submitted:</strong> <?= enquiryEsc($e['created_at']) ?></p>
                    <p><strong>Status:</strong> <?= enquiryEsc(ucwords(str_replace('_', ' ', $e['status']))) ?></p>
                    <h3>Your Message</h3>
                    <p style="white-space:pre-wrap;overflow-wrap:anywhere;"><?= enquiryEsc($e['message']) ?></p>
                    <h3>Admin Reply</h3>
                    <?php if ($e['admin_reply'] !== null && $e['admin_reply'] !== ''): ?>
                        <p style="white-space:pre-wrap;overflow-wrap:anywhere;"><?= enquiryEsc($e['admin_reply']) ?></p>
                        <?php if ($e['replied_at']): ?><small>Replied: <?= enquiryEsc($e['replied_at']) ?></small><?php endif; ?>
                    <?php else: ?>
                        <p>No reply yet. Please check back later.</p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
