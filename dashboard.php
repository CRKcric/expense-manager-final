<?php
session_start();

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .welcome {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .welcome h2 {
            margin: 0 0 10px 0;
            font-size: 1.8rem;
        }
        
        .welcome p {
            margin: 0;
            opacity: 0.9;
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .dashboard-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.2s, box-shadow 0.2s;
            text-align: center;
        }

        .dashboard-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }

        .dashboard-card .icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
            display: block;
        }

        .dashboard-card h3 {
            margin: 0 0 10px 0;
            color: #333;
        }

        .dashboard-card p {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 15px;
        }

        .dashboard-card .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #4CAF50;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: 500;
            transition: background-color 0.2s;
            border: none;
            cursor: pointer;
            font-size: 0.9rem;
        }

        .dashboard-card .btn:hover {
            background: #45a049;
        }

        .dashboard-card.admin .btn {
            background: #1976d2;
        }

        .dashboard-card.admin .btn:hover {
            background: #1565c0;
        }

        .dashboard-card.profile .btn {
            background: #388e3c;
        }

        .dashboard-card.profile .btn:hover {
            background: #2e7d32;
        }

        .dashboard-card.danger .btn {
            background: #d32f2f;
        }

        .dashboard-card.danger .btn:hover {
            background: #c62828;
        }

        .stats-section {
            margin-top: 40px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .stat-card .number {
            font-size: 2rem;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
        }

        .stat-card .label {
            color: #666;
            font-size: 0.9rem;
        }

        @media (max-width: 768px) {
            .dashboard-container {
                padding: 15px;
            }
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .welcome {
                padding: 20px;
            }
            
            .welcome h2 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <h1>Dashboard</h1>
        
        <div class="welcome">
            <h2>Welcome back, <?php echo htmlspecialchars($_SESSION['username']); ?>! 👋</h2>
            <p>Manage your finances with ease using the Expense Manager.</p>
        </div>

        <div class="dashboard-grid">
            <div class="dashboard-card">
                <span class="icon">➕</span>
                <h3>Add Transaction</h3>
                <p>Record new income or expense transactions</p>
                <a href="add_transaction.php" class="btn">Add Transaction</a>
            </div>

            <div class="dashboard-card">
                <span class="icon">📊</span>
                <h3>View Transactions</h3>
                <p>View and analyze your transaction history</p>
                <a href="view_transaction.php" class="btn">View Transactions</a>
            </div>

            <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
            <div class="dashboard-card admin">
                <span class="icon">🛠️</span>
                <h3>Admin Panel</h3>
                <p>Access administrative functions and settings</p>
                <a href="admin_panel.php" class="btn">Admin Panel</a>
            </div>
            
            <?php endif; ?>

            <div class="dashboard-card profile">
                <span class="icon">👤</span>
                <h3>My Profile</h3>
                <p>Update your account information and settings</p>
                <a href="profile.php" class="btn">View Profile</a>
            </div>

            <div class="dashboard-card danger">
                <span class="icon">🚪</span>
                <h3>Logout</h3>
                <p>Securely logout from your account</p>
                <a href="logout.php" class="btn" onclick="return confirm('Are you sure you want to logout?')">Logout</a>
            </div>
        </div>

        <div class="stats-section">
            <h2>Quick Stats</h2>
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="number" id="totalTransactions">--</div>
                    <div class="label">Total Transactions</div>
                </div>
                <div class="stat-card">
                    <div class="number" id="currentBalance">--</div>
                    <div class="label">Current Balance</div>
                </div>
                <div class="stat-card">
                    <div class="number" id="thisMonthIncome">--</div>
                    <div class="label">This Month Income</div>
                </div>
                <div class="stat-card">
                    <div class="number" id="thisMonthExpense">--</div>
                    <div class="label">This Month Expense</div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Load quick stats (you can implement AJAX calls to fetch real data)
        document.addEventListener('DOMContentLoaded', function() {
            // Example of how you could load stats via AJAX
            // fetchStats();
            
            // For now, show placeholder text
            setTimeout(function() {
                document.getElementById('totalTransactions').textContent = 'Loading...';
                document.getElementById('currentBalance').textContent = 'Loading...';
                document.getElementById('thisMonthIncome').textContent = 'Loading...';
                document.getElementById('thisMonthExpense').textContent = 'Loading...';
                
                // Admin-specific stats
                <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                if (document.getElementById('totalUsers')) {
                    document.getElementById('totalUsers').textContent = 'Loading...';
                    document.getElementById('activeUsers').textContent = 'Loading...';
                    document.getElementById('systemHealth').textContent = 'Loading...';
                    document.getElementById('todayTransactions').textContent = 'Loading...';
                    document.getElementById('onlineUsers').textContent = 'Loading...';
                    document.getElementById('newUsers').textContent = 'Loading...';
                    document.getElementById('failedLogins').textContent = 'Loading...';
                }
                <?php endif; ?>
            }, 500);
        });

        // Admin quick action functions
        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        function sendSystemMessage() {
            const message = prompt('Enter system message to broadcast to all users:');
            if (message) {
                // Implement AJAX call to send system message
                alert('System message sent: ' + message);
                // You would implement: sendMessageToAPI(message);
            }
        }

        function runBackup() {
            if (confirm('Are you sure you want to run a backup now? This may take a few minutes.')) {
                alert('Backup started. You will be notified when complete.');
                // Implement AJAX call to trigger backup
                // You would implement: triggerBackup();
            }
        }

        function clearCache() {
            if (confirm('Clear system cache? This will temporarily slow down the application.')) {
                alert('Cache cleared successfully.');
                // Implement AJAX call to clear cache
                // You would implement: clearSystemCache();
            }
        }

        function exportData() {
            const format = prompt('Export format (csv/excel/pdf):', 'csv');
            if (format) {
                alert('Data export started. Download will begin shortly.');
                // Implement data export
                // You would implement: exportSystemData(format);
            }
        }
        <?php endif; ?>

        // Uncomment and implement this function to fetch real stats
        /*
        function fetchStats() {
            fetch('get_stats.php')
                .then(response => response.json())
                .then(data => {
                    document.getElementById('totalTransactions').textContent = data.total_transactions || '0';
                    document.getElementById('currentBalance').textContent = '₹' + (data.current_balance || '0');
                    document.getElementById('thisMonthIncome').textContent = '₹' + (data.month_income || '0');
                    document.getElementById('thisMonthExpense').textContent = '₹' + (data.month_expense || '0');
                    
                    // Admin stats
                    if (data.admin_stats) {
                        document.getElementById('totalUsers').textContent = data.admin_stats.total_users || '0';
                        document.getElementById('activeUsers').textContent = data.admin_stats.active_users || '0';
                        document.getElementById('systemHealth').textContent = data.admin_stats.system_health || 'Good';
                        document.getElementById('todayTransactions').textContent = data.admin_stats.today_transactions || '0';
                        document.getElementById('onlineUsers').textContent = data.admin_stats.online_users || '0';
                        document.getElementById('newUsers').textContent = data.admin_stats.new_users || '0';
                        document.getElementById('failedLogins').textContent = data.admin_stats.failed_logins || '0';
                    }
                })
                .catch(error => {
                    console.error('Error fetching stats:', error);
                });
        }
        */
    </script>
</body>
</html>