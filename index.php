<?php
// 1. SAFE REDIRECTS: Start output buffering to prevent "Headers already sent" errors
ob_start(); 

// 2. SAFE SESSIONS: Only start a session if one hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 3. Include your database connection
include 'config.php';

// Include PHPMailer files (required for sending OTP)
require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';

// --- AUTHENTICATION LOGIC (LOGIN, REGISTER & OTP) ---
$auth_message = '';
$auth_status = ''; // 'success' or 'error'
$show_modal = '';  // 'loginModal', 'registerModal', or 'otpModal'

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // STEP 1: Process Registration Request (Send OTP)
    if (isset($_POST['register_request'])) {
        $fullname = trim($_POST['fullname']);
        $phone = trim($_POST['phone']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];

        if ($password !== $confirm_password) {
            $auth_message = "Passwords do not match.";
            $auth_status = "error";
            $show_modal = "registerModal";
        } else {
            // Check if email already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            if (!$stmt) {
                $auth_message = "Database Error: " . $conn->error;
                $auth_status = "error";
                $show_modal = "registerModal";
            } else {
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->store_result();
                
                if ($stmt->num_rows > 0) {
                    $auth_message = "Email is already registered.";
                    $auth_status = "error";
                    $show_modal = "registerModal";
                } else {
                    // Generate 6-digit OTP
                    $otp = rand(100000, 999999);
                    
                    // Store registration data and OTP in session temporarily
                    $_SESSION['temp_reg'] = [
                        'fullname' => $fullname,
                        'phone' => $phone,
                        'email' => $email,
                        'password' => md5($password), // Using md5 to match existing database format
                        'otp' => $otp
                    ];

                    // Send OTP via Email using credentials from actions.php
                    $mail = new PHPMailer\PHPMailer\PHPMailer();
                    try {
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com'; 
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'publicotavern@gmail.com'; 
                        $mail->Password   = 'xcvgrzzsjvnbtsti';   
                        $mail->SMTPSecure = 'tls'; 
                        $mail->Port       = 587;
                        $mail->SMTPOptions = array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true));

                        $mail->setFrom('publicotavern@gmail.com', 'JEJ Surveying');
                        $mail->addAddress($email); 
                        $mail->isHTML(true);
                        $mail->Subject = 'Your Registration OTP';
                        $mail->Body    = "<h3>Verify Your Account</h3><p>Your OTP for registration is: <b>$otp</b></p><p>Please enter this code on the website to complete your registration.</p>";
                        
                        if($mail->send()){
                            $auth_message = "OTP sent to your email. Please verify to continue.";
                            $auth_status = "success";
                            $show_modal = "otpModal";
                        }
                    } catch (Exception $e) {
                        $auth_message = "Failed to send OTP. Please check your internet connection.";
                        $auth_status = "error";
                        $show_modal = "registerModal";
                    }
                }
                $stmt->close();
            }
        }
    } 

    // STEP 2: Verify OTP and Finalize Registration
    elseif (isset($_POST['verify_otp'])) {
        $user_otp = trim($_POST['otp_code']);
        
        if (isset($_SESSION['temp_reg']) && $user_otp == $_SESSION['temp_reg']['otp']) {
            $data = $_SESSION['temp_reg'];
            $role = 'BUYER'; // Default role
            
            $insert_stmt = $conn->prepare("INSERT INTO users (fullname, phone, email, password, role) VALUES (?, ?, ?, ?, ?)");
            
            if (!$insert_stmt) {
                $auth_message = "SQL Error: " . $conn->error;
                $auth_status = "error";
                $show_modal = "otpModal";
            } else {
                $insert_stmt->bind_param("sssss", $data['fullname'], $data['phone'], $data['email'], $data['password'], $role);
                
                if ($insert_stmt->execute()) {
                    unset($_SESSION['temp_reg']); // Clear temporary session data
                    $auth_message = "Registration successful! You can now log in.";
                    $auth_status = "success";
                    $show_modal = "loginModal"; 
                } else {
                    $auth_message = "Error during registration. Please try again.";
                    $auth_status = "error";
                    $show_modal = "otpModal";
                }
                $insert_stmt->close();
            }
        } else {
            $auth_message = "Invalid OTP code. Please check your email.";
            $auth_status = "error";
            $show_modal = "otpModal";
        }
    }
    
    // Process Login
    elseif (isset($_POST['login'])) {
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        $stmt = $conn->prepare("SELECT id, fullname, password, role FROM users WHERE email = ?");
        
        if (!$stmt) {
            $auth_message = "Database Error: " . $conn->error;
            $auth_status = "error";
            $show_modal = "loginModal";
        } else {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($row = $result->fetch_assoc()) {
                if (md5($password) === $row['password']) { // Evaluate with md5()
                    $_SESSION['user_id'] = $row['id'];
                    $_SESSION['fullname'] = $row['fullname'];
                    $_SESSION['role'] = $row['role'];
                    
                    header("Location: index.php");
                    exit;
                } else {
                    $auth_message = "Invalid password.";
                    $auth_status = "error";
                    $show_modal = "loginModal";
                }
            } else {
                $auth_message = "No account found with that email.";
                $auth_status = "error";
                $show_modal = "loginModal";
            }
            $stmt->close();
        }
    }
}

