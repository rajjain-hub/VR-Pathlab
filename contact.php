<?php
// Handle contact enquiries before sending any HTML output.
require_once __DIR__.'/includes/session.php';
vrStartSession();
require_once __DIR__.'/includes/enquiry_store.php';

if (empty($_SESSION['contact_csrf_token'])) {
    $_SESSION['contact_csrf_token'] = bin2hex(random_bytes(32));
}

$contactErrors = [];
$contactValues = [
    'fullname' => '', 'phone' => '', 'email' => '',
    'enquirytype' => '', 'message' => ''
];
$contactSubjects = [
    'tests' => 'Tests and Packages',
    'collection' => 'Home Sample Collection',
    'reports' => 'Report Assistance',
    'other' => 'Other Enquiry',
];
$contactSuccess = !empty($_SESSION['contact_success']);
unset($_SESSION['contact_success']);

function contactEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($contactValues as $field => $_) {
        $contactValues[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    if (!hash_equals($_SESSION['contact_csrf_token'], (string) ($_POST['contact_csrf_token'] ?? ''))) {
        $contactErrors[] = 'Your session expired. Refresh the page and try again.';
    }
    if (mb_strlen($contactValues['fullname']) < 2 || mb_strlen($contactValues['fullname']) > 120 ||
        !preg_match('/^[a-zA-Z]+(?: +[a-zA-Z]+)*$/', $contactValues['fullname'])) {
        $contactErrors[] = 'Enter a valid full name.';
    }
    if (!preg_match('/^[1-9][0-9]{9}$/', $contactValues['phone'])) {
        $contactErrors[] = 'Enter a valid 10-digit phone number.';
    }
    if ($contactValues['email'] !== '' &&
        (mb_strlen($contactValues['email']) > 254 || !filter_var($contactValues['email'], FILTER_VALIDATE_EMAIL))) {
        $contactErrors[] = 'Enter a valid email address.';
    }
    if (!array_key_exists($contactValues['enquirytype'], $contactSubjects)) {
        $contactErrors[] = 'Choose an enquiry type.';
    }
    if ($contactValues['message'] === '' || mb_strlen($contactValues['message']) > 5000) {
        $contactErrors[] = 'Enter a message of up to 5000 characters.';
    }

    if (!$contactErrors) {
        try {
            require __DIR__ . '/includes/db.php';
            // Associate the enquiry with a verified, active customer account.
            // Visitors can still submit enquiries without an account.
            $customerId = null;
            $customerEmail = null;
            if (!empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
                $accountStmt = $pdo->prepare(
                    'SELECT id, email FROM users WHERE id = :id AND role = :role AND is_active = 1 LIMIT 1'
                );
                $accountStmt->execute([
                    'id' => (int) $_SESSION['user_id'],
                    'role' => 'customer',
                ]);
                $account = $accountStmt->fetch(PDO::FETCH_ASSOC);
                if ($account) {
                    $customerId = (int) $account['id'];
                    $customerEmail = (string) $account['email'];
                }
            }

            if (vrEnquiriesCloud()) {
                vrEnquiryCreate(['user_id'=>$customerId,'full_name'=>$contactValues['fullname'],'email'=>$customerEmail??$contactValues['email'],'phone'=>$contactValues['phone'],'subject'=>$contactSubjects[$contactValues['enquirytype']],'message'=>$contactValues['message']]);
            } else {
            $stmt = $pdo->prepare(
                'INSERT INTO contact_enquiries (user_id, full_name, email, phone, subject, message, status)
                 VALUES (:user_id, :full_name, :email, :phone, :subject, :message, :status)'
            );
            $stmt->execute([
                'user_id' => $customerId,
                'full_name' => $contactValues['fullname'],
                'email' => $customerEmail ?? $contactValues['email'],
                'phone' => $contactValues['phone'],
                'subject' => $contactSubjects[$contactValues['enquirytype']],
                'message' => $contactValues['message'],
                'status' => 'new',
            ]);
            }
            $_SESSION['contact_success'] = true;
            $_SESSION['contact_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: contact.php?sent=1', true, 303);
            exit;
        } catch (Throwable $exception) {
            error_log('Contact enquiry submission failed: ' . $exception->getMessage());
            $contactErrors[] = 'Unable to send your enquiry right now. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<?php
$pageTitle = "Contact Us | VR Pathlabs";
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main class="contactpage">

                    <h1 class="welcome">Contact Us</h1>

                    <p class="contactintro">
                        Get in touch for test enquiries, sample collection,
                        or help accessing your reports.
                    </p>

                    <div class="contactlayout">

                        <section class="contactinfo">
                            <h2>Get in Touch</h2>

                            <div class="contactitem">
                                <h3>Call Us</h3>
                                <a href="tel:+919479723120">+91 9479723120</a>
                            </div>

                            <div class="contactitem">
                                <h3>Email Us</h3>
                                <a href="mailto:vrpathlabs.official@gmail.com">
                                    vrpathlabs.official@gmail.com
                                </a>
                            </div>

                            <div class="contactitem">
                                <h3>Visit Our Centre</h3>
                                <p>Vijay Nagar, Indore,<br>
                                    Madhya Pradesh – 452010</p>
                            </div>

                            <div class="contactitem">
                                <h3>Working Hours</h3>
                                <p>Monday – Saturday: 10 – 5 PM</p>
                                <p>Sunday: Closed</p>
                            </div>
                        </section>

                        <section class="contactenquiry">
                            <h2>Send an Enquiry</h2>

                            <?php if ($contactSuccess): ?>
                                <p role="status" style="color: #146c43; margin-bottom: 16px;">Your enquiry has been submitted successfully.</p>
                            <?php endif; ?>
                            <?php if ($contactErrors): ?>
                                <div role="alert" style="color: #a61b1b; margin-bottom: 16px;">
                                    <?php foreach ($contactErrors as $error): ?>
                                        <p><?= contactEscape($error) ?></p>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <form class="contactform" id="contact-enquiry-form" method="POST" action="contact.php">
                                <input type="hidden" name="contact_csrf_token" value="<?= contactEscape($_SESSION['contact_csrf_token']) ?>">

                                <!-- Full Name -->
                                <div class="contactfield">
                                    <label for="contactname">Full Name</label>
                                    <input type="text"
                                        id="contactname"
                                        name="fullname"
                                        value="<?= contactEscape($contactValues['fullname']) ?>"
                                        placeholder="Enter your full name"
                                        minlength="2"
                                        maxlength="50"
                                        pattern="[A-Za-z]+( +[A-Za-z]+)*"
                                        title="Enter a valid name using only letters and spaces"
                                        required>
                                </div>

                                <!-- Phone Number -->
                                <div class="contactfield">
                                    <label for="contactphone">Phone Number</label>
                                    <input type="tel"
                                    id="contactphone"
                                    name="phone"
                                    value="<?= contactEscape($contactValues['phone']) ?>"
                                    placeholder="Enter your 10-digit phone number"
                                    pattern="[1-9][0-9]{9}"
                                    maxlength="10"
                                    title="Enter a 10-digit number that does not start with 0"
                                    required>
                                </div>

                                <div class="contactfield">
                                    <label for="contactemail">Email (Optional)</label>
                                    <input type="email" id="contactemail" name="email" value="<?= contactEscape($contactValues['email']) ?>"
                                        placeholder="Enter your email address">
                                </div>

                                <div class="contactfield">
                                    <label for="enquirytype">Enquiry About</label>
                                    <select id="enquirytype" name="enquirytype" required>
                                        <option value="">Choose an option</option>
                                        <option value="tests" <?= $contactValues['enquirytype'] === 'tests' ? 'selected' : '' ?>>Tests and Packages</option>
                                        <option value="collection" <?= $contactValues['enquirytype'] === 'collection' ? 'selected' : '' ?>>Home Sample Collection</option>
                                        <option value="reports" <?= $contactValues['enquirytype'] === 'reports' ? 'selected' : '' ?>>Report Assistance</option>
                                        <option value="other" <?= $contactValues['enquirytype'] === 'other' ? 'selected' : '' ?>>Other Enquiry</option>
                                    </select>
                                </div>

                                <div class="contactfield contactmessage">
                                    <label for="contactmessage">Message</label>
                                    <textarea id="contactmessage" name="message" rows="4"
                                        placeholder="Write your enquiry here" maxlength="5000" required><?= contactEscape($contactValues['message']) ?></textarea>
                                </div>

                                <div class="contactsubmit">
                                    <button type="submit" class="booktest">
                                        Send Enquiry
                                    </button>
                                </div>

                            </form>
                        </section>

                    </div>

                    <section class="contactbooking">
                        <h2>Ready to Book a Test?</h2>
                        <p>Visit our booking page to request a test or health checkup package.</p>
                        <a href="booking.php" class="booktest">Book a Test</a>
                    </section>

                </main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
