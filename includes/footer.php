<?php
// Match the base URL used by the shared header and head files.
$vrBasePath = str_starts_with(
    (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
    '/vr-pathlabs-prototype/'
) ? '/vr-pathlabs-prototype' : '';
?>


<!-- ========================================
     VR PATHLABS - FOOTER
======================================== -->

<footer class="vr-footer">

    <div class="vr-footer-content">

        <!-- ABOUT VR PATHLABS -->
        <div class="vr-footer-about">

            <div class="vr-footer-brand">

                <img
                    src="<?= htmlspecialchars($vrBasePath, ENT_QUOTES, 'UTF-8') ?>/img/footer.png"
                    alt="VR Pathlabs Logo"
                >

                <h3>VR Pathlabs</h3>

            </div>

            <p>
                VR Pathlabs is a sample collection centre
                connecting you with laboratory testing
                services. Contact us for test enquiries,
                sample collection information, and help
                accessing your reports.
            </p>

        </div>

        <!-- QUICK LINKS -->
        <div class="vr-footer-links">

            <h3>Quick Links</h3>

            <div class="vr-footer-links-grid">

                <a href="<?= htmlspecialchars($vrBasePath, ENT_QUOTES, 'UTF-8') ?>/index.php">
                    Home
                </a>

                <a href="<?= htmlspecialchars($vrBasePath, ENT_QUOTES, 'UTF-8') ?>/test.php">
                    Tests
                </a>

                <a href="<?= htmlspecialchars($vrBasePath, ENT_QUOTES, 'UTF-8') ?>/booking.php">
                    Book a Test
                </a>

                <a href="<?= htmlspecialchars($vrBasePath, ENT_QUOTES, 'UTF-8') ?>/contact.php">
                    Contact
                </a>

            </div>

        </div>

        <!-- CONTACT INFORMATION -->
        <div class="vr-footer-contact">

            <h3>Contact Us</h3>

            <p>
                📍 Vijay Nagar, Indore,
                Madhya Pradesh - 452010
            </p>

            <p>
                ☎
                <a href="tel:+919479723120">
                    +91 94797 23120
                </a>
            </p>

            <p>
                🕒 Monday – Saturday: 10 AM – 5 PM
            </p>

            <p class="vr-sunday">
                Sunday: Closed
            </p>

        </div>

    </div>

    <!-- COPYRIGHT -->
    <div class="vr-footer-copyright">

        <a href="<?= htmlspecialchars($vrBasePath, ENT_QUOTES, 'UTF-8') ?>/privacy.html">Privacy Policy</a> · <a href="<?= htmlspecialchars($vrBasePath, ENT_QUOTES, 'UTF-8') ?>/terms.html">Terms of Service</a><br>
        © <?= date('Y') ?> VR Pathlabs.
        All Rights Reserved.

    </div>

</footer>
