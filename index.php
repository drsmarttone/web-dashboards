<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Loading Dashboard...</title>
    <link rel="stylesheet" href="css/spinner.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea, #764ba2);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            color: white;
        }
    </style>
</head>

    <div id="spinner-container"></div>

    <script src="js/spinner.js"></script>
    <script>
        // Inject the spinner with a custom message
        showSpinner('#spinner-container', 'Real-time Clinical Monitoring System');

        // Simulate loading another page
        setTimeout(() => {
            window.location.href = 'psd.php';
        }, 1000);
    </script>

</body>
</html>