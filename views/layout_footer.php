

<script>
window.dashboardClient = <?= json_encode($client ?? $GLOBALS['client'] ?? null) ?>;

function updateTableTightMode() {
    document.querySelectorAll('.table-container table').forEach(table => {
        const container = table.closest('.table-container');
        if (!container) return;

        const containerWidth = container.clientWidth;
        const tableWidth = table.scrollWidth; // natural rendered width including overflow

        if (tableWidth > containerWidth) {
            table.classList.add('table-tight');
        } else {
            table.classList.remove('table-tight');
        }
    });
}

// Run on load and resize
window.addEventListener('load', updateTableTightMode);
window.addEventListener('resize', updateTableTightMode);

document.addEventListener('DOMContentLoaded', function () {
    const toggles = document.querySelectorAll('.toggle-debug-block');

    toggles.forEach(btn => {
        const label = btn.getAttribute('data-label') || btn.textContent.replace(/^▶|▼/, '').trim() || 'Error';
        btn.setAttribute('data-original-label', label); // store clean copy

        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-target');
            const targetEl = document.getElementById(targetId);
            const label = btn.getAttribute('data-original-label') || 'Error';

            const isVisible = targetEl.style.display === 'block';

            targetEl.style.display = isVisible ? 'none' : 'block';
            btn.innerHTML = `${isVisible ? '▶' : '▼'} ${label}`;
        });
    });

    const allToggle = document.getElementById('toggleAllDebugErrors');
    if (allToggle) {
        allToggle.addEventListener('click', function () {
            const container = document.getElementById('debugErrorContainer');
            const isHidden = container.style.display === 'none';
            container.style.display = isHidden ? 'block' : 'none';
            allToggle.textContent = allToggle.textContent.replace(isHidden ? 'Show' : 'Hide', isHidden ? 'Hide' : 'Show');
        });
    }
});
</script>
</body>
</html>
