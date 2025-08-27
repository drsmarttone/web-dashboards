<?php
/**
 * CSV Generator Tab View - Simplified without ward code
 */
?>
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
            <button type="button" class="btn btn-secondary" onclick="previewGeneration()">Preview Data</button>
            <button type="button" class="btn btn-secondary" onclick="showFileManager()">File Manager</button>
            <button type="button" class="btn btn-secondary" onclick="debugCohortData()">Debug Cohort</button>
        </div>

        <div id="generation-results" class="mt-2" style="display: none;">
            <!-- Generation results will appear here -->
        </div>
    </div>
</div>

<!-- File Management Section -->
<div class="card" id="file-management-section" style="display: none;">
    <div class="card-header">
        <div class="flex-between">
            <h3>File Management</h3>
            <div class="flex">
                <button class="btn btn-secondary btn-small" onclick="refreshFileList()">Refresh</button>
                <button class="btn btn-secondary btn-small" onclick="cleanupOldFiles()">Cleanup</button>
                <button class="btn btn-secondary btn-small" onclick="hideFileManager()">Close</button>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div id="file-list-container">
            <div class="loading"></div> Loading files...
        </div>
    </div>
</div>

<!-- Statistics Section -->
<div class="card" id="statistics-section" style="display: none;">
    <div class="card-header">
        <div class="flex-between">
            <h3>Generation Statistics</h3>
            <div class="flex">
                <select id="stats-period" class="form-control" style="width: auto; margin-right: 10px;">
                    <option value="7">Last 7 days</option>
                    <option value="30" selected>Last 30 days</option>
                    <option value="90">Last 90 days</option>
                </select>
                <button class="btn btn-secondary btn-small" onclick="refreshStats()">Refresh</button>
                <button class="btn btn-secondary btn-small" onclick="hideStatistics()">Close</button>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div id="stats-container">
            <div class="loading"></div> Loading statistics...
        </div>
    </div>
</div>