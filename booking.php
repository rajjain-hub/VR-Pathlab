<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
// Match appointment dates to the laboratory's local timezone.
date_default_timezone_set("Asia/Kolkata");
if (empty($_SESSION["booking_csrf"])) { $_SESSION["booking_csrf"] = bin2hex(random_bytes(32)); }
function bookingEsc(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); }
// Always use the active catalog and current prices from the database.
$bookingPrices = ['packages' => [], 'individual' => [], 'categories' => []];
$bookingCatalogError = false;
try {
    require_once __DIR__ . '/includes/db.php';
    $sources = [
        'packages' => 'health_packages',
        'individual' => 'lab_tests',
        'categories' => 'test_category_bundles',
    ];
    foreach ($sources as $type => $table) {
        $rows = $pdo->query("SELECT name, price FROM {$table} WHERE is_active = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $name = trim((string)$row['name']);
            $price = $row['price'];
            if ($name === '' || !is_numeric($price) || (float)$price < 0 || !is_finite((float)$price)) {
                throw new RuntimeException('Invalid active catalog entry');
            }
            if (isset($bookingPrices[$type][$name])) {
                throw new RuntimeException('Duplicate active catalog name');
            }
            $bookingPrices[$type][$name] = (float)$price;
        }
    }
} catch (Throwable $exception) {
    error_log('VR Pathlabs booking catalog error: ' . $exception->getMessage());
    $bookingCatalogError = true;
    $bookingPrices = ['packages' => [], 'individual' => [], 'categories' => []];
}
$bookingError = "";
$bookingSuccess = null;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = (string)($_POST["csrf_token"] ?? "");
    $name = trim((string)($_POST["fullname"] ?? ""));
    $phone = trim((string)($_POST["phone"] ?? ""));
    $countText = (string)($_POST["patients"] ?? "");
    $count = filter_var($countText, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 20]]);
    $type = (string)($_POST["testtype"] ?? "");
    $test = (string)($_POST["testname"] ?? "");
    $collection = (string)($_POST["collection"] ?? "");
    $date = (string)($_POST["date"] ?? "");
    $time = (string)($_POST["time"] ?? "");
    $address = trim((string)($_POST["address"] ?? ""));
    if ($collection === "centre" && $address === "") {
        $address = "Visit Centre";
    }
    $message = trim((string)($_POST["message"] ?? ""));
    $method = (string)($_POST["demo_payment_method"] ?? "");
    $day = DateTimeImmutable::createFromFormat("!Y-m-d", $date);
    $validDate = $day && $day->format("Y-m-d") === $date && $day >= new DateTimeImmutable("today") && $day->format("w") !== "0";
    $appointment = $validDate && preg_match("/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/", $time)
        ? DateTimeImmutable::createFromFormat("!Y-m-d H:i", $date . " " . $time)
        : false;
    $validAppointment = $appointment && $appointment > new DateTimeImmutable("now");
    $validTimes = [];
    for ($h = 10; $h <= 17; $h++) { foreach (["00", "30"] as $m) { if ($h === 17 && $m === "30") { continue; } $validTimes[] = sprintf("%02d:%s", $h, $m); } }
    if ($bookingCatalogError) {
        $bookingError = "Booking is temporarily unavailable. Please try again later.";
    } elseif (!hash_equals((string)$_SESSION["booking_csrf"], $token)) {
        $bookingError = "Your booking session expired. Refresh the page and try again.";
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !preg_match("/^[\p{L} .'-]+$/u", $name) || !preg_match("/^[1-9][0-9]{9}$/", $phone) || $count === false || !isset($bookingPrices[$type][$test]) || !in_array($collection, ["centre", "home"], true) || !$validDate || !$validAppointment || !in_array($time, $validTimes, true) || mb_strlen($address) < 5 || mb_strlen($address) > 3000 || mb_strlen($message) > 3000 || !isset($_POST["terms"]) || !in_array($method, ["later", "demo_online"], true)) {
        $bookingError = "Please check all booking details and review the payment choice.";
    } else {
        // Suppress repeated identical submissions in this browser session.
        $fingerprint = hash('sha256', json_encode([
            $name, $phone, $count, $type, $test, $collection,
            $date, $time, $address, $message, $method
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $lastSubmission = $_SESSION['booking_last_submission'] ?? null;
        if (is_array($lastSubmission)
            && hash_equals((string)($lastSubmission['fingerprint'] ?? ''), $fingerprint)
            && (time() - (int)($lastSubmission['timestamp'] ?? 0)) < 60) {
            $bookingError = 'This booking was just submitted. Please check your booking confirmation before trying again.';
        } else {
        $amount = $bookingPrices[$type][$test] * $count + ($collection === "home" ? 50 : 0);
        try {
            $reference = "VR" . strtoupper(bin2hex(random_bytes(8)));
            $userId = isset($_SESSION["user_id"]) ? (int)$_SESSION["user_id"] : null;
            $stmt = $pdo->prepare("INSERT INTO bookings (booking_reference,user_id,full_name,phone,patient_count,test_type,test_name,collection_type,preferred_date,preferred_time,address,additional_message,status,payment_status,payment_reference) VALUES (:ref,:uid,:name,:phone,:patients,:type,:test,:collection,:date,:time,:address,:message,'pending','unpaid',:payment_ref)");
            $stmt->execute(["ref" => $reference, "uid" => $userId, "name" => $name, "phone" => $phone, "patients" => $count, "type" => $type, "test" => $test, "collection" => $collection, "date" => $date, "time" => $time, "address" => $address, "message" => $message !== "" ? $message : null, "payment_ref" => $method === "demo_online" ? "DEMO-ONLY" : null]);
            $_SESSION["booking_last"] = ["reference" => $reference, "name" => $name, "test" => $test, "total" => $amount, "method" => $method, "patients" => $count, "date" => $date, "time" => $time, "collection" => $collection, "status" => "pending", "payment_status" => "unpaid"];
            $_SESSION["booking_last_submission"] = ["fingerprint" => $fingerprint, "timestamp" => time()];
            $_SESSION["booking_csrf"] = bin2hex(random_bytes(32));
            header("Location: booking.php?booked=1", true, 303);
            exit;
        } catch (PDOException $e) {
            error_log("VR Pathlabs booking insert failed: " . $e->getMessage());
            $bookingError = "Could not save your booking. Please try again.";
        }
        }
    }
}
if (isset($_GET["booked"], $_SESSION["booking_last"])) {
    $bookingSuccess = $_SESSION["booking_last"];
    unset($_SESSION["booking_last"]);
}
?>
<!DOCTYPE html>
<html lang="en">

<?php
$pageTitle = "Book a Test | VR Pathlabs";
include __DIR__ . '/includes/head.php';
?>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<style>
/* Booking page: new Coastal Pearl gradient and isolated centered intro */
body main.booking.vr-booking-gradient {
    background: linear-gradient(145deg, #f7fcff 0%, #e4f5f1 46%, #bfddec 100%) !important;
    background-image: linear-gradient(145deg, #f7fcff 0%, #e4f5f1 46%, #bfddec 100%) !important;
    background-attachment: scroll !important;
    min-height: 75vh;
    padding: 45px 20px 85px;
}
body main.booking.vr-booking-gradient .vr-booking-intro {
    display: block !important;
    float: none !important;
    position: static !important;
    width: 100% !important;
    max-width: 900px !important;
    margin: 0 auto 36px !important;
    padding: 12px 0 0 !important;
    text-align: center !important;
}
body main.booking.vr-booking-gradient .vr-booking-intro h1 {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    margin: 0 auto 14px !important;
    font-size: clamp(2rem, 4.4vw, 3.1rem) !important;
    line-height: 1.2 !important;
    color: #164969 !important;
    text-align: center !important;
}
body main.booking.vr-booking-gradient .vr-booking-intro p {
    display: block !important;
    width: 100% !important;
    max-width: 650px !important;
    margin: 0 auto !important;
    font-size: clamp(1rem, 1.5vw, 1.15rem) !important;
    line-height: 1.7 !important;
    color: #4a7082 !important;
    text-align: center !important;
}
body .vr-booking-gradient .bookingform,
body .vr-booking-gradient .paymentsummary {
    background: rgba(255,255,255,.97);
    border: 1px solid #c9e2e8;
    box-shadow: 0 10px 30px rgba(24,79,102,.09);
    border-radius: 18px;
}
body .vr-booking-gradient .bookingform,
body .vr-booking-gradient .paymentsummary {
    max-width: 900px;
    margin-left: auto;
    margin-right: auto;
}
@media (max-width: 768px) {
    body main.booking.vr-booking-gradient { padding: 28px 12px 50px; }
    body main.booking.vr-booking-gradient .vr-booking-intro { margin-bottom: 24px !important; }
}
@media print {
    body main.booking.vr-booking-gradient { background: #fff !important; padding: 0 !important; }
    body main.booking.vr-booking-gradient .vr-booking-intro { display: none !important; }
}
</style>
<main class="booking vr-booking-gradient">

    <?php if ($bookingSuccess === null): ?>
    <div class="vr-booking-intro">
        <h1>Book Your Health Test</h1>
        <p>Choose your tests, preferred appointment, and collection option in a few simple steps.</p>
    </div>
    <?php endif; ?>

    <?php if ($bookingCatalogError && $bookingError === ""): ?>
        <p role="alert" style="color:#a32222;max-width:550px;margin:12px auto;">Booking is temporarily unavailable. Please try again later.</p>
    <?php endif; ?>
    <?php if ($bookingError !== ""): ?>
        <p role="alert" style="color:#a32222;max-width:550px;margin:12px auto;"><?= bookingEsc($bookingError) ?></p>
    <?php endif; ?>
    <?php if ($bookingSuccess !== null): ?>
    <style>
      .vr-receipt { box-sizing:border-box; max-width:660px; margin:35px auto 55px; padding:34px 38px; border:1px solid #dbe6f1; border-radius:18px; background:#fff; box-shadow:0 16px 48px rgba(17,52,91,.12); color:#193958; font-family:inherit; }
      .vr-receipt * { box-sizing:border-box; }
      .vr-receipt-head { text-align:center; padding:6px 0 24px; }
      .vr-receipt-check { width:66px;height:66px;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;border-radius:50%;background:#e5f7ec;color:#218552; }
      .vr-receipt-head h1 { margin:0; font-size:clamp(1.55rem,4vw,2rem);line-height:1.25;color:#162d43; }
      .vr-receipt hr { border:0; border-top:1px solid #dce6f0; margin:0 0 22px; }
      .vr-receipt-ref { display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:23px; }
      .vr-receipt-label { display:block;color:#6a7b8e;font-size:.8rem;line-height:1.5;margin-bottom:5px; }
      .vr-receipt-ref strong { color:#123e70;font-size:1.1rem;overflow-wrap:anywhere; }
      .vr-receipt h2 { font-size:1.12rem;color:#123e70;margin:0 0 18px; }
      .vr-receipt-grid { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px 24px;margin-bottom:26px; }
      .vr-receipt-value { font-size:.96rem;font-weight:600;color:#193958;overflow-wrap:anywhere; }
      .vr-receipt-payment { display:flex;justify-content:space-between;align-items:center;gap:16px;margin:0 0 24px; }
      .vr-receipt-amount { display:block;font-size:1.8rem;font-weight:700;color:#123e70; }
      .vr-receipt-payment-status { text-align:right; }
      .vr-receipt-pill { display:inline-block;background:#eef2f6;color:#465a6c;border-radius:30px;padding:5px 12px;font-size:.78rem;font-weight:600;margin-bottom:7px; }
      .vr-receipt-actions { display:grid;grid-template-columns:1fr 1fr;gap:12px; }
      .vr-receipt-actions button,.vr-receipt-actions a { display:flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:11px 14px;border-radius:8px;font:600 .95rem inherit;text-align:center;text-decoration:none;cursor:pointer; }
      .vr-receipt-print { border:1px solid #123e70;background:#123e70;color:#fff; }
      .vr-receipt-home { border:1px solid #b9cde3;background:#fff;color:#123e70; }
      .vr-receipt-actions .vr-receipt-print:hover { background:#0a284c;color:#fff; }
      .vr-receipt-actions .vr-receipt-home:hover { background:#edf5fd;color:#123e70; }
      @media(max-width:600px) { .vr-receipt { margin:20px 12px 32px;padding:24px 18px; } .vr-receipt-grid { gap:16px 12px; } .vr-receipt-actions { grid-template-columns:1fr; } }
      @media print { body { background:#fff!important; } .vr-header,.vr-footer,.vr-receipt-actions { display:none!important; } .booking { background:none!important;padding:0!important;min-height:0!important; } .vr-receipt { box-shadow:none;border:1px solid #ddd;margin:0 auto;max-width:100%; } }
    </style>
    <section class="vr-receipt" aria-label="Booking receipt" role="status">
      <div class="vr-receipt-head">
        <div class="vr-receipt-check" aria-hidden="true">
          <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m7.5 12 3 3 6-6"/></svg>
        </div>
        <h1>Booking Successful!</h1>
      </div>
      <hr>
      <div class="vr-receipt-ref">
        <div><span class="vr-receipt-label">BOOKING REFERENCE</span><strong><?= bookingEsc((string)$bookingSuccess['reference']) ?></strong></div>
        <svg aria-hidden="true" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#123e70" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="14" height="18" rx="2"/><path d="M9 4.5V3h8v1.5M10 13l2 2 4-4"/></svg>
      </div>
      <hr>
      <h2>Appointment Details</h2>
      <div class="vr-receipt-grid">
        <div><span class="vr-receipt-label">Patient Name</span><div class="vr-receipt-value"><?= bookingEsc((string)$bookingSuccess['name']) ?></div></div>
        <div><span class="vr-receipt-label">Selected Test</span><div class="vr-receipt-value"><?= bookingEsc((string)$bookingSuccess['test']) ?></div></div>
        <div><span class="vr-receipt-label">Preferred Date</span><div class="vr-receipt-value"><?= bookingEsc(date('d M Y', strtotime((string)$bookingSuccess['date']))) ?></div></div>
        <div><span class="vr-receipt-label">Preferred Time</span><div class="vr-receipt-value"><?= bookingEsc(date('g:i A', strtotime((string)$bookingSuccess['time']))) ?></div></div>
        <div><span class="vr-receipt-label">Collection Type</span><div class="vr-receipt-value"><?= $bookingSuccess['collection'] === 'home' ? 'Home Sample Collection' : 'Visit Centre' ?></div></div>
        <div><span class="vr-receipt-label">Appointment Status</span><div class="vr-receipt-value">Pending confirmation</div></div>
        <div><span class="vr-receipt-label">Number of Patients</span><div class="vr-receipt-value"><?= (int)$bookingSuccess['patients'] ?></div></div>
      </div>
      <hr>
      <div class="vr-receipt-payment">
        <div><span class="vr-receipt-label">Total Booking Amount</span><span class="vr-receipt-amount">₹<?= number_format((int)$bookingSuccess['total']) ?></span></div>
        <div class="vr-receipt-payment-status"><span class="vr-receipt-pill">Unpaid</span><div class="vr-receipt-label"><?= $bookingSuccess['method'] === 'demo_online' ? 'Demo Online Payment' : 'Pay on Visit / Collection' ?></div></div>
      </div>
      <div class="vr-receipt-actions">
        <button type="button" class="vr-receipt-print" onclick="window.print()">Print Receipt</button>
        <a class="vr-receipt-home" href="/vr-pathlabs-prototype/index.php">Back to Home</a>
      </div>
    </section>
    <?php else: ?>
    <!-- BOOKING FORM -->
    <form class="bookingform" id="bookingform" method="post" action="booking.php">
        <input type="hidden" name="csrf_token" value="<?= bookingEsc((string)$_SESSION['booking_csrf']) ?>">

        <!-- PATIENT INFORMATION -->
        <section class="booking-section">

            <h2>Patient Information</h2>

            <div class="booking-fields">

                <div class="formgroup full-width">
                    <label for="fullname">
                        Full Name <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        id="fullname"
                        name="fullname"
                        placeholder="Enter your full name"
                        pattern="[A-Za-z ]+"
                        title="Please enter letters only"
                        autocomplete="name"
                        required
                    >
                </div>

                <div class="formgroup">
                    <label for="contactphone">
                        Phone Number <span class="required">*</span>
                    </label>

                    <input
                        type="tel"
                        id="contactphone"
                        name="phone"
                        placeholder="Enter your 10-digit phone number"
                        pattern="[1-9][0-9]{9}"
                        maxlength="10"
                        inputmode="numeric"
                        autocomplete="tel"
                        title="Enter a 10-digit number that does not start with 0"
                        required
                    >
                </div>

                <div class="formgroup">
                    <label for="patients">
                        Number of Patients <span class="required">*</span>
                    </label>

                    <input
                        type="number"
                        id="patients"
                        name="patients"
                        min="1"
                        step="1"
                        placeholder="Enter number of patients"
                        required
                    >
                </div>

            </div>

        </section>

        <!-- TEST INFORMATION -->
        <section class="booking-section">

            <h2>Test Information</h2>

            <div class="booking-fields">

                <div class="formgroup full-width">
                    <label for="testtype">
                        Select Test Type <span class="required">*</span>
                    </label>

                    <select id="testtype" name="testtype" required>
                        <option value="">Choose an option</option>
                        <option value="packages">Health Checkup Packages</option>
                        <option value="individual">Individual Tests</option>
                        <option value="categories">Tests by Category</option>
                    </select>
                </div>

                <div class="formgroup full-width">
                    <label for="testname">
                        Test or Package Name <span class="required">*</span>
                    </label>

                    <select
                        id="testname"
                        name="testname"
                        required
                        disabled
                    >
                        <option value="">Select Test Type first</option>
                    </select>
                </div>

            </div>

        </section>

        <!-- COLLECTION AND APPOINTMENT -->
        <section class="booking-section">

            <h2>Collection &amp; Appointment</h2>

            <div class="booking-fields">

                <div class="formgroup full-width">
                    <label for="collection">
                        Collection Type <span class="required">*</span>
                    </label>

                    <select id="collection" name="collection" required>
                        <option value="">Choose collection type</option>
                        <option value="centre">Visit Centre</option>
                        <option value="home">Home Sample Collection</option>
                    </select>
                </div>

                <div class="formgroup">
                    <label for="date">
                        Preferred Date <span class="required">*</span>
                    </label>

                    <input
                        type="date"
                        id="date"
                        name="date"
                        required
                    >
                </div>

                <div class="formgroup">
                    <label for="time">
                        Preferred Time <span class="required">*</span>
                    </label>

                    <select id="time" name="time" required>
                        <option value="">Select preferred time</option>
                        <option value="10:00">10:00 AM</option>
                        <option value="10:30">10:30 AM</option>
                        <option value="11:00">11:00 AM</option>
                        <option value="11:30">11:30 AM</option>
                        <option value="12:00">12:00 PM</option>
                        <option value="12:30">12:30 PM</option>
                        <option value="13:00">1:00 PM</option>
                        <option value="13:30">1:30 PM</option>
                        <option value="14:00">2:00 PM</option>
                        <option value="14:30">2:30 PM</option>
                        <option value="15:00">3:00 PM</option>
                        <option value="15:30">3:30 PM</option>
                        <option value="16:00">4:00 PM</option>
                        <option value="16:30">4:30 PM</option>
                        <option value="17:00">5:00 PM</option>
                    </select>
                </div>

                <div class="formgroup full-width">
                    <label for="address">
                        Address <span class="required">*</span>
                    </label>

                    <textarea
                        id="address"
                        name="address"
                        rows="2"
                        placeholder="Enter your full address"
                        autocomplete="street-address"
                        required
                    ></textarea>
                </div>

                <div class="formgroup full-width">
                    <label for="message">
                        Additional Message (Optional)
                    </label>

                    <textarea
                        id="message"
                        name="message"
                        rows="2"
                        placeholder="Any additional information"
                    ></textarea>
                </div>

            </div>

        </section>

        <!-- TERMS AND CONDITIONS -->
        <div class="bookingterms">

            <input
                type="checkbox"
                id="terms"
                name="terms"
                required
            >

            <label for="terms">
                I agree to the terms and conditions.
                <span class="required">*</span>
            </label>

        </div>

        <button
            type="button"
            class="booktest"
            id="continuepayment"
        >
            Review Payment Details
        </button>

    </form>

    <!-- PAYMENT SUMMARY -->
    <section
        class="paymentsummary"
        id="paymentsummary"
        hidden
    >

        <h2>Step 2: Payment Details</h2>

        <div class="paymentdetails">

            <p>
                Test Name:
                <span id="testName">-</span>
            </p>

            <p>
                Package Name:
                <span id="packageName">-</span>
            </p>

            <p>
                Number of Patients:
                <span id="paymentpatients">0</span>
            </p>

            <p>
                Test Amount:
                ₹<span id="testamount">0</span>
            </p>

            <p id="homeVisitRow">
                Home Visit Charge:
                ₹<span id="visitcharge">0</span>
            </p>

            <h3>
                Total Amount:
                ₹<span id="totalamount">0</span>
            </h3>

            <p>
                Payment Method:
                <span id="paymentmethod">-</span>
            </p>

            <div class="formgroup full-width">
                <label for="demo_payment_method">Payment Option</label>
                <select name="demo_payment_method" id="demo_payment_method" form="bookingform" required>
                    <option value="later">Pay on Visit / Collection</option>
                    <option value="demo_online">Demo Online Payment (no real transaction)</option>
                </select>
                <p style="font-size:0.9rem;">Online payment is a simulation. No money will be charged, and all bookings remain unpaid.</p>
            </div>

        </div>

        <button
            type="button"
            class="booktest"
            id="confirmbooking"
        >
            Confirm Booking
        </button>

    </section>
    <?php endif; ?>

</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
<?php if ($bookingSuccess === null): ?>
<script>
// Preserve existing JS price-review step; replace its demo-only confirmation redirect.
document.addEventListener('DOMContentLoaded', function () {
    const confirm = document.getElementById('confirmbooking');
    const form = document.getElementById('bookingform');
    const summary = document.getElementById('paymentsummary');
    if (!confirm || !form || !summary) return;
    // Let a validated confirmation submit to PHP before the legacy demo submit blocker.
    let approvedSubmission = false;
    form.addEventListener('submit', function (event) {
        if (approvedSubmission) {
            event.stopImmediatePropagation();
        }
    }, true);
    confirm.addEventListener('click', function (event) {
        event.stopImmediatePropagation();
        event.preventDefault();
        if (summary.hidden || !form.reportValidity()) return;
        const method = document.getElementById('demo_payment_method');
        if (method && !method.reportValidity()) return;
        approvedSubmission = true;
        form.requestSubmit();
        approvedSubmission = false;
    }, true);
});
</script>
<?php endif; ?>
<?php if ($bookingSuccess === null): ?>
<script type="application/json" id="booking-price-data"><?= json_encode($bookingPrices, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
<?php endif; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>

</body>
</html>
