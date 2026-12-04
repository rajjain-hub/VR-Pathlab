<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__).'/includes/enquiry_store.php';
$allowed = ['new', 'in_progress', 'resolved'];
if (is_post()) {
    check_token();
    $id = vrEnquiriesCloud() ? (string)($_POST['id']??'') : (int)($_POST['id']??0);
    $status = field('status');
    $reply = field('admin_reply');
    if ((vrEnquiriesCloud() ? !preg_match('/^[a-f0-9]{32}$/D',(string)$id) : $id < 1) || !in_array($status, $allowed, true) || mb_strlen($reply) > 5000) {
        http_response_code(422);
        exit('Invalid enquiry status or reply.');
    }
    if(vrEnquiriesCloud()) { vrEnquiryReply((string)$id,$status,$reply,(int)$admin['id']); } else {
    $stmt = $pdo->prepare('UPDATE contact_enquiries SET status = ?, admin_reply = ?, replied_at = CASE WHEN ? <> "" THEN NOW() ELSE NULL END WHERE id = ?');
    $stmt->execute([$status, $reply !== '' ? $reply : null, $reply, $id]);
    audit((int) $admin['id'], 'enquiry_updated', 'enquiry', $id);
    }
    flash('Enquiry saved.');
    go('enquiries.php');
}
$rows = vrEnquiriesCloud() ? vrEnquiryList() : page_rows('SELECT * FROM contact_enquiries ORDER BY id DESC LIMIT 200');
$pageTitle = 'Enquiries';
require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <div class="table-wrap">
        <table>
            <thead><tr><th>From</th><th>Enquiry</th><th>Date</th><th>Status and admin reply</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= esc($r['full_name']) ?><small><?= esc($r['email']) ?></small></td>
                    <td><strong><?= esc($r['subject']) ?></strong><p class="message"><?= nl2br(esc($r['message'])) ?></p></td>
                    <td><?= esc($r['created_at']) ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
                            <input type="hidden" name="id" value="<?= esc((string)$r['id']) ?>">
                            <label>Status
                                <select name="status">
                                    <?php foreach ($allowed as $v): ?>
                                        <option value="<?= esc($v) ?>" <?= $r['status'] === $v ? 'selected' : '' ?>><?= esc(ucwords(str_replace('_', ' ', $v))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>Reply to customer
                                <textarea name="admin_reply" rows="4" maxlength="5000" placeholder="Write your reply here..." style="display:block;width:100%;min-width:230px;max-width:420px;box-sizing:border-box;"><?= esc($r['admin_reply'] ?? '') ?></textarea>
                            </label>
                            <?php if (!empty($r['replied_at'])): ?><small>Last replied: <?= esc($r['replied_at']) ?></small><?php endif; ?>
                            <button type="submit">Save Status &amp; Reply</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
