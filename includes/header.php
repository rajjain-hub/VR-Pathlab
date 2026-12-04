<?php
require_once __DIR__.'/session.php';
vrStartSession();
require_once __DIR__.'/enquiry_store.php';

$vrBasePath = str_starts_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/vr-pathlabs-prototype/')
    ? '/vr-pathlabs-prototype' : '';
$isLoggedIn = isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
$vrNotifications = [];

if ($isLoggedIn) {
    try {
        require_once __DIR__ . '/db.php';
        $vrCustomer = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer' AND is_active = 1 LIMIT 1");
        $vrCustomer->execute([(int) $_SESSION['user_id']]);
        if ($vrCustomer->fetchColumn()) {
            if(vrEnquiriesCloud()) {
                $enquiryRows=array_values(array_filter(vrEnquiryList((int)$_SESSION['user_id']),static fn($r)=>!empty($r['replied_at'])||$r['status']!=='new'));
                usort($enquiryRows,static fn($a,$b)=>strcmp($b['updated_at'],$a['updated_at']));
                $enquiryRows=array_slice($enquiryRows,0,5);
            } else {
            $vrEnquiries = $pdo->prepare(
                "SELECT id, subject, status, admin_reply, replied_at, updated_at
                 FROM contact_enquiries
                 WHERE user_id = ? AND (replied_at IS NOT NULL OR status <> 'new')
                 ORDER BY updated_at DESC LIMIT 5"
            );
            $vrEnquiries->execute([(int) $_SESSION['user_id']]);
            $enquiryRows=$vrEnquiries->fetchAll(PDO::FETCH_ASSOC);
            }
            foreach ($enquiryRows as $item) {
                $reply = trim((string) ($item['admin_reply'] ?? ''));
                $hasReply = $reply !== '';
                $vrNotifications[] = [
                    'text' => $hasReply ? 'Admin replied to your enquiry' : 'Enquiry status updated',
                    'detail' => (string) ($item['subject'] ?: 'Enquiry'),
                    'reply' => $reply,
                    'status' => ucwords(str_replace('_', ' ', (string) $item['status'])),
                    'url' => $vrBasePath . '/myenquiries.php',
                    'date' => (string) ($item['replied_at'] ?: $item['updated_at']),
                ];
            }
            $vrBookings = $pdo->prepare(
                "SELECT booking_reference, status, updated_at FROM bookings
                 WHERE user_id = ? AND status <> 'pending'
                 ORDER BY updated_at DESC LIMIT 5"
            );
            $vrBookings->execute([(int) $_SESSION['user_id']]);
            foreach ($vrBookings->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $vrNotifications[] = [
                    'text' => 'Booking ' . str_replace('_', ' ', (string) $item['status']),
                    'detail' => (string) $item['booking_reference'],
                    'reply' => '',
                    'status' => '',
                    'url' => $vrBasePath . '/mybookings.php',
                    'date' => (string) $item['updated_at'],
                ];
            }
            usort($vrNotifications, static fn($a, $b) => strcmp($b['date'], $a['date']));
            $vrNotifications = array_slice($vrNotifications, 0, 6);
        }
    } catch (Throwable $error) {
        error_log('Header notifications: ' . $error->getMessage());
        $vrNotifications = [];
    }
}

$vrEscape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<header class="vr-header">
    <nav class="nav" aria-label="Main navigation">
        <a href="<?= $vrBasePath ?>/index.php" class="vr-logo">
            <img src="<?= $vrBasePath ?>/img/logo.png?v=2" alt="VR Pathlabs" class="vr-logo-image">
        </a>

        <input type="checkbox" id="vr-nav-toggle" class="nav-toggle" aria-label="Toggle navigation menu">
        <label for="vr-nav-toggle" class="nav-menu-label">&#9776;</label>

        <div class="navlinks">
            <a href="<?= $vrBasePath ?>/index.php">Home</a>
            <a href="<?= $vrBasePath ?>/about.php">About Us</a>
            <a href="<?= $vrBasePath ?>/test.php">Tests</a>
            <a href="<?= $vrBasePath ?>/mybookings.php">My Bookings</a>
            <a href="<?= $vrBasePath ?>/contact.php">Contact</a>
        </div>

        <div class="nav-actions">
            <a href="<?= $vrBasePath ?>/booking.php" class="nav-book">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="5" width="18" height="16" rx="2"/>
                    <path d="M7 3v4M17 3v4M3 10h18"/>
                    <path d="M8 14h3M8 17h3"/>
                </svg>
                Book a Test
            </a>

            <?php if ($isLoggedIn): ?>
                <a href="<?= $vrBasePath ?>/logout.php" class="nav-login">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <path d="m16 17 5-5-5-5M21 12H9"/>
                    </svg>
                    Logout
                </a>

                <details class="vr-notification" style="position:relative;display:inline-block;">
                    <summary aria-label="Notifications" title="Recent updates" style="cursor:pointer;list-style:none;display:flex;align-items:center;gap:5px;padding:8px;color:inherit;">
                        <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
                        </svg>
                        <?php if (count($vrNotifications) > 0): ?>
                            <span style="background:#b91c1c;color:white;border-radius:999px;min-width:20px;padding:2px 5px;font-size:12px;text-align:center;" aria-label="<?= count($vrNotifications) ?> recent updates"><?= count($vrNotifications) ?></span>
                        <?php endif; ?>
                    </summary>
                    <div style="position:absolute;right:0;top:100%;z-index:2000;width:min(350px,85vw);max-height:380px;overflow:auto;background:white;color:#1b2930;border:1px solid #d5e3df;border-radius:10px;box-shadow:0 10px 28px rgba(0,0,0,.15);padding:12px;">
                        <strong style="display:block;margin-bottom:8px;">Recent updates</strong>
                        <?php if (!$vrNotifications): ?>
                            <p style="margin:0;font-size:14px;">No updates yet.</p>
                        <?php else: ?>
                            <?php foreach ($vrNotifications as $notification): ?>
                                <a href="<?= $vrEscape($notification['url']) ?>" style="display:block;padding:10px 4px;border-top:1px solid #edf1f1;color:#1b2930;text-decoration:none;">
                                    <strong style="display:block;font-size:14px;"><?= $vrEscape($notification['text']) ?></strong>
                                    <small style="display:block;margin-top:3px;"><?= $vrEscape($notification['detail']) ?></small>
                                    <?php if ($notification['reply'] !== ''): ?>
                                        <span style="display:block;margin-top:6px;font-size:13px;white-space:pre-wrap;overflow-wrap:anywhere;"><b>Admin reply:</b> <?= $vrEscape($notification['reply']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($notification['status'] !== ''): ?>
                                        <small style="display:block;margin-top:5px;"><b>Status:</b> <?= $vrEscape($notification['status']) ?></small>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?= $vrBasePath ?>/login.php" class="nav-login">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>
                    </svg>
                    Login
                </a>
            <?php endif; ?>
        </div>
    </nav>
</header>
