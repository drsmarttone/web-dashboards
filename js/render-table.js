
    // Minimal initialization script
    function initializeDashboard() {
        console.log("Initializing dashboard from render_table.php");
        
        // Initialize row height calculation for full-screen display
        calculateAndApplyRowHeights();
        
        // Add resize listener
        window.addEventListener("resize", handleResize);
        
        // Recalculate after other systems load
        setTimeout(calculateAndApplyRowHeights, 1000);
        
        // Initialize refresh system if available
        if (window.DashboardRefresh) {
            const refreshSystem = new window.DashboardRefresh();
            refreshSystem.init();
        }
    }
    
    // Row height calculator
    function calculateAndApplyRowHeights() {
        console.log("Calculating row heights for full screen display");
        
        const banner = document.querySelector(".banner");
        const tableContainer = document.querySelector(".table-container");
        const table = document.querySelector("table");
        const thead = document.querySelector("thead");
        const tbody = document.querySelector("tbody");
        
        if (!banner || !tableContainer || !table || !thead || !tbody) {
            console.error("Required elements not found for height calculation");
            return;
        }
        
        const viewportHeight = window.innerHeight;
        const bannerHeight = banner.offsetHeight;
        const availableHeight = viewportHeight - bannerHeight - 2;
        
        tableContainer.style.height = availableHeight + "px";
        
        const headerHeight = thead.offsetHeight;
        const tbodyAvailableHeight = availableHeight - headerHeight;
        const dataRows = tbody.querySelectorAll("tr");
        const rowCount = dataRows.length;
        
        if (rowCount === 0) {
            console.log("No data rows to resize");
            return;
        }
        
        const rowHeight = Math.floor(tbodyAvailableHeight / rowCount);
        
        dataRows.forEach((row) => {
            row.style.height = rowHeight + "px";
            
            const cells = row.querySelectorAll("td");
            cells.forEach(cell => {
                cell.style.height = rowHeight + "px";
                cell.style.maxHeight = rowHeight + "px";
                cell.style.minHeight = rowHeight + "px";
            });
        });
        
        console.log("Applied " + rowHeight + "px height to " + rowCount + " rows");
    }
    
    function handleResize() {
        console.log("Window resized, recalculating row heights");
        setTimeout(calculateAndApplyRowHeights, 100);
    }
    
    // Global utility functions
    function showClickInfo(element, event) {
        const clickInfo = element.getAttribute("data-clickinfo");
        if (!clickInfo) return;
        
        if (event) event.stopPropagation();
        
        let mouseX, mouseY;
        if (event && event.clientX !== undefined) {
            mouseX = event.clientX;
            mouseY = event.clientY;
        } else if (event && event.pageX !== undefined) {
            mouseX = event.pageX;
            mouseY = event.pageY;
        } else {
            const rect = element.getBoundingClientRect();
            mouseX = rect.left + rect.width / 2;
            mouseY = rect.top + rect.height / 2;
        }
        
        const existingPopup = document.getElementById("clickinfo-popup");
        if (existingPopup) existingPopup.remove();
        
        const popup = document.createElement("div");
        popup.id = "clickinfo-popup";
        popup.className = "clickinfo-popup";
        
        const content = document.createElement("div");
        content.className = "clickinfo-content";
        content.textContent = clickInfo;
        
        const closeBtn = document.createElement("button");
        closeBtn.className = "clickinfo-close";
        closeBtn.innerHTML = "&times;";
        closeBtn.onclick = function(e) {
            e.stopPropagation();
            popup.remove();
        };
        
        popup.appendChild(closeBtn);
        popup.appendChild(content);
        document.body.appendChild(popup);
        
        popup.style.position = "fixed";
        popup.style.display = "block";
        popup.style.left = (mouseX + 15) + "px";
        popup.style.top = (mouseY + 15) + "px";
        
        const popupRect = popup.getBoundingClientRect();
        let finalLeft = mouseX + 15;
        let finalTop = mouseY + 15;
        
        if (finalLeft + popupRect.width > window.innerWidth) {
            finalLeft = mouseX - popupRect.width - 15;
        }
        if (finalTop + popupRect.height > window.innerHeight) {
            finalTop = mouseY - popupRect.height - 15;
        }
        
        finalLeft = Math.max(10, finalLeft);
        finalTop = Math.max(10, finalTop);
        
        popup.style.left = finalLeft + "px";
        popup.style.top = finalTop + "px";
        
        setTimeout(() => {
            document.addEventListener("click", function closeOnOutsideClick(event) {
                if (!popup.contains(event.target)) {
                    popup.remove();
                    document.removeEventListener("click", closeOnOutsideClick);
                }
            });
        }, 100);
    }
    
    function toggleAnonymousText(element) {
        const isAnon = element.getAttribute("data-anon");
        const originalText = element.getAttribute("data-anon-text");
        
        if (!isAnon || !originalText) return;
        
        const isCurrentlyHidden = element.classList.contains("anon-hidden");
        
        if (isCurrentlyHidden) {
            let displayText = originalText;
            if (displayText.includes("\\\\n")) {
                displayText = displayText.replace(/\\\\n/g, "<br>");
                element.innerHTML = displayText;
            } else {
                element.textContent = displayText;
            }
            
            element.classList.remove("anon-hidden");
            element.classList.add("anon-revealed");
            element.style.backgroundColor = "#fff3cd";
            element.style.color = "#856404";
            element.style.fontWeight = "normal";
        } else {
            const dotCount = Math.min(originalText.length, 10);
            element.textContent = "●".repeat(dotCount);
            element.classList.remove("anon-revealed");
            element.classList.add("anon-hidden");
            element.style.backgroundColor = "#d3d3d3";
            element.style.color = "#666";
            element.style.fontWeight = "bold";
        }
    }

        // Initialize when DOM is ready
    document.addEventListener("DOMContentLoaded", function() {
        console.log("DOM loaded, initializing dashboard from render_table.php");
        initializeDashboard();
    });
    
    // Also initialize immediately if DOM is already ready
    if (document.readyState !== "loading") {
        initializeDashboard();
    }
    
    // Keyboard shortcuts
    document.addEventListener("keydown", function(event) {
        if ((event.ctrlKey && event.key === "r") || event.key === "F5") {
            event.preventDefault();
            if (window.DashboardRefresh) {
                const refreshSystem = new window.DashboardRefresh();
                refreshSystem.manualRefresh();
            }
        }
    });