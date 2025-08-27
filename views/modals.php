<?php
/**
 * Modal Dialogs for CSV Template Framework
 */
?>

<!-- Create Template Modal -->
<div id="create-template-modal" class="modal">
    <div class="modal-content">
        <h3>Create New CSV Template</h3>
        <form id="create-template-form">
            <div class="form-group">
                <label for="new-template-title">Template Title *</label>
                <input type="text" id="new-template-title" name="title" class="form-control" required
                    placeholder="e.g., Patient Lab Results Export">
            </div>
            <div class="form-group">
                <label for="new-group-sql">Initial Cohort SQL *</label>
                <textarea id="new-group-sql" name="group_sql" class="form-control large" required
                    placeholder="SELECT encntr_id, person_id FROM encounters WHERE active = 1"></textarea>
            </div>
            <div class="flex">
                <button type="button" class="btn btn-secondary"
                    onclick="closeModal('create-template-modal')">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="createTemplate()">Create Template</button>
            </div>
        </form>
    </div>
</div>

<!-- Column Editor Modal -->
<div id="column-editor-modal" class="modal">
    <div class="modal-content">
        <h3>Edit Column</h3>
        <form id="column-editor-form">
            <input type="hidden" id="edit-column-id">
            <div class="form-group">
                <label for="edit-column-title">Column Title</label>
                <input type="text" id="edit-column-title" class="form-control" required>
            </div>
            <div class="form-group">
                <label for="edit-column-position">Position</label>
                <input type="number" id="edit-column-position" class="form-control" min="1" required>
            </div>
            <div class="flex">
                <button type="button" class="btn btn-secondary"
                    onclick="closeModal('column-editor-modal')">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="updateColumn()">Update</button>
            </div>
        </form>
    </div>
</div>

<!-- Import/Export Modal -->
<div id="import-export-modal" class="modal">
    <div class="modal-content">
        <h3>Import/Export Templates</h3>
        <div class="tabs">
            <button class="tab-button active" onclick="switchModalTab('export')">Export</button>
            <button class="tab-button" onclick="switchModalTab('import')">Import</button>
        </div>

        <div id="export-tab" class="modal-tab-content active">
            <h4>Export Templates</h4>
            <div id="export-template-list">
                <!-- Template checkboxes will be populated here -->
            </div>
            <div class="flex" style="margin-top: 1rem;">
                <button type="button" class="btn btn-primary" onclick="exportTemplates()">Export Selected</button>
            </div>
        </div>

        <div id="import-tab" class="modal-tab-content" style="display: none;">
            <h4>Import Templates</h4>
            <div class="form-group">
                <label for="import-file">Select JSON file</label>
                <input type="file" id="import-file" accept=".json">
            </div>
            <div class="flex" style="margin-top: 1rem;">
                <button type="button" class="btn btn-primary" onclick="importTemplates()">Import</button>
            </div>
        </div>

        <div style="text-align: right; margin-top: 2rem;">
            <button type="button" class="btn btn-secondary" onclick="closeModal('import-export-modal')">Close</button>
        </div>
    </div>
</div>