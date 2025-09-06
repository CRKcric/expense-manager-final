<?php
session_start();
require 'db.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$message = '';
$messageType = '';

// Fetch user details
try {
    $stmt = $pdo->prepare("SELECT username, email, role, created_at FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        session_destroy();
        header("Location: login.php");
        exit();
    }
} catch (PDOException $e) {
    $message = "Database error occurred. Please try again later.";
    $messageType = 'error';
    error_log("Profile fetch error: " . $e->getMessage());
}

// Handle CSRF token generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid request. Please try again.";
        $messageType = 'error';
    } else {
        $new_username = filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING);
        $new_email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Validation
        if (empty($new_username) || empty($new_email) || empty($current_password)) {
            $message = "Username, Email and Current Password are required.";
            $messageType = 'error';
        } elseif (!$new_email) {
            $message = "Invalid email format.";
            $messageType = 'error';
        } elseif (strlen($new_username) < 3 || strlen($new_username) > 50) {
            $message = "Username must be between 3 and 50 characters.";
            $messageType = 'error';
        } elseif (!empty($new_password)) {
            if (strlen($new_password) < 6) {
                $message = "New password must be at least 6 characters long.";
                $messageType = 'error';
            } elseif ($new_password !== $confirm_password) {
                $message = "New passwords do not match.";
                $messageType = 'error';
            } elseif ($new_password === $current_password) {
                $message = "New password must be different from current password.";
                $messageType = 'error';
            }
        }
        
        if (empty($message)) {
            try {
                // Check if username is taken by another user
                $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                $stmt->execute([$new_username, $_SESSION['user_id']]);
                if ($stmt->fetch()) {
                    $message = "Username is already taken.";
                    $messageType = 'error';
                } else {
                    // Check if email is taken by another user
                    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                    $stmt->execute([$new_email, $_SESSION['user_id']]);
                    if ($stmt->fetch()) {
                        $message = "Email is already registered to another account.";
                        $messageType = 'error';
                    } else {
                        // Verify current password
                        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                        $stmt->execute([$_SESSION['user_id']]);
                        $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if (!$user_data || !password_verify($current_password, $user_data['password'])) {
                            $message = "Current password is incorrect.";
                            $messageType = 'error';
                        } else {
                            // Start transaction
                            $pdo->beginTransaction();
                            
                            try {
                                // Update profile
                                if (!empty($new_password)) {
                                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                                    $stmt = $pdo->prepare("UPDATE users SET username = ?, email = ?, password = ?, updated_at = NOW() WHERE id = ?");
                                    $stmt->execute([$new_username, $new_email, $hashed_password, $_SESSION['user_id']]);
                                } else {
                                    $stmt = $pdo->prepare("UPDATE users SET username = ?, email = ?, updated_at = NOW() WHERE id = ?");
                                    $stmt->execute([$new_username, $new_email, $_SESSION['user_id']]);
                                }
                                
                                $pdo->commit();
                                
                                // Update session
                                $_SESSION['username'] = $new_username;
                                
                                $message = "Profile updated successfully!";
                                $messageType = 'success';
                                
                                // Refresh user data
                                $stmt = $pdo->prepare("SELECT username, email, role, created_at FROM users WHERE id = ?");
                                $stmt->execute([$_SESSION['user_id']]);
                                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                                
                                // Generate new CSRF token
                                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                                
                            } catch (Exception $e) {
                                $pdo->rollBack();
                                throw $e;
                            }
                        }
                    }
                }
            } catch (PDOException $e) {
                $message = "Database error occurred. Please try again later.";
                $messageType = 'error';
                error_log("Profile update error: " . $e->getMessage());
            }
        }
    }
}

