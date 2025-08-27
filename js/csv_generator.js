// Enhanced CSV Generation Module with League CSV Support

let csvOptions = {
    delimiter: ',',
    enclosure: '"',
    include_bom: false,
    batch_size: 100,
    max_rows: 10000,
    error_value: 'ERROR'
};

let leagueCsvAvailable = false;

function loadTemplateOptions() {
    const selectTemplate = document.getElementById('select-template');
    selectTemplate.innerHTML = '<option value="">Choose a template...</option>';

    allTemplates.forEach(template => {
        const option = document.createElement('option');
        option.value = template.id;

        // Add metadata to option text
        let optionText = template.title;
        if (template.last_run_duration) {
            optionText += ` (Last run: ${(template.last_run_duration / 1000).toFixed(1)}s)`;
        }

        option.textContent = optionText;
        option.title = `Created: ${new Date(template.when_created).toLocaleDateString()} by ${template.created_by || 'Unknown'}`;

        selectTemplate.appendChild(option);
    });

    // Load CSV options
    loadCSVOptions();
}

async function loadCSVOptions() {
    try {
        const result = await apiCall('get_csv_options');
        
        if (result.success) {
            leagueCsvAvailable = result.league_csv_available;
            
            // Show enhanced options if League CSV is available
            if (leagueCsvAvailable) {
                showEnhancedOptions(result.options);
            } else {
                showBasicOptions();
            }
        }
    } catch (error) {
        console.error('Error loading CSV options:', error);
        showBasicOptions();
    }
}

function showEnhancedOptions(options) {
    const generatorTab = document.getElementById('generate-tab');
    
    // Add enhanced options UI
    const optionsHTML = `
        <div class="card" id="csv-options-card" style="margin-top: 1rem;">
            <div class="card-header">
                <div class="flex-between">
                    <h4>📊 CSV Generation Options (League CSV)</h4>
                    <button type="button" class="btn btn-secondary btn-small" onclick="resetCSVOptions()">Reset</button>
                </div>
            </div>
            <div class="card-body">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                    
                    <div class="form-group">
                        <label for="csv-delimiter">Field Delimiter</label>
                        <select id="csv-delimiter" class="form-control" onchange="updateCSVOptions()">
                            ${Object.entries(options.delimiters).map(([value, label]) => 
                                `<option value="${value}" ${value === ',' ? 'selected' : ''}>${label}</option>`
                            ).join('')}
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="csv-enclosure">Field Enclosure</label>
                        <select id="csv-enclosure" class="form-control" onchange="updateCSVOptions()">
                            ${Object.entries(options.enclosures).map(([value, label]) => 
                                `<option value="${value}" ${value === '"' ? 'selected' : ''}>${label}</option>`
                            ).join('')}
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="csv-max-rows">Row Limit</label>
                        <input type="number" id="csv-max-rows" class="form-control" value="10000" min="1" max="100000" onchange="updateCSVOptions()">
                        <small class="text-muted">Safety limit to prevent memory issues</small>
                    </div>

                    <div class="form-group">
                        <label for="csv-batch-size">Batch Size</label>
                        <input type="number" id="csv-batch-size" class="form-control" value="100" min="10" max="1000" onchange="updateCSVOptions()">
                        <small class="text-muted">Rows processed at once</small>
                    </div>

                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem; margin-top: 1rem;">
                    
                    <div class="form-group">
                        <label>
                            <input type="checkbox" id="csv-include-bom" onchange="updateCSVOptions()">
                            Include UTF-8 BOM
                        </label>
                        <small class="text-muted">Better Excel compatibility</small>
                    </div>

                    <div class="form-group">
                        <label for="csv-error-value">Error Placeholder</label>
                        <input type="text" id="csv-error-value" class="form-control" value="ERROR" onchange="updateCSVOptions()">
                        <small class="text-muted">Value shown when processing fails</small>
                    </div>

                </div>

                <div class="alert alert-info" style="margin-top: 1rem;">
                    <strong>🎉 League CSV Enhanced Features Available:</strong>
                    <ul style="margin: 0.5rem 0; padding-left: 1.5rem;">
                        <li>Advanced CSV formatting and encoding options</li>
                        <li>File format conversion (CSV → JSON, XML)</li>
                        <li>CSV analysis and validation tools</li>
                        <li>Better memory management for large files</li>
                    </ul>
                </div>
            </div>
        </div>
    `;

    // Insert options card after the main generate card
    const generateCard = generatorTab.querySelector('.card');
    generateCard.insertAdjacentHTML('afterend', optionsHTML);
}

