<?php
/**
 * Template Manager Tab View
 */
?>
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