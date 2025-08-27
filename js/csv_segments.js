// CSV Segments Management Module

async function loadSegments() {
    try {
        const result = await apiCall('get_segments');

        if (result.success) {
            availableSegments = result.data;
            filteredSegments = result.data;
            renderSegments(result.data);
            updateSearchResultsInfo(result.data.length, '', 'all');

            // Initialize filter buttons
            const allFilterButton = document.querySelector('.filter-tag[data-status="all"]');
            if (allFilterButton) {
                allFilterButton.classList.add('active');
            }
        } else {
            document.getElementById('segments-list').innerHTML = '<div class="alert alert-danger">Failed to load segments</div>';
        }
    } catch (error) {
        console.error('Error loading segments:', error);
        document.getElementById('segments-list').innerHTML = '<div class="alert alert-danger">Error loading segments</div>';
    }
}

async function searchSegments(searchTerm = '', statusFilter = 'all') {
    currentSearchTerm = searchTerm;
    currentStatusFilter = statusFilter;

    try {
        const result = await apiCall('search_segments', {
            search_term: searchTerm
        });

        if (result.success) {
            let segments = result.data;

            // Apply status filter
            if (statusFilter !== 'all') {
                if (statusFilter === 'null') {
                    segments = segments.filter(s => s.status === null || s.status === undefined);
                } else {
                    segments = segments.filter(s => s.status == statusFilter);
                }
            }

            filteredSegments = segments;
            renderSegments(segments);
            updateSearchResultsInfo(segments.length, searchTerm, statusFilter);
        } else {
            console.error('Search failed:', result.error);
            showNotification('Search failed: ' + result.error, 'error');
        }
    } catch (error) {
        console.error('Search error:', error);
        showNotification('Search error occurred', 'error');
    }
}

function renderSegments(segments) {
    const segmentsList = document.getElementById('segments-list');

    if (!segmentsList) {
        return; // Element not found, exit early
    }

    if (!segments || segments.length === 0) {
        segmentsList.innerHTML = '<div class="no-results">No segments match your search criteria.</div>';
        return;
    }

    const segmentsHTML = segments.map(segment => {
        const statusClass = getStatusClass(segment.status);
        const statusText = getStatusText(segment.status);
        const executionTime = segment.execution_msec ? `${segment.execution_msec}ms` : '';

        // Highlight search terms in title and description
        const highlightedTitle = highlightSearchTerms(segment.title, currentSearchTerm);
        const highlightedDescription = segment.DESCRIPTION ?
            highlightSearchTerms(segment.DESCRIPTION, currentSearchTerm) : '';

        return `
            <div class="segment-item" onclick="selectSegment(${segment.id})" data-segment-id="${segment.id}">
                <div class="flex-between">
                    <div style="flex: 1;">
                        <strong>${highlightedTitle}</strong>
                        <div class="segment-meta">
                            <span class="segment-status ${statusClass}">${statusText}</span>
                            ${executionTime ? `• ${executionTime}` : ''}
                            ${segment.created_by ? `• by ${segment.created_by}` : ''}
                        </div>
                        ${highlightedDescription ? `<div class="text-muted" style="font-size: 0.85rem; margin-top: 0.25rem;">${highlightedDescription}</div>` : ''}
                    </div>
                </div>
            </div>
        `;
    }).join('');

    segmentsList.innerHTML = segmentsHTML;
}

async function selectSegment(segmentId) {
    const segment = availableSegments.find(s => s.id === segmentId);
    if (!segment) return;

    document.querySelectorAll('.segment-item').forEach(item => item.classList.remove('selected'));
    const selectedItem = document.querySelector(`[data-segment-id="${segmentId}"]`);
    if (selectedItem) {
        selectedItem.classList.add('selected');
    }

    await addColumnFromSegment(segment);
}

async function addColumnFromSegment(segment) {
    if (!currentTemplate) {
        showNotification('Please save the template first', 'warning');
        return;
    }

    if (templateColumns.some(col => col.sql_segment_id === segment.id)) {
        showNotification('This segment is already added to the CSV columns.', 'warning');
        return;
    }

    try {
        const result = await apiCall('add_column', {
            template_id: currentTemplate.id,
            segment_id: segment.id,
            column_title: segment.title
        });

        if (result.success) {
            showNotification('Column added successfully', 'success');

            // Add to local array
            templateColumns.push({
                id: Date.now(),
                csv_template_id: currentTemplate.id,
                column_position: templateColumns.length + 1,
                sql_segment_id: segment.id,
                column_title: segment.title,
                include: 1,
                segment: segment
            });

            renderColumns();
        } else {
            showNotification('Failed to add column: ' + result.error, 'error');
        }
    } catch (error) {
        console.error('Error adding column:', error);
        showNotification('Error adding column', 'error');
    }
}

