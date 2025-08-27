function setupAutoRefresh(seconds, countdownElementId) {
    let remaining = seconds;
    const countdown = document.getElementById(countdownElementId);

    const interval = setInterval(() => {
        // Skip auto-refresh if modal is open
        const isModalOpen = document.getElementById("dashboardSelector").style.display === "block";
        const isErrorOpen = (document.getElementById("debugErrorContainer")?.style.display === "block") || false;

        if (countdown) {
            countdown.textContent = (isModalOpen || isErrorOpen)
                ? 'Paused'
                : "Refresh in " + remaining + "s ";
        }

        if (isModalOpen || isErrorOpen) {
            countdown.textContent = 'Paused'
            return;
        }

        remaining--;

        if (remaining <= 0) {
            clearInterval(interval);
            location.reload();
        }
    }, 1000);
}