function showBasicOptions() {
    const generatorTab = document.getElementById('generate-tab');
    
    // Add basic options notice
    const noticeHTML = `
        <div class="card" id="csv-options-card" style="margin-top: 1rem;">
            <div class="card-header">
                <h4>📄 Basic CSV Options</h4>
            </div>
            <div class="card-body">
                <div class="alert alert-warning">
                    <strong>⚠️ League CSV not available</strong><br>
                    Using fallback mode with basic CSV functionality.<br>
                    <strong>To enable enhanced features:</strong>
                    <pre style="margin-top: 0.5rem;">composer require league/csv</pre>
                </div>
                
                <div class="form-group">
                    <label for="csv-max-rows-basic">Row Limit</label>
                    <input type="number" id="csv-max-rows-basic" class="form-control" value="1000" min="1" max="10000">
                    <small class="text-muted">Safety limit for fallback mode</small>
                </div>
            </div>
        </div>
    `;

    // Insert options card after the main generate card
    const generateCard = generatorTab.querySelector('.card');
    generateCard.insertAdjacentHTML('afterend', noticeHTML);
}

function updateCSVOptions() {
    if (leagueCsvAvailable) {
        csvOptions = {
            delimiter: document.getElementById('csv-delimiter')?.value || ',',
            enclosure: document.getElementById('csv-enclosure')?.value || '"',
            include_bom: document.getElementById('csv-include-bom')?.checked || false,
            batch_size: parseInt(document.getElementById('csv-batch-size')?.value) || 100,
            max_rows: parseInt(document.getElementById('csv-max-rows')?.value) || 10000,
            error_value: document.getElementById('csv-error-value')?.value || 'ERROR'
        };
    } else {
        csvOptions = {
            max_rows: parseInt(document.getElementById('csv-max-rows-basic')?.value) || 1000
        };
    }
    
    console.log('CSV options updated:', csvOptions);
}

function resetCSVOptions() {
    if (leagueCsvAvailable) {
        document.getElementById('csv-delimiter').value = ',';
        document.getElementById('csv-enclosure').value = '"';
        document.getElementById('csv-include-bom').checked = false;
        document.getElementById('csv-batch-size').value = 100;
        document.getElementById('csv-max-rows').value = 10000;
        document.getElementById('csv-error-value').value = 'ERROR';
    } else {
        document.getElementById('csv-max-rows-basic').value = 1000;
    }
    
    updateCSVOptions();
    showNotification('CSV options reset to defaults', 'info');
}

function generateCSV() {
    const templateId = document.getElementById('select-template').value;

    if (!templateId) {
        showNotification('Please select a template first.', 'warning');
        return;
    }

    // Update options before generation
    updateCSVOptions();

    // Show loading state
    const resultsDiv = document.getElementById('generation-results');
    resultsDiv.style.display = 'block';
    
    const loadingMessage = leagueCsvAvailable 
        ? 'Generating CSV with League CSV enhanced features...'
        : 'Generating CSV with basic functionality...';
        
    resultsDiv.innerHTML = `
        <div class="alert alert-info">
            <div class="loading"></div>
            <strong>${loadingMessage}</strong><br>
            This may take a few moments depending on the size of your data.
            ${leagueCsvAvailable ? '<br><small>Using batched processing for optimal performance.</small>' : ''}
        </div>
    `;

    // Prepare generation data
    const generationData = {
        template_id: templateId,
        format: 'csv',
        ...csvOptions
    };

    // Make API call to generate CSV
    apiCall('generate_csv', generationData)
        .then(result => {
            if (result.success) {
                displayGenerationSuccess(result);
            } else {
                displayGenerationError(result.error || 'Generation failed');
            }
        })
        .catch(error => {
            console.error('Generation error:', error);
            displayGenerationError('Network error occurred during generation');
        });
}

function previewGeneration() {
    const templateId = document.getElementById('select-template').value;

    if (!templateId) {
        showNotification('Please select a template first.', 'warning');
        return;
    }

    // Update options before preview
    updateCSVOptions();

    // Show loading state
    const resultsDiv = document.getElementById('generation-results');
    resultsDiv.style.display = 'block';
    resultsDiv.innerHTML = `
        <div class="alert alert-info">
            <div class="loading"></div>
            <strong>Generating Preview...</strong><br>
            Loading first few rows with real segment execution...
            ${leagueCsvAvailable ? '<br><small>Using League CSV for enhanced preview.</small>' : ''}
        </div>
    `;

    // Prepare preview data
    const previewData = {
        template_id: templateId,
        limit: 5,
        ...csvOptions
    };

    // Make API call to preview CSV data
    apiCall('preview_csv', previewData)
        .then(result => {
            console.log('Preview API result:', result);
            
            if (result.success) {
                displayPreviewResults(result);
            } else {
                displayGenerationError(result.error || 'Preview failed');
            }
        })
        .catch(error => {
            console.error('Preview error:', error);
            displayGenerationError('Network error occurred during preview: ' + error.message);
        });
}

