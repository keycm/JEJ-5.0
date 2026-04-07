<?php
// 1. SAFE REDIRECTS: Start output buffering to prevent "Headers already sent" errors
ob_start(); 

// 2. SAFE SESSIONS: Only start a session if one hasn't been started yet
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 3. Include your database connection
include 'config.php';

// --- AUTHENTICATION LOGIC (LOGIN & REGISTER) ---
$auth_message = '';
$auth_status = ''; // 'success' or 'error'
$show_modal = '';  // 'loginModal' or 'registerModal'

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // Process Registration
    if (isset($_POST['register'])) {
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
                $auth_message = "Database Error: " . $conn->error . " (Did you create the users table?)";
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
                    // [FIX 1]: Hash password using md5 to match accounts.php and database column length
                    $hashed_password = md5($password);
                    
                    // [FIX 2]: Changed default role from 'USER' to 'BUYER' to match accounts.php roles
                    $role = 'BUYER'; 
                    
                    $insert_stmt = $conn->prepare("INSERT INTO users (fullname, phone, email, password, role) VALUES (?, ?, ?, ?, ?)");
                    
                    if (!$insert_stmt) {
                        $auth_message = "SQL Error: Ensure your users table has fullname, phone, email, password, and role columns. " . $conn->error;
                        $auth_status = "error";
                        $show_modal = "registerModal";
                    } else {
                        $insert_stmt->bind_param("sssss", $fullname, $phone, $email, $hashed_password, $role);
                        
                        if ($insert_stmt->execute()) {
                            $auth_message = "Registration successful! You can now log in.";
                            $auth_status = "success";
                            $show_modal = "loginModal"; // Open login modal automatically
                        } else {
                            $auth_message = "Error during registration. Please try again.";
                            $auth_status = "error";
                            $show_modal = "registerModal";
                        }
                        $insert_stmt->close();
                    }
                }
                $stmt->close();
            }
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
                // [FIX 3]: Evaluate with md5() instead of password_verify() to process the login successfully
                if (md5($password) === $row['password']) {
                    // Set session variables
                    $_SESSION['user_id'] = $row['id'];
                    $_SESSION['fullname'] = $row['fullname'];
                    $_SESSION['role'] = $row['role'];
                    
                    // Redirect safely to clear POST data and refresh UI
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
        :root {
            --primary: #2F855A;   
            --secondary: #48BB78; 
            --dark: #22543D;      
            --light: #F0FFF4;     
        }

        .notification-bell { position: relative; color: #4A5568; font-size: 20px; text-decoration: none; transition: color 0.3s ease; }
        .notification-bell:hover { color: var(--primary); }
        .notification-dot { position: absolute; top: -2px; right: -4px; width: 10px; height: 10px; background-color: #E53E3E; border-radius: 50%; border: 2px solid white; }

        .profile-dropdown-container { position: relative; display: inline-block; }
        .profile-trigger { display: flex; align-items: center; gap: 12px; background: none; border: none; cursor: pointer; padding: 5px 10px; border-radius: 30px; transition: background 0.2s ease; font-family: inherit; }
        .profile-trigger:hover { background: #F7FAFC; }
        .profile-dropdown-menu { display: none; position: absolute; top: 110%; right: 0; background: white; min-width: 220px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); border: 1px solid #E2E8F0; overflow: hidden; z-index: 100; }
        .profile-dropdown-menu.active { display: block; animation: fadeInDown 0.2s ease; }
        @keyframes fadeInDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .profile-dropdown-item { display: flex; align-items: center; gap: 12px; padding: 14px 20px; text-decoration: none; color: #4A5568; font-size: 14px; font-weight: 600; transition: all 0.2s; }
        .profile-dropdown-item i { font-size: 16px; width: 20px; text-align: center; color: #718096; }
        .profile-dropdown-item:hover { background: #F7FAFC; color: var(--primary); }
        .profile-dropdown-item:hover i { color: var(--primary); }
        .profile-dropdown-item.logout-btn { color: #E53E3E; border-top: 1px solid #EDF2F7; }
        .profile-dropdown-item.logout-btn i { color: #E53E3E; }
        .profile-dropdown-item.logout-btn:hover { background: #FFF5F5; }

        /* ========================================================
           MODAL UI
           ======================================================== */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(26, 32, 44, 0.7); backdrop-filter: blur(5px);
            z-index: 1000; align-items: center; justify-content: center;
            opacity: 0; transition: opacity 0.3s ease; padding: 20px; box-sizing: border-box;
        }
        .modal-overlay.active { display: flex; opacity: 1; }
        
        .modal-content {
            background: white; display: flex; flex-direction: row; border-radius: 24px; 
            width: 100%; max-width: 950px; position: relative; 
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
            transform: translateY(30px) scale(0.98); transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            overflow: hidden; 
        }
        .modal-overlay.active .modal-content { transform: translateY(0) scale(1); }

        .modal-close {
            position: absolute; top: 20px; right: 25px; background: rgba(255, 255, 255, 0.8); 
            border: none; width: 36px; height: 36px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; cursor: pointer; color: #4A5568; transition: all 0.2s ease; z-index: 1001; 
        }
        .modal-close:hover { color: #E53E3E; background: white; transform: rotate(90deg); }
        
        .modal-left-pic {
            flex: 1;
            background-image: url('image_01a606.jpg'); 
            background-color: var(--primary); 
            background-size: cover;
            background-position: center;
            position: relative;
            min-height: 400px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 40px;
        }
        .modal-left-pic::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(34, 84, 61, 0.65);
            z-index: 1;
        }
        .modal-pic-text { position: relative; z-index: 10; color: white; }
        .modal-pic-text h3 {
            font-family: 'Montserrat', sans-serif; font-size: 2rem; margin: 0 0 15px 0;
            line-height: 1.3; text-shadow: 0 2px 4px rgba(0,0,0,0.4);
        }
        .modal-pic-text p {
            font-size: 1.05rem; margin: 0; opacity: 0.95; line-height: 1.6;
            text-shadow: 0 1px 3px rgba(0,0,0,0.4); font-style: italic;
        }

        .modal-right-form {
            flex: 1.2; padding: 45px 50px; display: flex; flex-direction: column;
            justify-content: center; background: white;
        }

        .modal-title { font-family: 'Montserrat', sans-serif; font-size: 28px; font-weight: 800; color: #2D3748; margin-top: 0; margin-bottom: 8px; }
        .modal-subtitle { color: #718096; font-size: 0.95rem; margin-bottom: 30px; line-height: 1.5; }

        .modal-form-group { margin-bottom: 20px; }
        .modal-form-row { display: flex; gap: 15px; margin-bottom: 20px; }
        .modal-form-row > div { flex: 1; }
        
        .modal-form-label { display: block; margin-bottom: 8px; font-size: 0.9rem; font-weight: 600; color: #4A5568; }
        .input-icon-wrapper { position: relative; display: flex; align-items: center; }
        .input-icon { position: absolute; left: 18px; color: #A0AEC0; font-size: 1.1rem; transition: color 0.3s; }
        .modal-input {
            width: 100%; padding: 14px 18px 14px 48px; border: 2px solid #E2E8F0; border-radius: 12px; 
            outline: none; transition: all 0.3s ease; font-family: inherit; font-size: 0.95rem;
            background: #F7FAFC; color: #2D3748; box-sizing: border-box;
        }
        .modal-input:focus { border-color: var(--primary); background: white; box-shadow: 0 0 0 4px rgba(72, 187, 120, 0.15); }
        .modal-input:focus + .input-icon, .input-icon-wrapper:focus-within .input-icon { color: var(--primary); }

        .btn-modal-submit {
            background: var(--primary); color: white; border: none; padding: 16px; width: 100%;
            border-radius: 12px; font-size: 1.05rem; font-weight: 700; font-family: 'Montserrat', sans-serif;
            cursor: pointer; transition: all 0.3s ease; display: flex; align-items: center; justify-content: center; gap: 10px; margin-top: 10px;
        }
        .btn-modal-submit:hover { background: var(--dark); transform: translateY(-2px); box-shadow: 0 8px 15px rgba(47, 133, 90, 0.3); }

        .modal-footer-text { text-align: center; margin-top: 25px; font-size: 0.9rem; color: #718096; }
        .modal-footer-text a { color: var(--primary); font-weight: 700; text-decoration: none; transition: color 0.2s; }
        .modal-footer-text a:hover { color: var(--dark); text-decoration: underline; }
        
        .alert-box { padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; font-weight: 500; text-align: center; }
        .alert-error { background: #FED7D7; color: #C53030; border: 1px solid #FEB2B2; }
        .alert-success { background: #C6F6D5; color: #2F855A; border: 1px solid #9AE6B4; }

        @media (max-width: 768px) {
            .modal-content { flex-direction: column; max-height: 90vh; overflow-y: auto; }
            .modal-left-pic { min-height: 250px; flex: none; padding: 30px; }
            .modal-right-form { padding: 30px 20px; }
            .modal-form-row { flex-direction: column; gap: 0; }
        }
    </style>
</head>
<body>

    <nav class="nav">
        <div class="brand-wrapper">
            <a href="index.php" style="display: flex; align-items: center; gap: 10px; text-decoration: none;">
                <img src="assets/logo.png" alt="JEJ Logo" style="height: 45px; width: auto; border-radius: 6px;">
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
                    <a href="notifications.php" class="notification-bell" title="Notifications">
                        <i class="fa-regular fa-bell"></i>
                        <?php if($unread_count > 0): ?> <span class="notification-dot"></span> <?php endif; ?>
                    </a>
                    <div style="width: 1px; height: 24px; background: #E2E8F0;"></div>
                    <div class="profile-dropdown-container">
                        <button class="profile-trigger" id="profileBtn">
                            <div class="user-details" style="text-align: right;">
                                <span class="user-name" style="display: block; font-weight: 700; font-size: 14px; color: #2D3748;"><?= htmlspecialchars($_SESSION['fullname']) ?></span>
                                <span class="user-role" style="display: block; font-size: 11px; color: var(--primary); font-weight: 600;"><?= $_SESSION['role'] ?></span>
                            </div>
                            <div class="avatar-circle" style="background: var(--primary); color: white;">
                                <?= strtoupper(substr($_SESSION['fullname'], 0, 1)) ?>
                            </div>
                            <i class="fa-solid fa-chevron-down" style="color: #A0AEC0; font-size: 12px; margin-left: 5px;"></i>
                        </button>
                        <div class="profile-dropdown-menu" id="profileDropdown">
                            <div style="padding: 15px 20px; border-bottom: 1px solid #EDF2F7; background: #F7FAFC;">
                                <strong style="display: block; color: #2D3748; font-size: 14px;"><?= htmlspecialchars($_SESSION['fullname']) ?></strong>
                            </div>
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
                <button onclick="openModal('loginModal')" style="font-weight: 700; color: #4A5568; margin-right: 20px; background: none; border: none; cursor: pointer; font-size: 15px; font-family: inherit; transition: color 0.2s;">Login</button>
                <button onclick="openModal('registerModal')" class="search-btn" style="padding: 10px 25px; font-size: 14px; border: none; cursor: pointer; font-family: inherit; border-radius: 30px;">Get Started</button>
            <?php endif; ?>
        </div>
    </nav>

    <header class="hero">
        <h1>Find Your Realty</h1>
        <p>Discover sustainable lots and build your future home in nature.</p>
        <form class="search-box" method="GET" action="index.php">
            <div class="search-input-group">
                <i class="fa-solid fa-location-dot"></i>
                <select name="q" class="search-input" style="appearance: none; cursor: pointer;">
                    <option value="">Any Location / Area</option>
                    <?php foreach($locations as $loc): ?>
                        <option value="<?= htmlspecialchars($loc) ?>" <?= (($_GET['q']??'') == $loc) ? 'selected' : '' ?>><?= htmlspecialchars($loc) ?></option>
                    <?php endforeach; ?>
                </select>
                <i class="fa-solid fa-chevron-down" style="position: absolute; right: 20px; color: #A0AEC0; font-size: 12px; pointer-events: none;"></i>
            </div>
            <span class="divider-vertical"></span>
            <div class="search-input-group" style="min-width: 180px;">
                <i class="fa-solid fa-filter"></i>
                <select name="status" class="search-input" style="appearance: none; cursor: pointer;">
                    <option value="ALL">All Status</option>
                    <option value="AVAILABLE" <?= (($_GET['status']??'')=='AVAILABLE')?'selected':'' ?>>Available Only</option>
                    <option value="RESERVED" <?= (($_GET['status']??'')=='RESERVED')?'selected':'' ?>>Reserved</option>
                </select>
                <i class="fa-solid fa-chevron-down" style="position: absolute; right: 20px; color: #A0AEC0; font-size: 12px; pointer-events: none;"></i>
            </div>
            <button type="submit" class="search-btn">Search <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i></button>
        </form>
    </header>

    <div class="container" id="results">
        <?php if(!empty($_GET['q'])): ?>
            <h2 class="section-title">Search Results for "<?= htmlspecialchars($_GET['q']) ?>"</h2>
        <?php else: ?>
            <h2 class="section-title">Latest Opportunities</h2>
        <?php endif; ?>

        <div class="property-grid">
            <?php if($result->num_rows > 0): ?>
                <?php while($row = $result->fetch_assoc()): 
                    $loc_display = !empty($row['location']) ? $row['location'] : ($row['phase_name'] ?? 'Unknown Location');
                ?>
                <a href="lot_details.php?id=<?= $row['id'] ?>" class="prop-card">
                    <div class="prop-img-box">
                        <img src="<?= $row['lot_image'] ? 'uploads/'.$row['lot_image'] : 'assets/default_lot.jpg' ?>" class="prop-img">
                        <span class="prop-badge badge-<?= $row['status'] ?>"><?= $row['status'] == 'AVAILABLE' ? 'For Sale' : $row['status'] ?></span>
                    </div>
                    <div class="prop-info">
                        <div class="prop-loc"><i class="fa-solid fa-map-pin" style="color: var(--primary);"></i> <?= htmlspecialchars($loc_display) ?></div>
                        <h3 class="prop-title">Block <?= $row['block_no'] ?>, Lot <?= $row['lot_no'] ?> <br><span style="font-weight: 500; font-size: 14px; color: #718096;"><?= $row['property_type'] ?></span></h3>
                        <div class="prop-stats">
                            <div class="prop-stat"><i class="fa-solid fa-ruler-combined"></i> <?= number_format($row['area']) ?> m²</div>
                            <div class="prop-stat"><i class="fa-solid fa-tag"></i> ₱<?= number_format($row['price_per_sqm']) ?>/sqm</div>
                        </div>
                        <div class="prop-price">
                            <div>₱<?= number_format($row['total_price']) ?></div>
                            <div class="btn-view" title="View Details"><i class="fa-solid fa-arrow-right"></i></div>
                        </div>
                    </div>
                </a>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="grid-column: 1/-1; text-align: center; padding: 60px; color: #A0AEC0; background: #fff; border-radius: 16px; box-shadow: var(--shadow-soft); border: 1px solid #EDF2F7;">
                    <i class="fa-solid fa-folder-open" style="font-size: 40px; margin-bottom: 20px; color: #CBD5E0;"></i>
                    <h3 style="color:#4A5568; margin-bottom: 5px;">No properties found</h3>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <footer class="footer">
        <div style="margin-bottom: 25px;"><img src="assets/logo.png" alt="JEJ Logo" style="height: 60px; width: auto; border-radius: 8px; background: white; padding: 5px;"></div>
        <p><strong>JEJ Realty Services</strong></p>
        <div style="margin-top: 40px; font-size: 12px; opacity: 0.4;">&copy; <?= date('Y') ?> All Rights Reserved.</div>
    </footer>

    <div class="modal-overlay" id="loginModal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal('loginModal')"><i class="fa-solid fa-xmark"></i></button>
            
            <div class="modal-left-pic">
                <div class="modal-pic-text">
                    <h3>"Nature is not a place to visit, it is home."</h3>
                    <p>Log in to manage your reservations and explore sustainable property opportunities.</p>
                </div>
            </div>
            
            <div class="modal-right-form">
                <h2 class="modal-title">Sign In</h2>
                <p class="modal-subtitle">Welcome back to EcoEstates.</p>

                <?php if ($show_modal == 'loginModal' && !empty($auth_message)): ?>
                    <div class="alert-box alert-<?= $auth_status ?>">
                        <?= htmlspecialchars($auth_message) ?>
                    </div>
                <?php endif; ?>
                
                <form action="index.php" method="POST">
                    <div class="modal-form-group">
                        <label class="modal-form-label">Email Address</label>
                        <div class="input-icon-wrapper">
                            <i class="fa-regular fa-envelope input-icon"></i>
                            <input type="email" name="email" class="modal-input" placeholder="e.g., juan@example.com" required>
                        </div>
                    </div>
                    <div class="modal-form-group" style="margin-bottom: 30px;">
                        <label class="modal-form-label" style="display: flex; justify-content: space-between;">
                            Password <a href="#" style="color: var(--primary); text-decoration: none; font-size: 0.8rem; font-weight: 500;">Forgot?</a>
                        </label>
                        <div class="input-icon-wrapper">
                            <i class="fa-solid fa-lock input-icon"></i>
                            <input type="password" name="password" class="modal-input" placeholder="Enter your password" required>
                        </div>
                    </div>
                    <button type="submit" name="login" class="btn-modal-submit">Secure Login <i class="fa-solid fa-arrow-right-to-bracket" style="margin-left: 5px;"></i></button>
                </form>
                
                <div class="modal-footer-text">
                    Don't have an account yet? <a href="#" onclick="switchModal('loginModal', 'registerModal')">Join our community</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="registerModal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal('registerModal')"><i class="fa-solid fa-xmark"></i></button>
            
            <div class="modal-left-pic">
                <div class="modal-pic-text">
                    <h3>"Start your new journey."</h3>
                    <p>Create an account today to reserve your dream lot and secure your future home.</p>
                </div>
            </div>
            
            <div class="modal-right-form">
                <h2 class="modal-title">Create Account</h2>
                <p class="modal-subtitle">It only takes a minute to get started.</p>

                <?php if ($show_modal == 'registerModal' && !empty($auth_message)): ?>
                    <div class="alert-box alert-<?= $auth_status ?>">
                        <?= htmlspecialchars($auth_message) ?>
                    </div>
                <?php endif; ?>
                
                <form action="index.php" method="POST" onsubmit="return validatePassword()">
                    <div class="modal-form-row">
                        <div>
                            <label class="modal-form-label">Full Name</label>
                            <div class="input-icon-wrapper">
                                <i class="fa-regular fa-user input-icon"></i>
                                <input type="text" name="fullname" class="modal-input" placeholder="Juan Dela Cruz" required>
                            </div>
                        </div>
                        <div>
                            <label class="modal-form-label">Phone Number</label>
                            <div class="input-icon-wrapper">
                                <i class="fa-solid fa-phone input-icon"></i>
                                <input type="text" name="phone" class="modal-input" placeholder="0912 345 6789" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-form-group">
                        <label class="modal-form-label">Email Address</label>
                        <div class="input-icon-wrapper">
                            <i class="fa-regular fa-envelope input-icon"></i>
                            <input type="email" name="email" class="modal-input" placeholder="juan@example.com" required>
                        </div>
                    </div>
                    
                    <div class="modal-form-row" style="margin-bottom: 25px;">
                        <div>
                            <label class="modal-form-label">Create Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fa-solid fa-lock input-icon"></i>
                                <input type="password" name="password" id="reg_pass" class="modal-input" placeholder="Create password" required>
                            </div>
                        </div>
                        <div>
                            <label class="modal-form-label">Confirm Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fa-solid fa-lock input-icon"></i>
                                <input type="password" name="confirm_password" id="reg_confirm" class="modal-input" placeholder="Confirm password" required>
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" name="register" class="btn-modal-submit">Create Account <i class="fa-solid fa-user-plus" style="margin-left: 5px;"></i></button>
                </form>
                
                <div class="modal-footer-text">
                    Already part of our community? <a href="#" onclick="switchModal('registerModal', 'loginModal')">Sign in here</a>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function validatePassword() {
            var pass = document.getElementById('reg_pass').value;
            var confirm = document.getElementById('reg_confirm').value;
            if(pass !== confirm) {
                alert("The passwords you entered do not match. Please try again.");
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
            // Scroll to results if a search was performed
            <?php if(!empty($_GET['q']) || !empty($_GET['status'])): ?>
            var element = document.getElementById("results");
            if (element) { element.scrollIntoView({ behavior: 'smooth' }); }
            <?php endif; ?>

            // Auto-open modal if there is an auth message (error or success)
            <?php if (!empty($show_modal)): ?>
                openModal('<?= $show_modal ?>');
            <?php endif; ?>

            // Profile Dropdown Logic
            const profileBtn = document.getElementById('profileBtn');
            const profileDropdown = document.getElementById('profileDropdown');
            if (profileBtn && profileDropdown) {
                profileBtn.addEventListener('click', function(e) { e.stopPropagation(); profileDropdown.classList.toggle('active'); });
                document.addEventListener('click', function(e) { if (!profileBtn.contains(e.target) && !profileDropdown.contains(e.target)) { profileDropdown.classList.remove('active'); } });
            }
        });
    </script>
</body>
</html>