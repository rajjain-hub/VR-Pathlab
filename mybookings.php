<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Only logged-in customers can view bookings
if (empty($_SESSION['user_id']) || (int)$_SESSION['user_id'] < 1) {
    header('Location: login.php');
    exit;
}

function myBookingEsc($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$bookings = [];
$reportsByBooking = [];
$reportsError = false;
require_once __DIR__.'/includes/report_access.php';
reportHeaders();
$loadError = '';

try {
    require __DIR__ . '/includes/db.php';

    $stmt = $pdo->prepare(
        'SELECT
            booking_reference,
            full_name,
            patient_count,
            test_type,
            test_name,
            collection_type,
            preferred_date,
            preferred_time,
            status,
            payment_status,
            payment_reference
        FROM bookings
        WHERE user_id = :user_id
        ORDER BY preferred_date DESC,
                 preferred_time DESC,
                 booking_reference DESC'
    );

    $stmt->execute([
        'user_id' => (int)$_SESSION['user_id']
    ]);

    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    try {
        $rs=$pdo->prepare('SELECT r.id,b.booking_reference FROM lab_reports r JOIN bookings b ON b.id=r.booking_id JOIN users u ON u.id=b.user_id WHERE '.customerReportScope().' ORDER BY r.id DESC');
        $rs->execute([(int)$_SESSION['user_id']]);
        foreach($rs->fetchAll(PDO::FETCH_ASSOC) as $report) $reportsByBooking[$report['booking_reference']][]=(int)$report['id'];
    } catch(Throwable $e) { $reportsError=true; error_log('Report list unavailable'); }

} catch (Throwable $e) {
    error_log(
        'VR Pathlabs My Bookings failed: ' . $e->getMessage()
    );

    $loadError = 'Your bookings could not be loaded right now. Please try again.';
}

function displayBookingDate(string $date): string {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $parsed
        ? $parsed->format('d M Y')
        : $date;
}

function displayBookingTime(string $time): string {
    $parsed = DateTimeImmutable::createFromFormat('!H:i:s', $time)
        ?: DateTimeImmutable::createFromFormat('!H:i', $time);

    return $parsed
        ? $parsed->format('g:i A')
        : $time;
}
?>

<!DOCTYPE html>
<html lang="en">

<?php
$pageTitle = 'My Bookings | VR Pathlabs';
include __DIR__ . '/includes/head.php';
?>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="my-bookings-page">

    <div class="my-bookings-shell">

        <div class="my-bookings-heading">
            <div>
                <div class="my-bookings-heading-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="5" width="18" height="16" rx="2"/>
                        <path d="M7 3v4M17 3v4M3 10h18"/>
                        <path d="m8 15 2.5 2.5L16 12"/>
                    </svg>
                </div>

                <h1>My Bookings</h1>

                <p>
                    Review your appointments and payment
                    status in one place.
                </p>
            </div>

            <a href="booking.php" class="my-bookings-primary">
                <svg class="my-bookings-button-icon" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                     stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="5" width="18" height="16" rx="2"/>
                    <path d="M7 3v4M17 3v4M3 10h18M12 13v5M9.5 15.5h5"/>
                </svg>
                Book a Test
            </a>
        </div>

        <?php if ($loadError !== ''): ?>

            <div class="my-bookings-notice" role="alert">
                <?= myBookingEsc($loadError) ?>
            </div>

        <?php elseif (!$bookings): ?>

            <div class="my-bookings-empty">
                <div class="my-bookings-empty-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <rect x="4" y="5" width="16" height="16" rx="2"/>
                        <path d="M8 3v4M16 3v4M4 10h16M9 15h6"/>
                    </svg>
                </div>

                <h2>No bookings yet</h2>

                <p>
                    Your bookings will appear here when
                    you book a test while signed in.
                </p>

                <a href="booking.php" class="my-bookings-primary">
                    Book Your First Test
                </a>
            </div>

        <?php else: ?>

            <p class="my-bookings-count">
                <?= count($bookings) ?>
                booking<?= count($bookings) === 1 ? '' : 's' ?> found
            </p>

            <div class="my-bookings-grid">

                <?php foreach ($bookings as $item):

                    $type = (string)$item['test_type'];
                    $test = (string)$item['test_name'];

                    $count = max(
                        1,
                        (int)$item['patient_count']
                    );

                    $status = strtolower((string)$item['status']);
                    $payment = strtolower((string)$item['payment_status']);

                    $statusClass = in_array(
                        $status,
                        ['confirmed', 'completed'],
                        true
                    ) ? 'good' : (
                        in_array(
                            $status,
                            ['cancelled', 'rejected'],
                            true
                        ) ? 'bad' : 'waiting'
                    );

                    $paymentClass = $payment === 'paid'
                        ? 'good'
                        : 'waiting';
                ?>

                <article class="my-bookings-card">

                    <div class="my-bookings-card-top">

                        <div>
                            <span class="my-bookings-small-label">
                                BOOKING REFERENCE
                            </span>

                            <h2>
                                <?= myBookingEsc($item['booking_reference']) ?>
                            </h2>
                        </div>

                        <span class="my-bookings-pill <?= $statusClass ?>">
                            <?= myBookingEsc(ucfirst($status)) ?>
                        </span>

                    </div>

                    <h3><?= myBookingEsc($test) ?></h3>

                    <div class="my-bookings-details">

                        <div>
                            <span>Patient</span>
                            <strong>
                                <?= myBookingEsc($item['full_name']) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Patients</span>
                            <strong><?= $count ?></strong>
                        </div>

                        <div>
                            <span>Preferred Date</span>
                            <strong>
                                <?= myBookingEsc(
                                    displayBookingDate(
                                        (string)$item['preferred_date']
                                    )
                                ) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Preferred Time</span>
                            <strong>
                                <?= myBookingEsc(
                                    displayBookingTime(
                                        (string)$item['preferred_time']
                                    )
                                ) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Collection</span>
                            <strong>
                                <?= $item['collection_type'] === 'home'
                                    ? 'Home Collection'
                                    : 'Visit Centre' ?>
                            </strong>
                        </div>

                        <div>
                            <span>Payment Status</span>

                            <strong>
                                <span class="my-bookings-pill <?= $paymentClass ?>">
                                    <?= myBookingEsc(ucfirst($payment)) ?>
                                </span>
                            </strong>
                        </div>

                    </div>

                    <?php if ($reportsError): ?><p>Reports temporarily unavailable.</p><?php endif; ?>
                    <?php foreach ($reportsByBooking[$item['booking_reference']] ?? [] as $reportId): ?>
                        <p><a class="my-bookings-primary" href="report-download.php?id=<?= $reportId ?>">Download lab report</a></p>
                    <?php endforeach; ?>
                    <div class="my-bookings-card-bottom">

                        <div>
                            <span class="my-bookings-small-label">
                                PAYMENT OPTION
                            </span>

                            <strong>
                                <?= $item['payment_reference'] === 'DEMO-ONLY'
                                    ? 'Demo Online Payment'
                                    : 'Pay on Visit / Collection' ?>
                            </strong>
                        </div>



                    </div>

                </article>

                <?php endforeach; ?>

            </div>

            <p class="my-bookings-footnote">
                Booking amounts are not shown here because the original
                amount was not stored with these bookings. Current catalogue
                prices may differ from the price at booking time.
                Demo online payment does not collect money.
            </p>

        <?php endif; ?>

    </div>

</main>

<style>
.my-bookings-page {
    min-height: 70vh;
    padding: 55px 18px 85px;
}

.my-bookings-shell {
    max-width: 1100px;
    margin: auto;
}

.my-bookings-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 22px;
    margin-bottom: 28px;
}

