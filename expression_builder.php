<?php
require 'sqlite_utils.php';

$rows = getMultipleRowsSQLite("SELECT style_name FROM dashboard_style_defs", []);
$styles = array_column($rows, 'style_name');

// Determine default style
$defaultStyle = in_array('normal', $styles) ? 'normal' : ($styles[0] ?? '');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Style Expr Builder Demo</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 2rem; }
        .condition { display: flex; align-items: center; margin-bottom: .5rem; gap: .5rem; }
        .condition label { font-weight: bold; }
        .condition select, .condition input { padding: .25rem; font-size: 1rem; }
        .condition button { padding: .25rem .5rem; }
        #result { width:100%; font-family: monospace; margin-top: 1rem; }
    </style>
</head>
<body>
    <h1>Style Expression Builder</h1>
    <form id="builderForm" onsubmit="event.preventDefault(); updateResult();">
        <div id="conditions"></div>
        <button type="button" onclick="addCondition()">+ Add Condition</button>

        <div style="margin-top:1rem;">
                <button type="button" onclick="updateResult()">Generate CASE</button>
        </div>
    </form>

    <textarea id="result" rows="10" readonly></textarea>

    <script>
        const styles = <?php echo json_encode($styles); ?>;
        const defaultStyle = <?php echo json_encode($defaultStyle); ?>;

        // Configuration constants
        const OPERATORS = ['IS NULL','=', '<', '<=', '>', '>=', 'BETWEEN', 'LIKE'];
        const PLACEHOLDERS = {
            default: 'value',
            required: 'value (required)',
            between1: 'from (required)',
            between2: 'to (required)'
        };
        const INVALID_CLASS = 'input--invalid';

        // Helper to create an <input> with a placeholder
        function createInput(placeholder) {
            const inp = document.createElement('input');
            inp.placeholder = placeholder;
            return inp;
        }

        // Helper to create a <select> from an array of options
        // options: array of strings, selected: optional selected value, onChange: optional change handler
        function createSelect(options, selected, onChange) {
            const sel = document.createElement('select');
            options.forEach(optVal => {
                    const opt = document.createElement('option');
                    opt.value = optVal;
                    opt.textContent = optVal;
                    if (selected !== undefined && optVal === selected) opt.selected = true;
                    sel.appendChild(opt);
            });
            if (onChange) sel.onchange = onChange;
            return sel;
        }

        // Helpers for numeric detection and formatting
        function isNumeric(val) {
            return /^-?\d+(?:\.\d+)?$/.test(val.trim());
        }
        function formatValue(val) {
            const t = val.trim();
            return isNumeric(t) ? t : `'${t}'`;
        }

        function addDefaultStyle() {
            const form = document.getElementById('builderForm');
            const div = document.createElement('div');
            div.style.marginTop = '1rem';

            const label = document.createElement('label');
            label.htmlFor = 'defaultStyle';
            label.textContent = 'Default Style: ';
            div.appendChild(label);

            const select = createSelect(styles, defaultStyle, updateResult);
            select.id = 'defaultStyle';
            div.appendChild(select);

            // insert before the Generate CASE button group
            const generateDiv = Array.from(form.children).find(el => el.querySelector('button[onclick="updateResult()"]'));
            form.insertBefore(div, generateDiv);
        }

        let condCount = 0;

        function addCondition() {
            const idx = condCount++;
            const container = document.getElementById('conditions');
            const div = document.createElement('div');
            div.className = 'condition';
            div.dataset.idx = idx;

            // Label
            const lbl = document.createTextNode('segment_val');
            div.appendChild(lbl);

            // Operator selector
            const operatorSelect = createSelect(OPERATORS, undefined, () => { updateVisibility(div); updateResult(); });
            div.appendChild(operatorSelect);

            // Value inputs with 'and' text span
            const primaryInput = createInput(PLACEHOLDERS.default);
            const andTxt = document.createElement('span');
            andTxt.textContent = ' and ';
            andTxt.className = 'and-text';
            andTxt.style.display = 'none';
            const secondaryInput = createInput(PLACEHOLDERS.default);
            secondaryInput.style.display = 'none';
            div.appendChild(primaryInput);
            div.appendChild(andTxt);
            div.appendChild(secondaryInput);
            const thenTxt = document.createTextNode(' then ');
            div.appendChild(thenTxt);

            // Style selector, using the current Default Style value
            const currDefault = document.getElementById('defaultStyle').value;
            const styleSelect = createSelect(styles, currDefault);
            div.appendChild(styleSelect);

            // Remove button
            const rm = document.createElement('button'); rm.textContent = '🗑️'; rm.title = 'Remove condition'; rm.type='button';
            rm.onclick = () => { container.removeChild(div); updateResult(); };
            div.appendChild(rm);
            // initial validity check
            refreshRowValidityState(div);

            // Event handlers
            operatorSelect.onchange = () => { updateVisibility(div); updateResult(); };
            primaryInput.oninput = () => { refreshRowValidityState(div); updateResult(); };
            secondaryInput.oninput = () => { refreshRowValidityState(div); updateResult(); };
            styleSelect.onchange = updateResult;

            container.appendChild(div);
            updateVisibility(div);
            updateResult();
        }

        function updateVisibility(div) {
            const operator = div.querySelector('select').value;
            const inputs = div.querySelectorAll('input');
            const [primaryInput, secondaryInput] = inputs;
            const andTxt = div.querySelector('span.and-text');

            // placeholder guidance for required fields
            if (operator === 'IS NULL') {
                primaryInput.placeholder = PLACEHOLDERS.default;
                secondaryInput.placeholder = PLACEHOLDERS.default;
            } else if (operator === 'BETWEEN') {
                primaryInput.placeholder = PLACEHOLDERS.between1;
                secondaryInput.placeholder = PLACEHOLDERS.between2;
            } else {
                primaryInput.placeholder = PLACEHOLDERS.required;
                secondaryInput.placeholder = PLACEHOLDERS.default;
            }

            if (operator === 'IS NULL') {
                primaryInput.style.display = 'none';
                andTxt.style.display = 'none';
                secondaryInput.style.display = 'none';
            } else if (operator === 'BETWEEN') {
                primaryInput.style.display = '';
                andTxt.style.display = '';
                secondaryInput.style.display = '';
            } else {
                primaryInput.style.display = '';
                andTxt.style.display = 'none';
                secondaryInput.style.display = 'none';
            }
            // re-validate after visibility or placeholder change
            refreshRowValidityState(div);
        }

        // Validate and enable/disable row inputs
        function refreshRowValidityState(div) {
            const operator = div.querySelector('select').value;
            const [primaryInput, secondaryInput] = div.querySelectorAll('input');
            const styleSelect = div.querySelector('select:last-of-type');
            const rm = div.querySelector('button[type="button"]');
            let valid = true;

            // Clear previous error styling
            primaryInput.style.border = '';
            secondaryInput.style.border = '';

            if (operator !== 'IS NULL') {
                if (!primaryInput.value.trim()) {
                    valid = false;
                    primaryInput.style.border = '1px solid red';
                }
                if (operator === 'BETWEEN' && !secondaryInput.value.trim()) {
                    valid = false;
                    secondaryInput.style.border = '1px solid red';
                }
            }

            styleSelect.disabled = !valid;
            rm.disabled = !valid;
        }

        function updateResult() {
            // Validate all rows before generating
            let allValid = true;
            document.querySelectorAll('.condition').forEach(div => {
                const op = div.querySelector('select').value;
                const [v1, v2] = div.querySelectorAll('input');
                if (op !== 'IS NULL' && !v1.value.trim()) allValid = false;
                if (op === 'BETWEEN' && !v2.value.trim()) allValid = false;
            });
            if (!allValid) {
                document.getElementById('result').value =
                    '⚠️ Please fill all required values (highlighted in red) before generating.';
                return;
            }

            const lines = ['CASE'];
            let hasWhen = false;                     // ← new

            document.querySelectorAll('.condition').forEach(div => {
                const op    = div.querySelector('select').value;
                const [v1, v2] = div.querySelectorAll('input');
                const style = div.querySelector('select:last-of-type').value;
                let cond = '';

                if (op === 'IS NULL') {
                    cond = 'segment_value IS NULL';
                } else if (op === 'BETWEEN' && v1.value && v2.value) {
                    cond = `segment_value BETWEEN ${formatValue(v1.value)} AND ${formatValue(v2.value)}`;
                } else if (v1.value) {
                    cond = `segment_value ${op} ${formatValue(v1.value)}`;
                }

                if (cond) {
                    lines.push(`  WHEN ${cond} THEN '${style}'`);
                    hasWhen = true;                   // ← set flag
                }
            });

            const def = document.getElementById('defaultStyle').value;

            if (!hasWhen) {
                // no user‐defined WHENs, so generate one that always fires
                lines.push(`  WHEN 1=1 THEN '${def}'`);
            } else {
                // normal fallback
                lines.push(`  ELSE '${def}'`);
            }

            lines.push('END');
            document.getElementById('result').value = lines.join("\n");
        }

        // Initialize with one row
        window.onload = function() {
            addDefaultStyle();
            addCondition();
        };
    </script>
</body>
</html>