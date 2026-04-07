<?php
// profile.php
include 'config.php';

// Ensure the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

// --- NOTIFICATION CHECK LOGIC ---
$unread_count = 0;
$notif_stmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
if ($notif_stmt) {
    $notif_stmt->bind_param("i", $user_id);
    $notif_stmt->execute();
    $notif_stmt->bind_result($unread_count);
    $notif_stmt->fetch();
    $notif_stmt->close();
}

// Fetch current user details
$stmt = $conn->prepare("SELECT fullname, email, role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $fullname = htmlspecialchars($_POST['fullname']);
    $email = htmlspecialchars($_POST['email']);
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($fullname) || empty($email)) {
        $error_msg = "Your Fullname and Email are required to keep your profile updated.";
    } else {
        // Handle password update if fields are filled
        if (!empty($new_password)) {
            if ($new_password !== $confirm_password) {
                $error_msg = "The passwords you entered do not match. Please try again.";
            } else {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $update_stmt = $conn->prepare("UPDATE users SET fullname = ?, email = ?, password = ? WHERE id = ?");
                $update_stmt->bind_param("sssi", $fullname, $email, $hashed_password, $user_id);
            }
        } else {
            // Update without password
            $update_stmt = $conn->prepare("UPDATE users SET fullname = ?, email = ? WHERE id = ?");
            $update_stmt->bind_param("ssi", $fullname, $email, $user_id);
        }

        if (empty($error_msg)) {
            if ($update_stmt->execute()) {
                $success_msg = "Awesome! Your profile has been successfully updated.";
                // Update session variables
                $_SESSION['fullname'] = $fullname;
                $user['fullname'] = $fullname;
                $user['email'] = $email;
            } else {
                $error_msg = "We encountered a small database issue. Please try again later.";
            }
            $update_stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | JEJ Surveying Services</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;700;800;900&family=Open+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/modern.css">

    <style>
        :root {
            /* Nature Green Palette Override */
            --nature-primary: #2F855A;   /* Deep Forest Green */
            --nature-secondary: #48BB78; /* Vibrant Leaf Green */
            --nature-dark: #22543D;      /* Dark Green for hovers */
            --nature-light: #F0FFF4;     /* Extremely soft green background */
        }

        body {
            background-color: #F7FAFC; 
        }

        /* Nav Styling Overrides for Green Theme */
        .notification-bell { position: relative; color: #4A5568; font-size: 20px; text-decoration: none; transition: color 0.3s ease; }
        .notification-bell:hover { color: var(--nature-primary); }
        .notification-dot { position: absolute; top: -2px; right: -4px; width: 10px; height: 10px; background-color: #E53E3E; border-radius: 50%; border: 2px solid white; }
        
        .profile-link { display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit; padding: 5px 10px; border-radius: 30px; transition: background 0.2s ease; background: var(--nature-light); border: 1px solid #C6F6D5; }
        .profile-link:hover { background: #E2F8EB; }
        
        .nav .desktop-only a.active {
            color: var(--nature-primary);
            border-bottom: 2px solid var(--nature-primary);
        }

        /* Profile Layout */
        .profile-header-bg {
            background: linear-gradient(135deg, var(--nature-primary) 0%, var(--nature-secondary) 100%), url('assets/pattern.png') center/cover;
            padding: 80px 20px 120px 20px;
            text-align: center;
            color: white;
        }
        
        .profile-header-bg h1 {
            font-family: 'Montserrat', sans-serif;
            font-size: 2.5rem;
            margin-bottom: 10px;
            font-weight: 800;
        }

        .profile-wrapper {
            max-width: 850px;
            margin: -80px auto 60px auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            border: 1px solid rgba(226, 232, 240, 0.8);
            position: relative;
            z-index: 10;
        }

        .profile-avatar-container {
            text-align: center;
            margin-top: -50px;
        }

        .profile-avatar-large {
            width: 100px;
            height: 100px;
            background: white;
            color: var(--nature-primary);
            font-size: 40px;
            font-weight: 800;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(47, 133, 90, 0.2);
            border: 4px solid white;
        }

        .user-title {
            text-align: center;
            margin-top: 15px;
            margin-bottom: 30px;
        }
        
        .user-title h2 { margin: 0; font-family: 'Montserrat', sans-serif; color: #2D3748; font-weight: 800; }
        .user-title .role-badge {
            display: inline-block;
            background: var(--nature-light);
            color: var(--nature-primary);
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 700;
            margin-top: 8px;
            border: 1px solid #C6F6D5;
        }

        .profile-body {
            padding: 0 45px 45px 45px;
        }

        /* Form UI Updates */
        .form-section-title {
            font-family: 'Montserrat', sans-serif;
            color: #2D3748;
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .form-section-title i { color: var(--nature-secondary); }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .form-group { margin-bottom: 25px; }
        .form-label { 
            display: block; 
            margin-bottom: 8px; 
            font-weight: 600; 
            color: #4A5568; 
            font-size: 0.9rem; 
        }
        
        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid #EDF2F7;
            border-radius: 12px;
            font-family: inherit;
            font-size: 0.95rem;
            background-color: #F7FAFC;
            transition: all 0.3s ease;
            color: #2D3748;
        }
        
        .form-control::placeholder { color: #A0AEC0; }
        
        .form-control:focus { 
            outline: none; 
            border-color: var(--nature-primary); 
            background-color: white;
            box-shadow: 0 0 0 4px rgba(72, 187, 120, 0.15); 
        }

        .section-divider {
            height: 1px;
            background: #E2E8F0;
            margin: 35px 0;
        }

        .btn-submit {
            background: var(--nature-primary);
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            font-size: 1.05rem;
            font-weight: 700;
            font-family: 'Montserrat', sans-serif;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .btn-submit:hover {
            background: var(--nature-dark);
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(47, 133, 90, 0.3);
        }

        .alert { padding: 18px 20px; border-radius: 12px; margin-bottom: 25px; font-weight: 600; display: flex; align-items: center; gap: 12px;}
        .alert-success { background: #F0FFF4; color: #276749; border: 1px solid #C6F6D5; }
        .alert-error { background: #FFF5F5; color: #C53030; border: 1px solid #FED7D7; }

        @media (max-width: 768px) {
            .form-row { grid-template-columns: 1fr; gap: 0; }
            .profile-body { padding: 0 25px 30px 25px; }
            .profile-header-bg { padding: 60px 20px 100px 20px; }
            .btn-submit { width: 100%; }
        }
    </style>
</head>
<body>

    <nav class="nav" style="background: white; border-bottom: 1px solid #EDF2F7;">
        <div class="brand-wrapper">
            <a href="index.php" style="display: flex; align-items: center; gap: 10px; text-decoration: none;">
                <img src="assets/logo.png" alt="JEJ Logo" style="height: 45px; width: auto; border-radius: 6px;">
                <span class="nav-brand">JEJ Surveying Services</span>
            </a>
        </div>
        
        <div class="nav-links desktop-only">
            <a href="index.php">Properties</a>
            <a href="contact.php">Contact</a>
            <?php if(in_array($_SESSION['role'], ['SUPER ADMIN', 'ADMIN', 'MANAGER'])): ?>
                <a href="admin.php">Admin Panel</a>
            <?php else: ?>
                <a href="my_reservations.php">My Reservations</a>
            <?php endif; ?>
        </div>

        <div class="user-menu">
            <div style="display:flex; align-items:center; gap:16px;">
                
                <a href="notifications.php" class="notification-bell" title="Notifications">
                    <i class="fa-regular fa-bell"></i>
                    <?php if($unread_count > 0): ?>
                        <span class="notification-dot"></span>
                    <?php endif; ?>
                </a>

                <a href="profile.php" class="profile-link">
                    <div class="user-details" style="text-align: right;">
                        <span class="user-name" style="display: block; font-weight: 700; font-size: 14px; color: #2D3748;"><?= htmlspecialchars($_SESSION['fullname']) ?></span>
                        <span class="user-role" style="display: block; font-size: 11px; color: var(--nature-primary); font-weight: 600;"><?= $_SESSION['role'] ?></span>
                    </div>
                    <div class="avatar-circle" style="background: var(--nature-primary); color: white;">
                        <?= strtoupper(substr($_SESSION['fullname'], 0, 1)) ?>
                    </div>
                </a>

                <div style="width: 1px; height: 24px; background: #E2E8F0; margin: 0 4px;"></div>
                <a href="logout.php" style="color: #E53E3E; font-size:18px; padding: 5px;" title="Logout">
                    <i class="fa-solid fa-right-from-bracket"></i>
                </a>
            </div>
        </div>
    </nav>

    <header class="profile-header-bg">
        <h1>Your Profile Account</h1>
        <p style="opacity: 0.9; font-size: 1.1rem;">Manage your personal details and security preferences.</p>
    </header>

    <div class="container">
        <div class="profile-wrapper">
            
            <div class="profile-avatar-container">
                <div class="profile-avatar-large">
                    <?= strtoupper(substr($user['fullname'], 0, 1)) ?>
                </div>
            </div>

            <div class="user-title">
                <h2><?= htmlspecialchars($user['fullname']) ?></h2>
                <div class="role-badge">
                    <i class="fa-solid fa-shield-halved" style="margin-right: 5px;"></i> <?= htmlspecialchars($user['role']) ?>
                </div>
            </div>

            <div class="profile-body">
                <?php if($success_msg): ?>
                    <div class="alert alert-success">
                        <i class="fa-solid fa-circle-check" style="font-size: 1.2rem;"></i> 
                        <?= $success_msg ?>
                    </div>
                <?php endif; ?>
                <?php if($error_msg): ?>
                    <div class="alert alert-error">
                        <i class="fa-solid fa-circle-exclamation" style="font-size: 1.2rem;"></i> 
                        <?= $error_msg ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="profile.php">
                    
                    <h3 class="form-section-title"><i class="fa-regular fa-id-badge"></i> Personal Information</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="fullname" class="form-control" value="<?= htmlspecialchars($user['fullname']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                        </div>
                    </div>

                    <div class="section-divider"></div>

                    <h3 class="form-section-title"><i class="fa-solid fa-lock"></i> Security Details</h3>
                    <p style="font-size: 0.9rem; color: #718096; margin-top: -10px; margin-bottom: 25px;">
                        Leave the fields below blank if you prefer to keep your current password.
                    </p>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" placeholder="Create a new password">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" placeholder="Type it again to confirm">
                        </div>
                    </div>

                    <div style="text-align: right; margin-top: 15px;">
                        <button type="submit" class="btn-submit">
                            Save Changes <i class="fa-solid fa-floppy-disk"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <footer class="footer" style="margin-top: 60px;">
        <div style="margin-bottom: 25px;">
            <img src="assets/logo.png" alt="JEJ Logo" style="height: 60px; width: auto; border-radius: 8px; background: white; padding: 5px;">
        </div>
        <p><strong>JEJ Realty Services</strong></p>
        <p style="opacity:0.6; margin-top:10px; font-size: 14px;">Professional surveying and blueprint solutions.</p>
        <div style="margin-top: 40px; font-size: 12px; opacity: 0.4;">
            &copy; <?= date('Y') ?> All Rights Reserved.
        </div>
    </footer>

</body>
</html>