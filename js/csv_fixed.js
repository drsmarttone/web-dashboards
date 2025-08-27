// Missing function implementations
function generateFromTemplate(templateId) {
    console.log('generateFromTemplate called with ID:', templateId);
    switchTab('generate');
    const selectElement = document.getElementById('select-template');
    if (selectElement) {
        selectElement.value = templateId;
        // Trigger change event to load any dependent data
        selectElement.dispatchEvent(new Event('change'));
    }
}

function previewGeneration() {
    console.log('previewGeneration called');
    const templateId = document.getElementById('select-template').value;
    
    if (!templateId) {
        showNotification('Please select a template first.', 'warning');
        return;
    }

    // Show loading state
    const resultsDiv = document.getElementById('generation-results');
    resultsDiv.style.display = 'block';
    resultsDiv.innerHTML = `
        <div class="alert alert-info">
            <div class="loading"></div>
            <strong>Generating Preview...</strong><br>
            Loading first few rows of data...
        </div>
    `;

    // Make API call
    apiCall('preview_csv', {
        template_id: templateId,
        limit: 5
    }).then(result => {
        if (result.success) {
            displayPreviewResults(result);
        } else {
            displayGenerationError(result.error || 'Preview failed');
        }
    }).catch(error => {
        console.error('Preview error:', error);
        displayGenerationError('Network error: ' + error.message);
    });
}