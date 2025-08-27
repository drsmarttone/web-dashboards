<?php
/**
 * Template Designer Tab View
 */
?>
<div class="card">
    <div class="card-header">
        <h3>Template Designer</h3>
    </div>
    <div class="card-body">
        <div class="alert alert-info">
            <strong>Designer Instructions:</strong>
            <ol>
                <li>Define your cohort SQL to determine which records to include</li>
                <li>Add columns by selecting SQL segments from your library</li>
                <li>Configure column titles and ordering</li>
                <li>Test and preview your CSV output</li>
            </ol>
        </div>

        <form id="template-form">
            <input type="hidden" id="template-id" name="template_id">

            <div class="form-group">
                <label for="template-title">Template Title *</label>
                <input type="text" id="template-title" name="title" class="form-control" required
                    placeholder="e.g., Patient Lab Results Export">
            </div>

            <div class="form-group">
                <label for="group-sql">Cohort SQL Query *</label>
                <textarea id="group-sql" name="group_sql" class="form-control large" required
                    placeholder="SELECT encntr_id, person_id, patient_name FROM encounters WHERE active = 1"></textarea>
                <small class="text-muted">Define the cohort (group) of records to include in your CSV.</small>
            </div>

            <div class="flex">
                <button type="button" class="btn btn-secondary" onclick="testCohort()">Test Cohort</button>
                <button type="button" class="btn btn-primary" onclick="saveTemplate()">Save Template</button>
            </div>

            <div id="cohort-preview" class="cohort-preview" style="display: none;">
                <!-- Cohort preview will appear here -->
            </div>
        </form>

        <div class="column-designer" id="column-designer" style="display: none;">
            <div>
                <h4>Available SQL Segments</h4>

                <!-- Enhanced search container -->
                <div class="search-container">
                    <input type="text" id="segment-search" class="search-input"
                        placeholder="Search segments by title, description, or SQL..." autocomplete="off">
                    <button type="button" class="clear-search" id="clear-search" onclick="clearSegmentSearch()">
                        ✕
                    </button>
                    <span class="search-icon">🔍</span>
                    <div class="search-results-info" id="search-results-info"></div>
                </div>

                <!-- Search filters -->
                <div class="search-filters">
                    <button type="button" class="filter-tag" data-status="all"
                        onclick="filterByStatus('all')">All</button>
                    <button type="button" class="filter-tag" data-status="2" onclick="filterByStatus(2)">With
                        Data</button>
                    <button type="button" class="filter-tag" data-status="1" onclick="filterByStatus(1)">Success
                        (NULL)</button>
                    <button type="button" class="filter-tag" data-status="-1"
                        onclick="filterByStatus(-1)">Failed</button>
                    <button type="button" class="filter-tag" data-status="null"
                        onclick="filterByStatus(null)">Untested</button>
                </div>

                <div class="segment-list" id="segments-list">
                    <div class="loading"></div> Loading segments...
                </div>
            </div>

            <div>
                <h4>CSV Columns</h4>
                <div class="column-list" id="columns-list">
                    <div class="text-muted">No columns added yet. Select segments from the left panel.</div>
                </div>
            </div>
        </div>
    </div>
</div>