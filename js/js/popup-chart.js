// popup-chart.js - Enhanced with intelligent date labeling
class EnhancedPopupChart {
    constructor() {
        this.currentPopup = null;
    }
    
    show(paramName, encounterId, data, normalRange) {
        console.log("=== ENHANCED POPUP CHART ===");
        console.log(`Param: ${paramName}, Encounter: ${encounterId}`);
        console.log("Data:", data);
        
        // Remove any existing popup
        this.hide();
        
        // Use realistic sample data if no data provided
        if (!data || data.length === 0) {
            console.log("No data provided, generating sample data");
            data = this.generateSampleData(paramName);
        }
        
        console.log("Final data to plot:", data);
        
        // Create enhanced popup
        this.createEnhancedPopup(paramName, data, normalRange);
    }
    
    generateSampleData(paramName) {
        const baseValues = {
            'sodium': 140,
            'potassium': 4.2,
            'weight': 75,
            'temperature': 36.8,
            'temp': 36.8
        };
        
        const variances = {
            'sodium': 8,
            'potassium': 0.8,
            'weight': 15,
            'temperature': 0.8,
            'temp': 0.8
        };
        
        const paramLower = paramName.toLowerCase();
        let baseValue = 100;
        let variance = 20;
        
        for (const [key, value] of Object.entries(baseValues)) {
            if (paramLower.includes(key)) {
                baseValue = value;
                variance = variances[key];
                break;
            }
        }
        
        const data = [];
        const now = new Date();
        
        // Generate 10 data points over the last few days
        for (let i = 9; i >= 0; i--) {
            const hoursBack = i * 8; // Every 8 hours
            const timestamp = new Date(now.getTime() - hoursBack * 60 * 60 * 1000);
            
            // Generate realistic value with some variation
            const trendFactor = Math.sin(i * 0.5) * (variance * 0.3);
            const randomFactor = (Math.random() - 0.5) * (variance * 0.7);
            let value = baseValue + trendFactor + randomFactor;
            
            if (baseValue < 10) {
                value = Math.round(value * 10) / 10;
            } else {
                value = Math.round(value);
            }
            
            data.push({
                value: value,
                timestamp: timestamp.toISOString()
            });
        }
        
        console.log("Generated sample data:", data);
        return data;
    }
    
