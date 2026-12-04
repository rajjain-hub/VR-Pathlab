<?php require_once __DIR__.'/includes/session.php'; vrStartSession(); ?>
<!DOCTYPE html>
<html lang="en">
<?php
$pageTitle = "Tests | VR Pathlabs";
include __DIR__ . '/includes/head.php';

// Read the active individual tests managed in admin/tests.php.
// Keep the package sections and their existing prices unchanged.
$activeLabTests = [];
$labTestsLoadError = false;
try {
    require_once __DIR__ . '/includes/db.php';
    $labTestsStatement = $pdo->query(
        'SELECT id, name, category, price FROM lab_tests WHERE is_active = 1 ORDER BY category ASC, name ASC'
    );
    $activeLabTests = $labTestsStatement->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    error_log('Public test list error: ' . $exception->getMessage());
    $labTestsLoadError = true;
}

// Category bundles are managed in admin/tests.php?type=bundle.
$activeCategoryBundles = [];
$categoryBundlesLoadError = false;
try {
    require_once __DIR__ . '/includes/db.php';
    $categoryBundlesStatement = $pdo->query(
        'SELECT id, name, included_tests, price FROM test_category_bundles WHERE is_active = 1 ORDER BY id ASC'
    );
    $activeCategoryBundles = $categoryBundlesStatement->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    error_log('Public category bundles error: ' . $exception->getMessage());
    $categoryBundlesLoadError = true;
}

// Packages are managed in admin/packages.php and stored in health_packages.
$activePackages = [];
$packagesLoadError = false;
try {
    require_once __DIR__ . '/includes/db.php';
    $packagesStatement = $pdo->query(
        'SELECT id, name, slug, description, price, image_path, included_tests, sample_required, fasting_instructions, home_collection, report_availability FROM health_packages WHERE is_active = 1 ORDER BY id ASC'
    );
    $activePackages = $packagesStatement->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    error_log('Public packages error: ' . $exception->getMessage());
    $packagesLoadError = true;
}

// Escape database content before displaying it as HTML.
function packageEscape($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Convert the admin's multiline list into test items and optional group headings.
function packageTestGroups(?string $text): array {
    $groups = [];
    $current = ['heading' => '', 'tests' => []];
    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (str_ends_with($line, ':')) {
            if ($current['tests']) $groups[] = $current;
            $current = ['heading' => rtrim($line, ': '), 'tests' => []];
        } else {
            $current['tests'][] = $line;
        }
    }
    if ($current['tests']) $groups[] = $current;
    return $groups;
}

