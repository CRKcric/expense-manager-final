<?php
session_start();
require 'db.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Pagination setup
$limit = 5; // records per page
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';

// Base query
$query = "SELECT * FROM transactions WHERE user_id = :user_id";
$params = ['user_id' => $_SESSION['user_id']];

// Search filter
if (!empty($search)) {
    $query .= " AND description LIKE :search";
    $params['search'] = "%$search%";
}

// Type filter
if (!empty($type)) {
    $query .= " AND type = :type";
    $params['type'] = $type;
}

// Date range filter
if (!empty($start_date) && !empty($end_date)) {
    $query .= " AND trans_date BETWEEN :start_date AND :end_date";
    $params['start_date'] = $start_date;
    $params['end_date'] = $end_date;
}

// Count total records
$count_stmt = $pdo->prepare($query);
$count_stmt->execute($params);
$total_records = $count_stmt->rowCount();
$total_pages = ceil($total_records / $limit);

// Totals for Income, Expense, Balance
$total_query = "SELECT 
    SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS total_income,
    SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS total_expense
    FROM transactions WHERE user_id = :user_id";

$total_params = ['user_id' => $_SESSION['user_id']];

// Apply same filters for totals
if (!empty($search)) {
    $total_query .= " AND description LIKE :search";
    $total_params['search'] = "%$search%";
}
if (!empty($type)) {
    $total_query .= " AND type = :type";
    $total_params['type'] = $type;
}
if (!empty($start_date) && !empty($end_date)) {
    $total_query .= " AND trans_date BETWEEN :start_date AND :end_date";
    $total_params['start_date'] = $start_date;
    $total_params['end_date'] = $end_date;
}

$total_stmt = $pdo->prepare($total_query);
$total_stmt->execute($total_params);
$totals = $total_stmt->fetch(PDO::FETCH_ASSOC);
$total_income = $totals['total_income'] ?? 0;
$total_expense = $totals['total_expense'] ?? 0;
$balance = $total_income - $total_expense;

// Add order and limit for main query
$query .= " ORDER BY trans_date DESC LIMIT :limit OFFSET :offset";
$params['limit'] = $limit;
$params['offset'] = $offset;

$stmt = $pdo->prepare($query);

// Bind parameters manually for LIMIT/OFFSET
foreach ($params as $key => &$val) {
    if ($key == 'limit' || $key == 'offset') {
        $stmt->bindParam(":$key", $val, PDO::PARAM_INT);
    } else {
        $stmt->bindParam(":$key", $val);
    }
}

$stmt->execute();
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>View Transactions</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .totals { margin-bottom: 20px; font-size: 1.1rem; }
        .income { color: green; font-weight: bold; }
        .expense { color: red; font-weight: bold; }
        .balance { color: blue; font-weight: bold; }
        .amount-income { color: green; font-weight: bold; }
        .amount-expense { color: red; font-weight: bold; }
        .chart-container {
            display: flex;
            justify-content: space-around;
            align-items: center;
            margin-top: 40px;
            flex-wrap: wrap;
        }
        .chart-wrapper {
            width: 45%;
            min-width: 300px;
            margin-bottom: 20px;
        }
        .chart-wrapper h3 {
            text-align: center;
            margin-bottom: 10px;
        }
        canvas {
            max-width: 100%;
            height: 300px !important;
        }
    </style>
