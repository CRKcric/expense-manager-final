<?php
session_start();
require 'db.php';

// Only allow admins
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

// Fetch comprehensive statistics
try {
    // User statistics
    $user_stmt = $pdo->query("SELECT COUNT(*) AS total_users FROM users");
    $total_users = $user_stmt->fetch(PDO::FETCH_ASSOC)['total_users'] ?? 0;
    
    $active_stmt = $pdo->query("SELECT COUNT(*) AS active_users FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $active_users = $active_stmt->fetch(PDO::FETCH_ASSOC)['active_users'] ?? 0;
    
    $admin_stmt = $pdo->query("SELECT COUNT(*) AS admin_count FROM users WHERE role = 'admin'");
    $admin_count = $admin_stmt->fetch(PDO::FETCH_ASSOC)['admin_count'] ?? 0;

    // Transaction statistics
    $trans_stmt = $pdo->query("SELECT COUNT(*) AS total_transactions FROM transactions");
    $total_transactions = $trans_stmt->fetch(PDO::FETCH_ASSOC)['total_transactions'] ?? 0;
    
    $today_stmt = $pdo->query("SELECT COUNT(*) AS today_transactions FROM transactions WHERE DATE(trans_date) = CURDATE()");
    $today_transactions = $today_stmt->fetch(PDO::FETCH_ASSOC)['today_transactions'] ?? 0;
    
    $month_stmt = $pdo->query("SELECT COUNT(*) AS month_transactions FROM transactions WHERE MONTH(trans_date) = MONTH(CURDATE()) AND YEAR(trans_date) = YEAR(CURDATE())");
    $month_transactions = $month_stmt->fetch(PDO::FETCH_ASSOC)['month_transactions'] ?? 0;

    // Financial statistics
    $financial_stmt = $pdo->query("
        SELECT 
            SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS total_income,
            SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS total_expense,
            SUM(CASE WHEN type='income' AND MONTH(trans_date) = MONTH(CURDATE()) AND YEAR(trans_date) = YEAR(CURDATE()) THEN amount ELSE 0 END) AS month_income,
            SUM(CASE WHEN type='expense' AND MONTH(trans_date) = MONTH(CURDATE()) AND YEAR(trans_date) = YEAR(CURDATE()) THEN amount ELSE 0 END) AS month_expense
        FROM transactions
    ");
    $financial_data = $financial_stmt->fetch(PDO::FETCH_ASSOC);
    $total_income = $financial_data['total_income'] ?? 0;
    $total_expense = $financial_data['total_expense'] ?? 0;
    $month_income = $financial_data['month_income'] ?? 0;
    $month_expense = $financial_data['month_expense'] ?? 0;
    $total_balance = $total_income - $total_expense;

    // Recent users
    $recent_users_stmt = $pdo->query("SELECT username, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 10");
    $recent_users = $recent_users_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Top users by transaction count
    $top_users_stmt = $pdo->query("
        SELECT u.username, u.email, COUNT(t.id) as transaction_count,
               SUM(CASE WHEN t.type='income' THEN t.amount ELSE 0 END) as total_income,
               SUM(CASE WHEN t.type='expense' THEN t.amount ELSE 0 END) as total_expense
        FROM users u 
        LEFT JOIN transactions t ON u.id = t.user_id 
        GROUP BY u.id 
        ORDER BY transaction_count DESC 
        LIMIT 10
    ");
    $top_users = $top_users_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Recent transactions across all users
    $recent_trans_stmt = $pdo->query("
        SELECT t.amount, t.description, t.type, t.trans_date, u.username 
        FROM transactions t 
        JOIN users u ON t.user_id = u.id 
        ORDER BY t.trans_date DESC, t.id DESC 
        LIMIT 15
    ");
    $recent_transactions = $recent_trans_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Admin panel query error: " . $e->getMessage());
    // Set default values on error
    $total_users = $active_users = $admin_count = 0;
    $total_transactions = $today_transactions = $month_transactions = 0;
    $total_income = $total_expense = $month_income = $month_expense = $total_balance = 0;
    $recent_users = $top_users = $recent_transactions = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .admin-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .admin-header {
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .admin-header h1 {
            margin: 0 0 10px 0;
            font-size: 2rem;
        }
        
        .admin-header .subtitle {
            margin: 0;
            opacity: 0.9;
            font-size: 1.1rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }

        .stat-card .icon {
            font-size: 2rem;
            margin-bottom: 10px;
            display: block;
        }

        .stat-card .number {
            font-size: 1.8rem;
            font-weight: bold;
            margin-bottom: 5px;
            color: #333;
        }

        .stat-card .label {
            color: #666;
            font-size: 0.9rem;
        }

        .stat-card.users { border-left: 4px solid #4CAF50; }
        .stat-card.transactions { border-left: 4px solid #2196F3; }
        .stat-card.financial { border-left: 4px solid #FF9800; }
        .stat-card.activity { border-left: 4px solid #9C27B0; }

        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        .section-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .section-header {
            background: #f8f9fa;
            padding: 20px;
            border-bottom: 1px solid #e9ecef;
        }

        .section-header h2 {
            margin: 0;
            color: #333;
            font-size: 1.3rem;
        }

        .section-content {
            padding: 20px;
            max-height: 400px;
            overflow-y: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table th,
        .data-table td {
            padding: 12px 8px;
            text-align: left;
            border-bottom: 1px solid #e9ecef;
            font-size: 0.9rem;
        }

        .data-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #495057;
            position: sticky;
            top: 0;
        }

        .data-table tbody tr:hover {
            background: #f8f9fa;
        }

        .role-badge {
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .role-admin {
            background: #ffebee;
            color: #c62828;
        }

        .role-user {
            background: #e8f5e8;
            color: #2e7d2e;
        }

        .amount-income {
            color: #4CAF50;
            font-weight: 600;
        }

        .amount-expense {
            color: #f44336;
            font-weight: 600;
        }

        .amount-neutral {
            color: #666;
        }

        .transaction-type {
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .type-income {
            background: #e8f5e8;
            color: #2e7d2e;
        }

        .type-expense {
            background: #fdeaea;
            color: #c62828;
        }

        .admin-actions {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }

        .admin-actions h3 {
            margin: 0 0 20px 0;
            color: #333;
        }

        .action-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .action-btn {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            transition: all 0.2s;
        }

        .action-btn.primary {
            background: #1976d2;
            color: white;
        }

        .action-btn.primary:hover {
            background: #1565c0;
            transform: translateY(-1px);
        }

        .action-btn.success {
            background: #4CAF50;
            color: white;
        }

        .action-btn.success:hover {
            background: #45a049;
        }

        .action-btn.warning {
            background: #FF9800;
            color: white;
        }

        .action-btn.warning:hover {
            background: #f57c00;
        }

        .back-btn {
            margin-top: 30px;
            padding: 12px 24px;
            background: #6c757d;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            transition: background-color 0.2s;
        }

        .back-btn:hover {
            background: #5a6268;
        }

        .no-data {
            text-align: center;
            color: #999;
            font-style: italic;
            padding: 40px 20px;
        }

        @media (max-width: 1024px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .admin-container {
                padding: 15px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
            
            .action-buttons {
                grid-template-columns: 1fr;
            }
            
            .data-table {
                font-size: 0.8rem;
            }
            
            .data-table th,
            .data-table td {
                padding: 8px 6px;
            }
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>🛠️ Admin Panel</h1>
            <p class="subtitle">System overview and management tools</p>
        </div>

        <!-- Statistics Overview -->
        <div class="stats-grid">
            <div class="stat-card users">
                <span class="icon">👥</span>
                <div class="number"><?= number_format($total_users) ?></div>
                <div class="label">Total Users</div>
            </div>
            <div class="stat-card users">
                <span class="icon">🆕</span>
                <div class="number"><?= number_format($active_users) ?></div>
                <div class="label">New Users (30d)</div>
            </div>
            <div class="stat-card users">
                <span class="icon">👑</span>
                <div class="number"><?= number_format($admin_count) ?></div>
                <div class="label">Admin Users</div>
            </div>
            <div class="stat-card transactions">
                <span class="icon">📊</span>
                <div class="number"><?= number_format($total_transactions) ?></div>
                <div class="label">Total Transactions</div>
            </div>
            <div class="stat-card activity">
                <span class="icon">📅</span>
                <div class="number"><?= number_format($today_transactions) ?></div>
                <div class="label">Today's Transactions</div>
            </div>
            <div class="stat-card activity">
                <span class="icon">📆</span>
                <div class="number"><?= number_format($month_transactions) ?></div>
                <div class="label">This Month</div>
            </div>
            <div class="stat-card financial">
                <span class="icon">💰</span>
                <div class="number">₹<?= number_format($total_income, 0) ?></div>
                <div class="label">Total Income</div>
            </div>
            <div class="stat-card financial">
                <span class="icon">💸</span>
                <div class="number">₹<?= number_format($total_expense, 0) ?></div>
                <div class="label">Total Expenses</div>
            </div>
        </div>

        <!-- Content Grid -->
        <div class="content-grid">
            <!-- Recent Users -->
            <div class="section-card">
                <div class="section-header">
                    <h2>👤 Recent Users</h2>
                </div>
                <div class="section-content">
                    <?php if (!empty($recent_users)): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Joined</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_users as $user): ?>
                                <tr>
                                    <td><?= htmlspecialchars($user['username']) ?></td>
                                    <td><?= htmlspecialchars($user['email']) ?></td>
                                    <td>
                                        <span class="role-badge role-<?= $user['role'] ?>">
                                            <?= ucfirst(htmlspecialchars($user['role'])) ?>
                                        </span>
                                    </td>
                                    <td><?= date('M j, Y', strtotime($user['created_at'])) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="no-data">No users found</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Top Active Users -->
            <div class="section-card">
                <div class="section-header">
                    <h2>🏆 Top Active Users</h2>
                </div>
                <div class="section-content">
                    <?php if (!empty($top_users)): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Transactions</th>
                                    <th>Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_users as $user): ?>
                                <?php 
                                    $user_balance = $user['total_income'] - $user['total_expense'];
                                    $balance_class = $user_balance > 0 ? 'amount-income' : ($user_balance < 0 ? 'amount-expense' : 'amount-neutral');
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($user['username']) ?></strong><br>
                                        <small style="color: #666;"><?= htmlspecialchars($user['email']) ?></small>
                                    </td>
                                    <td><?= number_format($user['transaction_count']) ?></td>
                                    <td class="<?= $balance_class ?>">₹<?= number_format($user_balance, 2) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="no-data">No user data available</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Transactions -->
        <div class="section-card" style="margin-bottom: 30px;">
            <div class="section-header">
                <h2>📈 Recent System Transactions</h2>
            </div>
            <div class="section-content">
                <?php if (!empty($recent_transactions)): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Description</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_transactions as $trans): ?>
                            <tr>
                                <td><?= htmlspecialchars($trans['username']) ?></td>
                                <td><?= htmlspecialchars($trans['description']) ?></td>
                                <td>
                                    <span class="transaction-type type-<?= $trans['type'] ?>">
                                        <?= ucfirst($trans['type']) ?>
                                    </span>
                                </td>
                                <td class="amount-<?= $trans['type'] ?>">
                                    ₹<?= number_format($trans['amount'], 2) ?>
                                </td>
                                <td><?= date('M j, Y g:i A', strtotime($trans['trans_date'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="no-data">No transactions found</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Admin Actions -->
        <div class="admin-actions">
            <h3>⚡ Quick Actions</h3>
            <div class="action-buttons">
                <a href="manage_users.php" class="action-btn primary">👥 Manage Users</a>
                <a href="admin_reports.php" class="action-btn success">📊 Generate Reports</a>
                <a href="admin_settings.php" class="action-btn warning">⚙️ System Settings</a>
                <a href="admin_backup.php" class="action-btn primary">💾 Database Backup</a>
            </div>
        </div>

        <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
    </div>

    <script>
        // Auto-refresh data every 30 seconds
        setInterval(function() {
            // You can implement AJAX refresh here
            console.log('Auto-refresh triggered (implement AJAX here)');
        }, 30000);

        // Add loading states for action buttons
        document.querySelectorAll('.action-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                if (!this.href.includes('#')) {
                    this.style.opacity = '0.7';
                    this.style.pointerEvents = 'none';
                }
            });
        });
    </script>
</body>
</html>