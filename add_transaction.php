<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require 'db.php';

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";
$form_data = [
    'amount' => '',
    'description' => '',
    'date' => date('Y-m-d'),
    'type' => ''
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $amount = trim($_POST['amount']);
    $description = trim($_POST['description']);
    $date = trim($_POST['date']);
    $type = trim($_POST['type']);
    
    // Store form data for repopulation on error
    $form_data = [
        'amount' => $amount,
        'description' => $description,
        'date' => $date,
        'type' => $type
    ];

    // Validation
    $errors = [];
    
    if (empty($amount) || !is_numeric($amount) || $amount <= 0) {
        $errors[] = "Amount must be a positive number.";
    }
    
    if (empty($description) || strlen($description) < 3) {
        $errors[] = "Description must be at least 3 characters long.";
    }
    
    if (empty($date)) {
        $errors[] = "Date is required.";
    } elseif (strtotime($date) > time()) {
        $errors[] = "Date cannot be in the future.";
    }
    
    if (empty($type) || !in_array($type, ['income', 'expense'])) {
        $errors[] = "Please select a valid transaction type.";
    }

    if (!empty($errors)) {
        $message = "❌ Please fix the following errors:<br>• " . implode("<br>• ", $errors);
        $message_type = "error";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO transactions (user_id, amount, description, trans_date, type) 
                VALUES (:user_id, :amount, :description, :trans_date, :type)
            ");
            $stmt->execute([
                'user_id'    => $user_id,
                'amount'     => $amount,
                'description'=> $description,
                'trans_date' => $date,
                'type'       => $type
            ]);
            $message = "✅ Transaction added successfully! Amount: ₹" . number_format($amount, 2) . " (" . ucfirst($type) . ")";
            $message_type = "success";
            
            // Clear form data on success
            $form_data = [
                'amount' => '',
                'description' => '',
                'date' => date('Y-m-d'),
                'type' => ''
            ];
        } catch (PDOException $e) {
            $message = "❌ Database Error: Unable to save transaction. Please try again.";
            $message_type = "error";
            error_log("Transaction insert error: " . $e->getMessage());
        }
    }
}

