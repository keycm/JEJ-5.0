<?php
// notifications.php
include 'config.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// 1. Mark all unread notifications as read since the user is now viewing them
$update_stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
$update_stmt->bind_param("i", $user_id);
$update_stmt->execute();
$update_stmt->close();

// 2. Fetch all notifications for this user
$query = "SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

// Unread count for the navbar will be 0 now because we just updated them
$unread_count = 0; 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | JEJ Surveying Services</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;700;800;900&family=Open+Sans:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/modern.css">

    <style>
        .notifications-wrapper {
            max-width: 800px;
            margin: 60px auto;
            background: white;
            border-radius: 16px;
            box-shadow: var(--shadow-md);
            overflow: hidden;
            padding: 30px;
        }
        
        .notif-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #E2E8F0;
        }

        .notif-header h2 {
            margin: 0;
            font-family: 'Montserrat', sans-serif;
            color: #2D3748;
        }

        .notif-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .notif-item {
            display: flex;
            gap: 15px;
            padding: 20px;
            border-radius: 12px;
            background: #F7FAFC;
            border: 1px solid #EDF2F7;
            transition: transform 0.2s;
        }

        .notif-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        .notif-icon {
            width: 40px;
            height: 40px;
            background: #EBF8FF;
            color: var(--primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .notif-content h4 {
            margin: 0 0 5px 0;
            color: #2D3748;
            font-family: 'Montserrat', sans-serif;
            font-size: 1rem;
        }

        .notif-content p {
            margin: 0;
            color: #4A5568;
            font-size: 0.9rem;
            line-height: 1.5;
        }

        .notif-time {
            display: block;
            margin-top: 8px;
            font-size: 0.8rem;
            color: #A0AEC0;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #A0AEC0;
        }

        /* Nav specific styling */
        .notification-bell { position: relative; color: var(--primary); font-size: 20px; text-decoration: none; }
        .profile-link { display: flex; align-items: center; gap: 12px; text-decoration: none; color: inherit; padding: 5px 10px; border-radius: 30px; transition: background 0.2s ease; }
        .profile-link:hover { background: #F7FAFC; }
    </style>
</head>
<body style="background: #EDF2F7;">

    <nav class="nav" style="background: white;">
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
                    <i class="fa-solid fa-bell"></i> </a>

                <a href="profile.php" class="profile-link">
                    <div class="user-details" style="text-align: right;">
                        <span class="user-name" style="display: block; font-weight: 700; font-size: 14px; color: #2D3748;"><?= htmlspecialchars($_SESSION['fullname']) ?></span>
                        <span class="user-role" style="display: block; font-size: 11px; color: #718096;"><?= $_SESSION['role'] ?></span>
                    </div>
                    <div class="avatar-circle">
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

    <div class="container">
        <div class="notifications-wrapper">
            <div class="notif-header">
                <h2>Your Notifications</h2>
            </div>

            <div class="notif-list">
                <?php if($result->num_rows > 0): ?>
                    <?php while($row = $result->fetch_assoc()): ?>
                        <div class="notif-item">
                            <div class="notif-icon">
                                <i class="fa-solid fa-circle-info"></i>
                            </div>
                            <div class="notif-content">
                                <h4><?= htmlspecialchars($row['title']) ?></h4>
                                <p><?= htmlspecialchars($row['message']) ?></p>
                                <span class="notif-time">
                                    <i class="fa-regular fa-clock" style="margin-right: 4px;"></i>
                                    <?= date("F j, Y, g:i a", strtotime($row['created_at'])) ?>
                                </span>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-regular fa-bell-slash" style="font-size: 40px; margin-bottom: 15px; color: #CBD5E0;"></i>
                        <h3 style="color:#4A5568; margin-bottom: 5px;">No notifications yet</h3>
                        <p style="font-size: 14px;">When you get updates about your reservations, they will show up here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</body>
</html>