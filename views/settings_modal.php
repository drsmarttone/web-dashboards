

<?php
// $client = $client ?? '';
// $dashboard_type = $dashboard_id ?? '';
// $dashboards = $dashboards ?? [];
// $ward_name = $ward_name ?? '';
// $wards = $wards ?? [];
// $ward_cd = $ward_cd ?? '';
?>

<div class="overlay" id="overlay" onclick="hideDashboardSelector()"></div>

<div class="dashboard-selector" id="dashboardSelector">
    <h3>Settings</h3><br>
    <p>Client: <em><?php echo htmlspecialchars($client ?? ''); ?></em></p><br>
    <p>Dashboard: <em><?php echo htmlspecialchars($dashboard_type ?? ''); ?></em></p>

    <form id="settingsForm" method="POST" action="settings_submit_sqlite.php">
        <!-- Hidden field to carry client name -->
        <input type="hidden" name="client" value="<?php echo htmlspecialchars($client ?? ''); ?>">

        <!-- Dashboard type selector -->
        <select name="dashboard_type" <?php echo empty($dashboards) ? 'disabled' : ''; ?> required>
            <option value="">Select a dashboard</option>
            <?php foreach ($dashboards as $d): ?>
                <option value="<?php echo htmlspecialchars($d['id']); ?>" <?php if ((int) $d['id'] === (int) ($dashboard_type ?? -1)) echo 'selected'; ?>>
                <?php echo htmlspecialchars($d['title']); ?>
            </option>
            <?php endforeach; ?>
        </select>

        <?php if (empty($dashboards) && isset($dashboard_type)): ?>
            <input type="hidden" name="dashboard_type" value="<?php echo htmlspecialchars($dashboard_type); ?>">
        <?php endif; ?>
        
        <p>Current Ward: <em><?php echo htmlspecialchars($ward_name ?? '(none)'); ?></em></p>
        <!-- Hidden field to carry ward name -->
        <input type="hidden" name="ward_name" id="ward_name_field">

        <!-- Ward selector -->
        <select name="ward" required onchange="updateWardName(this)" <?php echo empty($wards) ? 'disabled' : ''; ?>>
            <option value="">Select a ward</option>
            <?php foreach ($wards as $w): ?>
                <option 
                    value="<?php echo htmlspecialchars($w['location_cd']); ?>"
                    data-ward-name="<?php echo htmlspecialchars($w['location']); ?>"
                    <?php if (($w['location_cd'] ?? '') === ($ward_cd ?? '')) echo 'selected'; ?>
                >
                    <?php echo htmlspecialchars($w['location']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    <br>
    <br>     
        <!-- Debug and cache settings -->
        <div>
            <label>
                <input type="checkbox" name="develop_mode" value="1" <?php if (!empty($_COOKIE['develop_mode'])) echo 'checked'; ?>>
                Developer mode
            </label>
        </div>   
        <div>
            <label>
                <input type="checkbox" name="disable_cache" value="1" <?php if (!empty($_COOKIE['disable_cache'])) echo 'checked'; ?>>
                Disable cache
            </label>
        </div>
        <!-- Submit button -->
    <br>       
        <div>
            <button type="submit" class="btn-primary">Apply</button>
            <button type="button" class="btn-secondary" onclick="hideDashboardSelector()">Cancel</button>
        </div>
    </form>
</div>

<script>
function showDashboardSelector() {
    document.getElementById("overlay").style.display = "block";
    document.getElementById("dashboardSelector").style.display = "block";
}

function hideDashboardSelector() {
    document.getElementById("overlay").style.display = "none";
    document.getElementById("dashboardSelector").style.display = "none";
}

function updateWardName(selectElement) {
    const selectedOption = selectElement.options[selectElement.selectedIndex];
    const wardName = selectedOption.getAttribute('data-ward-name') || '';
    document.getElementById('ward_name_field').value = wardName;
}
</script>
<script src="js/spinner.js"></script>
<script>
document.getElementById('settingsForm')?.addEventListener('submit', function() {
    // Hide modal
    hideDashboardSelector();
    // Show spinner overlay
    showSpinner('body', 'Applying settings...', true);
});
</script>