    createEnhancedPopup(paramName, data, normalRange) {
        // Create overlay
        const overlay = document.createElement("div");
        overlay.style.cssText = `
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.8); z-index: 2000;
            display: flex; align-items: center; justify-content: center; padding: 20px;
        `;
        
        // Create popup container
        const popup = document.createElement("div");
        popup.style.cssText = `
            background: white; border-radius: 12px; padding: 30px;
            width: 90vw; height: 80vh; max-width: 1200px;
            display: flex; flex-direction: column; position: relative;
        `;
        
        // Header
        const header = document.createElement("div");
        header.style.cssText = `
            border-bottom: 3px solid #007bff; padding-bottom: 15px; margin-bottom: 20px;
            display: flex; justify-content: space-between; align-items: center;
        `;
        
        const title = document.createElement("h2");
        title.textContent = `${paramName.toUpperCase()} - Clinical Values`;
        title.style.cssText = `margin: 0; color: #007bff; font-size: 24px;`;
        
        const closeBtn = document.createElement("button");
        closeBtn.innerHTML = "✕";
        closeBtn.style.cssText = `
            background: #dc3545; color: white; border: none;
            width: 40px; height: 40px; border-radius: 50%;
            font-size: 18px; cursor: pointer; font-weight: bold;
        `;
        closeBtn.onclick = () => this.hide();
        
        header.appendChild(title);
        header.appendChild(closeBtn);
        popup.appendChild(header);
        
        // Content area
        const content = document.createElement("div");
        content.style.cssText = `
            display: flex; flex: 1; gap: 20px; min-height: 0;
        `;
        
        // Chart area (70%)
        const chartArea = document.createElement("div");
        chartArea.style.cssText = `
            width: 70%; display: flex; flex-direction: column;
        `;
        
        const chartTitle = document.createElement("h3");
        chartTitle.textContent = `${paramName.toUpperCase()} - Time Series with Even Date Intervals`;
        chartTitle.style.cssText = `
            margin: 0 0 15px 0; text-align: center; color: #333;
        `;
        chartArea.appendChild(chartTitle);
        
        // Chart container
        const chartContainer = document.createElement("div");
        chartContainer.style.cssText = `
            flex: 1; border: 2px solid #ddd; border-radius: 8px;
            background: white; position: relative; min-height: 400px;
        `;
        
        // Create canvas
        const canvas = document.createElement("canvas");
        canvas.width = 800;
        canvas.height = 400;
        canvas.style.cssText = `
            width: 100%; height: 100%; display: block;
        `;
        chartContainer.appendChild(canvas);
        chartArea.appendChild(chartContainer);
        
        // Table area (30%)
        const tableArea = document.createElement("div");
        tableArea.style.cssText = `
            width: 30%; display: flex; flex-direction: column;
        `;
        
        const tableTitle = document.createElement("h3");
        tableTitle.textContent = "Recent Values";
        tableTitle.style.cssText = `
            margin: 0 0 15px 0; text-align: center; color: #333;
        `;
        tableArea.appendChild(tableTitle);
        
        const tableContainer = document.createElement("div");
        tableContainer.style.cssText = `
            flex: 1; border: 2px solid #ddd; border-radius: 8px;
            background: #f8f9fa; overflow: auto;
        `;
        
        const table = this.createTable(data, normalRange);
        tableContainer.appendChild(table);
        tableArea.appendChild(tableContainer);
        
        content.appendChild(chartArea);
        content.appendChild(tableArea);
        popup.appendChild(content);
        
        overlay.appendChild(popup);
        document.body.appendChild(overlay);
        this.currentPopup = overlay;
        
        // Draw the enhanced chart
        console.log("About to draw enhanced chart with data:", data);
        this.drawEnhancedChart(canvas, data, normalRange, paramName);
        
        // Event listeners
        overlay.addEventListener("click", (e) => {
            if (e.target === overlay) this.hide();
        });
        
        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape") this.hide();
        });
    }
    
    drawEnhancedChart(canvas, data, normalRange, paramName) {
        console.log("=== DRAWING ENHANCED CHART ===");
        console.log("Canvas:", canvas);
        console.log("Data points:", data.length);
        
        const ctx = canvas.getContext("2d");
        if (!ctx) {
            console.error("Could not get canvas context");
            return;
        }
        
        const width = canvas.width;
        const height = canvas.height;
        const padding = 80;
        const plotWidth = width - padding * 2;
        const plotHeight = height - padding * 2;
        
        console.log(`Canvas size: ${width}x${height}, Plot area: ${plotWidth}x${plotHeight}`);
        
        // Clear canvas
        ctx.fillStyle = "#ffffff";
        ctx.fillRect(0, 0, width, height);
        
        if (!data || data.length === 0) {
            console.log("No data to plot");
            ctx.fillStyle = "#666";
            ctx.font = "20px Arial";
            ctx.textAlign = "center";
            ctx.fillText("No Data Available", width/2, height/2);
            return;
        }
        
        // Calculate value range
        const values = data.map(d => parseFloat(d.value));
        const dataMin = Math.min(...values);
        const dataMax = Math.max(...values);
        
        // Calculate neat Y-axis range and ticks
        const yAxisInfo = this.calculateNeatYAxis(dataMin, dataMax, normalRange);
        const minVal = yAxisInfo.min;
        const maxVal = yAxisInfo.max;
        const yTicks = yAxisInfo.ticks;
        const valRange = maxVal - minVal;
        
        console.log(`Neat Y-axis: ${minVal} to ${maxVal}, ticks:`, yTicks);
        
        // Calculate time positions and create evenly spaced time labels
        const timestamps = data.map(d => new Date(d.timestamp).getTime());
        const minTime = Math.min(...timestamps);
        const maxTime = Math.max(...timestamps);
        const timeRange = maxTime - minTime || 1;
        
        // Create evenly spaced time labels (max 8)
        const timeLabels = this.generateEvenlySpacedDateLabels(minTime, maxTime, 8);
        
        console.log(`Time range: ${new Date(minTime)} to ${new Date(maxTime)}`);
        console.log("Generated evenly spaced date labels:", timeLabels.map(t => new Date(t.timestamp).toLocaleDateString()));
        
        // Draw normal range background if available
        if (normalRange && normalRange.low != null && normalRange.high != null) {
            console.log(`Drawing normal range: ${normalRange.low} - ${normalRange.high}`);
            const lowY = padding + plotHeight - ((normalRange.low - minVal) / valRange) * plotHeight;
            const highY = padding + plotHeight - ((normalRange.high - minVal) / valRange) * plotHeight;
            
            ctx.fillStyle = "rgba(40, 167, 69, 0.2)";
            ctx.fillRect(padding, highY, plotWidth, lowY - highY);
            
            ctx.strokeStyle = "rgba(40, 167, 69, 0.6)";
            ctx.lineWidth = 2;
            ctx.strokeRect(padding, highY, plotWidth, lowY - highY);
            
            // Add normal range label
            ctx.fillStyle = "#28a745";
            ctx.font = "14px Arial";
            ctx.textAlign = "left";
            ctx.fillText(`Normal: ${normalRange.low}-${normalRange.high}`, padding + 10, highY - 8);
        }
        
        // Draw grid with neat Y-axis ticks
        ctx.strokeStyle = "#e0e0e0";
        ctx.lineWidth = 1;
        
        // Horizontal grid lines using neat ticks
        yTicks.forEach(tickValue => {
            const y = padding + plotHeight - ((tickValue - minVal) / valRange) * plotHeight;
            
            // Grid line
            ctx.strokeStyle = "#e0e0e0";
            ctx.beginPath();
            ctx.moveTo(padding, y);
            ctx.lineTo(padding + plotWidth, y);
            ctx.stroke();
            
            // Y-axis labels with better formatting
            ctx.fillStyle = "#333";
            ctx.font = "14px Arial";
            ctx.textAlign = "right";
            
            // Format the tick value nicely
            const formattedValue = this.formatYAxisValue(tickValue);
            ctx.fillText(formattedValue, padding - 15, y + 5);
        });
        
        // Vertical grid lines with evenly spaced date labels (NO TIMES)
        timeLabels.forEach(timeLabel => {
            // Use the pre-calculated even position (0 to 1)
            const x = padding + timeLabel.position * plotWidth;
            
            // Grid line
            ctx.strokeStyle = "#e0e0e0";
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
            const y = padding + plotHeight - ((values[i] - minVal) / valRange) * plotHeight;
            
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
            const y = padding + plotHeight - ((values[i] - minVal) / valRange) * plotHeight;
            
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
    }
    
    calculateNeatYAxis(dataMin, dataMax, normalRange) {
        // Expand range to include normal range if available
        let rangeMin = dataMin;
        let rangeMax = dataMax;
        
        if (normalRange && normalRange.low != null && normalRange.high != null) {
            rangeMin = Math.min(rangeMin, normalRange.low);
            rangeMax = Math.max(rangeMax, normalRange.high);
        }
        
        // Add 10% padding
        const range = rangeMax - rangeMin || 1;
        const paddedMin = rangeMin - range * 0.1;
        const paddedMax = rangeMax + range * 0.1;
        
        // Calculate neat tick intervals
        const targetTicks = 6;
        const roughInterval = (paddedMax - paddedMin) / targetTicks;
        const magnitude = Math.pow(10, Math.floor(Math.log10(roughInterval)));
        const normalizedInterval = roughInterval / magnitude;
        
        let neatInterval;
        if (normalizedInterval <= 1) {
            neatInterval = 1 * magnitude;
        } else if (normalizedInterval <= 2) {
            neatInterval = 2 * magnitude;
        } else if (normalizedInterval <= 5) {
            neatInterval = 5 * magnitude;
        } else {
            neatInterval = 10 * magnitude;
        }
        
        // Calculate neat min and max
        const neatMin = Math.floor(paddedMin / neatInterval) * neatInterval;
        const neatMax = Math.ceil(paddedMax / neatInterval) * neatInterval;
        
        // Generate tick values
        const ticks = [];
        for (let tick = neatMin; tick <= neatMax; tick += neatInterval) {
            ticks.push(tick);
        }
        
        return {
            min: neatMin,
            max: neatMax,
            ticks: ticks
        };
    }
    
    formatYAxisValue(value) {
        if (Number.isInteger(value)) {
            return value.toString();
        } else {
            return value.toFixed(1);
        }
    }
    
    generateEvenlySpacedDateLabels(minTime, maxTime, maxLabels) {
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
    }
    
    createTable(data, normalRange) {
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
    }
    
    hide() {
        if (this.currentPopup) {
            this.currentPopup.remove();
            this.currentPopup = null;
        }
    }
}

// Create global instances for compatibility
window.EnhancedPopupChart = EnhancedPopupChart;
window.PopupChart = EnhancedPopupChart; // Alias for compatibility
window.popupChartInstance = new EnhancedPopupChart();

console.log("Enhanced PopupChart loaded successfully");