function displayGenerationSuccess(result) {
    const resultsDiv = document.getElementById('generation-results');

    const methodBadge = result.method === 'fallback' 
        ? '<span style="background: #ffc107; color: #856404; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.8rem;">Fallback Mode</span>'
        : '<span style="background: #28a745; color: white; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.8rem;">League CSV</span>';

    const successHTML = `
        <div class="alert alert-success">
            <div class="flex-between" style="align-items: flex-start;">
                <h4>✅ CSV Generated Successfully!</h4>
                ${methodBadge}
            </div>
            
            <div class="generation-stats">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin: 1rem 0;">
                    <div class="stat-item">
                        <strong>Records:</strong> ${result.record_count.toLocaleString()}
                    </div>
                    <div class="stat-item">
                        <strong>Columns:</strong> ${result.column_count}
                    </div>
                    <div class="stat-item">
                        <strong>File Size:</strong> ${result.filesize}
                    </div>
                    <div class="stat-item">
                        <strong>Generation Time:</strong> ${(result.duration_ms / 1000).toFixed(1)}s
                    </div>
                </div>
            </div>

            ${result.warnings && result.warnings.length > 0 ? `
                <div class="alert alert-warning" style="margin: 1rem 0;">
                    <strong>⚠️ Warnings:</strong>
                    <ul style="margin: 0.5rem 0; padding-left: 1.5rem;">
                        ${result.warnings.map(warning => `<li>${warning}</li>`).join('')}
                    </ul>
                </div>
            ` : ''}

            <div style="margin-top: 1rem;">
                <a href="${result.download_url}" class="btn btn-primary" download>
                    📥 Download CSV File
                </a>
                <button type="button" class="btn btn-secondary" onclick="analyzeGeneratedFile('${result.filename}')">
                    📊 Analyze File
                </button>
                ${leagueCsvAvailable ? `
                    <button type="button" class="btn btn-secondary" onclick="showConversionOptions('${result.filename}')">
                        🔄 Convert Format
                    </button>
                ` : ''}
            </div>
        </div>
    `;

    resultsDiv.innerHTML = successHTML;
}

function displayPreviewResults(result) {
    const resultsDiv = document.getElementById('generation-results');

    if (!result.preview_data || result.preview_data.length === 0) {
        resultsDiv.innerHTML = `
            <div class="alert alert-warning">
                <h4>⚠️ No Data Found</h4>
                <p>No records were found matching your criteria. Please check:</p>
                <ul>
                    <li>Template cohort SQL is properly configured</li>
                    <li>Data exists for the specified criteria</li>
                    <li>Database connection is working</li>
                </ul>
            </div>
        `;
        return;
    }

    // Extract headers (first row) and data rows
    const headers = result.preview_data[0];
    const dataRows = result.preview_data.slice(1);

    const methodBadge = result.method === 'fallback' 
        ? '<span style="background: #ffc107; color: #856404; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.8rem;">Fallback</span>'
        : '<span style="background: #28a745; color: white; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.8rem;">League CSV</span>';

    let previewHTML = `
        <div class="alert alert-success">
            <div class="flex-between" style="align-items: flex-start;">
                <h4>👁️ CSV Preview</h4>
                ${methodBadge}
            </div>
            <div class="preview-stats">
                <p><strong>Total Records:</strong> ${result.total_records ? result.total_records.toLocaleString() : 'Unknown'} 
                   • <strong>Columns:</strong> ${headers.length}
                   • <strong>Showing:</strong> First ${dataRows.length} rows</p>
                ${result.duration_ms ? `<p><strong>Generation Time:</strong> ${(result.duration_ms / 1000).toFixed(1)}s</p>` : ''}
            </div>
        </div>
        
        <div class="preview-table-container" style="max-height: 400px; overflow: auto; border: 1px solid #dee2e6; border-radius: 8px; margin-top: 1rem;">
            <table class="table" style="margin: 0;">
                <thead style="position: sticky; top: 0; background: #f8f9fa; z-index: 10;">
                    <tr>
                        ${headers.map(header => `<th style="white-space: nowrap; padding: 0.75rem;">${escapeHtml(header)}</th>`).join('')}
                    </tr>
                </thead>
                <tbody>
    `;

    // Add data rows
    dataRows.forEach((row, index) => {
        previewHTML += '<tr>';
        row.forEach(cell => {
            const cellValue = cell === null || cell === undefined || cell === '' ?
                '<span style="color: #6c757d; font-style: italic;">NULL</span>' :
                escapeHtml(String(cell));
            previewHTML += `<td style="padding: 0.5rem; border-top: 1px solid #dee2e6;">${cellValue}</td>`;
        });
        previewHTML += '</tr>';
    });

    previewHTML += `
                </tbody>
            </table>
        </div>
        
        <div style="margin-top: 1rem; padding: 1rem; background: #f8f9fa; border-radius: 8px;">
            <p><strong>Next Steps:</strong></p>
            <div class="flex" style="margin-top: 0.5rem;">
                <button type="button" class="btn btn-primary" onclick="generateFullCSV()">
                    📊 Generate Full CSV
                </button>
                <button type="button" class="btn btn-secondary" onclick="modifyTemplate()">
                    ✏️ Modify Template
                </button>
                ${leagueCsvAvailable ? `
                    <button type="button" class="btn btn-secondary" onclick="showAdvancedOptions()">
                        ⚙️ Advanced Options
                    </button>
                ` : ''}
            </div>
        </div>
    `;

    // Show performance information if available
    if (result.performance_info) {
        previewHTML += `
            <div style="margin-top: 1rem; padding: 1rem; background: #e3f2fd; border-radius: 8px; border-left: 4px solid #2196f3;">
                <h5>Performance Information:</h5>
                <ul style="margin: 0.5rem 0; padding-left: 1.5rem;">
                    <li><strong>Success Rate:</strong> ${result.performance_info.success_rate}%</li>
                    <li><strong>Average Time per Row:</strong> ${result.performance_info.avg_time_per_row}ms</li>
                    <li><strong>Total Segments Executed:</strong> ${result.performance_info.total_segments_executed}</li>
                </ul>
            </div>
        `;
    }

    // Show errors if any
    if (result.has_errors && result.processing_errors) {
        previewHTML += `
            <div style="margin-top: 1rem; padding: 1rem; background: #fff3cd; border-radius: 8px; border-left: 4px solid #ffc107;">
                <h5>⚠️ Processing Warnings:</h5>
                <p><strong>${result.processing_errors.length}</strong> rows had issues during processing:</p>
                <ul style="margin: 0.5rem 0; padding-left: 1.5rem; max-height: 150px; overflow-y: auto;">
                    ${result.processing_errors.slice(0, 5).map(error => 
                        `<li>Row ${error.row_number} (Patient: ${error.patient_id}): ${error.errors.length} error(s)</li>`
                    ).join('')}
                    ${result.processing_errors.length > 5 ? `<li>... and ${result.processing_errors.length - 5} more</li>` : ''}
                </ul>
            </div>
        `;
    }

    resultsDiv.innerHTML = previewHTML;
}