.my-bookings-heading h1 {
    color: #133a63;
    font-size: clamp(29px, 4vw, 40px);
    margin: 4px 0 10px;
}

.my-bookings-heading p:not(.my-bookings-eyebrow) {
    color: #506780;
    margin: 0;
}

.my-bookings-eyebrow {
    color: #1972b9;
    font-weight: 800;
    letter-spacing: 2px;
    font-size: 11px;
    margin: 0;
}

.my-bookings-primary {
    display: inline-block;
    text-decoration: none;
    background: #14548a;
    color: white !important;
    padding: 13px 20px;
    border-radius: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.my-bookings-primary:hover {
    background: #0e3b62;
}

.my-bookings-count {
    font-weight: 700;
    color: #244767;
    margin-bottom: 17px;
}

.my-bookings-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.my-bookings-card,
.my-bookings-empty,
.my-bookings-notice {
    background: rgba(255, 255, 255, 0.96);
    border: 1px solid #d7e4f0;
    border-radius: 15px;
    box-shadow: 0 8px 26px rgba(15, 55, 92, 0.08);
}

.my-bookings-card {
    padding: 25px;
    min-width: 0;
}

.my-bookings-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

.my-bookings-card-top h2 {
    font-size: 16px;
    color: #174c7c;
    margin: 5px 0;
    overflow-wrap: anywhere;
}

.my-bookings-card h3 {
    font-size: 20px;
    color: #173c5b;
    margin: 18px 0;
}

.my-bookings-small-label {
    display: block;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.1px;
    color: #72879a;
}

.my-bookings-details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px 20px;
    border-top: 1px solid #e2eaf2;
    padding-top: 20px;
}