// Get recent transactions for reference
try {
    $recent_stmt = $pdo->prepare("
        SELECT amount, description, type, trans_date 
        FROM transactions 
        WHERE user_id = :user_id 
        ORDER BY trans_date DESC, id DESC 
        LIMIT 5
    ");
    $recent_stmt->execute(['user_id' => $user_id]);
    $recent_transactions = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recent_transactions = [];
}

// Get current month summary
try {
    $summary_stmt = $pdo->prepare("
        SELECT 
            SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS month_income,
            SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS month_expense
        FROM transactions 
        WHERE user_id = :user_id 
        AND DATE_FORMAT(trans_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
    ");
    $summary_stmt->execute(['user_id' => $user_id]);
    $monthly_summary = $summary_stmt->fetch(PDO::FETCH_ASSOC);
    $month_income = $monthly_summary['month_income'] ?? 0;
    $month_expense = $monthly_summary['month_expense'] ?? 0;
    $month_balance = $month_income - $month_expense;
} catch (PDOException $e) {
    $month_income = $month_expense = $month_balance = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Transaction - Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .page-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 30px;
            align-items: start;
        }
        
        .main-content {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .sidebar {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .page-header {
            margin-bottom: 25px;
            text-align: center;
        }
        
        .page-header h1 {
            color: #333;
            margin-bottom: 10px;
        }
        
        .page-header .subtitle {
            color: #666;
            font-size: 1.1rem;
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid;
        }
        
        .alert-success {
            background: #e8f5e8;
            color: #2e7d2e;
            border-color: #4caf50;
        }
        
        .alert-error {
            background: #fdeaea;
            color: #c62828;
            border-color: #f44336;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        
        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        
        .form-group input:focus,
        .form-group select:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.1);
            outline: none;
        }
        
        .form-group .input-icon {
            position: relative;
        }
        
        .form-group .input-icon input {
            padding-left: 40px;
        }
        
        .form-group .input-icon::before {
            content: '₹';
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
            font-weight: bold;
            z-index: 1;
        }
        
        .type-selector {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .type-option {
            position: relative;
        }
        
        .type-option input[type="radio"] {
            display: none;
        }
        
        .type-option label {
            display: block;
            padding: 15px;
            background: #f5f5f5;
            border: 2px solid #ddd;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            margin: 0;
        }
        
        .type-option input[type="radio"]:checked + label {
            background: #e8f5e8;
            border-color: #4CAF50;
            color: #2e7d2e;
        }
        
        .type-option.expense input[type="radio"]:checked + label {
            background: #fdeaea;
            border-color: #f44336;
            color: #c62828;
        }
        
        .submit-btn {
            width: 100%;
            padding: 15px;
            background: #4CAF50;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s, transform 0.1s;
        }
        
        .submit-btn:hover {
            background: #45a049;
            transform: translateY(-1px);
        }
        
        .submit-btn:active {
            transform: translateY(0);
        }
        
        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #666;
            text-decoration: none;
            padding: 10px 20px;
            border: 1px solid #ddd;
            border-radius: 6px;
            transition: all 0.2s;
        }
        
        .back-link:hover {
            background: #f5f5f5;
            color: #333;
        }
        
        .monthly-summary {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .monthly-summary h3 {
            margin: 0 0 15px 0;
            color: #333;
            font-size: 1.1rem;
        }
        
        .summary-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .summary-item .label {
            color: #666;
        }
        
        .summary-item .amount {
            font-weight: 600;
        }
        
        .amount.income { color: #4caf50; }
        .amount.expense { color: #f44336; }
        .amount.balance { color: #1976d2; }
        
        .recent-transactions {
            margin-top: 20px;
        }
        
        .recent-transactions h3 {
            margin: 0 0 15px 0;
            color: #333;
            font-size: 1.1rem;
        }
        
        .transaction-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            background: white;
            border-radius: 6px;
            margin-bottom: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            font-size: 0.85rem;
        }
        
        .transaction-item .info {
            flex: 1;
        }
        
        .transaction-item .description {
            font-weight: 600;
            margin-bottom: 2px;
        }
        
        .transaction-item .date {
            color: #666;
            font-size: 0.8rem;
        }
        
        .transaction-item .amount {
            font-weight: bold;
            text-align: right;
        }
        
        .no-transactions {
            text-align: center;
            color: #999;
            font-style: italic;
            padding: 20px;
        }
        
        @media (max-width: 768px) {
            .content-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .page-container {
                padding: 15px;
            }
            
            .main-content,
            .sidebar {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="page-container">
        <div class="page-header">
            <h1>💰 Add New Transaction</h1>
            <p class="subtitle">Record your income or expense</p>
        </div>
        
        <div class="content-grid">
            <div class="main-content">
                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $message_type; ?>">
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" id="transactionForm">
                    <div class="form-group">
                        <label for="amount">💵 Amount *</label>
                        <div class="input-icon">
                            <input type="number" 
                                   id="amount"
                                   name="amount" 
                                   step="0.01" 
                                   min="0.01"
                                   value="<?php echo htmlspecialchars($form_data['amount']); ?>" 
                                   required 
                                   placeholder="0.00">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="description">📝 Description *</label>
                        <input type="text" 
                               id="description"
                               name="description" 
                               value="<?php echo htmlspecialchars($form_data['description']); ?>" 
                               required 
                               placeholder="Enter transaction description"
                               minlength="3"
                               maxlength="100">
                    </div>

                    <div class="form-group">
                        <label for="date">📅 Date *</label>
                        <input type="date" 
                               id="date"
                               name="date" 
                               value="<?php echo htmlspecialchars($form_data['date']); ?>" 
                               max="<?php echo date('Y-m-d'); ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label>💳 Transaction Type *</label>
                        <div class="type-selector">
                            <div class="type-option income">
                                <input type="radio" 
                                       id="income" 
                                       name="type" 
                                       value="income" 
                                       <?php echo $form_data['type'] === 'income' ? 'checked' : ''; ?> 
                                       required>
                                <label for="income">
                                    <strong>📈 Income</strong><br>
                                    <small>Money received</small>
                                </label>
                            </div>
                            <div class="type-option expense">
                                <input type="radio" 
                                       id="expense" 
                                       name="type" 
                                       value="expense" 
                                       <?php echo $form_data['type'] === 'expense' ? 'checked' : ''; ?> 
                                       required>
                                <label for="expense">
                                    <strong>📉 Expense</strong><br>
                                    <small>Money spent</small>
                                </label>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="submit-btn">
                        ✅ Add Transaction
                    </button>
                </form>

                <a href="dashboard.php" class="back-link">← Back to Dashboard</a>
            </div>
            
            <div class="sidebar">
                <div class="monthly-summary">
                    <h3>📊 This Month Summary</h3>
                    <div class="summary-item">
                        <span class="label">Income:</span>
                        <span class="amount income">₹<?php echo number_format($month_income, 2); ?></span>
                    </div>
                    <div class="summary-item">
                        <span class="label">Expense:</span>
                        <span class="amount expense">₹<?php echo number_format($month_expense, 2); ?></span>
                    </div>
                    <hr style="margin: 10px 0; border: 0; border-top: 1px solid #eee;">
                    <div class="summary-item">
                        <span class="label"><strong>Balance:</strong></span>
                        <span class="amount balance">₹<?php echo number_format($month_balance, 2); ?></span>
                    </div>
                </div>
                
                <div class="recent-transactions">
                    <h3>📋 Recent Transactions</h3>
                    <?php if (!empty($recent_transactions)): ?>
                        <?php foreach ($recent_transactions as $transaction): ?>
                            <div class="transaction-item">
                                <div class="info">
                                    <div class="description"><?php echo htmlspecialchars($transaction['description']); ?></div>
                                    <div class="date"><?php echo date('M j, Y', strtotime($transaction['trans_date'])); ?></div>
                                </div>
                                <div class="amount <?php echo $transaction['type']; ?>">
                                    <?php echo $transaction['type'] === 'income' ? '+' : '-'; ?>₹<?php echo number_format($transaction['amount'], 2); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="no-transactions">
                            No recent transactions found.<br>
                            This will be your first one! 🎉
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Form validation and enhancement
        document.getElementById('transactionForm').addEventListener('submit', function(e) {
            const amount = document.getElementById('amount').value;
            const description = document.getElementById('description').value.trim();
            
            if (parseFloat(amount) <= 0) {
                alert('Amount must be greater than 0');
                e.preventDefault();
                return false;
            }
            
            if (description.length < 3) {
                alert('Description must be at least 3 characters long');
                e.preventDefault();
                return false;
            }
        });
        
        // Auto-focus on amount field
        document.getElementById('amount').focus();
        
        // Format amount input
        document.getElementById('amount').addEventListener('input', function(e) {
            let value = e.target.value;
            if (value && !isNaN(value)) {
                // Optional: Add formatting logic here
            }
        });
        
        // Auto-clear success messages after 5 seconds
        <?php if ($message_type === 'success'): ?>
        setTimeout(function() {
            const alert = document.querySelector('.alert-success');
            if (alert) {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            }
        }, 5000);
        <?php endif; ?>
    </script>
</body>
</html>