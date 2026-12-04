<?php require_once __DIR__.'/includes/session.php'; vrStartSession(); ?>
<!DOCTYPE html>
<html lang="en">

<?php
$pageTitle = "Home | VR Pathlabs";
include __DIR__ . '/includes/head.php';

$packages = [
    [
        'name' => 'Basic Health Checkup',
        'detail' => 'Includes 10 Tests',
        'price' => '₹999',
        'image' => 'img/basic.png',
        'anchor' => 'basic'
    ],
    [
        'name' => 'Advanced Health Checkup',
        'detail' => 'Includes 15 Tests',
        'price' => '₹1,499',
        'image' => 'img/advanced.png',
        'anchor' => 'advanced'
    ],
    [
        'name' => 'Comprehensive Health Checkup',
        'detail' => 'Includes 21 Tests',
        'price' => '₹2,499',
        'image' => 'img/comp.png',
        'anchor' => 'comprehensive'
    ],
    [
        'name' => 'Premium Health Checkup',
        'detail' => 'Complete Full Body Checkup',
        'price' => '₹3,999',
        'image' => 'img/premium.png',
        'anchor' => 'premium'
    ],
    [
        'name' => 'Full Body Checkup',
        'detail' => 'Full Body + Diabetes & Thyroid',
        'price' => '₹5,499',
        'image' => 'img/full%20body.png',
        'anchor' => 'fullbody'
    ],
    [
        'name' => 'Liver & Kidney Health Checkup',
        'detail' => 'Full Body + Liver & Kidney',
        'price' => '₹6,999',
        'image' => 'img/checkup.png',
        'anchor' => 'liverkidney'
    ],
    [
        'name' => 'Cardiac Health Checkup',
        'detail' => 'Full Body + Cardiac Tests',
        'price' => '₹7,999',
        'image' => 'img/cardiac.png',
        'anchor' => 'cardiac'
    ],
    [
        'name' => 'Senior Citizen Health Checkup',
        'detail' => 'Full Body + Heart, Liver & Kidney',
        'price' => '₹9,999',
        'image' => 'img/senior.png',
        'anchor' => 'senior'
    ]
];