// --- NOTIFICATION CHECK LOGIC ---
$unread_count = 0;
if (isset($_SESSION['user_id'])) {
    $uid = $_SESSION['user_id'];
    $notif_stmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    if ($notif_stmt) {
        $notif_stmt->bind_param("i", $uid);
        $notif_stmt->execute();
        $notif_stmt->bind_result($unread_count);
        $notif_stmt->fetch();
        $notif_stmt->close();
    }
}

// --- FETCH EXISTING LOCATIONS FOR DROPDOWN ---
$locations = [];
$loc_result = $conn->query("SELECT DISTINCT location FROM lots WHERE location IS NOT NULL AND location != ''");
if ($loc_result) { while($row = $loc_result->fetch_assoc()) { $locations[$row['location']] = $row['location']; } }
$phase_result = $conn->query("SELECT DISTINCT name FROM phases WHERE name IS NOT NULL AND name != ''");
if ($phase_result) { while($row = $phase_result->fetch_assoc()) { $locations[$row['name']] = $row['name']; } }
sort($locations);

// --- SEARCH LOGIC ---
$where_clauses = ["1=1"];
$params = [];
$types = "";

if(!empty($_GET['q'])){
    $q = "%" . $_GET['q'] . "%";
    $where_clauses[] = "(l.location LIKE ? OR p.name LIKE ?)";
    $params[] = $q; $params[] = $q;
    $types .= "ss";
}
if(!empty($_GET['status']) && $_GET['status'] != 'ALL'){
    $where_clauses[] = "l.status = ?";
    $params[] = $_GET['status'];
    $types .= "s";
}

$where_sql = implode(" AND ", $where_clauses);
$query = "SELECT l.*, p.name as phase_name 
          FROM lots l 
          LEFT JOIN phases p ON l.phase_id = p.id 
          WHERE $where_sql 
          ORDER BY l.status = 'AVAILABLE' DESC, l.id DESC";

