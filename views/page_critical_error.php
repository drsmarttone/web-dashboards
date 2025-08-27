<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Dashboard Unavailable</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
            margin: 0;
            background: #f5f5f5;
        }
        .error-box {
            text-align: center;
            background: white;
            padding: 40px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .error-icon { font-size: 4em; margin-bottom: 20px; }
        .retry-btn {
            background: #007bff;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            margin: 10px;
        }
    </style>
</head>
<body>
    <div class="error-box">
        <div class="error-icon">🚨</div>
        <h1>Dashboard Temporarily Unavailable</h1>
        <p>We are experiencing technical difficulties.</p>
        <p><strong>Error:</strong> <?php echo htmlspecialchars($error_message); ?></p>
        <p>
            <a href="psd.php" class="retry-btn">🔄 Retry</a>
            <a href="?debug=1" class="retry-btn" style="background: #6c757d;">🔍 Debug</a>
        </p>
    </div>
</body>
</html>