function homeEscape($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="vr-home">

    <!-- HERO SECTION -->
    <section class="vr-hero">

        <div class="vr-hero-layout">

            <div class="vr-hero-content">

                <p class="vr-eyebrow">
                    YOUR HEALTH, OUR PRIORITY
                </p>

                <h1>
                    Trusted Diagnostics<br>
                    for a <span>Healthier Tomorrow</span>
                </h1>

                <p class="vr-hero-description">
                    VR Pathlabs is a sample collection centre
                    in Indore, connecting you with laboratory
                    testing services. We make the process easier
                    — from test enquiries and sample collection
                    to report assistance.
                </p>

                <div class="vr-actions">
                    <a href="test.php" class="vr-btn vr-btn-primary">
                        Explore Tests →
                    </a>

                    <a href="booking.php" class="vr-btn vr-btn-secondary">
                        Book a Test
                    </a>
                </div>

                <div class="vr-trust">
                    <span>Clear test information</span>
                    <span>Convenient collection</span>
                    <span>Report assistance</span>
                </div>

            </div>

            <div class="vr-hero-photo">

                <img
                    src="img/lab.png"
                    alt="Diagnostic laboratory equipment"
                >

                <div class="vr-photo-badge">

                    <svg
                        viewBox="0 0 64 64"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="3"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path
                            d="m35 7 11 7-7 12-11-7z
                               M28 19 16 39
                               m19-13-8 15
                               m-14 7h39
                               M22 48a17 17 0 0 0 32-6
                               M18 55h38"
                        />
                    </svg>

                    <strong>
                        PRECISION<br>
                        IN EVERY TEST
                    </strong>

                </div>

            </div>

        </div>

        <!-- SERVICE HIGHLIGHTS -->
        <div class="vr-feature-grid">

            <article class="vr-feature">
                <span class="vr-feature-icon">
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <rect x="5" y="4" width="14" height="17" rx="2"/>
                        <path d="M9 4.5h6M9 10h6M9 14h6M9 18h4"/>
                    </svg>
                </span>

                <div>
                    <h2>Wide Range of Tests</h2>
                    <p>
                        Health checkup packages
                        and individual tests.
                    </p>
                </div>
            </article>

            <article class="vr-feature">
                <span class="vr-feature-icon">
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="m3 10 9-7 9 7"/>
                        <path d="M5 9v12h14V9"/>
                        <path d="M9 21v-8h6v8"/>
                    </svg>
                </span>

                <div>
                    <h2>Home Sample Collection</h2>
                    <p>
                        Enquire about home collection
                        availability.
                    </p>
                </div>
            </article>

            <article class="vr-feature">
                <span class="vr-feature-icon">
                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M7 3h8l4 4v14H7z"/>
                        <path d="M15 3v5h4"/>
                        <path d="M10 12h6M10 16h6"/>
                    </svg>
                </span>

                <div>
                    <h2>Report Support</h2>
                    <p>
                        Get help accessing your
                        laboratory reports.
                    </p>
                </div>
            </article>

        </div>

    </section>

    <!-- HEALTH CHECKUP PACKAGES -->
    <section class="vr-packages">

        <div class="vr-packages-head">
            <div>
                <h2>Health Checkup Packages</h2>
                <p>
                    Explore popular packages
                    and indicative prices.
                </p>
            </div>

            <a href="test.php">
                View All Packages →
            </a>
        </div>

        <div class="vr-package-list">

            <?php foreach ($packages as $package): ?>

                <article class="vr-package-card">

                    <img
                        src="<?= homeEscape($package['image']) ?>"
                        alt="<?= homeEscape($package['name']) ?>"
                        loading="lazy"
                    >

                    <div class="vr-package-info">

                        <h3><?= homeEscape($package['name']) ?></h3>

                        <p><?= homeEscape($package['detail']) ?></p>

                        <strong><?= homeEscape($package['price']) ?></strong>

                        <a href="test.php#<?= rawurlencode($package['anchor']) ?>">
                            View Details
                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    </section>

    <!-- BOOK A TEST -->
    <div class="vr-book-action">
        <a href="booking.php" class="vr-book-button">
            Book a Test →
        </a>
    </div>

    <!-- OUR SERVICES -->
    <section class="vr-services">

        <div class="vr-services-heading">
            <span>WHAT WE OFFER</span>

            <h2>Our Services</h2>

            <p>
                Explore our sample collection, test enquiry,
                and laboratory report assistance services.
            </p>
        </div>

        <div class="vr-services-grid">

            <!-- SAMPLE COLLECTION -->
            <article class="vr-service-card">

                <img
                    src="img/sample.png"
                    alt="Sample Collection"
                    loading="lazy"
                >

                <div class="vr-service-content">
                    <h3>Sample Collection</h3>

                    <p>
                        We collect samples and send them
                        to laboratories for testing.
                    </p>

                    <a href="booking.php">
                        Book a Test →
                    </a>
                </div>

            </article>

            <!-- TEST ENQUIRIES -->
            <article class="vr-service-card">

                <img
                    src="img/visit.png"
                    alt="Test Enquiries"
                    loading="lazy"
                >

                <div class="vr-service-content">
                    <h3>Test Enquiries</h3>

                    <p>
                        Contact us for information about
                        available tests, pricing, and
                        preparation before sample collection.
                    </p>

                    <a href="test.php">
                        Explore Tests →
                    </a>
                </div>

            </article>

            <!-- REPORT ASSISTANCE -->
            <article class="vr-service-card">

                <img
                    src="img/result.png"
                    alt="Report Assistance"
                    loading="lazy"
                >

                <div class="vr-service-content">
                    <h3>Report Assistance</h3>

                    <p>
                        Get help checking report availability
                        and understanding how to collect
                        or access your reports.
                    </p>

                    <a href="contact.php">
                        Contact Us →
                    </a>
                </div>

            </article>

        </div>

    </section>

</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>

</body>
</html>