$stmt = $conn->prepare($query);
if(!empty($params)){ $stmt->bind_param($types, ...$params); }
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JEJ Surveying Services | Find Your Dream Property</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;700;800;900&family=Open+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/modern.css">
    
    <style>
        :root { --primary: #2F855A; --secondary: #48BB78; --dark: #22543D; --light: #F0FFF4; }
        /* Existing CSS styles omitted for brevity, identical to your original index.php */
        .notification-bell { position: relative; color: #4A5568; font-size: 20px; text-decoration: none; transition: color 0.3s ease; }
        .notification-bell:hover { color: var(--primary); }
        .notification-dot { position: absolute; top: -2px; right: -4px; width: 10px; height: 10px; background-color: #E53E3E; border-radius: 50%; border: 2px solid white; }
        .profile-dropdown-container { position: relative; display: inline-block; }
        .profile-trigger { display: flex; align-items: center; gap: 12px; background: none; border: none; cursor: pointer; padding: 5px 10px; border-radius: 30px; transition: background 0.2s ease; font-family: inherit; }
        .profile-dropdown-menu { display: none; position: absolute; top: 110%; right: 0; background: white; min-width: 220px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); border: 1px solid #E2E8F0; overflow: hidden; z-index: 100; }
        .profile-dropdown-menu.active { display: block; animation: fadeInDown 0.2s ease; }
        .profile-dropdown-item { display: flex; align-items: center; gap: 12px; padding: 14px 20px; text-decoration: none; color: #4A5568; font-size: 14px; font-weight: 600; transition: all 0.2s; }
        .profile-dropdown-item.logout-btn { color: #E53E3E; border-top: 1px solid #EDF2F7; }
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(26, 32, 44, 0.7); backdrop-filter: blur(5px); z-index: 1000; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.3s ease; padding: 20px; box-sizing: border-box; }
        .modal-overlay.active { display: flex; opacity: 1; }
        .modal-content { background: white; display: flex; flex-direction: row; border-radius: 24px; width: 100%; max-width: 950px; position: relative; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); transform: translateY(30px) scale(0.98); transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1); overflow: hidden; }
        .modal-overlay.active .modal-content { transform: translateY(0) scale(1); }
        .modal-close { position: absolute; top: 20px; right: 25px; background: rgba(255, 255, 255, 0.8); border: none; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer; color: #4A5568; z-index: 1001; }
        .modal-left-pic { flex: 1; background-image: url('image_01a606.jpg'); background-color: var(--primary); background-size: cover; background-position: center; position: relative; min-height: 400px; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 40px; }
        .modal-left-pic::before { content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(34, 84, 61, 0.65); z-index: 1; }
        .modal-pic-text { position: relative; z-index: 10; color: white; }
        .modal-right-form { flex: 1.2; padding: 45px 50px; display: flex; flex-direction: column; justify-content: center; background: white; }
        .modal-title { font-family: 'Montserrat', sans-serif; font-size: 28px; font-weight: 800; color: #2D3748; margin-bottom: 8px; }
        .modal-subtitle { color: #718096; font-size: 0.95rem; margin-bottom: 30px; }
        .modal-form-group { margin-bottom: 20px; }
        .modal-form-row { display: flex; gap: 15px; margin-bottom: 20px; }
        .modal-form-row > div { flex: 1; }
        .modal-form-label { display: block; margin-bottom: 8px; font-size: 0.9rem; font-weight: 600; color: #4A5568; }
        .modal-input { width: 100%; padding: 14px 18px 14px 48px; border: 2px solid #E2E8F0; border-radius: 12px; outline: none; background: #F7FAFC; font-size: 0.95rem; box-sizing: border-box; }
        .btn-modal-submit { background: var(--primary); color: white; border: none; padding: 16px; width: 100%; border-radius: 12px; font-size: 1.05rem; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .alert-box { padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; text-align: center; }
        .alert-error { background: #FED7D7; color: #C53030; border: 1px solid #FEB2B2; }
        .alert-success { background: #C6F6D5; color: #2F855A; border: 1px solid #9AE6B4; }
    </style>
</head>
<body>

    <nav class="nav">
        <div class="brand-wrapper">
            <a href="index.php" style="display: flex; align-items: center; gap: 10px; text-decoration: none;">
                <img src="assets/logo.png" alt="JEJ Logo" style="height: 45px; border-radius: 6px;">
                <span class="nav-brand">JEJ Surveying Services</span>
            </a>
        </div>
        
        <div class="nav-links desktop-only">
            <a href="index.php" class="active">Properties</a>
            <a href="contact.php">Contact</a>
        </div>

        <div class="user-menu">
            <?php if(isset($_SESSION['user_id'])): ?>
                <div style="display:flex; align-items:center; gap:20px;">
                    <a href="notifications.php" class="notification-bell">
                        <i class="fa-regular fa-bell"></i>
                        <?php if($unread_count > 0): ?> <span class="notification-dot"></span> <?php endif; ?>
                    </a>
                    <div class="profile-dropdown-container">
                        <button class="profile-trigger" id="profileBtn">
                            <div style="text-align: right;">
                                <span style="display: block; font-weight: 700; font-size: 14px; color: #2D3748;"><?= htmlspecialchars($_SESSION['fullname']) ?></span>
                                <span style="display: block; font-size: 11px; color: var(--primary); font-weight: 600;"><?= $_SESSION['role'] ?></span>
                            </div>
                            <div class="avatar-circle" style="background: var(--primary); color: white; border-radius: 50%; width: 35px; height: 35px; display: flex; align-items: center; justify-content: center; font-weight: bold;">
                                <?= strtoupper(substr($_SESSION['fullname'], 0, 1)) ?>
                            </div>
                        </button>
                        <div class="profile-dropdown-menu" id="profileDropdown">
                            <a href="profile.php" class="profile-dropdown-item"><i class="fa-regular fa-id-badge"></i> My Profile</a>
                            <?php if(in_array($_SESSION['role'], ['SUPER ADMIN', 'ADMIN', 'MANAGER'])): ?>
                                <a href="admin.php" class="profile-dropdown-item"><i class="fa-solid fa-shield-halved"></i> Admin Panel</a>
                            <?php else: ?>
                                <a href="my_reservations.php" class="profile-dropdown-item"><i class="fa-solid fa-file-contract"></i> My Reservations</a>
                            <?php endif; ?>
                            <a href="logout.php" class="profile-dropdown-item logout-btn"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <button onclick="openModal('loginModal')" style="font-weight: 700; background: none; border: none; cursor: pointer; padding: 10px 20px;">Login</button>
                <button onclick="openModal('registerModal')" class="search-btn" style="padding: 10px 25px; border-radius: 30px; cursor: pointer; background: var(--primary); color: white; border: none;">Get Started</button>
            <?php endif; ?>
        </div>
    </nav>

    <header class="hero">
        <h1>Find Your Realty</h1>
        <p>Discover sustainable lots and build your future home in nature.</p>
        <form class="search-box" method="GET" action="index.php">
            <div class="search-input-group">
                <i class="fa-solid fa-location-dot"></i>
                <select name="q" class="search-input">
                    <option value="">Any Location / Area</option>
                    <?php foreach($locations as $loc): ?>
                        <option value="<?= htmlspecialchars($loc) ?>" <?= (($_GET['q']??'') == $loc) ? 'selected' : '' ?>><?= htmlspecialchars($loc) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="search-btn">Search <i class="fa-solid fa-arrow-right"></i></button>
        </form>
    </header>

    <div class="container" id="results">
        <h2 class="section-title"><?= !empty($_GET['q']) ? 'Search Results' : 'Latest Opportunities' ?></h2>
        <div class="property-grid">
            <?php if($result->num_rows > 0): ?>
                <?php while($row = $result->fetch_assoc()): ?>
                <a href="lot_details.php?id=<?= $row['id'] ?>" class="prop-card">
                    <div class="prop-img-box">
                        <img src="<?= $row['lot_image'] ? 'uploads/'.$row['lot_image'] : 'assets/default_lot.jpg' ?>" class="prop-img">
                        <span class="prop-badge badge-<?= $row['status'] ?>"><?= $row['status'] ?></span>
                    </div>
                    <div class="prop-info">
                        <div class="prop-loc"><i class="fa-solid fa-map-pin"></i> <?= htmlspecialchars($row['location'] ?: $row['phase_name']) ?></div>
                        <h3 class="prop-title">Block <?= $row['block_no'] ?>, Lot <?= $row['lot_no'] ?></h3>
                        <div class="prop-price">₱<?= number_format($row['total_price']) ?></div>
                    </div>
                </a>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="grid-column: 1/-1; text-align: center; padding: 60px;">No properties found</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="modal-overlay" id="loginModal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal('loginModal')"><i class="fa-solid fa-xmark"></i></button>
            <div class="modal-left-pic">
                <div class="modal-pic-text">
                    <h3>"Nature is not a place to visit, it is home."</h3>
                    <p>Log in to manage your reservations.</p>
                </div>
            </div>
            <div class="modal-right-form">
                <h2 class="modal-title">Sign In</h2>
                <p class="modal-subtitle">Welcome back to JEJ Realty.</p>
                <?php if ($show_modal == 'loginModal' && !empty($auth_message)): ?>
                    <div class="alert-box alert-<?= $auth_status ?>"><?= htmlspecialchars($auth_message) ?></div>
                <?php endif; ?>
                <form action="index.php" method="POST">
                    <div class="modal-form-group">
                        <label class="modal-form-label">Email Address</label>
                        <input type="email" name="email" class="modal-input" placeholder="juan@example.com" required>
                    </div>
                    <div class="modal-form-group">
                        <label class="modal-form-label">Password</label>
                        <input type="password" name="password" class="modal-input" placeholder="Enter password" required>
                    </div>
                    <button type="submit" name="login" class="btn-modal-submit">Secure Login <i class="fa-solid fa-arrow-right-to-bracket"></i></button>
                </form>
                <div class="modal-footer-text">Don't have an account? <a href="#" onclick="switchModal('loginModal', 'registerModal')">Join now</a></div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="registerModal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal('registerModal')"><i class="fa-solid fa-xmark"></i></button>
            <div class="modal-left-pic">
                <div class="modal-pic-text">
                    <h3>"Start your new journey."</h3>
                    <p>Register to reserve your dream lot.</p>
                </div>
            </div>
            <div class="modal-right-form">
                <h2 class="modal-title">Create Account</h2>
                <p class="modal-subtitle">We will send an OTP to your email for verification.</p>
                <?php if ($show_modal == 'registerModal' && !empty($auth_message)): ?>
                    <div class="alert-box alert-<?= $auth_status ?>"><?= htmlspecialchars($auth_message) ?></div>
                <?php endif; ?>
                <form action="index.php" method="POST" onsubmit="return validatePassword()">
                    <div class="modal-form-row">
                        <div>
                            <label class="modal-form-label">Full Name</label>
                            <input type="text" name="fullname" class="modal-input" placeholder="Juan Dela Cruz" required>
                        </div>
                        <div>
                            <label class="modal-form-label">Phone</label>
                            <input type="text" name="phone" class="modal-input" placeholder="0912 345 6789" required>
                        </div>
                    </div>
                    <div class="modal-form-group">
                        <label class="modal-form-label">Email Address</label>
                        <input type="email" name="email" class="modal-input" placeholder="juan@example.com" required>
                    </div>
                    <div class="modal-form-row">
                        <div>
                            <label class="modal-form-label">Password</label>
                            <input type="password" name="password" id="reg_pass" class="modal-input" required>
                        </div>
                        <div>
                            <label class="modal-form-label">Confirm</label>
                            <input type="password" name="confirm_password" id="reg_confirm" class="modal-input" required>
                        </div>
                    </div>
                    <button type="submit" name="register_request" class="btn-modal-submit">Send OTP <i class="fa-solid fa-paper-plane"></i></button>
                </form>
                <div class="modal-footer-text">Already a member? <a href="#" onclick="switchModal('registerModal', 'loginModal')">Sign in</a></div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="otpModal">
        <div class="modal-content" style="max-width: 500px;">
            <button class="modal-close" onclick="closeModal('otpModal')"><i class="fa-solid fa-xmark"></i></button>
            <div class="modal-right-form" style="flex: 1; padding: 40px;">
                <h2 class="modal-title">Verify Email</h2>
                <p class="modal-subtitle">Enter the 6-digit code sent to your email.</p>
                <?php if ($show_modal == 'otpModal' && !empty($auth_message)): ?>
                    <div class="alert-box alert-<?= $auth_status ?>"><?= htmlspecialchars($auth_message) ?></div>
                <?php endif; ?>
                <form action="index.php" method="POST">
                    <div class="modal-form-group">
                        <input type="text" name="otp_code" class="modal-input" placeholder="000000" maxlength="6" style="text-align: center; letter-spacing: 5px; font-size: 24px; padding-left: 18px;" required>
                    </div>
                    <button type="submit" name="verify_otp" class="btn-modal-submit">Verify & Register <i class="fa-solid fa-check-circle"></i></button>
                </form>
                <div class="modal-footer-text">Didn't receive it? <a href="#" onclick="switchModal('otpModal', 'registerModal')">Try again</a></div>
            </div>
        </div>
    </div>

    <footer class="footer">
        <p>&copy; <?= date('Y') ?> JEJ Surveying Services. All Rights Reserved.</p>
    </footer>

    <script>
        function validatePassword() {
            var pass = document.getElementById('reg_pass').value;
            var confirm = document.getElementById('reg_confirm').value;
            if(pass !== confirm) {
                alert("Passwords do not match.");
                return false;
            }
            return true;
        }

        function openModal(modalId) { document.getElementById(modalId).classList.add('active'); document.body.style.overflow = 'hidden'; }
        function closeModal(modalId) { document.getElementById(modalId).classList.remove('active'); document.body.style.overflow = 'auto'; }
        function switchModal(closeId, openId) {
            document.getElementById(closeId).classList.remove('active');
            setTimeout(() => { document.getElementById(openId).classList.add('active'); }, 200);
        }

        window.addEventListener('click', function(event) {
            if (event.target.classList.contains('modal-overlay')) {
                event.target.classList.remove('active');
                document.body.style.overflow = 'auto';
            }
        });

        document.addEventListener("DOMContentLoaded", function() {
            <?php if (!empty($show_modal)): ?>
                openModal('<?= $show_modal ?>');
            <?php endif; ?>

            const profileBtn = document.getElementById('profileBtn');
            const profileDropdown = document.getElementById('profileDropdown');
            if (profileBtn) {
                profileBtn.addEventListener('click', function(e) { e.stopPropagation(); profileDropdown.classList.toggle('active'); });
                document.addEventListener('click', function() { profileDropdown.classList.remove('active'); });
            }
        });
    </script>
</body>
</html>
