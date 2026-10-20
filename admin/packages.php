<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';

$table = 'health_packages';
$kind = 'package';

if (is_post()) {
    check_token();
    $id = (int) ($_POST['id'] ?? 0);
    $action = field('action');

    if ($action === 'toggle' && $id > 0) {
        $stmt = $pdo->prepare('UPDATE health_packages SET is_active = 1 - is_active WHERE id = ?');
        $stmt->execute([$id]);
        audit((int) $admin['id'], 'package_toggled', 'package', $id);
        flash('Availability updated.');
        go('packages.php');
    }

    if ($action === 'save') {
        $name = field('name');
        $slug = field('slug');
        $description = field('description');
        $price = field('price');
        $imagePath = field('image_path');
        $includedTests = field('included_tests');
        $sampleRequired = field('sample_required');
        $fastingInstructions = field('fasting_instructions');
        $homeCollection = field('home_collection');
        $reportAvailability = field('report_availability');

        if ($name === '' || !enforce_length($name, 180)
            || !enforce_length($description, 5000)
            || !is_numeric($price) || (float) $price < 0 || (float) $price > 99999999
            || !enforce_length($slug, 100)
            || !enforce_length($imagePath, 255)
            || !enforce_length($includedTests, 30000)
            || !enforce_length($sampleRequired, 255)
            || !enforce_length($fastingInstructions, 10000)
            || !enforce_length($homeCollection, 10000)
            || !enforce_length($reportAvailability, 10000)) {
            http_response_code(422);
            exit('Invalid package details. Please check field lengths and price.');
        }

        // Use a predictable fragment identifier for the package details section.
        if ($slug === '') {
            $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            http_response_code(422);
            exit('Slug must contain lowercase letters, numbers and hyphens only.');
        }
        if ($imagePath !== '' && (!preg_match('~^img/[a-zA-Z0-9 _./-]+\.(?:png|jpg|jpeg|webp)$~i', $imagePath) || str_contains($imagePath, '..'))) {
            http_response_code(422);
            exit('Image path must point to an image inside the img/ folder.');
        }

        $fields = [$name, $slug, $description, $price, $imagePath ?: null,
            $includedTests, $sampleRequired, $fastingInstructions, $homeCollection, $reportAvailability];
        try {
            if ($id > 0) {
                $exists = $pdo->prepare('SELECT id FROM health_packages WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    http_response_code(404);
                    exit('Package not found.');
                }
                $sql = 'UPDATE health_packages SET name=?, slug=?, description=?, price=?, image_path=?, included_tests=?, sample_required=?, fasting_instructions=?, home_collection=?, report_availability=? WHERE id=?';
                $fields[] = $id;
                $pdo->prepare($sql)->execute($fields);
            } else {
                $sql = 'INSERT INTO health_packages (name, slug, description, price, image_path, included_tests, sample_required, fasting_instructions, home_collection, report_availability) VALUES (?,?,?,?,?,?,?,?,?,?)';
                $pdo->prepare($sql)->execute($fields);
                $id = (int) $pdo->lastInsertId();
            }
        } catch (PDOException $exception) {
            error_log('Package save error: ' . $exception->getMessage());
            http_response_code(500);
            exit('Could not save the package. Check that the database upgrade was applied.');
        }
        audit((int) $admin['id'], 'package_saved', 'package', $id);
        flash('Package saved successfully.');
        go('packages.php');
    }

    http_response_code(400);
    exit('Invalid action.');
}

$rows = page_rows('SELECT * FROM health_packages ORDER BY id DESC LIMIT 200');
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
foreach ($rows as $row) {
    if ((int) $row['id'] === $editId) {
        $edit = $row;
        break;
    }
}
$pageTitle = 'Packages';
require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <h2><?= $edit ? 'Edit Package' : 'Add Package' ?></h2>
    <p>Enter each included test on a separate line. For a grouped list, put a heading on its own line followed by the tests.</p>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= esc((string) ($edit['id'] ?? 0)) ?>">

        <label>Package Name
            <input required maxlength="180" name="name" value="<?= esc($edit['name'] ?? '') ?>">
        </label>
        <label>Slug (optional)
            <input maxlength="100" pattern="[a-z0-9]+(-[a-z0-9]+)*" name="slug" placeholder="basic-health-checkup" value="<?= esc($edit['slug'] ?? '') ?>">
        </label>
        <label>Price (INR)
            <input required type="number" min="0" max="99999999" step="0.01" name="price" value="<?= esc((string) ($edit['price'] ?? '0')) ?>">
        </label>
        <label>Slider Image Path
            <input maxlength="255" name="image_path" placeholder="img/basic.png" value="<?= esc($edit['image_path'] ?? '') ?>">
        </label>
        <label class="wide">Description
            <textarea name="description" maxlength="5000" rows="3"><?= esc($edit['description'] ?? '') ?></textarea>
        </label>
        <label class="wide">Tests Included (one per line)
            <textarea name="included_tests" rows="9" placeholder="Complete Blood Count (CBC)&#10;Blood Sugar&#10;Liver Function Test (LFT)"><?= esc($edit['included_tests'] ?? '') ?></textarea>
        </label>
        <label class="wide">Sample Required
            <input maxlength="255" name="sample_required" placeholder="Blood and urine samples." value="<?= esc($edit['sample_required'] ?? '') ?>">
        </label>
        <label class="wide">Fasting Instructions
            <textarea name="fasting_instructions" rows="3"><?= esc($edit['fasting_instructions'] ?? '') ?></textarea>
        </label>
        <label class="wide">Home Sample Collection
            <textarea name="home_collection" rows="3"><?= esc($edit['home_collection'] ?? '') ?></textarea>
        </label>
        <label class="wide">Report Availability
            <textarea name="report_availability" rows="3"><?= esc($edit['report_availability'] ?? '') ?></textarea>
        </label>
        <button type="submit">Save Package</button>
        <?php if ($edit): ?>
            <a href="<?= esc(admin_url('packages.php')) ?>">Cancel Edit</a>
        <?php endif; ?>
    </form>
</section>
<section class="panel">
    <h2>Existing Packages</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Name</th><th>Price</th><th>State</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= esc($row['name']) ?></td>
                        <td>₹<?= esc((string) $row['price']) ?></td>
                        <td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
                        <td>
                            <a href="<?= esc(admin_url('packages.php?edit=' . $row['id'])) ?>">Edit</a>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= esc((string) $row['id']) ?>">
                                <button type="submit"><?= $row['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php';
