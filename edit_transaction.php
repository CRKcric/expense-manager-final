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

// Validate transaction ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error'] = "Invalid transaction ID.";
    header("Location: view_transaction.php");
    exit();
}

$transaction_id = intval($_GET['id']);

// Fetch transaction details
try {
    $stmt = $pdo->prepare("SELECT * FROM transactions WHERE id = :id AND user_id = :user_id");
    $stmt->execute(['id' => $transaction_id, 'user_id' => $user_id]);
    $transaction = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$transaction) {
        $_SESSION['error'] = "Transaction not found or access denied.";
        header("Location: view_transaction.php");
        exit();
    }
} catch (PDOException $e) {
    error_log("Edit transaction fetch error: " . $e->getMessage());
    $_SESSION['error'] = "Database error occurred.";
    header("Location: view_transaction.php");
    exit();
}

// Store original values for comparison
$original_transaction = $transaction;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = trim($_POST['amount']);
    $description = trim($_POST['description']);
    $date = trim($_POST['date']);
    $type = trim($_POST['type']);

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
        // Check if anything actually changed
        $changes = [];
        if ($amount != $original_transaction['amount']) {
            $changes[] = "Amount: ₹" . number_format($original_transaction['amount'], 2) . " → ₹" . number_format($amount, 2);
        }
        if ($description != $original_transaction['description']) {
            $changes[] = "Description: '" . $original_transaction['description'] . "' → '" . $description . "'";
        }
        if ($date != $original_transaction['trans_date']) {
            $changes[] = "Date: " . date('M j, Y', strtotime($original_transaction['trans_date'])) . " → " . date('M j, Y', strtotime($date));
        }
        if ($type != $original_transaction['type']) {
            $changes[] = "Type: " . ucfirst($original_transaction['type']) . " → " . ucfirst($type);
        }

        if (empty($changes)) {
            $message = "ℹ️ No changes were made to the transaction.";
            $message_type = "info";
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE transactions 
                    SET amount = :amount, description = :description, trans_date = :date, type = :type, updated_at = NOW()
                    WHERE id = :id AND user_id = :user_id
                ");
                $stmt->execute([
                    'amount' => $amount,
                    'description' => $description,
                    'date' => $date,
                    'type' => $type,
                    'id' => $transaction_id,
                    'user_id' => $user_id
                ]);

                // Log the changes (optional - you can create an audit log table)
                error_log("Transaction $transaction_id updated by user $user_id: " . implode(", ", $changes));

                $_SESSION['success'] = "✅ Transaction updated successfully!<br>Changes: " . implode("<br>", $changes);
                header("Location: view_transaction.php");
                exit();
            } catch (PDOException $e) {
                error_log("Transaction update error: " . $e->getMessage());
                $message = "❌ Database error: Unable to update transaction. Please try again.";
                $message_type = "error";
            }
        }
    }
}

