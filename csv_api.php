<?php
// Fixed backend save logic for CSV templates

function createTemplateAPI() {
    error_log("Creating new template");
    
    $data = [
        'title' => sanitizeInput($_POST['title'] ?? ''),
        'group_sql' => sanitizeInput($_POST['group_sql'] ?? '', 'sql'),
        'created_by' => $_SESSION['username'] ?? 'Unknown'
    ];
    
    // Debug log
    error_log("Create template data: " . json_encode($data));
    
    // Validation
    if (empty($data['title'])) {
        return ['success' => false, 'error' => 'Title is required'];
    }
    
    if (empty($data['group_sql'])) {
        return ['success' => false, 'error' => 'Group SQL is required'];
    }
    
    // Check for duplicate title
    if (templateTitleExists($data['title'])) {
        return ['success' => false, 'error' => 'Template title already exists'];
    }
    
    // Validate SQL
    $validation = validateCohortSQL($data['group_sql']);
    if (!empty($validation['errors'])) {
        return [
            'success' => false,
            'error' => 'SQL validation failed: ' . implode(', ', $validation['errors']),
            'validation_errors' => $validation['errors']
        ];
    }
    
    // Create the template
    try {
        $sql = "INSERT INTO csv_templates (title, group_sql, created_by, active) VALUES (?, ?, ?, 1)";
        $params = [$data['title'], $data['group_sql'], $data['created_by']];
        
        $result = executeSQLite($sql, $params);
        
        if ($result) {
            // Get the inserted ID
            $template_id = getScalarValueSQLite("SELECT last_insert_rowid()", []);
            
            logCSVOperation('template_created', $template_id, $data);
            
            // Return success with the new template ID
            return [
                'success' => true,
                'message' => 'Template created successfully',
                'template_id' => $template_id,
                'data' => array_merge($data, ['id' => $template_id])
            ];
        } else {
            return ['success' => false, 'error' => 'Failed to create template in database'];
        }
        
    } catch (Exception $e) {
        error_log("Create template error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
    }
}

function updateTemplateAPI() {
    $template_id = (int) ($_POST['template_id'] ?? 0);
    
    error_log("Updating template ID: " . $template_id);
    
    if (!$template_id) {
        return ['success' => false, 'error' => 'Template ID required for update'];
    }
    
    // Check if template exists
    $existing = getCSVTemplate($template_id);
    if (!$existing) {
        return ['success' => false, 'error' => 'Template not found'];
    }
    
    $data = [
        'title' => sanitizeInput($_POST['title'] ?? ''),
        'group_sql' => sanitizeInput($_POST['group_sql'] ?? '', 'sql')
    ];
    
    // Debug log
    error_log("Update template data: " . json_encode($data));
    
    // Validation
    if (empty($data['title']) || empty($data['group_sql'])) {
        return ['success' => false, 'error' => 'Title and Group SQL are required'];
    }
    
    // Check for duplicate title (excluding current template)
    if ($existing['title'] !== $data['title'] && templateTitleExists($data['title'])) {
        return ['success' => false, 'error' => 'Template title already exists'];
    }
    
    // Validate SQL
    $validation = validateCohortSQL($data['group_sql']);
    if (!empty($validation['errors'])) {
        return [
            'success' => false,
            'error' => 'SQL validation failed: ' . implode(', ', $validation['errors']),
            'validation_errors' => $validation['errors']
        ];
    }
    
    // Update the template
    try {
        $sql = "UPDATE csv_templates SET title = ?, group_sql = ? WHERE id = ?";
        $params = [$data['title'], $data['group_sql'], $template_id];
        
        $result = executeSQLite($sql, $params);
        
        if ($result) {
            logCSVOperation('template_updated', $template_id, $data);
            
            return [
                'success' => true,
                'message' => 'Template updated successfully',
                'template_id' => $template_id
            ];
        } else {
            return ['success' => false, 'error' => 'Failed to update template in database'];
        }
        
    } catch (Exception $e) {
        error_log("Update template error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
    }
}

// Enhanced main API router with better debugging
function handleAPIAction($action) {
    error_log("CSV API Action: " . $action);
    error_log("POST data: " . json_encode($_POST));
    
    switch ($action) {
        case 'create_template':
            // Make sure we're actually creating, not updating
            if (isset($_POST['template_id']) && !empty($_POST['template_id'])) {
                error_log("Warning: create_template called with template_id, redirecting to update");
                return updateTemplateAPI();
            }
            return createTemplateAPI();
            
        case 'update_template':
            return updateTemplateAPI();
            
        case 'save_template':
            // Generic save endpoint - determine create vs update
            $template_id = $_POST['template_id'] ?? '';
            if (empty($template_id) || $template_id === '0' || $template_id === 0) {
                error_log("save_template: Creating new template");
                return createTemplateAPI();
            } else {
                error_log("save_template: Updating template ID " . $template_id);
                return updateTemplateAPI();
            }
            
        // ... other cases ...
        
        default:
            return ['success' => false, 'error' => 'Unknown action: ' . $action];
    }
}

// Enhanced template existence check
function templateTitleExists($title, $exclude_id = null) {
    $sql = "SELECT COUNT(*) FROM csv_templates WHERE title = ?";
    $params = [$title];
    
    if ($exclude_id !== null) {
        $sql .= " AND id != ?";
        $params[] = $exclude_id;
    }
    
    $count = getScalarValueSQLite($sql, $params);
    return $count > 0;
}

// Enhanced getCSVTemplate function with error handling
function getCSVTemplate($template_id) {
    if (!$template_id || !is_numeric($template_id)) {
        return null;
    }
    
    try {
        $sql = "SELECT * FROM csv_templates WHERE id = ? LIMIT 1";
        $result = getMultipleRowsSQLite($sql, [$template_id]);
        return $result ? $result[0] : null;
    } catch (Exception $e) {
        error_log("Error getting CSV template: " . $e->getMessage());
        return null;
    }
}

// Test endpoint for debugging
function debugTemplateAPI() {
    return [
        'success' => true,
        'debug_info' => [
            'post_data' => $_POST,
            'session' => $_SESSION,
            'template_count' => getScalarValueSQLite("SELECT COUNT(*) FROM csv_templates", []),
            'last_template' => getMultipleRowsSQLite("SELECT * FROM csv_templates ORDER BY id DESC LIMIT 1", [])
        ]
    ];
}

?>