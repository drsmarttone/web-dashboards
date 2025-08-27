// cell-style-inspector.js
// Cell Style Inspector for Patient Safety Dashboard

class CellStyleInspector {
    constructor() {
        this.currentSelectedCell = null;
        this.modal = null;
        this.init();
    }

    init() {
        this.createModal();
        this.attachEventListeners();
    }

    createModal() {
        // Create modal HTML
        const modalHTML = `
            <div id="cellInfoModal" class="cell-info-modal" style="display: none;">
                <div class="cell-info-content">
                    <div class="cell-info-header">
                        <span class="cell-info-title">Cell Information</span>
                        <button class="cell-info-close" onclick="cellStyleInspector.closeCellInfo()">&times;</button>
                    </div>
                    
                    <div class="cell-info-section">
                        <h3>Cell Content</h3>
                        <div id="cellContent" class="cell-info-value"></div>
                    </div>
                    
                    <div class="cell-info-section">
                        <div id="cellStylePreview" class="cell-info-style-preview"></div>
                    </div>
                    
                    <div class="cell-info-section">
                        <h3>Data Attributes</h3>
                        <div id="cellDataAttributes" class="cell-info-data-attributes"></div>
                    </div>
                    
                    <div class="cell-info-section">
                        <h3>Parsed Cell Modifiers</h3>
                        <div id="cellModifiers" class="cell-info-value"></div>
                    </div>
                    
                    <div class="cell-info-section">
                        <h3>Position Information</h3>
                        <div id="cellPosition" class="cell-info-value"></div>
                    </div>
                </div>
            </div>
        `;

        // Add modal to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);
        this.modal = document.getElementById('cellInfoModal');

        // Add required CSS
        this.addModalStyles();
    }

    addModalStyles() {
        const style = document.createElement('style');
        style.textContent = `
            .cell-style-link {
                margin-right: 0.5rem;
                color: #007bff;
                text-decoration: underline;
                cursor: pointer;
                }

            .cell-info-modal {
                position: fixed;
                z-index: 1000;
                left: 0;
                top: 0;
                width: 100%;
                height: 100%;
                background-color: rgba(0, 0, 0, 0.5);
                backdrop-filter: blur(2px);
            }

            .cell-info-content {
                background-color: #fff;
                margin: 5% auto;
                padding: 20px;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
                width: 90%;
                max-width: 700px;
                max-height: 80vh;
                overflow-y: auto;
            }

            .cell-info-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 15px;
                padding-bottom: 10px;
                border-bottom: 2px solid #007bff;
            }

            .cell-info-title {
                font-size: 1.2em;
                font-weight: bold;
                color: #333;
            }

            .cell-info-close {
                background: none;
                border: none;
                font-size: 24px;
                cursor: pointer;
                color: #666;
                padding: 0;
                width: 30px;
                height: 30px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: all 0.2s ease;
            }

            .cell-info-close:hover {
                background-color: #f0f0f0;
                color: #333;
            }

            .cell-info-section {
                margin-bottom: 15px;
            }

            .cell-info-section h3 {
                margin: 0 0 8px 0;
                font-size: 1em;
                color: #007bff;
                font-weight: 600;
            }

            .cell-info-value {
                background-color: #f8f9fa;
                padding: 8px 12px;
                border-radius: 4px;
                font-family: monospace;
                font-size: 0.85em;
                border-left: 4px solid #007bff;
                word-break: break-all;
                white-space: pre-wrap;
                max-height: 200px;
                overflow-y: auto;
            }

            .cell-info-style-preview {
                margin-top: 10px;
                padding: 10px;
                border: 1px solid #ddd;
                border-radius: 4px;
                background-color: #fff;
                position: relative;
            }

            .cell-info-style-preview::before {
                content: "Style Preview:";
                position: absolute;
                top: -10px;
                left: 10px;
                background: #fff;
                padding: 0 5px;
                font-size: 0.8em;
                color: #666;
            }

            .cell-info-data-attributes {
                display: grid;
                grid-template-columns: 1fr 2fr;
                gap: 8px;
                margin-top: 10px;
            }

            .cell-info-data-attributes .attr-name {
                font-weight: 600;
                color: #666;
            }

            .cell-info-data-attributes .attr-value {
                font-family: monospace;
                font-size: 0.85em;
                background-color: #f8f9fa;
                padding: 2px 6px;
                border-radius: 3px;
            }

            .cell-clicked {
                outline: 2px solid #007bff !important;
                outline-offset: -2px;
                background-color: rgba(0, 123, 255, 0.1) !important;
            }

            .table-container td:hover {
                background-color: rgba(0, 123, 255, 0.05) !important;
            }
        `;
        document.head.appendChild(style);
    }