function displayGenerationError(error) {
    const resultsDiv = document.getElementById('generation-results');

    resultsDiv.innerHTML = `
        <div class="alert alert-danger">
            <h4>❌ Generation Failed</h4>
            <p><strong>Error:</strong> ${escapeHtml(error)}</p>
            <div style="margin-top: 1rem;">
                <button type="button" class="btn btn-secondary" onclick="troubleshootGeneration()">
                    🔧 Troubleshoot
                </button>
                <button type="button" class="btn btn-primary" onclick="retryGeneration()">
                    🔄 Retry
                </button>
                ${leagueCsvAvailable ? `
                    <button type="button" class="btn btn-secondary" onclick="tryFallbackMode()">
                        ⚡ Try Fallback Mode
                    </button>
                ` : ''}
            </div>
        </div>
    `;
}

// Enhanced file analysis with League CSV
async function analyzeGeneratedFile(filename) {
    if (!leagueCsvAvailable) {
        showNotification('File analysis requires League CSV library', 'warning');
        return;
    }

    try {
        const result = await apiCall('analyze_csv', {
            filename: filename,
            delimiter: csvOptions.delimiter,
            enclosure: csvOptions.enclosure,
            analysis_limit: 1000
        });

        if (result.success) {
            displayAnalysisResults(result.analysis, filename);
        } else {
            showNotification('Analysis failed: ' + result.error, 'error');
        }
    } catch (error) {
        console.error('Analysis error:', error);
        showNotification('Analysis error occurred', 'error');
    }
}

function displayAnalysisResults(analysis, filename) {
    const modal = document.createElement('div');
    modal.className = 'modal active';
    modal.innerHTML = `
        <div class="modal-content" style="max-width: 900px;">
            <h3>📊 CSV Analysis: ${filename}</h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin: 1rem 0;">
                <div class="stat-card">
                    <h4>File Info</h4>
                    <p><strong>Size:</strong> ${analysis.file_info.filesize}</p>
                    <p><strong>Rows:</strong> ${analysis.file_info.total_rows.toLocaleString()}</p>
                    <p><strong>Columns:</strong> ${analysis.file_info.total_columns}</p>
                </div>
                
                <div class="stat-card">
                    <h4>Data Quality</h4>
                    <p><strong>Empty Rows:</strong> ${analysis.data_quality.empty_rows}</p>
                    <p><strong>Null Values:</strong> ${analysis.data_quality.null_values}</p>
                </div>
            </div>

            <div style="margin-top: 1.5rem;">
                <h4>Column Analysis</h4>
                <div style="max-height: 300px; overflow-y: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Column</th>
                                <th>Type</th>
                                <th>Null Count</th>
                                <th>Unique Values</th>
                                <th>Sample Data</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${Object.entries(analysis.columns).map(([column, info]) => `
                                <tr>
                                    <td><strong>${column}</strong></td>
                                    <td>${info.type}</td>
                                    <td>${info.null_count}</td>
                                    <td>${info.unique_count}</td>
                                    <td><small>${info.sample_values.slice(0, 3).join(', ')}</small></td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="margin-top: 2rem; text-align: right;">
                <button type="button" class="btn btn-secondary" onclick="closeAnalysisModal()">
                    Close
                </button>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
    window.currentAnalysisModal = modal;
}

function closeAnalysisModal() {
    if (window.currentAnalysisModal) {
        document.body.removeChild(window.currentAnalysisModal);
        window.currentAnalysisModal = null;
    }
}