</head>
<body>
<div class="container">
    <h1>Your Transactions</h1>

    <!-- Totals Display -->
    <div class="totals">
        <p class="income">Total Income: ₹<?= number_format($total_income, 2) ?></p>
        <p class="expense">Total Expense: ₹<?= number_format($total_expense, 2) ?></p>
        <p class="balance">Balance: ₹<?= number_format($balance, 2) ?></p>
    </div>

    <!-- Filters -->
    <form method="GET" action="" style="margin-bottom: 20px;">
        <input type="text" name="search" placeholder="Search description..." value="<?= htmlspecialchars($search) ?>">
        <select name="type">
            <option value="">All Types</option>
            <option value="income" <?= $type == 'income' ? 'selected' : '' ?>>Income</option>
            <option value="expense" <?= $type == 'expense' ? 'selected' : '' ?>>Expense</option>
        </select>
        <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
        <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
        <button type="submit">Filter</button>
        <a href="view_transaction.php"><button type="button">Reset</button></a>
    </form>

    <!-- Table -->
    <table>
        <tr>
            <th>Date</th>
            <th>Description</th>
            <th>Type</th>
            <th>Amount</th>
        </tr>
        <?php if ($transactions): ?>
            <?php foreach ($transactions as $t): ?>
                <tr>
                    <td><?= htmlspecialchars($t['trans_date']) ?></td>
                    <td><?= htmlspecialchars($t['description']) ?></td>
                    <td><?= htmlspecialchars($t['type']) ?></td>
                    <td class="<?= $t['type'] == 'income' ? 'amount-income' : 'amount-expense' ?>">
                        ₹<?= htmlspecialchars($t['amount']) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="4">No transactions found.</td></tr>
        <?php endif; ?>
    </table>

    <!-- Pagination -->
    <div style="margin-top: 20px;">
        <?php if ($page > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">Previous</a>
        <?php endif; ?>
        
        Page <?= $page ?> of <?= $total_pages ?>
        
        <?php if ($page < $total_pages): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Next</a>
        <?php endif; ?>
    </div>

    <p><a href="dashboard.php">Back to Dashboard</a></p>

    <!-- Charts Section -->
    <div class="chart-container">
        <div class="chart-wrapper">
            <h3>Income vs Expense vs Balance</h3>
            <canvas id="barChart"></canvas>
        </div>
        <div class="chart-wrapper">
            <h3>Income vs Expense Distribution</h3>
            <canvas id="pieChart"></canvas>
        </div>
    </div>
</div>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Get the data from PHP
    const totalIncome = <?= $total_income ?>;
    const totalExpense = <?= $total_expense ?>;
    const balance = <?= $balance ?>;

    // Bar Chart: Income vs Expense vs Balance
    const barCtx = document.getElementById('barChart').getContext('2d');
    const barChart = new Chart(barCtx, {
        type: 'bar',
        data: {
            labels: ['Income', 'Expense', 'Balance'],
            datasets: [{
                label: 'Amount (₹)',
                data: [totalIncome, totalExpense, balance],
                backgroundColor: [
                    'rgba(76, 175, 80, 0.8)',
                    'rgba(244, 67, 54, 0.8)',
                    balance >= 0 ? 'rgba(33, 150, 243, 0.8)' : 'rgba(255, 152, 0, 0.8)'
                ],
                borderColor: [
                    'rgba(76, 175, 80, 1)',
                    'rgba(244, 67, 54, 1)',
                    balance >= 0 ? 'rgba(33, 150, 243, 1)' : 'rgba(255, 152, 0, 1)'
                ],
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return '₹' + context.parsed.y.toLocaleString('en-IN');
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₹' + value.toLocaleString('en-IN');
                        }
                    }
                }
            }
        }
    });

    // Pie Chart: Income vs Expense (only show if both values exist)
    const pieCtx = document.getElementById('pieChart').getContext('2d');
    
    // Check if we have data to show
    if (totalIncome > 0 || totalExpense > 0) {
        const pieChart = new Chart(pieCtx, {
            type: 'pie',
            data: {
                labels: ['Income', 'Expense'],
                datasets: [{
                    data: [totalIncome, totalExpense],
                    backgroundColor: [
                        'rgba(76, 175, 80, 0.8)',
                        'rgba(244, 67, 54, 0.8)'
                    ],
                    borderColor: [
                        'rgba(76, 175, 80, 1)',
                        'rgba(244, 67, 54, 1)'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = totalIncome + totalExpense;
                                const percentage = ((context.parsed / total) * 100).toFixed(1);
                                return context.label + ': ₹' + context.parsed.toLocaleString('en-IN') + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
    } else {
        // Show message if no data
        pieCtx.fillStyle = '#666';
        pieCtx.font = '16px Arial';
        pieCtx.textAlign = 'center';
        pieCtx.fillText('No transaction data available', pieCtx.canvas.width/2, pieCtx.canvas.height/2);
    }
</script>
</body>
</html>