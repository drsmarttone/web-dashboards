/**
 * JavaScript Enhanced Logger with Location Tracking
 * Sends logs to PHP backend which writes to SQLite database
 */

class JSEnhancedLogger {
    constructor(options = {}) {
        this.endpoint = options.endpoint || 'log_handler.php';
        this.batchSize = options.batchSize || 10;
        this.batchTimeout = options.batchTimeout || 5000; // 5 seconds
        this.queue = [];
        this.batchTimer = null;
        this.enabled = options.enabled !== false;
    }

    /**
     * Get caller information from stack trace
     */
    getCallerInfo() {
        try {
            const stack = (new Error()).stack;
            const lines = stack.split('\n');
            
            // Skip the first 3 lines: Error, getCallerInfo, and the log function
            const callerLine = lines[3] || '';
            
            // Parse different browser stack formats
            let file = 'unknown';
            let line = 'unknown';
            let func = 'unknown';
            
            // Chrome/Edge format: "at functionName (file:line:column)"
            let match = callerLine.match(/at\s+(.+?)\s+\((.+):(\d+):(\d+)\)/);
            if (match) {
                func = match[1] || 'anonymous';
                file = match[2].split('/').pop(); // Get just filename
                line = match[3];
            } else {
                // Firefox format: "functionName@file:line:column"
                match = callerLine.match(/(.+?)@(.+):(\d+):(\d+)/);
                if (match) {
                    func = match[1] || 'anonymous';
                    file = match[2].split('/').pop();
                    line = match[3];
                } else {
                    // Fallback: try to extract any filename and line
                    match = callerLine.match(/([^\/\\]+):(\d+)/);
                    if (match) {
                        file = match[1];
                        line = match[2];
                    }
                }
            }
            
            return {
                file: file,
                line: parseInt(line) || 0,
                function: func,
                full_path: callerLine,
                stack_trace: stack
            };
        } catch (e) {
            return {
                file: 'unknown',
                line: 0,
                function: 'unknown',
                full_path: 'unavailable',
                stack_trace: 'unavailable'
            };
        }
    }

    /**
     * Core logging function
     */
    log(message, level = 'INFO', includeStackTrace = false) {
        if (!this.enabled) return;

        const caller = this.getCallerInfo();
        
        const logEntry = {
            message: `[${level}] ${message}`,
            file: caller.file,
            line: caller.line,
            function: caller.function,
            class: null, // JavaScript doesn't have classes in the same way
            full_path: caller.full_path,
            stack_trace: includeStackTrace ? caller.stack_trace : null,
            timestamp: Date.now() / 1000, // Convert to seconds like PHP microtime()
            user_agent: navigator.userAgent,
            url: window.location.href
        };

        // Add to queue
        this.queue.push(logEntry);

        // Send immediately for errors/critical, or when batch is full
        if (level === 'ERROR' || level === 'CRITICAL' || this.queue.length >= this.batchSize) {
            this.flush();
        } else {
            this.scheduleBatch();
        }

        // Also log to browser console for immediate visibility
        const location = `${caller.file}:${caller.line}`;
        const consoleMessage = `[${level}] [${location}] ${message}`;
        
        switch (level) {
            case 'ERROR':
            case 'CRITICAL':
                console.error(consoleMessage);
                break;
            case 'WARNING':
                console.warn(consoleMessage);
                break;
            case 'DEBUG':
                console.debug(consoleMessage);
                break;
            default:
                console.log(consoleMessage);
        }
    }

    /**
     * Schedule batch sending
     */
    scheduleBatch() {
        if (this.batchTimer) return;
        
        this.batchTimer = setTimeout(() => {
            this.flush();
        }, this.batchTimeout);
    }

    /**
     * Send queued logs to server
     */
    async flush() {
        if (this.queue.length === 0) return;

        const logsToSend = [...this.queue];
        this.queue = [];
        
        if (this.batchTimer) {
            clearTimeout(this.batchTimer);
            this.batchTimer = null;
        }

        try {
            const response = await fetch(this.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    logs: logsToSend
                })
            });

            if (!response.ok) {
                console.error('Failed to send logs to server:', response.statusText);
                // Could re-queue logs here if needed
            }
        } catch (error) {
            console.error('Error sending logs:', error);
            // Could re-queue logs here if needed
        }
    }

    /**
     * Enable/disable logging
     */
    setEnabled(enabled) {
        this.enabled = enabled;
    }
}

// Create global instance
const jsLogger = new JSEnhancedLogger({
    endpoint: 'log_handler.php', // You'll need to create this PHP file
    batchSize: 5,
    batchTimeout: 3000
});

// Global helper functions
function logDebug(message, includeStackTrace = false) {
    jsLogger.log(message, 'DEBUG', includeStackTrace);
}

function logInfo(message, includeStackTrace = false) {
    jsLogger.log(message, 'INFO', includeStackTrace);
}

function logWarning(message, includeStackTrace = false) {
    jsLogger.log(message, 'WARNING', includeStackTrace);
}

function logError(message, includeStackTrace = true) {
    jsLogger.log(message, 'ERROR', includeStackTrace);
}

function logCritical(message, includeStackTrace = true) {
    jsLogger.log(message, 'CRITICAL', includeStackTrace);
}

// Custom logging with specific levels
function jsLog(message, level = 'INFO', includeStackTrace = false) {
    jsLogger.log(message, level, includeStackTrace);
}

// Flush any pending logs (useful before page unload)
function flushLogs() {
    jsLogger.flush();
}

// Enhanced error handling
window.addEventListener('error', function(event) {
    logError(`Uncaught Error: ${event.message} at ${event.filename}:${event.lineno}`, true);
});

window.addEventListener('unhandledrejection', function(event) {
    logError(`Unhandled Promise Rejection: ${event.reason}`, true);
});

// Flush logs before page unload
window.addEventListener('beforeunload', function() {
    flushLogs();
});

/**
 * Usage Examples:
 * 
 * logInfo("Page loaded successfully");
 * logDebug("User clicked button", false);
 * logWarning("API response took longer than expected");
 * logError("Failed to load user data");
 * logCritical("Application crashed", true);
 * 
 * // Custom levels
 * jsLog("AJAX request completed", "AJAX");
 * jsLog("Cache hit", "CACHE");
 * 
 * // Manual flush
 * flushLogs();
 */

// Example integration with existing code
function exampleFunction() {
    logInfo("Starting data processing");
    
    try {
        // Your code here
        const result = processData();
        logDebug(`Processed ${result.length} items`);
        return result;
    } catch (error) {
        logError(`Data processing failed: ${error.message}`, true);
        throw error;
    }
}

// Export for module systems
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        JSEnhancedLogger,
        logDebug,
        logInfo,
        logWarning,
        logError,
        logCritical,
        jsLog,
        flushLogs
    };
}