// Format dates nicely
$memberSince = '';
if (!empty($user['created_at'])) {
    $memberSince = date('F j, Y', strtotime($user['created_at']));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .container {
            max-width: 800px;
            margin: 20px auto;
            padding: 0 20px;
        }
        
        .profile-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .profile-header h1 {
            color: #333;
            margin-bottom: 10px;
        }
        
        .profile-header .subtitle {
            color: #666;
            font-size: 1.1rem;
        }
        
        .profile-container {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: 500;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .profile-info {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        
        .profile-info h3 {
            color: #495057;
            margin-bottom: 15px;
            font-size: 1.2rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
        }
        
        .info-label {
            font-weight: 600;
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .info-value {
            color: #333;
            font-size: 1rem;
        }
        
        .role-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .role-admin {
            background-color: #dc3545;
            color: white;
        }
        
        .role-user {
            background-color: #28a745;
            color: white;
        }
        
        .form-section {
            margin-top: 30px;
        }
        
        .form-section h3 {
            color: #495057;
            margin-bottom: 20px;
            font-size: 1.2rem;
            padding-bottom: 10px;
            border-bottom: 2px solid #e9ecef;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-group label {
            font-weight: 600;
            color: #495057;
            margin-bottom: 5px;
            font-size: 0.9rem;
        }
        
        .form-group input {
            padding: 12px;
            border: 2px solid #e9ecef;
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
        }
        
        .form-group input:disabled {
            background-color: #f8f9fa;
            color: #6c757d;
            cursor: not-allowed;
        }
        
        .password-section {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
        }
        
        .password-section h4 {
            color: #495057;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .password-hint {
            font-size: 0.85rem;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background-color: #007bff;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #0056b3;
            transform: translateY(-1px);
        }
        
        .btn-secondary {
            background-color: #6c757d;
            color: white;
            margin-top: 15px;
        }
        
        .btn-secondary:hover {
            background-color: #545b62;
        }
        
        .button-group {
            display: flex;
            gap: 15px;
            margin-top: 25px;
        }
        
        .security-note {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 15px;
            border-radius: 6px;
            margin-top: 20px;
            font-size: 0.9rem;
        }
        
        .security-note h5 {
            margin: 0 0 8px 0;
            font-weight: 600;
        }
        
        @media (max-width: 768px) {
            .container {
                margin: 10px;
                padding: 0 10px;
            }
            
            .profile-container {
                padding: 20px;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .button-group {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
        }
        
        .loading {
            opacity: 0.7;
            pointer-events: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="profile-header">
            <h1>👤 My Profile</h1>
            <p class="subtitle">Manage your account settings and preferences</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="profile-container">
            <!-- Current Profile Information -->
            <div class="profile-info">
                <h3>📋 Current Profile Information</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label">Username</span>
                        <span class="info-value"><?php echo htmlspecialchars($user['username'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Email Address</span>
                        <span class="info-value"><?php echo htmlspecialchars($user['email'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Role</span>
                        <span class="info-value">
                            <span class="role-badge role-<?php echo htmlspecialchars($user['role'] ?? 'user'); ?>">
                                <?php echo htmlspecialchars(ucfirst($user['role'] ?? 'User')); ?>
                            </span>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Member Since</span>
                        <span class="info-value"><?php echo htmlspecialchars($memberSince ?: 'N/A'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Update Form -->
            <form method="POST" id="profileForm" class="form-section">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <h3>✏️ Update Profile</h3>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" 
                               id="username" 
                               name="username" 
                               value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" 
                               required 
                               minlength="3" 
                               maxlength="50">
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" 
                               id="email" 
                               name="email" 
                               value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" 
                               required>
                    </div>
                </div>

                <div class="password-section">
                    <h4>🔒 Password & Security</h4>
                    
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label for="current_password">Current Password *</label>
                            <input type="password" 
                                   id="current_password" 
                                   name="current_password" 
                                   required 
                                   autocomplete="current-password">
                            <div class="password-hint">Required to verify your identity</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <input type="password" 
                                   id="new_password" 
                                   name="new_password" 
                                   minlength="6"
                                   autocomplete="new-password">
                            <div class="password-hint">Leave blank to keep current password</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" 
                                   id="confirm_password" 
                                   name="confirm_password"
                                   autocomplete="new-password">
                            <div class="password-hint">Must match new password</div>
                        </div>
                    </div>
                </div>

                <div class="security-note">
                    <h5>🛡️ Security Tips:</h5>
                    <ul style="margin: 5px 0 0 20px;">
                        <li>Use a strong password with at least 6 characters</li>
                        <li>Avoid using the same password on multiple sites</li>
                        <li>Log out when using shared computers</li>
                    </ul>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn btn-primary">💾 Update Profile</button>
                    <a href="dashboard.php" class="btn btn-secondary">⬅️ Back to Dashboard</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Form validation and UX improvements
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword && newPassword !== confirmPassword) {
                e.preventDefault();
                alert('New passwords do not match!');
                return false;
            }
            
            if (newPassword && newPassword.length < 6) {
                e.preventDefault();
                alert('New password must be at least 6 characters long!');
                return false;
            }
            
            // Add loading state
            const form = this;
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn.textContent;
            
            submitBtn.textContent = '⏳ Updating...';
            submitBtn.disabled = true;
            form.classList.add('loading');
            
            // Reset if there's an error (form doesn't submit)
            setTimeout(() => {
                submitBtn.textContent = originalText;
                submitBtn.disabled = false;
                form.classList.remove('loading');
            }, 10000);
        });
        
        // Password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (newPassword && confirmPassword && newPassword !== confirmPassword) {
                this.setCustomValidity('Passwords do not match');
            } else {
                this.setCustomValidity('');
            }
        });
        
        // Auto-hide success messages
        setTimeout(function() {
            const successAlert = document.querySelector('.alert-success');
            if (successAlert) {
                successAlert.style.opacity = '0';
                successAlert.style.transition = 'opacity 0.3s';
                setTimeout(() => {
                    if (successAlert.parentNode) {
                        successAlert.parentNode.removeChild(successAlert);
                    }
                }, 300);
            }
        }, 5000);
    </script>
</body>
</html>