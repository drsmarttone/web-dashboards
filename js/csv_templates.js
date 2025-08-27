// CSV Template Management Module

async function loadTemplates() {
    try {
        const result = await apiCall('get_templates');

        if (result.success) {
            allTemplates = result.data;
            renderTemplates(result.data);
        } else {
            document.getElementById('templates-list').innerHTML = '<div class="alert alert-danger">Failed to load templates: ' + result.error + '</div>';
        }
    } catch (error) {
        console.error('Error loading templates:', error);
        document.getElementById('templates-list').innerHTML = '<div class="alert alert-danger">Error loading templates</div>';
    }
}

function renderTemplates(templates) {
    const templatesList = document.getElementById('templates-list');

    if (!templates || templates.length === 0) {
        templatesList.innerHTML = '<div class="alert alert-info">No CSV templates found. Create your first template to get started.</div>';
        return;
    }

    const tableHTML = `
        <table class="table">
            <thead>
                <tr>
                    <th>Template Title</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Last Run</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                ${templates.map(template => `
                    <tr>
                        <td><strong>${template.title}</strong></td>
                        <td>
                            <span class="status-badge ${template.active ? 'status-active' : 'status-inactive'}">
                                ${template.active ? 'Active' : 'Inactive'}
                            </span>
                        </td>
                        <td>
                            ${new Date(template.when_created).toLocaleDateString()}<br>
                            <small class="text-muted">by ${template.created_by || 'Unknown'}</small>
                        </td>
                        <td>
                            ${template.last_run_duration ? `${(template.last_run_duration / 1000).toFixed(1)}s` : 'Never'}
                        </td>
                        <td>
                            <div class="flex">
                                <button class="btn btn-primary btn-small" onclick="editTemplate(${template.id})">Edit</button>
                                <button class="btn btn-success btn-small" onclick="generateFromTemplate(${template.id})">Generate</button>
                                <button class="btn btn-danger btn-small" onclick="deleteTemplate(${template.id})">Delete</button>
                            </div>
                        </td>
                    </tr>
                `).join('')}
            </tbody>
        </table>
    `;

    templatesList.innerHTML = tableHTML;
}

async function saveTemplate() {
    console.log('=== SAVE TEMPLATE START ===');

    const templateId = document.getElementById('template-id').value;
    const title = document.getElementById('template-title').value?.trim();
    const groupSql = document.getElementById('group-sql').value?.trim();

    console.log('Template ID:', templateId);
    console.log('Title:', title);
    console.log('SQL length:', groupSql?.length);

    if (!title || !groupSql) {
        showNotification('Please fill in all required fields.', 'warning');
        return;
    }

    try {
        let result;

        if (templateId && templateId !== '') {
            console.log('Updating existing template');
            result = await apiCall('update_template', {
                template_id: templateId,
                title: title,
                group_sql: groupSql
            });
        } else {
            console.log('Creating new template');
            result = await apiCall('create_template', {
                title: title,
                group_sql: groupSql
            });
        }

        if (result.success) {
            if (templateId && templateId !== '') {
                showNotification('Template updated successfully!', 'success');
            } else {
                const newTemplateId = result.template_id;
                document.getElementById('template-id').value = newTemplateId;

                currentTemplate = {
                    id: newTemplateId,
                    title: title,
                    group_sql: groupSql,
                    active: 1,
                    when_created: new Date().toISOString(),
                    created_by: CSV_CONFIG.currentUser
                };

                showNotification('Template created successfully!', 'success');
            }

            document.getElementById('column-designer').style.display = 'grid';
            loadSegments();
        } else {
            showNotification(result.error || 'Failed to save template', 'error');
            console.error('Save failed:', result);
        }

    } catch (error) {
        console.error('Save error:', error);
        showNotification('Network error occurred', 'error');
    }
}

async function editTemplate(templateId) {
    try {
        const result = await apiCall('get_template', { template_id: templateId });

        if (result.success) {
            currentTemplate = result.template;
            templateColumns = result.columns || [];

            switchTab('designer');

            document.getElementById('template-id').value = result.template.id;
            document.getElementById('template-title').value = result.template.title;
            document.getElementById('group-sql').value = result.template.group_sql;

            document.getElementById('column-designer').style.display = 'grid';
            loadSegments();
            renderColumns();
        } else {
            showNotification('Failed to load template: ' + result.error, 'error');
        }
    } catch (error) {
        console.error('Error loading template:', error);
        showNotification('Error loading template', 'error');
    }
}

async function deleteTemplate(templateId) {
    if (!confirm('Are you sure you want to delete this template?')) return;

    try {
        const result = await apiCall('delete_template', { template_id: templateId });

        if (result.success) {
            showNotification('Template deleted successfully', 'success');
            loadTemplates();
        } else {
            showNotification('Failed to delete template: ' + result.error, 'error');
        }
    } catch (error) {
        console.error('Error deleting template:', error);
        showNotification('Error deleting template', 'error');
    }
}

async function testCohort() {
    const groupSql = document.getElementById('group-sql').value?.trim();
    if (!groupSql) {
        showNotification('Please enter cohort SQL first.', 'warning');
        return;
    }

    const previewDiv = document.getElementById('cohort-preview');
    previewDiv.style.display = 'block';
    previewDiv.innerHTML = '<div class="loading"></div> Testing cohort SQL...';

    try {
        const result = await apiCall('test_cohort', {
            sql: groupSql,
            limit: 5
        });

        if (result.success) {
            const tableHTML = `
                <div class="alert alert-success mb-2">
                    <strong>Cohort Test Successful</strong><br>
                    Found ${result.record_count} records. Showing preview:
                </div>
                <table class="table">
                    <thead>
                        <tr>
                            ${Object.keys(result.data[0] || {}).map(key => `<th>${key}</th>`).join('')}
                        </tr>
                    </thead>
                    <tbody>
                        ${result.data.slice(0, 5).map(row => `
                            <tr>
                                ${Object.values(row).map(value => `<td>${value || 'NULL'}</td>`).join('')}
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
            previewDiv.innerHTML = tableHTML;
        } else {
            previewDiv.innerHTML = `
                <div class="alert alert-danger">
                    <strong>Cohort Test Failed</strong><br>
                    ${result.error}
                </div>
            `;
        }
    } catch (error) {
        console.error('Cohort test error:', error);
        previewDiv.innerHTML = `
            <div class="alert alert-danger">
                <strong>Error Testing Cohort</strong><br>
                ${error.message}
            </div>
        `;
    }
}

// Modal functions
function showCreateTemplate() {
    document.getElementById('create-template-modal').classList.add('active');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('active');
}

function createTemplate() {
    const title = document.getElementById('new-template-title').value?.trim();
    const groupSql = document.getElementById('new-group-sql').value?.trim();

    if (!title || !groupSql) {
        showNotification('Please fill in all required fields.', 'warning');
        return;
    }

    closeModal('create-template-modal');
    switchTab('designer');

    // Reset form and populate with new data
    document.getElementById('template-id').value = '';
    document.getElementById('template-title').value = title;
    document.getElementById('group-sql').value = groupSql;

    // Clear modal
    document.getElementById('new-template-title').value = '';
    document.getElementById('new-group-sql').value = '';

    showNotification('Fill in any additional details and click "Save Template" to create.', 'info');
}