.my-bookings-details > div > span:first-child {
    display: block;
    color: #647c91;
    font-size: 12px;
    margin-bottom: 5px;
}

.my-bookings-details strong {
    color: #1c3951;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.my-bookings-pill {
    display: inline-block;
    border-radius: 50px;
    padding: 5px 10px;
    font-size: 11px;
    font-weight: 800;
    text-transform: capitalize;
    white-space: nowrap;
}

.my-bookings-pill.waiting {
    background: #fff2d5;
    color: #91620b;
}

.my-bookings-pill.good {
    background: #dff5e8;
    color: #167144;
}

.my-bookings-pill.bad {
    background: #ffe5e5;
    color: #a42e2e;
}

.my-bookings-card-bottom {
    display: flex;
    justify-content: space-between;
    gap: 14px;
    align-items: end;
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #e2eaf2;
}

.my-bookings-card-bottom strong {
    display: block;
    color: #17446b;
    font-size: 13px;
    margin-top: 5px;
}

.my-bookings-amount {
    text-align: right;
}

.my-bookings-amount strong {
    font-size: 22px;
    color: #123f6a;
}

.my-bookings-empty {
    text-align: center;
    padding: 60px 22px;
}

.my-bookings-empty h2 {
    color: #173c5b;
    margin: 12px 0;
}

.my-bookings-empty p {
    color: #5f7588;
    margin-bottom: 25px;
}

.my-bookings-empty-icon {
    font-size: 45px;
    color: #2c7bbb;
}

.my-bookings-notice {
    padding: 25px;
    color: #a32222;
}

.my-bookings-footnote {
    font-size: 12px;
    color: #536c82;
    margin-top: 22px;
}

@media (max-width: 760px) {
    .my-bookings-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .my-bookings-grid {
        grid-template-columns: 1fr;
    }

    .my-bookings-page {
        padding: 30px 14px 55px;
    }

    .my-bookings-card {
        padding: 20px;
    }
}

