<?php 
// Banner defaults
if (!isset($banner_title)) {
    $banner_title = 'Patient Safety Dashboard';
}
if (!isset($include_settings_modal)) {
    $include_settings_modal = true;
}

// Include settings modal if enabled
if ($include_settings_modal) {
    view('settings_modal.php', [
        'client'         => $client,
        'dashboard_type' => $dashboard_id,    
        'dashboard_id'   => $dashboard_id,  
        'dashboards'     => $dashboards, 
        'ward_name'      => $ward_name,
        'wards'          => $wards,
        'ward_cd'        => $ward_cd,
    ]);   
}
?>

<div class="banner">

    <div class="banner-left">
        <?php if (!empty($include_settings_modal)): ?>
            <button class="settings-btn" onclick="showDashboardSelector()">⚙️ Settings</button>
        <?php else: ?>
            <a href="index.php" class="settings-btn">← Back to Dashboard</a>
        <?php endif; ?>

        <?php if (defined('develop_mode') && develop_mode && !empty($debug_errors)) : ?>
            <button id="toggleAllDebugErrors"
                    class="error-toggle-btn"
                    data-count="<?= count($debug_errors) ?>">
                Show <?= count($debug_errors) ?> Error<?= count($debug_errors) > 1 ? 's' : '' ?>
            </button>
        <?php endif; ?> 

        <?php if (defined('develop_mode') && develop_mode) : ?>    
            <div class="tools-dropdown">
                <button class="tools-btn">Tools ▾</button>
                <div class="tools-menu">
                    <a href="style_manager.php">Style Manager</a>
                    <a href="sql_segments_tester.php">Segment Tester</a>
                    <a href="dashboard_designer.php">Dashboard Designer</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="banner-center"><?= htmlspecialchars($banner_title) ?></div>

    <?php if (defined('develop_mode') && develop_mode): ?>
        <div class="banner-debug-container">
        <div class="debug-item">client: <?= htmlspecialchars($client ?? 'unknown') ?></div>
        <div class="debug-item">dashboard_id: <?= htmlspecialchars($dashboard_id ?? 'unknown') ?></div>
        <div class="debug-item">ward_name: <?= htmlspecialchars($ward_name ?? 'unknown') ?></div>
        <div class="debug-item">ward_cd: <?= htmlspecialchars($ward_cd ?? 'unknown') ?></div>
        <div class="debug-item">requires_ward: <?= $requires_ward ? 'true' : 'false' ?></div>
        <?php if (!empty($cohort_warmup)): ?>
            <div class="debug-item">CTE: <?= htmlspecialchars($cohort_warmup) ?> ms</div>
        <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="banner-right">
        <span id="countdown"></span>
    </div>

</div>