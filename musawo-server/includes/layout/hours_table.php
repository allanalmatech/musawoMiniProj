<?php
/**
 * Opening-hours table used by facility registration and facility edit.
 * Expects $hoursValues: hours[weekday][closed|opens|closes] from a submitted form, or rows from the database.
 */
$hoursValues = $hoursValues ?? [];
?>
<div id="hours-table" class="table-responsive">
    <table class="table table-sm align-middle mb-0" style="max-width: 560px">
        <thead><tr><th>Day</th><th>Closed</th><th>Opens</th><th>Closes</th></tr></thead>
        <tbody>
<?php foreach (weekday_names() as $hDay => $hName):
    $hRow = is_array($hoursValues[$hDay] ?? null) ? $hoursValues[$hDay] : [];
    $hClosed = !empty($hRow['closed']);
    $hOpens = (string) ($hRow['opens'] ?? ($hDay <= 6 ? '08:00' : ''));
    $hCloses = (string) ($hRow['closes'] ?? ($hDay <= 6 ? '18:00' : ''));
?>
            <tr>
                <td><?= e($hName) ?></td>
                <td><input class="form-check-input" type="checkbox" name="hours[<?= $hDay ?>][closed]" value="1" <?= $hClosed || ($hRow === [] && $hDay === 7) ? 'checked' : '' ?> aria-label="<?= e($hName) ?> closed"></td>
                <td><input class="form-control form-control-sm" type="time" name="hours[<?= $hDay ?>][opens]" value="<?= e(substr($hOpens, 0, 5)) ?>" aria-label="<?= e($hName) ?> opens"></td>
                <td><input class="form-control form-control-sm" type="time" name="hours[<?= $hDay ?>][closes]" value="<?= e(substr($hCloses, 0, 5)) ?>" aria-label="<?= e($hName) ?> closes"></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    <div class="form-text">A closing time earlier than the opening time means the facility stays open past midnight.</div>
</div>