    attachEventListeners() {
        // Use event delegation for table cells
        document.addEventListener('click', (e) => {
            const cell = e.target.closest('td, th');
            if (cell && cell.closest('.table-container')) {
                e.preventDefault();
                this.showCellInfo(cell);
            }
        });

        // Close modal when clicking outside
        document.addEventListener('click', (e) => {
            if (e.target === this.modal) {
                this.closeCellInfo();
            }
        });

        // Close modal with Escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                this.closeCellInfo();
            }
        });
    }

    getRelevantStyles(element) {
        const computedStyles = window.getComputedStyle(element);
        const relevantProperties = [
            'background-color', 'color', 'font-weight', 'font-size', 'text-align',
            'padding', 'margin', 'border', 'opacity', 'font-family', 'text-decoration',
            'border-radius', 'box-shadow', 'outline', 'cursor', 'display',
            'vertical-align', 'min-height', 'min-width', 'box-sizing'
        ];
        
        const styles = {};
        relevantProperties.forEach(prop => {
            const value = computedStyles.getPropertyValue(prop);
            if (value && value !== 'normal' && value !== 'none' && value !== 'auto') {
                styles[prop] = value;
            }
        });
        
        return styles;
    }

    formatStylesForDisplay(styles) {
        return Object.entries(styles)
            .map(([property, value]) => `${property}: ${value};`)
            .join('\n');
    }

    getDataAttributes(element) {
        const attributes = {};
        for (let i = 0; i < element.attributes.length; i++) {
            const attr = element.attributes[i];
            if (attr.name.startsWith('data-')) {
                const key = attr.name.substring(5);
                attributes[key] = attr.value;
            }
        }
        return attributes;
    }

    getCellPosition(cell) {
        const row = cell.closest('tr');
        const table = cell.closest('table');
        const rowIndex = Array.from(table.rows).indexOf(row);
        const cellIndex = Array.from(row.cells).indexOf(cell);
        
        return {
            row: rowIndex,
            column: cellIndex,
            isHeader: cell.tagName.toLowerCase() === 'th'
        };
    }

    // parseOriginalCellContent(cell) {
    //     // Try to extract original cell content from data attributes
    //     const originalContent = cell.getAttribute('data-original-content');
    //     if (originalContent) {
    //         return this.parseCellModifiers(originalContent);
    //     }
    //     return null;
    // }

    parseOriginalCellContent(cell) {
    const raw = cell.getAttribute('data-original-content') || "";
    try {
        // If it looks like JSON, parse it
        if (raw.trim().startsWith("{")) {
        const obj = JSON.parse(raw);
        return {
            content: obj.text || "",
            modifiers: obj,      // { text: "...", style: "normal overdue", ... }
            raw
        };
        }
    } catch (e) {
        console.error("Failed to JSON-parse data-original-content:", raw, e);
    }
    // Fallback for your old <…> format:
    return this.parseCellModifiersLegacy(raw);
    }

    parseCellModifiers(content) {
        // This mimics your PHP parse_cell_modifiers function
        if (!content || typeof content !== 'string') {
            return { content: content || '', modifiers: {} };
        }

        const parts = content.split('<');
        const mainContent = parts[0];
        const modifiers = parts[1] || '';

        const result = {
            content: mainContent,
            modifiers: {},
            raw: content
        };

        if (modifiers) {
            // Remove trailing |/>
            const cleanModifiers = modifiers.replace(/\|\/>$/, '').replace(/^\//, '');
            
            // Parse modifier:value pairs
            const modifierMatches = cleanModifiers.match(/([^:|]+)(?::([^|]*))?\|?/g);
            if (modifierMatches) {
                modifierMatches.forEach(match => {
                    const [, type, value] = match.match(/([^:|]+)(?::([^|]*))?\|?/) || [];
                    if (type) {
                        result.modifiers[type.trim()] = value ? value.trim() : true;
                    }
                });
            }
        }

        return result;
    }

    showCellInfo(cell) {
        // Remove highlight from previous cell
        if (this.currentSelectedCell) {
            this.currentSelectedCell.classList.remove('cell-clicked');
        }
        
        // Highlight current cell
        cell.classList.add('cell-clicked');
        this.currentSelectedCell = cell;
        
        // Get cell information
        const content = cell.textContent || cell.innerText;
        const styles = this.getRelevantStyles(cell);
        const dataAttributes = this.getDataAttributes(cell);
        const position = this.getCellPosition(cell);
        const parsedModifiers = this.parseOriginalCellContent(cell);

        console.log('DEBUG: raw originalContent:', cell.getAttribute('data-original-content'));
        console.log('DEBUG: parsedModifiers:', parsedModifiers);
                
        // Populate modal content
        document.getElementById('cellContent').textContent = content;
        // document.getElementById('cellStyles').textContent = this.formatStylesForDisplay(styles);
        
        // Create style preview
        const preview = document.getElementById('cellStylePreview');
        const previewStyles = Object.entries(styles).map(([k,v]) => `${k}: ${v}`).join('; ');
        preview.innerHTML = `<div style="${previewStyles}; border: 1px solid #ddd; padding: 5px;">${content}</div>`;
        
        // Populate data attributes
        const dataAttrContainer = document.getElementById('cellDataAttributes');
        dataAttrContainer.innerHTML = '';
        
        if (Object.keys(dataAttributes).length > 0) {
            Object.entries(dataAttributes).forEach(([key, value]) => {
                const keyDiv = document.createElement('div');
                keyDiv.className = 'attr-name';
                keyDiv.textContent = key;
                
                const valueDiv = document.createElement('div');
                valueDiv.className = 'attr-value';
                valueDiv.textContent = value;
                
                dataAttrContainer.appendChild(keyDiv);
                dataAttrContainer.appendChild(valueDiv);
            });
        } else {
            dataAttrContainer.innerHTML = '<div style="grid-column: 1 / -1; font-style: italic; color: #666;">No data attributes</div>';
        }
        
        // Populate applied styles as clickable [style] links
        // Populate “Applied styles” as clickable [style] links
        const modifiersContainer = document.getElementById('cellModifiers');
        modifiersContainer.innerHTML = ''; // clear any old content

        // parsedModifiers.raw is the original JSON string,
        // parsedModifiers.modifiers.style is e.g. "normal overdue"
        if (parsedModifiers
            && parsedModifiers.modifiers
            && typeof parsedModifiers.modifiers.style === 'string') {
        // add prefix label
        const label = document.createElement('span');
        label.textContent = 'Applied styles: ';
        modifiersContainer.appendChild(label);

        // split on spaces and make one link per style
        parsedModifiers.modifiers.style
            .split(/\s+/)
            .filter(name => name.length)
            .forEach(styleName => {
            const link = document.createElement('a');
            link.href = `style_manager.php?class=${encodeURIComponent(styleName)}`;
            link.textContent = `[${styleName}]`;
            link.target = '_blank';
            link.className = 'cell-style-link';
            modifiersContainer.appendChild(link);
            });

        } else {
        modifiersContainer.textContent = 'No styles applied';
        }
        
        // Populate position information
        const positionInfo = `Row: ${position.row + 1}, Column: ${position.column + 1}${position.isHeader ? ' (Header)' : ''}`;
        document.getElementById('cellPosition').textContent = positionInfo;
        
        // Show modal
        this.modal.style.display = 'block';
    }

    closeCellInfo() {
        this.modal.style.display = 'none';
        if (this.currentSelectedCell) {
            this.currentSelectedCell.classList.remove('cell-clicked');
            this.currentSelectedCell = null;
        }
    }
}

// Initialize the cell style inspector when the DOM is ready
let cellStyleInspector;
document.addEventListener('DOMContentLoaded', function() {
    cellStyleInspector = new CellStyleInspector();
});

// Export for use in other scripts
window.CellStyleInspector = CellStyleInspector;