// Get user's recent similar transactions for reference
try {
    $similar_stmt = $pdo->prepare("
        SELECT DISTINCT description 
        FROM transactions 
        WHERE user_id = :user_id 
        AND id != :current_id
        AND (
            description LIKE :desc_pattern 
            OR type = :type
        )
        ORDER BY trans_date DESC 
        LIMIT 5
    ");
    $desc_pattern = '%' . substr($transaction['description'], 0, 3) . '%';
    $similar_stmt->execute([
        'user_id' => $user_id,
        'current_id' => $transaction_id,
        'desc_pattern' => $desc_pattern,
        'type' => $transaction['type']
    ]);
    $similar_transactions = $similar_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $similar_transactions = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Transaction - Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .page-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 300px;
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

        .transaction-info {
            background: #e3f2fd;
            border-left: 4px solid #2196F3;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .transaction-info h3 {
            margin: 0 0 10px 0;
            color: #1565c0;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 0.9rem;
        }

        .info-item .label {
            font-weight: 600;
            color: #333;
        }

        .info-item .value {
            color: #666;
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

        .alert-info {
            background: #e3f2fd;
            color: #1565c0;
            border-color: #2196F3;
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

        .form-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 25px;
        }
        
        .btn {
            padding: 15px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            transition: all 0.2s;
            display: inline-block;
        }

        .btn-primary {
            background: #4CAF50;
            color: white;
        }

        .btn-primary:hover {
            background: #45a049;
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .similar-transactions {
            margin-top: 20px;
        }

        .similar-transactions h4 {
            margin: 0 0 15px 0;
            color: #333;
            font-size: 1rem;
        }

        .similar-item {
            padding: 8px 12px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            margin-bottom: 8px;
            font-size: 0.9rem;
            color: #666;
            cursor: pointer;
            transition: all 0.2s;
        }

        .similar-item:hover {
            background: #f0f8ff;
            border-color: #2196F3;
            color: #333;
        }

        .change-indicator {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 6px;
            padding: 10px;
            margin-bottom: 15px;
            font-size: 0.9rem;
        }

        .change-indicator.has-changes {
            background: #d4edda;
            border-color: #c3e6cb;
            color: #155724;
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

            .form-actions {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="page-container">
        <div class="page-header">
            <h1>✏️ Edit Transaction</h1>
            <p class="subtitle">Modify transaction details</p>
        </div>
        
        <div class="content-grid">
            <div class="main-content">
                <div class="transaction-info">
                    <h3>📋 Original Transaction Details</h3>
                    <div class="info-item">
                        <span class="label">Amount:</span>
                        <span class="value">₹<?= number_format($original_transaction['amount'], 2) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Description:</span>
                        <span class="value"><?= htmlspecialchars($original_transaction['description']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Date:</span>
                        <span class="value"><?= date('M j, Y', strtotime($original_transaction['trans_date'])) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="label">Type:</span>
                        <span class="value"><?= ucfirst($original_transaction['type']) ?></span>
                    </div>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $message_type; ?>">
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <div class="change-indicator" id="changeIndicator">
                    💡 Make changes below and click "Update Transaction" to save.
                </div>

                <form method="POST" action="" id="editForm">
                    <div class="form-group">
                        <label for="amount">💵 Amount *</label>
                        <div class="input-icon">
                            <input type="number" 
                                   id="amount"
                                   name="amount" 
                                   step="0.01" 
                                   min="0.01"
                                   value="<?php echo htmlspecialchars($transaction['amount']); ?>" 
                                   required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="description">📝 Description *</label>
                        <input type="text" 
                               id="description"
                               name="description" 
                               value="<?php echo htmlspecialchars($transaction['description']); ?>" 
                               required 
                               minlength="3"
                               maxlength="100">
                    </div>

                    <div class="form-group">
                        <label for="date">📅 Date *</label>
                        <input type="date" 
                               id="date"
                               name="date" 
                               value="<?php echo htmlspecialchars($transaction['trans_date']); ?>" 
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
                                       <?php echo $transaction['type'] === 'income' ? 'checked' : ''; ?> 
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
                                       <?php echo $transaction['type'] === 'expense' ? 'checked' : ''; ?> 
                                       required>
                                <label for="expense">
                                    <strong>📉 Expense</strong><br>
                                    <small>Money spent</small>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="updateBtn">
                            ✅ Update Transaction
                        </button>
                        <a href="view_transaction.php" class="btn btn-secondary">
                            ← Cancel
                        </a>
                    </div>
                </form>

                <div style="margin-top: 20px; text-align: center;">
                    <a href="delete_transaction.php?id=<?= $transaction_id ?>" 
                       class="btn btn-danger"
                       onclick="return confirm('⚠️ Are you sure you want to delete this transaction? This action cannot be undone.')">
                        🗑️ Delete Transaction
                    </a>
                </div>
            </div>
            
            <div class="sidebar">
                <?php if (!empty($similar_transactions)): ?>
                <div class="similar-transactions">
                    <h4>💡 Similar Descriptions</h4>
                    <?php foreach ($similar_transactions as $desc): ?>
                        <div class="similar-item" onclick="useDescription('<?= htmlspecialchars($desc, ENT_QUOTES) ?>')">
                            <?= htmlspecialchars($desc) ?>
                        </div>
                    <?php endforeach; ?>
                    <small style="color: #666; font-style: italic;">Click to use</small>
                </div>
                <?php endif; ?>

                <div style="margin-top: 20px; padding: 15px; background: white; border-radius: 8px;">
                    <h4 style="margin: 0 0 10px 0; color: #333;">📊 Quick Tips</h4>
                    <ul style="margin: 0; padding-left: 20px; font-size: 0.9rem; color: #666;">
                        <li>Double-check the amount before saving</li>
                        <li>Use clear, descriptive names</li>
                        <li>Ensure the date is correct</li>
                        <li>Choose the right transaction type</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Store original values for comparison
        const original = {
            amount: <?= json_encode($original_transaction['amount']) ?>,
            description: <?= json_encode($original_transaction['description']) ?>,
            date: <?= json_encode($original_transaction['trans_date']) ?>,
            type: <?= json_encode($original_transaction['type']) ?>
        };

        // Track changes
        function checkForChanges() {
            const current = {
                amount: document.getElementById('amount').value,
                description: document.getElementById('description').value,
                date: document.getElementById('date').value,
                type: document.querySelector('input[name="type"]:checked')?.value || ''
            };

            const hasChanges = 
                current.amount != original.amount ||
                current.description != original.description ||
                current.date != original.date ||
                current.type != original.type;

            const indicator = document.getElementById('changeIndicator');
            const updateBtn = document.getElementById('updateBtn');

            if (hasChanges) {
                indicator.className = 'change-indicator has-changes';
                indicator.textContent = '✅ Changes detected! Click "Update Transaction" to save.';
                updateBtn.textContent = '✅ Save Changes';
            } else {
                indicator.className = 'change-indicator';
                indicator.textContent = '💡 Make changes below and click "Update Transaction" to save.';
                updateBtn.textContent = '✅ Update Transaction';
            }
        }

        // Add event listeners to all form fields
        document.getElementById('amount').addEventListener('input', checkForChanges);
        document.getElementById('description').addEventListener('input', checkForChanges);
        document.getElementById('date').addEventListener('change', checkForChanges);
        document.querySelectorAll('input[name="type"]').forEach(radio => {
            radio.addEventListener('change', checkForChanges);
        });

        // Function to use similar description
        function useDescription(desc) {
            document.getElementById('description').value = desc;
            checkForChanges();
            document.getElementById('description').focus();
        }

        // Form validation
        document.getElementById('editForm').addEventListener('submit', function(e) {
            const amount = parseFloat(document.getElementById('amount').value);
            const description = document.getElementById('description').value.trim();
            
            if (amount <= 0) {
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

        // Prevent accidental navigation
        let hasUnsavedChanges = false;
        
        // Track if form has unsaved changes
        ['input', 'change'].forEach(eventType => {
            document.getElementById('editForm').addEventListener(eventType, () => {
                hasUnsavedChanges = true;
            });
        });

        // Clear flag when form is submitted
        document.getElementById('editForm').addEventListener('submit', () => {
            hasUnsavedChanges = false;
        });

        // Warn before leaving page with unsaved changes
        window.addEventListener('beforeunload', (e) => {
            if (hasUnsavedChanges) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    </script>
</body>
</html>