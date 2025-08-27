// CSV Framework Configuration - Fixed Version
// This file should only extend the config, not redeclare it

// Global state variables
let currentTemplate = null;
let availableSegments = [];
let filteredSegments = [];
let templateColumns = [];
let allTemplates = [];
let currentSearchTerm = '';
let currentStatusFilter = 'all';

// Initialize configuration from server data
function initializeConfig() {
    // Get config from HTML data attributes
    const userElement = document.querySelector('[data-current-user]');
    const tokenElement = document.querySelector('[data-csrf-token]');
    const leagueCsvElement = document.querySelector('[data-league-csv]');
    
    if (userElement && typeof CSV_CONFIG !== 'undefined') {
        CSV_CONFIG.currentUser = userElement.dataset.currentUser;
    }
    
    if (tokenElement && typeof CSV_CONFIG !== 'undefined') {
        CSV_CONFIG.csrfToken = tokenElement.dataset.csrfToken;
    }
    
    if (leagueCsvElement && typeof CSV_CONFIG !== 'undefined') {
        CSV_CONFIG.leagueCsvAvailable = leagueCsvElement.dataset.leagueCsv === 'true';
    }
    
    console.log('Config initialized:', CSV_CONFIG);
}

// Utility functions
function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type}`;
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1001;
        min-width: 300px;
        padding: 15px;
        border-radius: 8px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    `;
    notification.textContent = message;

    document.body.appendChild(notification);

    setTimeout(() => {
        if (document.body.contains(notification)) {
            document.body.removeChild(notification);
        }
    }, 5000);
}