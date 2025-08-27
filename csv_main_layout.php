<?php
/**
 * Minimal CSV Main Layout - Headers Issue Fixed
 */

// Start output buffering FIRST, before any includes
// Start output buffering IMMEDIATELY
ob_start();

// Handle API requests BEFORE any includes
if (isset($_POST['action']) || isset($_GET['action'])) {
    // Clear any captured output
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    require_once 'csv_api_handlers.php';
    exit;
}

// Only now include other files for non-API requests
require_once 'sqlite_utils.php';

// Initialize session after checking for API requests
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['username'])) {
    $_SESSION['username'] = 'demo_user';
}

function generateCSRFToken()
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Initialize database
try {
    $pdo = connectToSQLite();

    // Create basic tables
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS csv_templates (
            id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
            title TEXT(50) NOT NULL,
            group_sql TEXT(40000) NOT NULL,
            when_created DATETIME DEFAULT (CURRENT_TIMESTAMP) NOT NULL,
            created_by TEXT(50),
            last_run_duration INTEGER,
            active INTEGER DEFAULT 1
        )
    ");

    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS csv_title_IDX ON csv_templates (title)");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS csv_columns (
            id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
            csv_template_id INTEGER,
            column_position NUMERIC,
            sql_segment_id INTEGER,
            column_title TEXT,
            include INTEGER DEFAULT 1
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sql_segments (
            id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
            title TEXT(100) NOT NULL,
            segment_value_expr TEXT(1000),
            segment_dt_expr TEXT(1000),
            status INTEGER,
            execution_msec INTEGER,
            required_parameters TEXT,
            DESCRIPTION TEXT,
            created_by TEXT(50),
            when_created DATETIME DEFAULT (CURRENT_TIMESTAMP)
        )
    ");

    // Add sample data if empty
    $count = $pdo->query("SELECT COUNT(*) FROM csv_templates")->fetchColumn();
    if ($count == 0) {
        $pdo->exec("
            INSERT INTO csv_templates (title, group_sql, created_by) VALUES
            ('Sample Patient Export', 'SELECT 1 as encntr_id, 2 as person_id, ''John Doe'' as patient_name FROM dual', 'admin')
        ");

        $pdo->exec("
            INSERT INTO sql_segments (title, segment_value_expr, status, created_by) VALUES
            ('Patient Name', '''Sample Patient''', 2, 'admin'),
            ('Patient Age', '45', 2, 'admin'),
            ('Hospital Number', '''H123456''', 2, 'admin')
        ");

        $pdo->exec("
            INSERT INTO csv_columns (csv_template_id, column_position, sql_segment_id, column_title) VALUES
            (1, 1, 1, 'Patient Name'),
            (1, 2, 2, 'Age'),
            (1, 3, 3, 'Hospital Number')
        ");
    }

} catch (Exception $e) {
    // Log but don't output error
    error_log("Database initialization error: " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSV Template Framework - Fixed</title>
    <link rel="stylesheet" href="css/csv_styles.css">
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>CSV Template Framework</h1>
            <p>Headers issue resolved - Clean JSON API responses</p>
        </div>

        <div class="nav-tabs">
            <button class="nav-tab active" onclick="switchTab('manager')">Template Manager</button>
            <button class="nav-tab" onclick="switchTab('designer')">Template Designer</button>
            <button class="nav-tab" onclick="switchTab('generate')">Generate CSV</button>
        </div>

        <!-- Template Manager Tab -->
        <div id="manager-tab" class="tab-content active">
            <div class="card">
                <div class="card-header">
                    <div class="flex-between">
                        <h3>CSV Templates</h3>
                        <button class="btn btn-primary" onclick="showCreateTemplate()">New Template</button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="templates-list">
                        <div class="loading"></div> Loading templates...
                    </div>
                </div>
            </div>
        </div>

        <!-- Template Designer Tab -->
        <div id="designer-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3>Template Designer</h3>
                </div>
                <div class="card-body">
                    <form id="template-form">
                        <input type="hidden" id="template-id" name="template_id">

                        <div class="form-group">
                            <label for="template-title">Template Title *</label>
                            <input type="text" id="template-title" name="title" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="group-sql">Cohort SQL Query *</label>
                            <textarea id="group-sql" name="group_sql" class="form-control large" required
                                placeholder="SELECT encntr_id, person_id FROM encounters WHERE active = 1"></textarea>
                        </div>

                        <div class="flex">
                            <button type="button" class="btn btn-secondary" onclick="testCohort()">Test Cohort</button>
                            <button type="button" class="btn btn-primary" onclick="saveTemplate()">Save
                                Template</button>
                        </div>

                        <div id="cohort-preview" class="cohort-preview" style="display: none;"></div>
                    </form>

                    <div class="column-designer" id="column-designer" style="display: none;">
                        <div>
                            <h4>Available SQL Segments</h4>
                            <div class="segment-list" id="segments-list">
                                <div class="loading"></div> Loading segments...
                            </div>
                        </div>
                        <div>
                            <h4>CSV Columns</h4>
                            <div class="column-list" id="columns-list">
                                <div class="text-muted">No columns added yet.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Generate CSV Tab -->
        <div id="generate-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3>Generate CSV Files</h3>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label for="select-template">Select Template</label>
                        <select id="select-template" class="form-control">
                            <option value="">Choose a template...</option>
                        </select>
                    </div>

                    <div class="flex">
                        <button type="button" class="btn btn-primary" onclick="generateCSV()">Generate CSV</button>
                        <button type="button" class="btn btn-secondary" onclick="previewGeneration()">Preview
                            Data</button>
                    </div>

                    <div id="generation-results" class="mt-2" style="display: none;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Simple Modal -->
    <div id="create-template-modal" class="modal">
        <div class="modal-content">
            <h3>Create New CSV Template</h3>
            <form id="create-template-form">
                <div class="form-group">
                    <label for="new-template-title">Template Title *</label>
                    <input type="text" id="new-template-title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="new-group-sql">Initial SQL *</label>
                    <textarea id="new-group-sql" class="form-control large" required></textarea>
                </div>
                <div class="flex">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="createTemplate()">Create</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Configuration
        const CSV_CONFIG = {
            apiUrl: window.location.href,
            currentUser: '<?php echo htmlspecialchars($_SESSION["username"]); ?>',
            csrfToken: '<?php echo htmlspecialchars(generateCSRFToken()); ?>',
            debug: true
        };

        // Global state
        let currentTemplate = null;
        let availableSegments = [];
        let templateColumns = [];
        let allTemplates = [];

        // API communication with better error handling
        async function apiCall(action, data = {}) {
            try {
                const formData = new FormData();
                formData.append('action', action);
                formData.append('csrf_token', CSV_CONFIG.csrfToken);

                for (const [key, value] of Object.entries(data)) {
                    formData.append(key, value);
                }

                console.log(`API Call: ${action}`, data);

                const response = await fetch(CSV_CONFIG.apiUrl, {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const text = await response.text();
                console.log(`Raw response for ${action} (first 200 chars):`, text.substring(0, 200));

                // Check if response looks like JSON
                if (!text.trim().startsWith('{') && !text.trim().startsWith('[')) {
                    console.error(`Invalid JSON response for ${action}:`, text);
                    throw new Error(`Server returned invalid response: ${text.substring(0, 100)}...`);
                }

                const result = JSON.parse(text);
                console.log(`API Response for ${action}:`, result);

                return result;

            } catch (error) {
                console.error(`API call failed for ${action}:`, error);
                return {
                    success: false,
                    error: error.message || 'Network error occurred'
                };
            }
        }

        // Template operations
        async function loadTemplates() {
            try {
                const result = await apiCall('get_templates');
                if (result.success) {
                    allTemplates = result.data || [];
                    renderTemplates(allTemplates);
                } else {
                    document.getElementById('templates-list').innerHTML =
                        '<div class="alert alert-danger">Failed to load templates: ' + (result.error || 'Unknown error') + '</div>';
                }
            } catch (error) {
                console.error('Error loading templates:', error);
                document.getElementById('templates-list').innerHTML =
                    '<div class="alert alert-danger">Error loading templates: ' + error.message + '</div>';
            }
        }

        function renderTemplates(templates) {
            const templatesList = document.getElementById('templates-list');

            if (!templates || templates.length === 0) {
                templatesList.innerHTML = '<div class="alert alert-info">No templates found. Create your first template.</div>';
                return;
            }

            const tableHTML = `
                <table class="table">
                    <thead>
                        <tr><th>Title</th><th>Created</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        ${templates.map(template => `
                            <tr>
                                <td><strong>${escapeHtml(template.title)}</strong></td>
                                <td>${new Date(template.when_created).toLocaleDateString()}</td>
                                <td>
                                    <button class="btn btn-primary btn-small" onclick="editTemplate(${template.id})">Edit</button>
                                    <button class="btn btn-success btn-small" onclick="generateFromTemplate(${template.id})">Generate</button>
                                    <button class="btn btn-danger btn-small" onclick="deleteTemplate(${template.id})">Delete</button>
                                </td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
            templatesList.innerHTML = tableHTML;
        }

        async function saveTemplate() {
            const templateId = document.getElementById('template-id').value;
            const title = document.getElementById('template-title').value?.trim();
            const groupSql = document.getElementById('group-sql').value?.trim();

            if (!title || !groupSql) {
                showNotification('Please fill in all required fields.', 'warning');
                return;
            }

            try {
                let result;
                if (templateId) {
                    result = await apiCall('update_template', {
                        template_id: templateId,
                        title: title,
                        group_sql: groupSql
                    });
                } else {
                    result = await apiCall('create_template', {
                        title: title,
                        group_sql: groupSql
                    });
                }

                if (result.success) {
                    showNotification('Template saved successfully!', 'success');
                    if (!templateId && result.template_id) {
                        document.getElementById('template-id').value = result.template_id;
                        currentTemplate = { id: result.template_id, title, group_sql };
                    }
                    document.getElementById('column-designer').style.display = 'grid';
                    loadSegments();
                } else {
                    showNotification(result.error || 'Failed to save template', 'error');
                }
            } catch (error) {
                console.error('Save error:', error);
                showNotification('Network error occurred', 'error');
            }
        }

        async function loadSegments() {
            try {
                const result = await apiCall('get_segments');
                if (result.success) {
                    availableSegments = result.data || [];
                    renderSegments(availableSegments);
                } else {
                    document.getElementById('segments-list').innerHTML =
                        '<div class="alert alert-danger">Failed to load segments</div>';
                }
            } catch (error) {
                console.error('Error loading segments:', error);
                document.getElementById('segments-list').innerHTML =
                    '<div class="alert alert-danger">Error loading segments</div>';
            }
        }

        function renderSegments(segments) {
            const segmentsList = document.getElementById('segments-list');

            if (!segments || segments.length === 0) {
                segmentsList.innerHTML = '<div class="no-results">No segments available</div>';
                return;
            }

            const segmentsHTML = segments.map(segment => `
                <div class="segment-item" onclick="selectSegment(${segment.id})" style="padding: 1rem; border-bottom: 1px solid #eee; cursor: pointer;">
                    <strong>${escapeHtml(segment.title)}</strong>
                    ${segment.DESCRIPTION ? '<div class="text-muted">' + escapeHtml(segment.DESCRIPTION) + '</div>' : ''}
                </div>
            `).join('');

            segmentsList.innerHTML = segmentsHTML;
        }

        async function selectSegment(segmentId) {
            if (!currentTemplate) {
                showNotification('Save the template first', 'warning');
                return;
            }

            const segment = availableSegments.find(s => s.id === segmentId);
            if (!segment) return;

            try {
                const result = await apiCall('add_column', {
                    template_id: currentTemplate.id,
                    segment_id: segment.id,
                    column_title: segment.title
                });

                if (result.success) {
                    templateColumns.push({
                        id: Date.now(),
                        column_title: segment.title,
                        sql_segment_id: segment.id
                    });
                    renderColumns();
                    showNotification('Column added', 'success');
                } else {
                    showNotification(result.error || 'Failed to add column', 'error');
                }
            } catch (error) {
                console.error('Error adding column:', error);
                showNotification('Error adding column', 'error');
            }
        }

        function renderColumns() {
            const columnsList = document.getElementById('columns-list');

            if (!templateColumns || templateColumns.length === 0) {
                columnsList.innerHTML = '<div class="text-muted">No columns added yet.</div>';
                return;
            }

            const columnsHTML = templateColumns.map(column => `
                <div class="column-item" style="padding: 0.5rem; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center;">
                    <strong>${escapeHtml(column.column_title)}</strong>
                    <button class="btn btn-danger btn-small" onclick="removeColumn(${column.id})">Remove</button>
                </div>
            `).join('');

            columnsList.innerHTML = columnsHTML;
        }

        function removeColumn(columnId) {
            const index = templateColumns.findIndex(col => col.id === columnId);
            if (index > -1) {
                templateColumns.splice(index, 1);
                renderColumns();
            }
        }

        // Generate functions
        function loadTemplateOptions() {
            const selectTemplate = document.getElementById('select-template');
            selectTemplate.innerHTML = '<option value="">Choose a template...</option>';

            allTemplates.forEach(template => {
                const option = document.createElement('option');
                option.value = template.id;
                option.textContent = template.title;
                selectTemplate.appendChild(option);
            });
        }

        // Rest of functions remain the same...
        async function generateCSV() {
            const templateId = document.getElementById('select-template').value;
            if (!templateId) {
                showNotification('Select a template first', 'warning');
                return;
            }

            const resultsDiv = document.getElementById('generation-results');
            resultsDiv.style.display = 'block';
            resultsDiv.innerHTML = '<div class="alert alert-info"><div class="loading"></div> Generating CSV...</div>';

            try {
                const result = await apiCall('generate_csv', {
                    template_id: templateId,
                    format: 'csv'
                });

                if (result.success) {
                    resultsDiv.innerHTML = `
                        <div class="alert alert-success">
                            <h4>CSV Generated Successfully!</h4>
                            <p>Records: ${result.record_count} | Size: ${result.filesize}</p>
                            <a href="${result.download_url}" class="btn btn-primary" download>Download CSV</a>
                        </div>
                    `;
                } else {
                    resultsDiv.innerHTML = `<div class="alert alert-danger">Generation failed: ${result.error}</div>`;
                }
            } catch (error) {
                resultsDiv.innerHTML = `<div class="alert alert-danger">Generation error: ${error.message}</div>`;
            }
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
                position: fixed; top: 20px; right: 20px; z-index: 1001;
                min-width: 300px; padding: 15px; border-radius: 8px;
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

        // Tab switching and other functions...
        function switchTab(tabName) {
            document.querySelectorAll('.nav-tab').forEach(tab => tab.classList.remove('active'));
            document.querySelector(`.nav-tab[onclick="switchTab('${tabName}')"]`).classList.add('active');

            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            document.getElementById(`${tabName}-tab`).classList.add('active');

            if (tabName === 'manager') {
                loadTemplates();
            } else if (tabName === 'generate') {
                loadTemplateOptions();
            }
        }

        function showCreateTemplate() {
            document.getElementById('create-template-modal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('create-template-modal').classList.remove('active');
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function () {
            console.log('CSV Framework initializing...');
            console.log('Config:', CSV_CONFIG);
            loadTemplates();
        });

    </script>
    <!-- Add this right before </body> tag -->
    <script>
        // Global function definitions - fix the scope issue
        window.generateFromTemplate = function (templateId) {
            console.log('Generate clicked for template:', templateId);

            // Switch to generate tab
            if (typeof switchTab === 'function') {
                switchTab('generate');
            }

            // Set template selection
            setTimeout(() => {
                const selectElement = document.getElementById('select-template');
                if (selectElement) {
                    selectElement.value = templateId;
                }
            }, 100);
        };

        window.editTemplate = function (templateId) {
            console.log('Edit clicked for template:', templateId);
            alert('Edit template ' + templateId + ' - functionality coming soon');
        };

        window.deleteTemplate = function (templateId) {
            console.log('Delete clicked for template:', templateId);
            if (confirm('Delete this template?')) {
                alert('Delete template ' + templateId + ' - functionality coming soon');
            }
        };

        window.previewGeneration = function () {
            const templateId = document.getElementById('select-template')?.value;
            if (!templateId) {
                alert('Select a template first');
                return;
            }
            alert('Preview for template ' + templateId + ' - functionality coming soon');
        };

        console.log('Global functions defined successfully');
    </script>
</body>

</html>
</body>

</html>