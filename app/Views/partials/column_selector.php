<form method="get" class="mb-3">
    <label><strong>Show/Hide Columns:</strong></label><br>
    <?php foreach ($allColumns as $col): ?>
        <input type="checkbox" name="columns[]" value="<?= $col ?>" <?= in_array($col, $visibleColumns) ? 'checked' : '' ?>> <?= $col ?>
    <?php endforeach; ?>
    <button type="submit" class="btn btn-sm btn-primary">Apply</button>
</form>
<form method="post" action="export.php">
    <label><strong>Export Columns:</strong></label><br>
    <?php foreach ($allColumns as $col): ?>
        <input type="checkbox" name="export_columns[]" value="<?= $col ?>"> <?= $col ?>
    <?php endforeach; ?>
    <button type="submit" class="btn btn-sm btn-success">Export</button>
</form>
