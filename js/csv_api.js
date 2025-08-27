// CSV API Communication Module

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

        const result = await response.json();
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