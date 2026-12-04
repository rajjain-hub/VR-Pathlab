<?php require_once __DIR__.'/includes/session.php'; vrStartSession(); ?>
<!DOCTYPE html>
<html lang="en">
<?php
$pageTitle = "About Us | VR Pathlabs";
include __DIR__ . '/includes/head.php';
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main class="aboutpage">

                    <h1 class="welcome">About VR Pathlabs</h1>

                    <section class="aboutintro">
                        <img src="img/lab.png" class="aboutimg"
                            alt="Laboratory testing equipment">

                        <div class="abouttext">
                            <h2>Who We Are</h2>

                            <p>
                                VR Pathlabs is a sample collection centre in Indore,
                                connecting visitors with laboratory testing services.
                                We collect samples and send them to laboratories
                                for analysis.
                            </p>

                            <p>
                                From enquiring about a test to accessing a report,
                                we aim to make the process easier to understand.
                                Visitors can explore tests and health checkup packages,
                                request a booking, and contact us for assistance.
                            </p>

                            <a href="test.php" class="booktest">Explore Tests</a>
                        </div>
                    </section>

                    <section class="aboutpurpose">
                        <h2>Our Purpose</h2>
                        <p>
                            Our purpose is to make accessing laboratory testing
                            more convenient through clear information, accessible
                            sample collection, and support throughout the process.
                        </p>
                    </section>

                    <section class="aboutsupport">
                        <h2>How We Help You</h2>

                        <div class="aboutcards">
                            <div class="aboutcard">
                                <span class="aboutnumber">01</span>
                                <h3>Clear Test Information</h3>
                                <p>
                                    Enquire about available tests, package contents,
                                    pricing, and preparation before sample collection.
                                </p>
                            </div>

                            <div class="aboutcard">
                                <span class="aboutnumber">02</span>
                                <h3>Collection Options</h3>
                                <p>
                                    Visit our centre or enquire about home sample
                                    collection availability and suitable timings.
                                </p>
                            </div>

                            <div class="aboutcard">
                                <span class="aboutnumber">03</span>
                                <h3>Report Assistance</h3>
                                <p>
                                    Contact us to check report availability and
                                    get help collecting or accessing your reports.
                                </p>
                            </div>
                        </div>
                    </section>

                    <section class="aboutcontact">
                        <h2>Have a Question?</h2>
                        <p>
                            Get in touch for information about tests,
                            sample collection, or report enquiries.
                        </p>
                        <a href="contact.php" class="booktest">Contact Us</a>
                    </section>
                </main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
