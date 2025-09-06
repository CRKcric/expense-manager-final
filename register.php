<?php
session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

// Regenerate session ID for security
session_regenerate_id(true);
require 'db.php';

$message = "";
$messageType = "";

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Rate limiting - simple implementation
$rate_limit_key = 'register_attempts_' . $_SERVER['REMOTE_ADDR'];
if (!isset($_SESSION[$rate_limit_key])) {
    $_SESSION[$rate_limit_key] = ['count' => 0, 'last_attempt' => time()];
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Check rate limiting
    $current_time = time();
    $rate_data = $_SESSION[$rate_limit_key];
    
    if ($current_time - $rate_data['last_attempt'] < 60) { // 1 minute cooldown
        if ($rate_data['count'] >= 5) {
            $message = "Too many registration attempts. Please wait a minute before trying again.";
            $messageType = "error";
        }
    } else {
        // Reset counter after cooldown
        $_SESSION[$rate_limit_key] = ['count' => 0, 'last_attempt' => $current_time];
    }
    
    if (empty($message)) {
        // Validate CSRF token
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $message = "Invalid request. Please try again.";
            $messageType = "error";
        } else {
            // Sanitize and validate input
            $username = filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING);
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
            $password = $_POST['password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            $terms_agreed = isset($_POST['terms_agreed']);
            
            // Comprehensive validation
            if (empty($username) || empty($email) || empty($password) || empty($confirm_password)) {
                $message = "All fields are required.";
                $messageType = "error";
            } elseif (!$email) {
                $message = "Please enter a valid email address.";
                $messageType = "error";
            } elseif (strlen($username) < 3 || strlen($username) > 50) {
                $message = "Username must be between 3 and 50 characters.";
                $messageType = "error";
            } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $username)) {
                $message = "Username can only contain letters, numbers, underscores, and hyphens.";
                $messageType = "error";
            } elseif (strlen($password) < 8) {
                $message = "Password must be at least 8 characters long.";
                $messageType = "error";
            } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/', $password)) {
                $message = "Password must contain at least one uppercase letter, one lowercase letter, and one number.";
                $messageType = "error";
            } elseif ($password !== $confirm_password) {
                $message = "Passwords do not match.";
                $messageType = "error";
            } elseif (!$terms_agreed) {
                $message = "You must agree to the terms and conditions.";
                $messageType = "error";
            } else {
                try {
                    // Check for existing username or email
                    $stmt = $pdo->prepare("SELECT username, email FROM users WHERE username = ? OR email = ?");
                    $stmt->execute([$username, $email]);
                    $existing_user = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($existing_user) {
                        if ($existing_user['username'] === $username) {
                            $message = "Username is already taken. Please choose a different one.";
                        } else {
                            $message = "Email is already registered. Please use a different email or try logging in.";
                        }
                        $messageType = "error";
                    } else {
                        // Hash password with strong settings
                        $hashed_password = password_hash($password, PASSWORD_ARGON2ID, [
                            'memory_cost' => 65536, // 64 MB
                            'time_cost' => 4,       // 4 iterations
                            'threads' => 3,        // 3 threads
                        ]);
                        $stmt = $pdo->prepare("
                        INSERT INTO users (username, email, password, role, created_at) 
                        VALUES (?, ?, ?, 'user', NOW())");
                       
                        
                        $stmt->execute([$username, $email, $hashed_password]);
                        $user_id = $pdo->lastInsertId();
                        
                        // Set session variables
                        $_SESSION['user_id'] = $user_id;
                        $_SESSION['username'] = $username;
                        $_SESSION['role'] = 'user';
                        
                        // Generate new CSRF token for the new session
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        
                        // Log successful registration
                        error_log("New user registered: $username (ID: $user_id) from IP: {$_SERVER['REMOTE_ADDR']}");
                        
                        // Set welcome message for dashboard
                        $_SESSION['welcome_message'] = "Welcome to Expense Manager, $username! Your account has been created successfully.";
                        
                        // Redirect to dashboard
                        header('Location: dashboard.php');
                        exit();
                    }
                } catch (PDOException $e) {
                    $message = "Registration failed due to a system error. Please try again later.";
                    $messageType = "error";
                    error_log("Registration error: " . $e->getMessage());
                }
            }
            
            // Increment rate limiting counter
            $_SESSION[$rate_limit_key]['count']++;
            $_SESSION[$rate_limit_key]['last_attempt'] = $current_time;
        }
    }
    
    // Generate new CSRF token after POST request
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - Expense Manager</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        .container {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 450px;
            margin: 20px;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .header h1 {
            color: #333;
            margin: 0 0 10px 0;
            font-size: 2rem;
            font-weight: 700;
        }
        
        .header p {
            color: #666;
            margin: 0;
            font-size: 1rem;
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: 500;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .form-group input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s, box-shadow 0.3s;
            box-sizing: border-box;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
        }
        
        .form-group input.error {
            border-color: #dc3545;
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
        }
        
        .form-group input.success {
            border-color: #28a745;
            box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.1);
        }
        
        .password-strength {
            margin-top: 8px;
            font-size: 0.8rem;
        }
        
        .strength-bar {
            height: 4px;
            background-color: #e9ecef;
            border-radius: 2px;
            margin: 5px 0;
            overflow: hidden;
        }
        
        .strength-fill {
            height: 100%;
            transition: width 0.3s, background-color 0.3s;
            width: 0%;
        }
        
        .strength-weak .strength-fill {
            background-color: #dc3545;
            width: 25%;
        }
        
        .strength-fair .strength-fill {
            background-color: #ffc107;
            width: 50%;
        }
        
        .strength-good .strength-fill {
            background-color: #17a2b8;
            width: 75%;
        }
        
        .strength-strong .strength-fill {
            background-color: #28a745;
            width: 100%;
        }
        
        .password-requirements {
            margin-top: 8px;
            font-size: 0.8rem;
            color: #666;
        }
        
        .password-requirements ul {
            margin: 5px 0;
            padding-left: 20px;
        }
        
        .password-requirements li {
            margin: 2px 0;
        }
        
        .requirement-met {
            color: #28a745;
        }
        
        .requirement-unmet {
            color: #dc3545;
        }
        
        .checkbox-group {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin: 20px 0;
        }
        
        .checkbox-group input[type="checkbox"] {
            margin: 0;
            width: auto;
            flex-shrink: 0;
        }
        
        .checkbox-group label {
            margin: 0;
            font-size: 0.9rem;
            line-height: 1.4;
        }
        
        .checkbox-group a {
            color: #007bff;
            text-decoration: none;
        }
        
        .checkbox-group a:hover {
            text-decoration: underline;
        }
        
        .btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }
        
        .btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 123, 255, 0.3);
        }
        
        .btn:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .login-link {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
        }
        
        .login-link p {
            color: #666;
            margin: 0;
        }
        
        .login-link a {
            color: #007bff;
            text-decoration: none;
            font-weight: 600;
        }
        
        .login-link a:hover {
            text-decoration: underline;
        }
        
        .form-footer {
            text-align: center;
            margin-top: 20px;
            font-size: 0.8rem;
            color: #666;
        }
        
        @media (max-width: 480px) {
            .container {
                margin: 10px;
                padding: 30px 20px;
            }
            
            .header h1 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🚀 Create Account</h1>
            <p>Join thousands of users managing their expenses smartly</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" id="registrationForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" 
                       id="username" 
                       name="username" 
                       required 
                       minlength="3" 
                       maxlength="50"
                       pattern="[a-zA-Z0-9_-]+"
                       value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                <div class="form-feedback" id="username-feedback"></div>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" 
                       id="email" 
                       name="email" 
                       required
                       value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                <div class="form-feedback" id="email-feedback"></div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" 
                       id="password" 
                       name="password" 
                       required 
                       minlength="8">
                <div class="password-strength" id="password-strength">
                    <div class="strength-bar">
                        <div class="strength-fill"></div>
                    </div>
                    <span class="strength-text">Password strength: <span id="strength-level">Too short</span></span>
                </div>
                <div class="password-requirements">
                    <ul id="password-requirements">
                        <li id="req-length" class="requirement-unmet">At least 8 characters</li>
                        <li id="req-uppercase" class="requirement-unmet">One uppercase letter</li>
                        <li id="req-lowercase" class="requirement-unmet">One lowercase letter</li>
                        <li id="req-number" class="requirement-unmet">One number</li>
                    </ul>
                </div>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" 
                       id="confirm_password" 
                       name="confirm_password" 
                       required>
                <div class="form-feedback" id="confirm-password-feedback"></div>
            </div>

            <div class="checkbox-group">
                <input type="checkbox" id="terms_agreed" name="terms_agreed" required>
                <label for="terms_agreed">
                    I agree to the <a href="#" onclick="showTerms()">Terms of Service</a> 
                    and <a href="#" onclick="showPrivacy()">Privacy Policy</a>
                </label>
            </div>

            <button type="submit" class="btn" id="submit-btn">
                Create My Account
            </button>
        </form>

        <div class="login-link">
            <p>Already have an account? <a href="login.php">Sign in here</a></p>
        </div>

        <div class="form-footer">
            <p>By creating an account, you'll be able to track expenses, set budgets, and manage your finances effectively.</p>
        </div>
    </div>

    <script>
        const form = document.getElementById('registrationForm');
        const passwordInput = document.getElementById('password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const usernameInput = document.getElementById('username');
        const emailInput = document.getElementById('email');
        const submitBtn = document.getElementById('submit-btn');

        // Password strength checker
        function checkPasswordStrength(password) {
            const requirements = {
                length: password.length >= 8,
                uppercase: /[A-Z]/.test(password),
                lowercase: /[a-z]/.test(password),
                number: /\d/.test(password)
            };

            // Update requirement indicators
            document.getElementById('req-length').className = requirements.length ? 'requirement-met' : 'requirement-unmet';
            document.getElementById('req-uppercase').className = requirements.uppercase ? 'requirement-met' : 'requirement-unmet';
            document.getElementById('req-lowercase').className = requirements.lowercase ? 'requirement-met' : 'requirement-unmet';
            document.getElementById('req-number').className = requirements.number ? 'requirement-met' : 'requirement-unmet';

            const metRequirements = Object.values(requirements).filter(Boolean).length;
            const strengthBar = document.querySelector('.strength-bar');
            const strengthLevel = document.getElementById('strength-level');

            if (password.length === 0) {
                strengthBar.className = 'strength-bar';
                strengthLevel.textContent = 'Enter password';
                return false;
            } else if (metRequirements < 2) {
                strengthBar.className = 'strength-bar strength-weak';
                strengthLevel.textContent = 'Weak';
                return false;
            } else if (metRequirements < 3) {
                strengthBar.className = 'strength-bar strength-fair';
                strengthLevel.textContent = 'Fair';
                return false;
            } else if (metRequirements < 4) {
                strengthBar.className = 'strength-bar strength-good';
                strengthLevel.textContent = 'Good';
                return true;
            } else {
                strengthBar.className = 'strength-bar strength-strong';
                strengthLevel.textContent = 'Strong';
                return true;
            }
        }

        // Real-time password validation
        passwordInput.addEventListener('input', function() {
            const isStrong = checkPasswordStrength(this.value);
            this.className = isStrong ? 'success' : (this.value.length > 0 ? 'error' : '');
            
            // Also check confirm password if it has value
            if (confirmPasswordInput.value) {
                validatePasswordMatch();
            }
        });

        // Confirm password validation
        function validatePasswordMatch() {
            const feedback = document.getElementById('confirm-password-feedback');
            if (confirmPasswordInput.value === '') {
                confirmPasswordInput.className = '';
                feedback.textContent = '';
            } else if (passwordInput.value === confirmPasswordInput.value) {
                confirmPasswordInput.className = 'success';
                feedback.textContent = '✓ Passwords match';
                feedback.style.color = '#28a745';
            } else {
                confirmPasswordInput.className = 'error';
                feedback.textContent = '✗ Passwords do not match';
                feedback.style.color = '#dc3545';
            }
        }

        confirmPasswordInput.addEventListener('input', validatePasswordMatch);

        // Username validation
        usernameInput.addEventListener('input', function() {
            const feedback = document.getElementById('username-feedback');
            const value = this.value;
            
            if (value.length === 0) {
                this.className = '';
                feedback.textContent = '';
            } else if (value.length < 3) {
                this.className = 'error';
                feedback.textContent = 'Username must be at least 3 characters';
                feedback.style.color = '#dc3545';
            } else if (!/^[a-zA-Z0-9_-]+$/.test(value)) {
                this.className = 'error';
                feedback.textContent = 'Only letters, numbers, underscores, and hyphens allowed';
                feedback.style.color = '#dc3545';
            } else {
                this.className = 'success';
                feedback.textContent = '✓ Username looks good';
                feedback.style.color = '#28a745';
            }
        });

        // Email validation
        emailInput.addEventListener('input', function() {
            const feedback = document.getElementById('email-feedback');
            const value = this.value;
            
            if (value.length === 0) {
                this.className = '';
                feedback.textContent = '';
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                this.className = 'error';
                feedback.textContent = 'Please enter a valid email address';
                feedback.style.color = '#dc3545';
            } else {
                this.className = 'success';
                feedback.textContent = '✓ Email format is valid';
                feedback.style.color = '#28a745';
            }
        });

        // Form submission
        form.addEventListener('submit', function(e) {
            // Final validation
            const isValid = form.checkValidity() && 
                           checkPasswordStrength(passwordInput.value) &&
                           passwordInput.value === confirmPasswordInput.value;
            
            if (!isValid) {
                e.preventDefault();
                return false;
            }

            // Add loading state
            submitBtn.textContent = '⏳ Creating Account...';
            submitBtn.disabled = true;
            
            // Reset on error (if form doesn't actually submit)
            setTimeout(() => {
                submitBtn.textContent = 'Create My Account';
                submitBtn.disabled = false;
            }, 10000);
        });

        // Terms and Privacy modals (placeholder functions)
        function showTerms() {
            alert('Terms of Service:\n\n1. Use the service responsibly\n2. Keep your account secure\n3. Respect other users\n4. Follow applicable laws\n\n(This is a demo - implement proper modal)');
        }

        function showPrivacy() {
            alert('Privacy Policy:\n\n1. We protect your personal information\n2. We don\'t sell your data\n3. We use secure encryption\n4. You can delete your account anytime\n\n(This is a demo - implement proper modal)');
        }
    </script>
</body>
</html>