function packageAnchor(array $package): string {
    $slug = (string) ($package['slug'] ?? '');
    return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
        ? $slug : 'package-' . (int) $package['id'];
}
?>
<body>
<?php include __DIR__ . '/includes/header.php'; ?>
<main class="vr-tests">

    <h1 class="welcome">Tests &amp; Packages</h1>

    <div class="testsearch">
        <input type="search" id="testsearch" placeholder="Search Tests or packages"
            aria-label="Search tests or packages">
            <input type="button" id="searchbutton" value="Search">
    </div>

    <div class="popularsearches">
        <span>Popular Searches :</span>
        <a href="#fullbody">Full Body Checkup</a>
        <a href="#" data-search="Liver Function Test (LFT)">LFT</a>
        <a href="#" data-search="Kidney Function Test (KFT)">KFT</a>
        <a href="#" data-search="Lipid Profile">Lipid Profile</a>
        <a href="#" data-search="Thyroid Profile">Thyroid Test</a>
        <a href="#" data-search="Blood Sugar">Sugar Test</a>
    </div>

    <h2 class="packageheading">Health Checkup Packages</h2>
    <div class="sliderwrapper">
        <div class="packageslider" id="packageSlider">

            <?php foreach ($activePackages as $package): ?>
                <div class="packageslide">
                    <a href="#<?= packageEscape(packageAnchor($package)) ?>">
                        <?php if (!empty($package['image_path'])): ?>
                            <img src="<?= packageEscape($package['image_path']) ?>" class="packageimg"
                                 alt="<?= packageEscape($package['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <span><?= packageEscape($package['name']) ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="#<?= packageEscape(packageAnchor($package)) ?>" class="learnmore">Learn More</a>
                </div>
            <?php endforeach; ?>
            <?php if ($packagesLoadError): ?>
                <p>Packages are temporarily unavailable. Please try again later.</p>
            <?php elseif (!$activePackages): ?>
                <p>No health checkup packages are currently available.</p>
            <?php endif; ?>

        </div>

        <div class="slidercontrols">
            <input type="button" id="prevslide" aria-label="Previous slide" value="❮">
            <input type="button" id="nextslide" aria-label="Next slide" value="❯">
        </div>

    </div>
    <div class="testactions">
            <a href="booking.php" class="booktest">Book Now</a>
        </div>


    <?php foreach ($activePackages as $package): ?>
        <section class="packagedetails" id="<?= packageEscape(packageAnchor($package)) ?>">
            <h2><?= packageEscape($package['name']) ?></h2>
            <?php if (!empty($package['description'])): ?>
                <p><?= nl2br(packageEscape($package['description'])) ?></p>
            <?php endif; ?>

            <?php $testGroups = packageTestGroups($package['included_tests'] ?? ''); ?>
            <?php if ($testGroups): ?>
                <?php $testCount = array_sum(array_map(static fn($group) => count($group['tests']), $testGroups)); ?>
                <h3>Tests Included (<?= $testCount ?> Tests)</h3>
                <?php foreach ($testGroups as $group): ?>
                    <?php if ($group['heading'] !== ''): ?>
                        <h4><?= packageEscape($group['heading']) ?></h4>
                    <?php endif; ?>
                    <ul>
                        <?php foreach ($group['tests'] as $testName): ?>
                            <li><?= packageEscape($testName) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php foreach (['sample_required' => 'Sample Required',
                            'fasting_instructions' => 'Fasting Required',
                            'home_collection' => 'Home Sample Collection',
                            'report_availability' => 'Report Availability'] as $field => $heading): ?>
                <?php if (!empty($package[$field])): ?>
                    <h3><?= packageEscape($heading) ?></h3>
                    <p><?= nl2br(packageEscape($package[$field])) ?></p>
                <?php endif; ?>
            <?php endforeach; ?>
            <p class="detailprice">₹<?= number_format((float) $package['price'], 0) ?></p>
            <a href="contact.php" class="booktest">Enquire Now</a>
            <a href="#packageSlider" class="backtopackages">Back</a>
        </section>
    <?php endforeach; ?>

    <section class="individualtests">

        <h2>Individual Tests</h2>

        <table class="testtable">
            <thead>
                <tr>
                    <th>Test Name</th>
                    <th>Category</th>
                    <th>Price</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($labTestsLoadError): ?>
                    <tr><td colspan="3">Tests are temporarily unavailable. Please try again later.</td></tr>
                <?php elseif (!$activeLabTests): ?>
                    <tr><td colspan="3">No individual tests are currently available.</td></tr>
                <?php else: ?>
                    <?php foreach ($activeLabTests as $labTest): ?>
                        <tr>
                            <td><?= htmlspecialchars((string) $labTest['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) $labTest['category'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td>₹<?= number_format((float) $labTest['price'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

    </section>

    <section class="testcategories">
        <h2>Test by Category</h2>
        <table class="testtable">
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Available Tests</th>
                    <th>Package Price</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($categoryBundlesLoadError): ?>
                    <tr><td colspan="3">Test categories are temporarily unavailable. Please try again later.</td></tr>
                <?php elseif (!$activeCategoryBundles): ?>
                    <tr><td colspan="3">No test categories are currently available.</td></tr>
                <?php else: ?>
                    <?php foreach ($activeCategoryBundles as $bundle): ?>
                        <tr>
                            <td><?= packageEscape($bundle['name']) ?></td>
                            <td><?= nl2br(packageEscape($bundle['included_tests'])) ?></td>
                            <td>₹<?= number_format((float) $bundle['price'], 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="testactions">
            <a href="contact.php" class="booktest">Enquire Now</a>
            <a href="booking.php" class="booktest">Book Now</a>
        </div>
    </section>

                </main>
<?php include __DIR__ . '/includes/footer.php'; ?>
<?php include __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>