// Format conversion functionality
function showConversionOptions(filename) {
    if (!leagueCsvAvailable) {
        showNotification('Format conversion requires League CSV library', 'warning');
        return;
    }

    const modal = document.createElement('div');
    modal.className = 'modal active';
    modal.innerHTML = `
        <div class="modal-content">
            <h3>🔄 Convert CSV Format</h3>
            <p>Convert <strong>${filename}</strong> to another format:</p>
            
            <div class="form-group">
                <label for="conversion-format">Output Format</label>
                <select id="conversion-format" class="form-control">
                    <option value="json">JSON</option>
                    <option value="xml">XML</option>
                </select>
            </div>

            <div class="form-group">
                <label>
                    <input type="checkbox" id="conversion-compact">
                    Compact output (remove extra formatting)
                </label>
            </div>

            <div style="margin-top: 2rem;">
                <button type="button" class="btn btn-primary" onclick="convertFile('${filename}')">
                    Convert File
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeConversionModal()">
                    Cancel
                </button>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
    window.currentConversionModal = modal;
}

async function convertFile(filename) {
    const format = document.getElementById('conversion-format').value;
    const compact = document.getElementById('conversion-compact').checked;

    try {
        const result = await apiCall('convert_csv', {
            filename: filename,
            output_format: format,
            compact: compact,
            delimiter: csvOptions.delimiter,
            enclosure: csvOptions.enclosure
        });

        if (result.success) {
            showNotification(`File converted to ${format.toUpperCase()} successfully!`, 'success');
            closeConversionModal();
            
            // Show download link
            setTimeout(() => {
                if (confirm(`Download converted file (${result.filename})?`)) {
                    window.open(`csv_download.php?file=${encodeURIComponent(result.filename)}`, '_blank');
                }
            }, 500);
        } else {
            showNotification('Conversion failed: ' + result.error, 'error');
        }
    } catch (error) {
        console.error('Conversion error:', error);
        showNotification('Conversion error occurred', 'error');
    }
}

function closeConversionModal() {
    if (window.currentConversionModal) {
        document.body.removeChild(window.currentConversionModal);
        window.currentConversionModal = null;
    }
}

function showAdvancedOptions() {
    const modal = document.createElement('div');
    modal.className = 'modal active';
    modal.innerHTML = `
        <div class="modal-content">
            <h3>⚙️ Advanced CSV Options</h3>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
                <div>
                    <h4>Format Settings</h4>
                    <div class="form-group">
                        <label for="adv-delimiter">Field Delimiter</label>
                        <select id="adv-delimiter" class="form-control">
                            <option value="," ${csvOptions.delimiter === ',' ? 'selected' : ''}>Comma (,)</option>
                            <option value=";" ${csvOptions.delimiter === ';' ? 'selected' : ''}>Semicolon (;)</option>
                            <option value="\t" ${csvOptions.delimiter === '\t' ? 'selected' : ''}>Tab</option>
                            <option value="|" ${csvOptions.delimiter === '|' ? 'selected' : ''}>Pipe (|)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="adv-enclosure">Field Enclosure</label>
                        <select id="adv-enclosure" class="form-control">
                            <option value='"' ${csvOptions.enclosure === '"' ? 'selected' : ''}>Double Quote (")</option>
                            <option value="'" ${csvOptions.enclosure === "'" ? 'selected' : ''}>Single Quote (')</option>
                            <option value="" ${csvOptions.enclosure === '' ? 'selected' : ''}>None</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>
                            <input type="checkbox" id="adv-include-bom" ${csvOptions.include_bom ? 'checked' : ''}>
                            Include UTF-8 BOM (Excel compatibility)
                        </label>
                    </div>
                </div>

                <div>
                    <h4>Performance Settings</h4>
                    <div class="form-group">
                        <label for="adv-batch-size">Batch Size</label>
                        <input type="number" id="adv-batch-size" class="form-control" value="${csvOptions.batch_size}" min="10" max="1000">
                        <small class="text-muted">Rows processed at once</small>
                    </div>

                    <div class="form-group">
                        <label for="adv-max-rows">Maximum Rows</label>
                        <input type="number" id="adv-max-rows" class="form-control" value="${csvOptions.max_rows}" min="100" max="100000">
                        <small class="text-muted">Safety limit</small>
                    </div>

                    <div class="form-group">
                        <label for="adv-error-value">Error Placeholder</label>
                        <input type="text" id="adv-error-value" class="form-control" value="${csvOptions.error_value}">
                        <small class="text-muted">Value used when processing fails</small>
                    </div>
                </div>
            </div>

            <div style="margin-top: 2rem; text-align: right;">
                <button type="button" class="btn btn-primary" onclick="applyAdvancedOptions()">
                    Apply Settings
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeAdvancedOptionsModal()">
                    Cancel
                </button>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
    window.currentAdvancedModal = modal;
}

function applyAdvancedOptions() {
    csvOptions = {
        delimiter: document.getElementById('adv-delimiter').value,
        enclosure: document.getElementById('adv-enclosure').value,
        include_bom: document.getElementById('adv-include-bom').checked,
        batch_size: parseInt(document.getElementById('adv-batch-size').value),
        max_rows: parseInt(document.getElementById('adv-max-rows').value),
        error_value: document.getElementById('adv-error-value').value
    };

    // Update the main options UI if it exists
    updateMainOptionsUI();
    
    closeAdvancedOptionsModal();
    showNotification('Advanced options applied', 'success');
}

function updateMainOptionsUI() {
    if (document.getElementById('csv-delimiter')) {
        document.getElementById('csv-delimiter').value = csvOptions.delimiter;
        document.getElementById('csv-enclosure').value = csvOptions.enclosure;
        document.getElementById('csv-include-bom').checked = csvOptions.include_bom;
        document.getElementById('csv-batch-size').value = csvOptions.batch_size;
        document.getElementById('csv-max-rows').value = csvOptions.max_rows;
        document.getElementById('csv-error-value').value = csvOptions.error_value;
    }
}

function closeAdvancedOptionsModal() {
    if (window.currentAdvancedModal) {
        document.body.removeChild(window.currentAdvancedModal);
        window.currentAdvancedModal = null;
    }
}

function tryFallbackMode() {
    // Force fallback mode by temporarily disabling League CSV detection
    const originalApiCall = window.apiCall;
    
    window.apiCall = async function(action, data = {}) {
        if (action === 'generate_csv') {
            data.force_fallback = true;
        }
        return originalApiCall(action, data);
    };

    // Generate with fallback
    generateCSV();
    
    // Restore original API call
    setTimeout(() => {
        window.apiCall = originalApiCall;
    }, 1000);
}

// Legacy compatibility functions
function generateFullCSV() {
    const resultsDiv = document.getElementById('generation-results');
    resultsDiv.innerHTML = '';
    generateCSV();
}

function modifyTemplate() {
    const templateId = document.getElementById('select-template').value;
    if (templateId) {
        editTemplate(templateId);
    } else {
        switchTab('designer');
    }
}

function retryGeneration() {
    const resultsDiv = document.getElementById('generation-results');
    resultsDiv.style.display = 'none';

    setTimeout(() => {
        previewGeneration();
    }, 500);
}

function troubleshootGeneration() {
    const templateId = document.getElementById('select-template').value;
    showTroubleshootingModal(templateId);
}

function generateFromTemplate(templateId) {
    switchTab('generate');
    document.getElementById('select-template').value = templateId;
    loadCSVOptions(); // Reload options for this template
}

function debugCohortData() {
    try {
        apiCall('debug_cohort_data', {}).then(result => {
            console.log('=== COHORT DEBUG ===');
            console.log('Simple test:', result.simple_test);
            console.log('Debug info:', result.debug_info);

            const debugMessage = [
                `PHP Version: ${result.debug_info.php_version}`,
                `Oracle Client: ${result.debug_info.oracle_client}`,
                `League CSV: ${result.debug_info.league_csv}`
            ].join(' • ');

            showNotification('Debug info logged to console. ' + debugMessage, 'info');
        });
    } catch (error) {
        console.error('Debug failed:', error);
        showNotification('Debug failed: ' + error.message, 'error');
    }
}

// File management functions (enhanced with League CSV)
function showFileManager() {
    const fileSection = document.getElementById('file-management-section');
    fileSection.style.display = 'block';
    loadFileList();
}

function hideFileManager() {
    document.getElementById('file-management-section').style.display = 'none';
}

async function loadFileList() {
    const container = document.getElementById('file-list-container');
    container.innerHTML = '<div class="loading"></div> Loading files...';

    try {
        // This would typically call a file listing API
        // For now, show a placeholder
        container.innerHTML = `
            <div class="alert alert-info">
                <strong>File Management</strong><br>
                File listing functionality to be implemented. Features will include:
                <ul style="margin: 0.5rem 0; padding-left: 1.5rem;">
                    <li>List all generated CSV files</li>
                    <li>File size and creation date</li>
                    <li>Quick download and analysis</li>
                    <li>Batch operations (delete, convert)</li>
                    ${leagueCsvAvailable ? '<li>Advanced file operations with League CSV</li>' : ''}
                </ul>
            </div>
        `;
    } catch (error) {
        container.innerHTML = '<div class="alert alert-danger">Error loading file list</div>';
    }
}

// Troubleshooting functions
function showTroubleshootingModal(templateId) {
    const modal = document.createElement('div');
    modal.className = 'modal active';
    modal.innerHTML = `
        <div class="modal-content">
            <h3>🔧 Generation Troubleshooting</h3>
            
            <div class="troubleshoot-section">
                <h4>1. Check Template Configuration</h4>
                <button type="button" class="btn btn-secondary btn-small" onclick="editTemplate(${templateId})">
                    Edit Template
                </button>
                <p><small>Verify cohort SQL and column configurations</small></p>
            </div>
            
            <div class="troubleshoot-section" style="margin-top: 1.5rem;">
                <h4>2. Test Database Connection</h4>
                <button type="button" class="btn btn-secondary btn-small" onclick="testConnection()">
                    Test Connection
                </button>
                <p><small>Verify Oracle database connectivity</small></p>
            </div>
            
            <div class="troubleshoot-section" style="margin-top: 1.5rem;">
                <h4>3. Check CSV Library Status</h4>
                <div style="margin: 0.5rem 0;">
                    <strong>League CSV:</strong> 
                    <span style="color: ${leagueCsvAvailable ? '#28a745' : '#dc3545'};">
                        ${leagueCsvAvailable ? '✅ Available' : '❌ Not Available'}
                    </span>
                </div>
                ${!leagueCsvAvailable ? `
                    <div class="alert alert-warning" style="margin: 0.5rem 0;">
                        <strong>Install League CSV for enhanced features:</strong>
                        <pre style="margin-top: 0.5rem;">composer require league/csv</pre>
                    </div>
                ` : ''}
            </div>
            
            <div class="troubleshoot-section" style="margin-top: 1.5rem;">
                <h4>4. System Information</h4>
                <button type="button" class="btn btn-secondary btn-small" onclick="debugCohortData()">
                    Debug System
                </button>
                <p><small>Check PHP version, extensions, and connectivity</small></p>
            </div>
            
            <div id="troubleshoot-results" style="margin-top: 1.5rem;"></div>
            
            <div style="margin-top: 2rem; text-align: right;">
                <button type="button" class="btn btn-secondary" onclick="closeTroubleshootingModal()">
                    Close
                </button>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
    window.currentTroubleshootModal = modal;
}

function closeTroubleshootingModal() {
    if (window.currentTroubleshootModal) {
        document.body.removeChild(window.currentTroubleshootModal);
        window.currentTroubleshootModal = null;
    }
}

function testConnection() {
    const resultsDiv = document.getElementById('troubleshoot-results');
    resultsDiv.innerHTML = '<div class="loading"></div> Testing database connection...';

    apiCall('test_connection').then(result => {
        if (result.success) {
            resultsDiv.innerHTML = `
                <div class="alert alert-success">
                    <strong>✅ Database Connected</strong><br>
                    Connected as: ${result.database_user}<br>
                    Server time: ${result.connection_time}
                </div>
            `;
        } else {
            resultsDiv.innerHTML = `
                <div class="alert alert-danger">
                    <strong>❌ Connection Failed</strong><br>
                    ${result.error || 'Unable to connect to Oracle database'}
                </div>
            `;
        }
    }).catch(error => {
        resultsDiv.innerHTML = `
            <div class="alert alert-danger">
                <strong>❌ Connection Error</strong><br>
                ${error.message}
            </div>
        `;
    });
}

// Enhanced statistics functions
function showStatistics() {
    const statsSection = document.getElementById('statistics-section');
    statsSection.style.display = 'block';
    loadGenerationStats();
}

function hideStatistics() {
    document.getElementById('statistics-section').style.display = 'none';
}

async function loadGenerationStats() {
    const container = document.getElementById('stats-container');
    container.innerHTML = '<div class="loading"></div> Loading statistics...';

    try {
        // This would typically call a stats API
        const mockStats = {
            total_generations: 45,
            avg_generation_time: 2340,
            league_csv_usage: leagueCsvAvailable ? 85 : 0,
            fallback_usage: leagueCsvAvailable ? 15 : 100,
            total_records_exported: 15420,
            average_file_size: '2.3 MB'
        };

        const statsHTML = `
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                <div class="stat-card" style="background: #f8f9fa; padding: 1rem; border-radius: 8px;">
                    <h4>Total Generations</h4>
                    <p style="font-size: 2rem; font-weight: bold; color: #007bff;">${mockStats.total_generations}</p>
                </div>
                
                <div class="stat-card" style="background: #f8f9fa; padding: 1rem; border-radius: 8px;">
                    <h4>Avg Generation Time</h4>
                    <p style="font-size: 2rem; font-weight: bold; color: #28a745;">${(mockStats.avg_generation_time / 1000).toFixed(1)}s</p>
                </div>
                
                <div class="stat-card" style="background: #f8f9fa; padding: 1rem; border-radius: 8px;">
                    <h4>Records Exported</h4>
                    <p style="font-size: 2rem; font-weight: bold; color: #17a2b8;">${mockStats.total_records_exported.toLocaleString()}</p>
                </div>
                
                <div class="stat-card" style="background: #f8f9fa; padding: 1rem; border-radius: 8px;">
                    <h4>Avg File Size</h4>
                    <p style="font-size: 2rem; font-weight: bold; color: #6f42c1;">${mockStats.average_file_size}</p>
                </div>
            </div>

            ${leagueCsvAvailable ? `
                <div class="card" style="margin-top: 2rem;">
                    <div class="card-header">
                        <h4>Library Usage</h4>
                    </div>
                    <div class="card-body">
                        <div style="display: flex; gap: 2rem;">
                            <div style="flex: 1;">
                                <strong>League CSV:</strong> ${mockStats.league_csv_usage}%
                                <div style="background: #e9ecef; height: 20px; border-radius: 10px; overflow: hidden; margin-top: 0.5rem;">
                                    <div style="background: #28a745; height: 100%; width: ${mockStats.league_csv_usage}%; border-radius: 10px;"></div>
                                </div>
                            </div>
                            <div style="flex: 1;">
                                <strong>Fallback Mode:</strong> ${mockStats.fallback_usage}%
                                <div style="background: #e9ecef; height: 20px; border-radius: 10px; overflow: hidden; margin-top: 0.5rem;">
                                    <div style="background: #ffc107; height: 100%; width: ${mockStats.fallback_usage}%; border-radius: 10px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            ` : ''}

            <div class="alert alert-info" style="margin-top: 1rem;">
                <strong>💡 Performance Tips:</strong>
                <ul style="margin: 0.5rem 0; padding-left: 1.5rem;">
                    <li>Use appropriate batch sizes (50-200 rows) for optimal performance</li>
                    <li>Set reasonable row limits to prevent memory issues</li>
                    ${leagueCsvAvailable ? '<li>League CSV provides better memory management for large files</li>' : '<li>Consider installing League CSV for enhanced performance</li>'}
                    <li>Monitor generation times and adjust settings accordingly</li>
                </ul>
            </div>
        `;

        container.innerHTML = statsHTML;
    } catch (error) {
        container.innerHTML = '<div class="alert alert-danger">Error loading statistics</div>';
    }
}

function refreshStats() {
    loadGenerationStats();
}

// Utility functions for enhanced features
function refreshFileList() {
    loadFileList();
}

function cleanupOldFiles() {
    if (confirm('This will remove CSV files older than 7 days. Continue?')) {
        // This would typically call a cleanup API
        showNotification('File cleanup functionality to be implemented', 'info');
    }
}

// Initialize enhanced features when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    // Check for League CSV availability on page load
    setTimeout(loadCSVOptions, 1000);

    // Add CSS styles for new components
    const style = document.createElement('style');
    style.textContent = `
        .stat-card {
            transition: transform 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .troubleshoot-section {
            padding: 1rem;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            background: #f8f9fa;
        }
        
        .modal-content {
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .preview-table-container {
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .generation-stats {
            background: rgba(40, 167, 69, 0.1);
            border-radius: 8px;
            padding: 1rem;
        }
        
        .stat-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0;
            border-bottom: 1px solid rgba(0,0,0,0.1);
        }
        
        .stat-item:last-child {
            border-bottom: none;
        }

        @media (max-width: 768px) {
            .modal-content {
                margin: 1rem;
                max-width: calc(100% - 2rem);
            }
            
            .generation-stats > div {
                grid-template-columns: 1fr !important;
            }
        }
    `;
    document.head.appendChild(style);
});

// Export functions for external use
window.csvEnhanced = {
    generateCSV,
    previewGeneration,
    analyzeGeneratedFile,
    showConversionOptions,
    updateCSVOptions,
    resetCSVOptions,
    leagueCsvAvailable: () => leagueCsvAvailable
};
// CSV Framework - Global Function Fixes
// Add this code to the END of csv_generator.js or create a new file js/csv_global_fixes.js

// Make functions globally accessible for HTML onclick handlers
window.generateFromTemplate = function(templateId) {
    console.log('generateFromTemplate called with ID:', templateId);
    switchTab('generate');
    const selectElement = document.getElementById('select-template');
    if (selectElement) {
        selectElement.value = templateId;
        // Optionally trigger any change events
        selectElement.dispatchEvent(new Event('change'));
    }
};

window.previewGeneration = function() {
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

    // Make API call to preview CSV data
    apiCall('preview_csv', {
        template_id: templateId,
        limit: 5
    }).then(result => {
        console.log('Preview API result:', result);
        
        if (result.success) {
            displayPreviewResults(result);
        } else {
            displayGenerationError(result.error || 'Preview failed');
        }
    }).catch(error => {
        console.error('Preview error:', error);
        displayGenerationError('Network error occurred during preview: ' + error.message);
    });
};

window.editTemplate = function(templateId) {
    console.log('editTemplate called with ID:', templateId);
    // Call the existing editTemplate function if it exists
    if (typeof editTemplate === 'function') {
        editTemplate(templateId);
    } else {
        // Basic implementation
        switchTab('designer');
        showNotification('Edit template functionality loading...', 'info');
    }
};

window.deleteTemplate = function(templateId) {
    console.log('deleteTemplate called with ID:', templateId);
    if (confirm('Are you sure you want to delete this template?')) {
        apiCall('delete_template', {
            template_id: templateId
        }).then(result => {
            if (result.success) {
                showNotification('Template deleted successfully', 'success');
                loadTemplates(); // Reload the templates list
            } else {
                showNotification('Failed to delete template: ' + result.error, 'error');
            }
        }).catch(error => {
            showNotification('Error deleting template: ' + error.message, 'error');
        });
    }
};

// Also make sure these utility functions are globally accessible
window.showNotification = function(message, type = 'info') {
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
};

// Debug function to check what functions are available
window.debugFunctions = function() {
    console.log('=== AVAILABLE FUNCTIONS ===');
    console.log('generateFromTemplate:', typeof window.generateFromTemplate);
    console.log('previewGeneration:', typeof window.previewGeneration);
    console.log('editTemplate:', typeof window.editTemplate);
    console.log('deleteTemplate:', typeof window.deleteTemplate);
    console.log('switchTab:', typeof window.switchTab);
    console.log('apiCall:', typeof window.apiCall);
    console.log('=========================');
};