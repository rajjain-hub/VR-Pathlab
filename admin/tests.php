<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';

// Individual tests and category bundles are separate products with separate prices.
$types = [
    'individual' => ['table' => 'lab_tests', 'label' => 'Individual Test'],
    'bundle' => ['table' => 'test_category_bundles', 'label' => 'Test Category Bundle'],
];
$type = (string)($_GET['type'] ?? $_POST['type'] ?? 'individual');
if (!isset($types[$type])) { http_response_code(400); exit('Invalid record type.'); }
$table = $types[$type]['table'];
$label = $types[$type]['label'];
$redirect = 'tests.php?type=' . $type;

if (is_post()) {
    check_token();
    $id = (int)($_POST['id'] ?? 0);
    $action = field('action');

    if ($action === 'toggle' && $id > 0) {
        $stmt = $pdo->prepare("UPDATE {$table} SET is_active = 1 - is_active WHERE id = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() > 0) {
            audit((int)$admin['id'], $type . '_toggled', $type, $id);
        }
        flash('Availability updated.');
        go($redirect);
    }

    if ($action === 'save') {
        $name = field('name');
        $description = field('description');
        $price = field('price');
        if ($name === '' || !enforce_length($name, $type === 'bundle' ? 100 : 180)
            || !enforce_length($description, 5000)
            || !is_numeric($price) || (float)$price < 0 || (float)$price > 99999999) {
            http_response_code(422); exit('Invalid name, description or price.');
        }

        if ($type === 'individual') {
            $category = field('category');
            if ($category === '' || !enforce_length($category, 100)) {
                http_response_code(422); exit('Invalid category.');
            }
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE lab_tests SET name=?, category=?, description=?, price=? WHERE id=?');
                $stmt->execute([$name, $category, $description, $price, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO lab_tests (name, category, description, price) VALUES (?,?,?,?)');
                $stmt->execute([$name, $category, $description, $price]);
                $id = (int)$pdo->lastInsertId();
            }
        } else {
            $included = field('included_tests');
            if (!enforce_length($included, 65000)) {
                http_response_code(422); exit('Included tests are too long.');
            }
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE test_category_bundles SET name=?, included_tests=?, description=?, price=? WHERE id=?');
                $stmt->execute([$name, $included, $description, $price, $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO test_category_bundles (name, included_tests, description, price) VALUES (?,?,?,?)');
                $stmt->execute([$name, $included, $description, $price]);
                $id = (int)$pdo->lastInsertId();
            }
        }
        audit((int)$admin['id'], $type . '_saved', $type, $id);
        flash('Saved successfully.');
        go($redirect);
    }
    http_response_code(400); exit('Invalid action.');
}

$rows = page_rows("SELECT * FROM {$table} ORDER BY id DESC LIMIT 200");
$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
foreach ($rows as $row) {
    if ((int)$row['id'] === $editId) { $edit = $row; break; }
}
$pageTitle = 'Tests Management';
require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <h2>Tests Management</h2>
    <p><a href="<?=esc(admin_url('tests.php?type=individual'))?>">Individual Tests</a> |
       <a href="<?=esc(admin_url('tests.php?type=bundle'))?>">Test by Category</a></p>
    <p>Editing: <strong><?=esc($label)?></strong></p>
</section>
<section class="panel">
    <h2><?= $edit ? 'Edit' : 'Add' ?> <?=esc($label)?></h2>
    <form method="post" action="<?=esc(admin_url($redirect))?>" class="form-grid">
        <input type="hidden" name="csrf" value="<?=esc(token())?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="type" value="<?=esc($type)?>">
        <input type="hidden" name="id" value="<?=esc((string)($edit['id'] ?? 0))?>">
        <label>Name<input required maxlength="<?= $type === 'bundle' ? '100' : '180' ?>" name="name" value="<?=esc($edit['name'] ?? '')?>"></label>
        <?php if ($type === 'individual'): ?>
            <label>Category<input required maxlength="100" name="category" value="<?=esc($edit['category'] ?? '')?>"></label>
        <?php endif; ?>
        <label>Price (INR)<input required type="number" min="0" max="99999999" step="0.01" name="price" value="<?=esc((string)($edit['price'] ?? '0'))?>"></label>
        <?php if ($type === 'bundle'): ?>
            <label class="wide">Included Tests (comma-separated or one per line)
                <textarea name="included_tests" rows="5"><?=esc($edit['included_tests'] ?? '')?></textarea>
            </label>
        <?php endif; ?>
        <label class="wide">Description<textarea name="description" maxlength="5000" rows="4"><?=esc($edit['description'] ?? '')?></textarea></label>
        <button type="submit">Save <?=esc($label)?></button>
        <?php if ($edit): ?><a href="<?=esc(admin_url($redirect))?>">Cancel edit</a><?php endif; ?>
    </form>
</section>
<section class="panel">
    <h2>Existing <?=esc($type === 'individual' ? 'Individual Tests' : 'Category Bundles')?></h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><?php if ($type === 'individual'): ?><th>Category</th><?php else: ?><th>Included Tests</th><?php endif; ?><th>Price</th><th>State</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?=esc($row['name'])?></td>
                <td><?=esc($type === 'individual' ? $row['category'] : (string)($row['included_tests'] ?? ''))?></td>
                <td>₹<?=esc(number_format((float)$row['price'], 2))?></td>
                <td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
                <td>
                    <a href="<?=esc(admin_url($redirect . '&edit=' . (int)$row['id']))?>">Edit</a>
                    <form method="post" action="<?=esc(admin_url($redirect))?>" class="inline">
                        <input type="hidden" name="csrf" value="<?=esc(token())?>">
                        <input type="hidden" name="type" value="<?=esc($type)?>">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?=esc((string)$row['id'])?>">
                        <button type="submit"><?= $row['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5">No records yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
