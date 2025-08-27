// CSV Framework Main Application Controller

// Tab switching
function switchTab(tabName) {
    document.querySelectorAll('.nav-tab').forEach(tab => tab.classList.remove('active'));
    document.querySelector(`.nav-tab[onclick="switchTab('${tabName}')"]`).classList.add('active');

    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    document.getElementById(`${tabName}-tab`).classList.add('active');

    if (tabName === 'manager') {
        loadTemplates();
    } else if (tabName === 'designer') {
        loadSegments();
    } else if (tabName === 'generate') {
        loadTemplateOptions();
    }
}

// Event listeners
document.addEventListener('click', function (event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('active');
    }
});

// Initialize on page load
document.addEventListener('DOMContentLoaded', function () {
    console.log('CSV Framework initializing...');
    console.log('Config:', CSV_CONFIG);

    // Initialize configuration from PHP data
    initializeConfig();

    // Load initial templates
    loadTemplates();

    console.log('CSV Framework ready');
});