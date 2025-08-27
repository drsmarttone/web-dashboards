// simple-inline-sparklines.js - Standalone sparkline implementation
(function() {
    'use strict';
    
    console.log("Loading simple inline sparklines...");
    
    // Simple sparkline implementation that works reliably
    const SimpleInlineSparklines = {
        initialized: false,
        
        init: function() {
            if (this.initialized) {
                console.log("Simple sparklines already initialized");
                return;
            }
            
            console.log("Initializing simple inline sparklines...");
            
            // Wait for DOM and then initialize
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => {
                    setTimeout(() => this.initSparklines(), 500);
                });
            } else {
                setTimeout(() => this.initSparklines(), 500);
            }
            
            this.initialized = true;
        },
        
        initSparklines: function() {
            const sparklineCells = document.querySelectorAll('td[data-spark="true"], th[data-spark="true"]');
            console.log(`Found ${sparklineCells.length} sparkline cells`);
            
            if (sparklineCells.length === 0) {
                console.log("No sparkline cells found");
                return;
            }
            
            sparklineCells.forEach((cell, index) => {
                console.log(`Processing sparkline cell ${index + 1}`);
                this.processSparklineCell(cell);
            });
        },
        
        processSparklineCell: function(cell) {
            const sparkParam = cell.getAttribute('data-spark-param');
            const sparkEncounter = cell.getAttribute('data-spark-encounter');
            
            if (!sparkParam || !sparkEncounter) {
                console.log("Missing sparkline parameters:", { sparkParam, sparkEncounter });
                return;
            }
            
            console.log(`Setting up sparkline: ${sparkParam}, encounter: ${sparkEncounter}`);
            
            // Setup cell styling for inline layout
            cell.style.minWidth = '200px';
            cell.style.position = 'relative';
            cell.style.whiteSpace = 'nowrap';
            
            // Create inline layout wrapper
            const wrapper = document.createElement('div');
            wrapper.className = 'sparkline-inline-wrapper';
            wrapper.style.cssText = `
                display: flex;
                align-items: center;
                gap: 8px;
                width: 100%;
                height: 100%;
                box-sizing: border-box;
            `;
            
            // Move existing content to text span
            const textSpan = document.createElement('span');
            textSpan.className = 'sparkline-text';
            textSpan.innerHTML = cell.innerHTML;
            textSpan.style.cssText = `
                flex-grow: 0;
                flex-shrink: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            `;
            
            wrapper.appendChild(textSpan);
            cell.innerHTML = '';
            cell.appendChild(wrapper);
            
            // Fetch and render sparkline
            this.fetchAndRenderSparkline(wrapper, sparkParam, sparkEncounter);
        },
        
        fetchAndRenderSparkline: function(wrapper, sparkParam, sparkEncounter) {
            console.log(`Fetching sparkline data for ${sparkParam}`);
            
            const url = `get_sparkline_data.php?param=${encodeURIComponent(sparkParam)}&encounter=${encodeURIComponent(sparkEncounter)}`;
            
            fetch(url)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }
                    return response.json();
                })
                .then(result => {
                    console.log("Sparkline data received:", result);
                    
                    if (result.success && result.data && result.data.length > 0) {
                        console.log(`Rendering sparkline with ${result.data.length} data points`);
                        this.renderSparkline(wrapper, result.data, result.normal_range, sparkParam, sparkEncounter);
                    } else {
                        console.log("No sparkline data available");
                        this.showMessage(wrapper, 'No data');
                    }
                })
                .catch(error => {
                    console.error('Sparkline fetch error:', error);
                    this.showMessage(wrapper, 'Error');
                });
        },
        
        renderSparkline: function(wrapper, data, normalRange, sparkParam, sparkEncounter) {
            console.log(`Rendering sparkline for ${sparkParam}`);
            
            // Create container for sparkline
            const container = document.createElement('div');
            container.className = 'sparkline-canvas-container';
            container.style.cssText = `
                width: 80px;
                height: 30px;
                border: 1px solid #ccc;
                background: #f9f9f9;
                border-radius: 2px;
                margin-left: auto;
                margin-right: 4px;
                flex-shrink: 0;
                position: relative;
                cursor: pointer;
            `;
            
            // Create canvas
            const canvas = document.createElement('canvas');
            canvas.width = 78;
            canvas.height = 28;
            canvas.style.cssText = `
                width: 100%;
                height: 100%;
                display: block;
            `;
            
            container.appendChild(canvas);
            wrapper.appendChild(container);
            
            // Draw the sparkline
            this.drawSparkline(canvas, data, normalRange);
            
            // Add click handler for popup
            container.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                console.log(`Sparkline clicked for ${sparkParam}`);
                this.showPopup(sparkParam, sparkEncounter, data, normalRange);
            });
            
            // Add hover tooltip
            container.addEventListener('mousemove', (e) => {
                this.showTooltip(e, data, normalRange);
            });
            
            container.addEventListener('mouseleave', () => {
                this.hideTooltip();
            });
            
            console.log("Sparkline rendered successfully");
        },
        
        drawSparkline: function(canvas, data, normalRange) {
            const ctx = canvas.getContext('2d');
            const width = canvas.width;
            const height = canvas.height;
            const padding = 2;
            
            // Clear canvas
            ctx.clearRect(0, 0, width, height);
            ctx.fillStyle = '#f9f9f9';
            ctx.fillRect(0, 0, width, height);
            
            if (data.length < 2) {
                ctx.fillStyle = '#999';
                ctx.font = '10px Arial';
                ctx.textAlign = 'center';
                ctx.fillText('N/A', width/2, height/2 + 3);
                return;
            }
            
            // Calculate value range
            const values = data.map(d => parseFloat(d.value));
            const minVal = Math.min(...values);
            const maxVal = Math.max(...values);
            const range = maxVal - minVal || 1;
            
            const plotWidth = width - (padding * 2);
            const plotHeight = height - (padding * 2);
            
            // Draw normal range background if available
            if (normalRange && normalRange.low != null && normalRange.high != null) {
                const normalLow = Math.max(normalRange.low, minVal);
                const normalHigh = Math.min(normalRange.high, maxVal);
                
                if (normalHigh > normalLow) {
                    const y1 = padding + plotHeight - ((normalLow - minVal) / range) * plotHeight;
                    const y2 = padding + plotHeight - ((normalHigh - minVal) / range) * plotHeight;
                    
                    ctx.fillStyle = 'rgba(40, 167, 69, 0.2)';
                    ctx.fillRect(padding, y2, plotWidth, y1 - y2);
                    
                    ctx.strokeStyle = 'rgba(40, 167, 69, 0.4)';
                    ctx.lineWidth = 0.5;
                    ctx.strokeRect(padding, y2, plotWidth, y1 - y2);
                }
            }
            
            // Draw sparkline
            ctx.strokeStyle = '#007bff';
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            
            for (let i = 0; i < data.length; i++) {
                const x = padding + (i / (data.length - 1)) * plotWidth;
                const y = padding + plotHeight - ((values[i] - minVal) / range) * plotHeight;
                
                if (i === 0) {
                    ctx.moveTo(x, y);
                } else {
                    ctx.lineTo(x, y);
                }
            }
            ctx.stroke();
            
            // Draw data points with color coding
            for (let i = 0; i < data.length; i++) {
                const x = padding + (i / (data.length - 1)) * plotWidth;
                const y = padding + plotHeight - ((values[i] - minVal) / range) * plotHeight;
                
                let color = '#007bff';
                if (normalRange && normalRange.low != null && normalRange.high != null) {
                    if (values[i] < normalRange.low) {
                        color = '#ffc107'; // Yellow - below normal
                    } else if (values[i] > normalRange.high) {
                        color = '#dc3545'; // Red - above normal
                    } else {
                        color = '#28a745'; // Green - normal
                    }
                }
                
                ctx.fillStyle = color;
                ctx.beginPath();
                ctx.arc(x, y, 1.5, 0, 2 * Math.PI);
                ctx.fill();
            }
        },
        
        showMessage: function(wrapper, message) {
            console.log(`Showing sparkline message: ${message}`);
            
            const messageDiv = document.createElement('div');
            messageDiv.className = 'sparkline-message';
            messageDiv.style.cssText = `
                width: 80px;
                height: 30px;
                border: 1px solid #6c757d;
                background: #f8f9fa;
                color: #6c757d;
                font-size: 10px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 2px;
                margin-left: auto;
                margin-right: 4px;
                flex-shrink: 0;
            `;
            messageDiv.textContent = message;
            wrapper.appendChild(messageDiv);
        },
        
        showTooltip: function(event, data, normalRange) {
            // Simple tooltip implementation
            const tooltip = document.getElementById('sparkline-simple-tooltip');
            if (tooltip) tooltip.remove();
            
            // Find closest data point (simplified)
            const dataIndex = Math.floor(data.length / 2); // Just show middle point for simplicity
            const dataPoint = data[dataIndex];
            
            if (!dataPoint) return;
            
            const tooltipDiv = document.createElement('div');
            tooltipDiv.id = 'sparkline-simple-tooltip';
            tooltipDiv.style.cssText = `
                position: fixed;
                background: #333;
                color: white;
                padding: 6px 10px;
                border-radius: 4px;
                font-size: 11px;
                z-index: 1002;
                pointer-events: none;
                white-space: nowrap;
            `;
            
            let tooltipText = `Value: ${dataPoint.value}`;
            if (normalRange && normalRange.low != null && normalRange.high != null) {
                if (dataPoint.value < normalRange.low) {
                    tooltipText += ` (Below Normal: ${normalRange.low}-${normalRange.high})`;
                } else if (dataPoint.value > normalRange.high) {
                    tooltipText += ` (Above Normal: ${normalRange.low}-${normalRange.high})`;
                } else {
                    tooltipText += ` (Normal: ${normalRange.low}-${normalRange.high})`;
                }
            }
            
            tooltipDiv.textContent = tooltipText;
            tooltipDiv.style.left = (event.clientX + 10) + 'px';
            tooltipDiv.style.top = (event.clientY - 30) + 'px';
            
            document.body.appendChild(tooltipDiv);
        },
        
        hideTooltip: function() {
            const tooltip = document.getElementById('sparkline-simple-tooltip');
            if (tooltip) {
                tooltip.remove();
            }
        },
        
        showPopup: function(sparkParam, sparkEncounter, data, normalRange) {
            console.log(`Attempting to show popup for ${sparkParam}`);
            
            // Always use our own popup implementation for consistent behavior
            this.createSimplePopup(sparkParam, sparkEncounter, data, normalRange);
        },
        
        // Enhanced popup chart with evenly spaced time labels
        createSimplePopup: function(sparkParam, sparkEncounter, data, normalRange) {
            console.log("Creating simple popup with improved time axis");
            console.log("Data for popup:", data);
            
            // Remove existing popup
            const existingPopup = document.getElementById('simple-sparkline-popup');
            if (existingPopup) existingPopup.remove();
            
            // Create popup overlay
            const overlay = document.createElement('div');
            overlay.id = 'simple-sparkline-popup';
            overlay.style.cssText = `
                position: fixed; 
                top: 0; 
                left: 0; 
                width: 100%; 
                height: 100%;
                background: rgba(0,0,0,0.8); 
                z-index: 2000;
                display: flex; 
                align-items: center; 
                justify-content: center;
            `;
            
            // Create popup container
            const popup = document.createElement('div');
            popup.style.cssText = `
                background: white; 
                border-radius: 12px; 
                padding: 30px;
                width: 90vw; 
                height: 80vh; 
                max-width: 1000px;
                display: flex; 
                flex-direction: column; 
                position: relative;
                box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            `;
            
            // Header
            const header = document.createElement('div');
            header.style.cssText = `
                border-bottom: 3px solid #007bff; 
                padding-bottom: 15px; 
                margin-bottom: 20px;
                display: flex; 
                justify-content: space-between; 
                align-items: center;
            `;
            
            const title = document.createElement('h2');
            const latestValue = data && data.length > 0 ? data[data.length - 1].value : 'N/A';
            title.textContent = `${sparkParam.toUpperCase()} - Latest Value: ${latestValue}`;
            title.style.cssText = `margin: 0; color: #007bff; font-size: 24px;`;
            
            const closeBtn = document.createElement('button');
            closeBtn.innerHTML = "✕";
            closeBtn.style.cssText = `
                background: #dc3545; 
                color: white; 
                border: none;
                width: 40px; 
                height: 40px; 
                border-radius: 50%;
                font-size: 18px; 
                cursor: pointer; 
                font-weight: bold;
            `;
            closeBtn.onclick = () => {
                console.log("Close button clicked");
                overlay.remove();
            };
            
            header.appendChild(title);
            header.appendChild(closeBtn);
            popup.appendChild(header);
            
            // Content area
            const content = document.createElement('div');
            content.style.cssText = `
                display: flex; 
                flex: 1; 
                gap: 20px; 
                min-height: 0;
            `;
            
            // Chart area (70%)
            const chartArea = document.createElement('div');
            chartArea.style.cssText = `
                width: 70%; 
                display: flex; 
                flex-direction: column;
            `;
            
            const chartTitle = document.createElement('h3');
            chartTitle.textContent = `${sparkParam.toUpperCase()} - Trend Chart`;
            chartTitle.style.cssText = `
                margin: 0 0 15px 0; 
                text-align: center; 
                color: #333;
            `;
            chartArea.appendChild(chartTitle);
            
            // Chart container
            const chartContainer = document.createElement('div');
            chartContainer.style.cssText = `
                flex: 1; 
                border: 2px solid #ddd; 
                border-radius: 8px;
                background: white; 
                position: relative; 
                min-height: 400px;
            `;
            
            // Create canvas
            const canvas = document.createElement('canvas');
            canvas.width = 800;
            canvas.height = 400;
            canvas.style.cssText = `
                width: 100%; 
                height: 100%; 
                display: block;
            `;
            chartContainer.appendChild(canvas);
            chartArea.appendChild(chartContainer);
            
            // Table area (30%)
            const tableArea = document.createElement('div');
            tableArea.style.cssText = `
                width: 30%; 
                display: flex; 
                flex-direction: column;
            `;
            
            const tableTitle = document.createElement('h3');
            tableTitle.textContent = "Recent Values";
            tableTitle.style.cssText = `
                margin: 0 0 15px 0; 
                text-align: center; 
                color: #333;
            `;
            tableArea.appendChild(tableTitle);
            
            const tableContainer = document.createElement('div');
            tableContainer.style.cssText = `
                flex: 1; 
                border: 2px solid #ddd; 
                border-radius: 8px;
                background: #f8f9fa; 
                overflow: auto;
            `;
            
            const table = this.createDataTable(data, normalRange);
            tableContainer.appendChild(table);
            tableArea.appendChild(tableContainer);
            
            content.appendChild(chartArea);
            content.appendChild(tableArea);
            popup.appendChild(content);
            
            overlay.appendChild(popup);
            document.body.appendChild(overlay);
            
            console.log("Popup structure created, about to draw chart");
            
            // Draw chart with improved time axis
            try {
                this.drawImprovedChart(canvas, data, normalRange, sparkParam);
                console.log("Chart drawing completed successfully");
            } catch (error) {
                console.error("Error drawing chart:", error);
            }
            
            // Close handlers
            overlay.addEventListener('click', (e) => {
                if (e.target === overlay) {
                    console.log("Overlay clicked, closing popup");
                    overlay.remove();
                }
            });
            
            document.addEventListener('keydown', function escapeHandler(e) {
                if (e.key === 'Escape') {
                    console.log("Escape pressed, closing popup");
                    overlay.remove();
                    document.removeEventListener('keydown', escapeHandler);
                }
            });
            
            console.log("Popup created and displayed");
        },
        
        // Draw chart with evenly spaced time labels
        drawImprovedChart: function(canvas, data, normalRange, paramName) {
            const ctx = canvas.getContext('2d');
            const width = canvas.width;
            const height = canvas.height;
            const padding = 80;
            const plotWidth = width - padding * 2;
            const plotHeight = height - padding * 2;
            
            // Clear canvas
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, width, height);
            
            if (!data || data.length === 0) {
                ctx.fillStyle = '#666';
                ctx.font = '20px Arial';
                ctx.textAlign = 'center';
                ctx.fillText('No Data Available', width/2, height/2);
                return;
            }
            
            // Calculate value range
            const values = data.map(d => parseFloat(d.value));
            const dataMin = Math.min(...values);
            const dataMax = Math.max(...values);
            const dataRange = dataMax - dataMin || 1;
            const paddedMin = dataMin - dataRange * 0.1;
            const paddedMax = dataMax + dataRange * 0.1;
            const valRange = paddedMax - paddedMin;
            
            // Calculate time positions
            const timestamps = data.map(d => new Date(d.timestamp).getTime());
            const minTime = Math.min(...timestamps);
            const maxTime = Math.max(...timestamps);
            const timeRange = maxTime - minTime || 1;
            
            // Generate evenly spaced time labels (max 8)
            const timeLabels = this.generateEvenTimeLabels(minTime, maxTime, 8);
            
            // Draw normal range background
            if (normalRange && normalRange.low != null && normalRange.high != null) {
                const normalLow = Math.max(normalRange.low, paddedMin);
                const normalHigh = Math.min(normalRange.high, paddedMax);
                
                if (normalHigh > normalLow) {
                    const y1 = padding + plotHeight - ((normalLow - paddedMin) / valRange) * plotHeight;
                    const y2 = padding + plotHeight - ((normalHigh - paddedMin) / valRange) * plotHeight;
                    
                    ctx.fillStyle = 'rgba(40, 167, 69, 0.2)';
                    ctx.fillRect(padding, y2, plotWidth, y1 - y2);
                    
                    ctx.strokeStyle = 'rgba(40, 167, 69, 0.6)';
                    ctx.lineWidth = 2;
                    ctx.strokeRect(padding, y2, plotWidth, y1 - y2);
                    
                    // Normal range label
                    ctx.fillStyle = '#28a745';
                    ctx.font = '14px Arial';
                    ctx.textAlign = 'left';
                    ctx.fillText(`Normal: ${normalRange.low}-${normalRange.high}`, padding + 10, y2 - 8);
                }
            }
            
            // Draw grid lines and labels
            ctx.strokeStyle = '#e0e0e0';
            ctx.lineWidth = 1;
            
            // Vertical grid lines with evenly distributed date labels
            timeLabels.forEach(timeLabel => {
                // Use the pre-calculated even position (0 to 1)
                const x = padding + timeLabel.position * plotWidth;
                
                // Grid line
                ctx.strokeStyle = '#e0e0e0';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(x, padding);
                ctx.lineTo(x, padding + plotHeight);
                ctx.stroke();
                
                // Date labels (ONLY date, NO time)
                const date = new Date(timeLabel.timestamp);
                const dateStr = date.toLocaleDateString('en-GB', {
                    day: '2-digit', 
                    month: '2-digit'
                });
                
                ctx.fillStyle = '#666';
                ctx.font = '12px Arial';
                ctx.textAlign = 'center';
                ctx.fillText(dateStr, x, padding + plotHeight + 25);
            });
            
            // Horizontal grid lines (simplified)
            const yTicks = 6;
            for (let i = 0; i <= yTicks; i++) {
                const y = padding + (i / yTicks) * plotHeight;
                const value = paddedMax - (i / yTicks) * valRange;
                
                ctx.strokeStyle = '#e0e0e0';
                ctx.beginPath();
                ctx.moveTo(padding, y);
                ctx.lineTo(padding + plotWidth, y);
                ctx.stroke();
                
                // Y-axis labels
                ctx.fillStyle = '#333';
                ctx.font = '12px Arial';
                ctx.textAlign = 'right';
                ctx.fillText(value.toFixed(1), padding - 10, y + 4);
            }
            
            // Draw axes
            ctx.strokeStyle = '#333';
            ctx.lineWidth = 2;
            ctx.beginPath();
            ctx.moveTo(padding, padding);
            ctx.lineTo(padding, padding + plotHeight);
            ctx.lineTo(padding + plotWidth, padding + plotHeight);
            ctx.stroke();
            
            // Draw data line
            ctx.strokeStyle = '#007bff';
            ctx.lineWidth = 3;
            ctx.beginPath();
            
            for (let i = 0; i < data.length; i++) {
                const timeOffset = timestamps[i] - minTime;
                const x = padding + (timeOffset / timeRange) * plotWidth;
                const y = padding + plotHeight - ((values[i] - paddedMin) / valRange) * plotHeight;
                
                if (i === 0) {
                    ctx.moveTo(x, y);
                } else {
                    ctx.lineTo(x, y);
                }
            }
            ctx.stroke();
            
            // Draw data points
            for (let i = 0; i < data.length; i++) {
                const timeOffset = timestamps[i] - minTime;
                const x = padding + (timeOffset / timeRange) * plotWidth;
                const y = padding + plotHeight - ((values[i] - paddedMin) / valRange) * plotHeight;
                
                // Color based on normal range
                let color = '#007bff';
                if (normalRange && normalRange.low != null && normalRange.high != null) {
                    if (values[i] < normalRange.low) {
                        color = '#ffc107';
                    } else if (values[i] > normalRange.high) {
                        color = '#dc3545';
                    } else {
                        color = '#28a745';
                    }
                }
                
                ctx.fillStyle = color;
                ctx.beginPath();
                ctx.arc(x, y, 6, 0, 2 * Math.PI);
                ctx.fill();
                
                ctx.strokeStyle = 'white';
                ctx.lineWidth = 2;
                ctx.stroke();
            }
            
            // Axis labels
            ctx.fillStyle = '#333';
            ctx.font = '16px Arial';
            ctx.textAlign = 'center';
            
            // Y-axis label
            ctx.save();
            ctx.translate(30, padding + plotHeight / 2);
            ctx.rotate(-Math.PI / 2);
            ctx.fillText(paramName.toUpperCase(), 0, 0);
            ctx.restore();
            
            // X-axis label
            ctx.fillText('Date (Intelligent Intervals)', padding + plotWidth / 2, padding + plotHeight + 50);
        },
        
        // Generate evenly distributed date labels
        generateEvenTimeLabels: function(minTime, maxTime, maxLabels) {
            const timeLabels = [];
            
            // Convert to dates and get the date range in days
            const startDate = new Date(minTime);
            const endDate = new Date(maxTime);
            const totalDays = Math.ceil((maxTime - minTime) / (24 * 60 * 60 * 1000));
            
            console.log(`Date range: ${totalDays} days from ${startDate.toDateString()} to ${endDate.toDateString()}`);
            
            // Determine intelligent interval based on total days
            let intervalDays;
            let maxActualLabels;
            
            if (totalDays <= 7) {
                intervalDays = 1; // Daily
                maxActualLabels = Math.min(totalDays + 1, 8);
            } else if (totalDays <= 21) {
                intervalDays = Math.ceil(totalDays / 7); // Every 2-3 days
                maxActualLabels = 8;
            } else if (totalDays <= 60) {
                intervalDays = Math.ceil(totalDays / 6); // Every 5-10 days
                maxActualLabels = 7;
            } else {
                intervalDays = Math.ceil(totalDays / 5); // Every 12+ days
                maxActualLabels = 6;
            }
            
            console.log(`Using interval: ${intervalDays} days, max labels: ${maxActualLabels}`);
            
            // Create dates at intervals, but position them evenly along x-axis
            const startDateMidnight = new Date(startDate);
            startDateMidnight.setHours(0, 0, 0, 0);
            
            // Collect the dates we want to show
            const datesToShow = [];
            let currentDate = new Date(startDateMidnight);
            
            // Always include start date
            datesToShow.push(new Date(currentDate));
            
            // Add intermediate dates at calculated intervals
            for (let i = 1; i < maxActualLabels - 1; i++) {
                currentDate.setDate(currentDate.getDate() + intervalDays);
                datesToShow.push(new Date(currentDate));
            }
            
            // Always include end date (next day midnight)
            const endDateMidnight = new Date(endDate);
            endDateMidnight.setHours(0, 0, 0, 0);
            endDateMidnight.setDate(endDateMidnight.getDate() + 1);
            datesToShow.push(endDateMidnight);
            
            // Now distribute these dates evenly along the x-axis
            for (let i = 0; i < datesToShow.length; i++) {
                const position = i / (datesToShow.length - 1); // Evenly spaced 0 to 1
                timeLabels.push({
                    timestamp: datesToShow[i].getTime(),
                    position: position
                });
            }
            
            console.log(`Generated ${timeLabels.length} evenly distributed labels:`, 
                timeLabels.map(t => new Date(t.timestamp).toLocaleDateString('en-GB')));
            
            return timeLabels;
        },
        
        // Create data table for the popup
        createDataTable: function(data, normalRange) {
            console.log("Creating data table with", data ? data.length : 0, "rows");
            
            const table = document.createElement('table');
            table.style.cssText = `
                width: 100%; 
                border-collapse: collapse; 
                font-size: 12px; 
                background: white;
            `;
            
            // Header
            const header = document.createElement('tr');
            header.style.backgroundColor = '#007bff';
            header.style.color = 'white';
            
            ['Date & Time', 'Value', 'Status'].forEach(text => {
                const th = document.createElement('th');
                th.textContent = text;
                th.style.cssText = `
                    border: 1px solid #ddd; 
                    padding: 8px 6px; 
                    text-align: left; 
                    font-weight: bold;
                `;
                header.appendChild(th);
            });
            table.appendChild(header);
            
            if (!data || data.length === 0) {
                const noDataRow = document.createElement('tr');
                const noDataCell = document.createElement('td');
                noDataCell.colSpan = 3;
                noDataCell.textContent = 'No data available';
                noDataCell.style.cssText = `
                    text-align: center; 
                    padding: 20px; 
                    color: #666;
                `;
                noDataRow.appendChild(noDataCell);
                table.appendChild(noDataRow);
                return table;
            }
            
            // Data rows (newest first)
            for (let i = data.length - 1; i >= 0; i--) {
                const row = document.createElement('tr');
                row.style.backgroundColor = (data.length - i) % 2 === 0 ? '#ffffff' : '#f8f9fa';
                
                // Date cell
                const dateCell = document.createElement('td');
                const date = new Date(data[i].timestamp);
                dateCell.innerHTML = `
                    <div style="line-height: 1.3;">
                        <div style="font-weight: bold; font-size: 11px;">${date.toLocaleDateString('en-GB')}</div>
                        <div style="font-size: 10px; color: #666;">${date.toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit'})}</div>
                    </div>
                `;
                dateCell.style.cssText = `border: 1px solid #ddd; padding: 6px;`;
                
                // Value cell
                const valueCell = document.createElement('td');
                const value = data[i].value;
                valueCell.textContent = value;
                valueCell.style.cssText = `
                    border: 1px solid #ddd; 
                    padding: 6px; 
                    text-align: center;
                    font-weight: bold;
                `;
                
                // Status cell
                const statusCell = document.createElement('td');
                statusCell.style.cssText = `
                    border: 1px solid #ddd; 
                    padding: 6px; 
                    text-align: center;
                    font-weight: bold;
                    font-size: 11px;
                `;
                
                // Color coding based on normal range
                let status = 'Normal';
                let bgColor = '#d4edda';
                let textColor = '#155724';
                
                if (normalRange && normalRange.low != null && normalRange.high != null) {
                    if (value < normalRange.low) {
                        status = 'Below';
                        bgColor = '#fff3cd';
                        textColor = '#856404';
                    } else if (value > normalRange.high) {
                        status = 'Above';
                        bgColor = '#f8d7da';
                        textColor = '#721c24';
                    }
                }
                
                statusCell.textContent = status;
                statusCell.style.backgroundColor = bgColor;
                statusCell.style.color = textColor;
                
                row.appendChild(dateCell);
                row.appendChild(valueCell);
                row.appendChild(statusCell);
                table.appendChild(row);
            }
            
            return table;
        },
        
        // Public method to manually reinitialize
        reinitialize: function() {
            console.log("Manually reinitializing sparklines");
            this.initialized = false;
            this.init();
        }
    };
    
    // Auto-initialize
    SimpleInlineSparklines.init();
    
    // Make globally available for debugging
    window.SimpleInlineSparklines = SimpleInlineSparklines;
    
    console.log("Simple inline sparklines loaded and initialized");
    
})();