@media (max-width: 390px) {
    .my-bookings-details {
        grid-template-columns: 1fr;
    }

    .my-bookings-card-top {
        flex-direction: column;
    }
}
/* My Bookings: Coastal Pearl gradient, no background image */
body .my-bookings-page {
    min-height: 75vh;
    padding: 48px 20px 85px;
    background: linear-gradient(145deg, #f7fcff 0%, #e4f5f1 46%, #bfddec 100%);
    background-image: linear-gradient(145deg, #f7fcff 0%, #e4f5f1 46%, #bfddec 100%);
}
.my-bookings-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 22px;
    margin-bottom: 30px;
}
.my-bookings-heading > div:first-child {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}
.my-bookings-heading-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e0f3f2;
    color: #166b81;
    border: 1px solid #b9dfe1;
    margin-bottom: 12px;
}
.my-bookings-heading-icon svg {
    width: 30px;
    height: 30px;
}
.my-bookings-heading h1 {
    color: #164969;
    font-size: clamp(30px, 4vw, 42px);
    margin: 0 0 10px;
    line-height: 1.2;
}
.my-bookings-heading p {
    color: #4a7082;
    margin: 0;
}
.my-bookings-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    text-decoration: none;
    background: #165b78;
    color: white !important;
    padding: 13px 20px;
    border-radius: 9px;
    font-weight: 700;
    white-space: nowrap;
}
.my-bookings-primary:hover { background: #10465e; }
.my-bookings-button-icon { width: 20px; height: 20px; }
.my-bookings-empty-icon {
    display: flex;
    justify-content: center;
    align-items: center;
    width: 68px;
    height: 68px;
    border-radius: 18px;
    background: #e0f3f2;
    color: #166b81;
    margin: 0 auto 15px;
}
.my-bookings-empty-icon svg { width: 37px; height: 37px; }

/* Refined My Bookings layout */
body .my-bookings-page {
    min-height: 75vh;
    padding: 44px 20px 90px;
    background: linear-gradient(135deg, #f7fcff 0%, #e7f5f2 48%, #c7e2ee 100%);
}
.my-bookings-shell { max-width: 1120px; }
.my-bookings-heading {
    background: rgba(255,255,255,.78);
    border: 1px solid #d5e9ed;
    border-radius: 20px;
    box-shadow: 0 12px 35px rgba(22,75,104,.07);
    padding: 28px 32px;
    margin-bottom: 30px;
    gap: 22px;
}
.my-bookings-heading > div:first-child {
    display: grid;
    grid-template-columns: 58px minmax(0,1fr);
    column-gap: 18px;
    align-items: center;
}
.my-bookings-heading-icon {
    grid-row: 1 / span 2;
    margin: 0;
    width: 58px;
    height: 58px;
    border-radius: 16px;
    background: #dff3f1;
}
.my-bookings-heading h1 {
    margin: 0 0 5px;
    font-size: clamp(26px,3vw,35px);
    letter-spacing: -.6px;
}
.my-bookings-heading p {
    font-size: 15px;
    line-height: 1.55;
}
.my-bookings-primary {
    min-height: 47px;
    border-radius: 11px;
    padding: 12px 18px;
    box-shadow: 0 5px 12px rgba(22,91,120,.13);
    transition: background .2s, transform .2s;
}
.my-bookings-primary:hover { transform: translateY(-2px); }
.my-bookings-card {
    border-radius: 18px;
    padding: 26px;
    box-shadow: 0 10px 28px rgba(22,75,104,.07);
    transition: box-shadow .2s, transform .2s;
}
.my-bookings-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 16px 34px rgba(22,75,104,.12);
}
.my-bookings-count { margin: 0 0 18px; }
@media (max-width: 760px) {
    body .my-bookings-page { padding: 24px 14px 60px; }
    .my-bookings-heading {
        padding: 22px 20px;
        flex-direction: column;
        align-items: stretch;
    }
    .my-bookings-heading > div:first-child {
        grid-template-columns: 48px minmax(0,1fr);
        column-gap: 12px;
    }
    .my-bookings-heading-icon { width: 48px; height: 48px; border-radius: 12px; }
    .my-bookings-heading-icon svg { width: 27px; height: 27px; }
    .my-bookings-heading h1 { font-size: 27px; }
    .my-bookings-heading p { font-size: 13px; }
    .my-bookings-heading > .my-bookings-primary { align-self: flex-start; }
    .my-bookings-card:hover { transform: none; }
}
@media (max-width: 390px) {
    .my-bookings-heading > div:first-child { grid-template-columns: 1fr; }
    .my-bookings-heading-icon { grid-row: auto; margin-bottom: 10px; }
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>

</body>
</html>