function renderColumns() {
    const columnsList = document.getElementById('columns-list');
    
    if (!columnsList) {
        return; // Element not found, exit early
    }

    if (templateColumns.length === 0) {
        columnsList.innerHTML = '<div class="text-muted">No columns added yet. Select segments from the left panel.</div>';
        return;
    }

    const columnsHTML = templateColumns
        .sort((a, b) => a.column_position - b.column_position)
        .map(column => `
            <div class="column-item" data-column-id="${column.id}">
                <div class="flex-between">
                    <div>
                        <strong>${column.column_title}</strong>
                        <div class="text-muted">${column.segment_title || column.segment?.title || 'Unknown segment'}</div>
                    </div>
                    <div class="flex">
                        <button class="btn btn-secondary btn-small" onclick="editColumn(${column.id})">Edit</button>
                        <button class="btn btn-danger btn-small" onclick="removeColumn(${column.id})">Remove</button>
                    </div>
                </div>
            </div>
        `).join('');

    columnsList.innerHTML = columnsHTML;
}

function editColumn(columnId) {
    const column = templateColumns.find(col => col.id === columnId);
    if (!column) return;

    const newTitle = prompt('Enter new column title:', column.column_title);
    if (newTitle !== null && newTitle.trim()) {
        column.column_title = newTitle.trim();
        renderColumns();
    }
}

function removeColumn(columnId) {
    const index = templateColumns.findIndex(col => col.id === columnId);
    if (index > -1) {
        templateColumns.splice(index, 1);
        templateColumns.forEach((col, idx) => col.column_position = idx + 1);
        renderColumns();
    }
}

// Search utility functions
function updateSearchResultsInfo(count, searchTerm, statusFilter) {
    const infoElement = document.getElementById('search-results-info');
    const clearButton = document.getElementById('clear-search');

    if (!infoElement) return;

    let message = '';
    if (searchTerm || statusFilter !== 'all') {
        message = `Showing ${count} segment${count !== 1 ? 's' : ''}`;

        if (searchTerm) {
            message += ` matching "${searchTerm}"`;
        }

        if (statusFilter !== 'all') {
            const statusText = getStatusFilterText(statusFilter);
            message += ` with status "${statusText}"`;
        }

        if (clearButton) {
            clearButton.classList.add('visible');
        }
    } else {
        message = `${count} segment${count !== 1 ? 's' : ''} available`;
        if (clearButton) {
            clearButton.classList.remove('visible');
        }
    }

    infoElement.textContent = message;
}

function getStatusFilterText(status) {
    switch (status) {
        case '2': return 'With Data';
        case '1': return 'Success (NULL)';
        case '-1': return 'Failed';
        case 'null': return 'Untested';
        default: return 'All';
    }
}

function clearSegmentSearch() {
    const searchInput = document.getElementById('segment-search');
    if (searchInput) {
        searchInput.value = '';
    }

    // Reset filter buttons
    document.querySelectorAll('.filter-tag').forEach(tag => {
        tag.classList.remove('active');
    });
    
    const allFilterButton = document.querySelector('.filter-tag[data-status="all"]');
    if (allFilterButton) {
        allFilterButton.classList.add('active');
    }

    searchSegments('', 'all');
}

function filterByStatus(status) {
    // Update filter button states
    document.querySelectorAll('.filter-tag').forEach(tag => {
        tag.classList.remove('active');
    });
    
    const statusButton = document.querySelector(`[data-status="${status}"]`);
    if (statusButton) {
        statusButton.classList.add('active');
    }

    searchSegments(currentSearchTerm, status);
}

function highlightSearchTerms(text, searchTerm) {
    if (!searchTerm || !text) return text;

    const regex = new RegExp(`(${escapeRegex(searchTerm)})`, 'gi');
    return text.replace(regex, '<span class="highlight">$1</span>');
}

function escapeRegex(string) {
    return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function getStatusClass(status) {
    switch (status) {
        case 2: return 'status-2';
        case 1: return 'status-1';
        case -1: return 'status--1';
        default: return 'status-null';
    }
}

function getStatusText(status) {
    switch (status) {
        case 2: return 'With Data';
        case 1: return 'Success (NULL)';
        case -1: return 'Failed';
        default: return 'Untested';
    }
}

// Debounced search handler
let searchTimeout;
function handleSearchInput() {
    const searchInput = document.getElementById('segment-search');
    if (!searchInput) return;
    
    const searchTerm = searchInput.value.trim();

    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        searchSegments(searchTerm, currentStatusFilter);
    }, 300);
}

// Initialize search functionality when DOM is ready
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('segment-search');
    if (searchInput) {
        searchInput.addEventListener('input', handleSearchInput);
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                clearSegmentSearch();
            }
        });
    }
});