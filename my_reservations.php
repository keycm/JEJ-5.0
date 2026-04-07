<?php
// my_reservations.php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'config.php';

// 1. Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$alert_msg = "";
$alert_type = "";

// 2. Handle QR Payment Receipt Upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_qr_payment'])) {
    $res_id = intval($_POST['res_id']);
    
    if (isset($_FILES['dp_receipt']) && $_FILES['dp_receipt']['error'] == 0) {
        $target_dir = "uploads/";
        if (!is_dir($target_dir)) mkdir($target_dir);
        
        $filename = time() . "_DP_" . basename($_FILES['dp_receipt']['name']);
        
        if (move_uploaded_file($_FILES['dp_receipt']['tmp_name'], $target_dir . $filename)) {
            // Update the reservation to show the payment is being verified
            $stmt = $conn->prepare("UPDATE reservations SET dp_proof = ?, dp_status = 'VERIFYING' WHERE id = ? AND user_id = ?");
            if ($stmt) {
                $stmt->bind_param("sii", $filename, $res_id, $user_id);
                if ($stmt->execute()) {
                    $alert_msg = "Payment receipt uploaded successfully! Our team will verify it shortly.";
                    $alert_type = "success";
                } else {
                    $alert_msg = "Database Error: Failed to update payment status.";
                    $alert_type = "error";
                }
                $stmt->close();
            }
        } else {
            $alert_msg = "Failed to upload the file. Please try again.";
            $alert_type = "error";
        }
    } else {
        $alert_msg = "Please select a valid image file for the receipt.";
        $alert_type = "error";
    }
}

// 3. Check for Unread Notifications
$unread_count = 0;
$notif_stmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
if ($notif_stmt) {
    $notif_stmt->bind_param("i", $user_id);
    $notif_stmt->execute();
    $notif_stmt->bind_result($unread_count);
    $notif_stmt->fetch();
    $notif_stmt->close();
}

// 4. Fetch User Reservations
$query = "SELECT r.*, l.block_no, l.lot_no, l.property_type, l.total_price, l.location 
          FROM reservations r 
          JOIN lots l ON r.lot_id = l.id 
          WHERE r.user_id = ? 
          ORDER BY r.reservation_date DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$reservations = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reservations | JEJ Surveying Services</title>
    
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
        body { background-color: #F7FAFC; }

        .notification-bell { position: relative; color: #4A5568; font-size: 20px; text-decoration: none; transition: color 0.3s ease; }
        .notification-bell:hover { color: var(--primary); }
        .notification-dot { position: absolute; top: -2px; right: -4px; width: 10px; height: 10px; background-color: #E53E3E; border-radius: 50%; border: 2px solid white; }

        .profile-dropdown-container { position: relative; display: inline-block; }
        .profile-trigger { display: flex; align-items: center; gap: 12px; background: none; border: none; cursor: pointer; padding: 5px 10px; border-radius: 30px; transition: background 0.2s ease; font-family: inherit; }
        .profile-trigger:hover { background: #F7FAFC; }
        .profile-dropdown-menu { display: none; position: absolute; top: 110%; right: 0; background: white; min-width: 220px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); border: 1px solid #E2E8F0; overflow: hidden; z-index: 100; text-align: left; }
        .profile-dropdown-menu.active { display: block; animation: fadeInDown 0.2s ease; }
        @keyframes fadeInDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .profile-dropdown-item { display: flex; align-items: center; gap: 12px; padding: 14px 20px; text-decoration: none; color: #4A5568; font-size: 14px; font-weight: 600; transition: all 0.2s; }
        .profile-dropdown-item i { font-size: 16px; width: 20px; text-align: center; color: #718096; }
        .profile-dropdown-item:hover { background: #F7FAFC; color: var(--primary); }
        .profile-dropdown-item.logout-btn { color: #E53E3E; border-top: 1px solid #EDF2F7; }
        .profile-dropdown-item.logout-btn:hover { background: #FFF5F5; }

        .page-header { background: var(--dark); padding: 60px 20px 40px; text-align: center; color: white; }
        .page-header h1 { font-family: 'Montserrat', sans-serif; font-size: 2.5rem; margin-bottom: 10px; font-weight: 800; }
        .page-header p { font-size: 1.1rem; opacity: 0.9; }

        .res-container { max-width: 1200px; margin: -30px auto 50px; padding: 0 20px; position: relative; z-index: 10; }
        
        .alert-box { padding: 16px 20px; border-radius: 12px; margin-bottom: 25px; font-size: 0.95rem; font-weight: 600; text-align: left; display: flex; align-items: center; gap: 12px; background: white; box-shadow: 0 4px 6px rgba(0,0,0,0.05);}
        .alert-error { border-left: 5px solid #E53E3E; color: #C53030; }
        .alert-success { border-left: 5px solid #38A169; color: #2F855A; }

        .res-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 30px; }

        .res-card { background: white; border-radius: 20px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.05); overflow: hidden; display: flex; flex-direction: column; transition: transform 0.2s; }
        .res-card:hover { transform: translateY(-5px); box-shadow: 0 15px 35px rgba(0,0,0,0.08); }
        
        .res-card-header { padding: 25px 25px 20px; border-bottom: 1px solid #EDF2F7; display: flex; justify-content: space-between; align-items: flex-start; }
        .res-title { margin: 0 0 5px 0; font-family: 'Montserrat', sans-serif; font-size: 1.25rem; font-weight: 800; color: #2D3748; }
        .res-subtitle { margin: 0; color: #718096; font-size: 0.9rem; font-weight: 500; display: flex; align-items: center; gap: 5px; }
        
        .res-badge { padding: 6px 12px; border-radius: 30px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .badge-PENDING { background: #FEFCBF; color: #B7791F; }
        .badge-APPROVED { background: #C6F6D5; color: #22543D; }
        .badge-REJECTED { background: #FED7D7; color: #9B2C2C; }

        .res-card-body { padding: 25px; flex-grow: 1; background: #F7FAFC; }
        
        .timeline { list-style: none; padding: 0; margin: 0 0 25px 0; position: relative; }
        .timeline::before { content: ''; position: absolute; left: 11px; top: 5px; bottom: 5px; width: 2px; background: #E2E8F0; }
        .timeline-item { position: relative; padding-left: 35px; margin-bottom: 20px; }
        .timeline-item:last-child { margin-bottom: 0; }
        .timeline-item::before { content: ''; position: absolute; left: 0; top: 2px; width: 24px; height: 24px; border-radius: 50%; background: white; border: 2px solid #CBD5E0; z-index: 2; box-sizing: border-box;}
        .timeline-item.active::before { border-color: var(--primary); background: var(--primary); box-shadow: 0 0 0 4px rgba(72, 187, 120, 0.2); }
        .timeline-item.active::after { content: '\f00c'; font-family: 'Font Awesome 6 Free'; font-weight: 900; position: absolute; left: 6px; top: 6px; color: white; font-size: 10px; z-index: 3;}
        
        .tl-title { display: block; font-size: 0.95rem; font-weight: 700; color: #2D3748; margin-bottom: 3px; }
        .tl-desc { display: block; font-size: 0.85rem; color: #718096; line-height: 1.4; }

        .price-box { background: white; border: 1px solid #E2E8F0; padding: 15px; border-radius: 12px; margin-bottom: 20px; }
        .price-row { display: flex; justify-content: space-between; font-size: 0.9rem; margin-bottom: 8px; color: #4A5568; }
        .price-row:last-child { margin-bottom: 0; font-size: 1.05rem; font-weight: 700; color: var(--primary); border-top: 1px solid #EDF2F7; padding-top: 8px; margin-top: 8px; }

        .res-card-footer { padding: 20px 25px; border-top: 1px solid #EDF2F7; background: white; }
        
        .btn-pay { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 14px; border-radius: 10px; background: var(--primary); color: white; font-weight: 700; font-family: 'Montserrat', sans-serif; text-decoration: none; border: none; cursor: pointer; transition: 0.2s; font-size: 0.95rem;}
        .btn-pay:hover { background: var(--dark); transform: translateY(-2px); box-shadow: 0 5px 15px rgba(47, 133, 90, 0.3); }
        
        .status-msg { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 14px; border-radius: 10px; font-weight: 600; font-size: 0.95rem; }
        .status-verifying { background: #EBF8FF; color: #2B6CB0; border: 1px solid #BEE3F8; }
        .status-paid { background: #F0FFF4; color: #276749; border: 1px solid #C6F6D5; }

        /* Modal UI */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(26, 32, 44, 0.8); backdrop-filter: blur(5px); z-index: 1000; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.3s ease; padding: 20px; box-sizing: border-box; }
        .modal-overlay.active { display: flex; opacity: 1; }
        
        .modal-content { background: white; border-radius: 24px; width: 100%; max-width: 500px; position: relative; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.3); transform: translateY(30px) scale(0.98); transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1); overflow: hidden; padding: 40px; }
        .modal-overlay.active .modal-content { transform: translateY(0) scale(1); }

        .modal-close { position: absolute; top: 20px; right: 25px; background: #EDF2F7; border: none; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer; color: #4A5568; transition: all 0.2s ease; z-index: 1001; }
        .modal-close:hover { color: #E53E3E; background: #FED7D7; transform: rotate(90deg); }

        .qr-box { background: #F7FAFC; border: 2px dashed #CBD5E0; border-radius: 16px; padding: 30px; text-align: center; margin-bottom: 25px; }
        .qr-box i { font-size: 50px; color: var(--primary); margin-bottom: 15px; }
        .qr-box h4 { margin: 0 0 5px 0; color: #2D3748; font-family: 'Montserrat', sans-serif; font-size: 1.1rem; }
        .qr-box p { margin: 0; color: #718096; font-size: 0.9rem; }

        .file-upload-wrapper { position: relative; width: 100%; height: 60px; margin-bottom: 20px; }
        .file-upload-input { position: absolute; left: 0; top: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; z-index: 2; }
        .file-upload-display { position: absolute; left: 0; top: 0; width: 100%; height: 100%; background: white; border: 2px solid #E2E8F0; border-radius: 12px; display: flex; align-items: center; padding: 0 20px; color: #A0AEC0; font-size: 0.95rem; font-weight: 500; transition: 0.3s; z-index: 1; box-sizing: border-box; gap: 10px;}
        .file-upload-wrapper:hover .file-upload-display { border-color: var(--primary); color: var(--primary); }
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
            <a href="index.php">Properties</a>
            <a href="contact.php">Contact</a>
        </div>

        <div class="user-menu">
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
                        <a href="my_reservations.php" class="profile-dropdown-item" style="color: var(--primary);"><i class="fa-solid fa-file-contract"></i> My Reservations</a>
                        <a href="logout.php" class="profile-dropdown-item logout-btn"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <header class="page-header">
        <h1>My Property Portfolio</h1>
        <p>Track your reservations, view payment terms, and upload receipts seamlessly.</p>
    </header>

    <div class="res-container">
        
        <?php if (!empty($alert_msg)): ?>
            <div class="alert-box alert-<?= $alert_type ?>">
                <i class="fa-solid <?= $alert_type == 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" style="font-size: 1.2rem;"></i> 
                <?= htmlspecialchars($alert_msg) ?>
            </div>
        <?php endif; ?>

        <div class="res-grid">
            <?php if($reservations && $reservations->num_rows > 0): ?>
                <?php while($row = $reservations->fetch_assoc()): 
                    $total = $row['total_price'];
                    $dp_amount = $total * 0.20; // 20% down payment
                    $dp_status = isset($row['dp_status']) ? $row['dp_status'] : 'UNPAID'; 
                ?>
                <div class="res-card">
                    <div class="res-card-header">
                        <div>
                            <h3 class="res-title">Block <?= $row['block_no'] ?>, Lot <?= $row['lot_no'] ?></h3>
                            <p class="res-subtitle"><i class="fa-solid fa-map-pin" style="color: var(--primary);"></i> <?= htmlspecialchars($row['location']) ?></p>
                        </div>
                        <span class="res-badge badge-<?= $row['status'] ?>"><?= $row['status'] ?></span>
                    </div>
                    
                    <div class="res-card-body">
                        <ul class="timeline">
                            <li class="timeline-item active">
                                <span class="tl-title">Reservation Placed</span>
                                <span class="tl-desc">Date: <?= date('M d, Y', strtotime($row['reservation_date'])) ?></span>
                            </li>
                            
                            <li class="timeline-item <?= ($row['status'] == 'APPROVED') ? 'active' : '' ?>">
                                <span class="tl-title">Management Approval</span>
                                <span class="tl-desc">
                                    <?= ($row['status'] == 'PENDING') ? 'Documents are under review.' : '' ?>
                                    <?= ($row['status'] == 'APPROVED') ? 'Reservation approved securely.' : '' ?>
                                    <?= ($row['status'] == 'REJECTED') ? 'Reservation was declined.' : '' ?>
                                </span>
                            </li>
                        </ul>

                        <div class="price-box">
                            <div class="price-row"><span>Property Value</span> <span>₱<?= number_format($total) ?></span></div>
                            <div class="price-row"><span>Required Down Payment</span> <span>₱<?= number_format($dp_amount) ?></span></div>
                        </div>
                    </div>
                    
                    <div class="res-card-footer">
                        <?php if($row['status'] == 'PENDING' || $row['status'] == 'APPROVED'): ?>
                            
                            <?php if($dp_status == 'UNPAID'): ?>
                                <button class="btn-pay" onclick="openPaymentModal(<?= $row['id'] ?>, <?= $dp_amount ?>)">
                                    <i class="fa-solid fa-qrcode"></i> Pay Down Payment Online
                                </button>
                            <?php elseif($dp_status == 'VERIFYING'): ?>
                                <div class="status-msg status-verifying">
                                    <i class="fa-solid fa-arrows-rotate fa-spin"></i> Verifying Payment...
                                </div>
                            <?php elseif($dp_status == 'PAID'): ?>
                                <div class="status-msg status-paid">
                                    <i class="fa-solid fa-shield-check"></i> Down Payment Settled
                                </div>
                            <?php endif; ?>
                            
                        <?php elseif($row['status'] == 'REJECTED'): ?>
                            <div class="status-msg" style="background:#FFF5F5; color:#C53030; border:1px solid #FEB2B2;">
                                <i class="fa-solid fa-circle-xmark"></i> Reservation Canceled
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="grid-column: 1/-1; text-align: center; padding: 80px 20px; background: white; border-radius: 20px; border: 1px solid #E2E8F0;">
                    <i class="fa-regular fa-folder-open" style="font-size: 50px; color: #CBD5E0; margin-bottom: 20px;"></i>
                    <h3 style="color: #2D3748; font-family: 'Montserrat', sans-serif; margin-bottom: 10px;">No Reservations Yet</h3>
                    <p style="color: #718096; margin-bottom: 25px;">Ready to find your dream sustainable lot?</p>
                    <a href="index.php" class="btn-pay" style="width: auto; display: inline-flex; padding: 12px 30px;">Explore Properties</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="modal-overlay" id="paymentModal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal('paymentModal')"><i class="fa-solid fa-xmark"></i></button>
            
            <h2 style="font-family: 'Montserrat', sans-serif; font-size: 1.5rem; color: #2D3748; margin: 0 0 10px 0;">Online Payment</h2>
            <p style="color: #718096; font-size: 0.95rem; margin-bottom: 25px; line-height: 1.5;">Scan the QR code using your GCash, Maya, or preferred banking app to transfer the down payment.</p>

            <div class="qr-box">
                <i class="fa-solid fa-qrcode"></i>
                <h4>JEJ Surveying Official</h4>
                <p>GCash / Maya / Instapay</p>
                <div style="font-size: 1.25rem; font-weight: 800; color: var(--primary); margin-top: 15px;" id="modalAmountDisplay">₱0.00</div>
            </div>

            <form action="my_reservations.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="res_id" id="modalResId" value="">
                
                <label style="display: block; font-weight: 600; color: #4A5568; margin-bottom: 10px; font-size: 0.9rem;">Upload Transfer Receipt</label>
                
                <div class="file-upload-wrapper">
                    <input type="file" name="dp_receipt" id="dp_receipt" class="file-upload-input" accept="image/*" required onchange="updateFileName(this)">
                    <div class="file-upload-display" id="fileDisplay">
                        <i class="fa-solid fa-cloud-arrow-up"></i> Choose receipt image...
                    </div>
                </div>

                <button type="submit" name="upload_qr_payment" class="btn-pay" style="margin-top: 10px;">
                    Submit for Verification <i class="fa-solid fa-arrow-right"></i>
                </button>
            </form>
        </div>
    </div>

    <footer class="footer" style="margin-top: 40px; background: white; border-top: 1px solid #EDF2F7; padding: 40px 20px; text-align: center;">
        <div style="margin-bottom: 20px;"><img src="assets/logo.png" alt="JEJ Logo" style="height: 50px; width: auto; border-radius: 8px;"></div>
        <p style="color: #4A5568; margin: 0;"><strong>JEJ Realty Services</strong></p>
        <div style="margin-top: 20px; font-size: 12px; color: #A0AEC0;">&copy; <?= date('Y') ?> All Rights Reserved.</div>
    </footer>

    <script>
        const profileBtn = document.getElementById('profileBtn');
        const profileDropdown = document.getElementById('profileDropdown');
        if (profileBtn && profileDropdown) {
            profileBtn.addEventListener('click', function(e) { e.stopPropagation(); profileDropdown.classList.toggle('active'); });
            document.addEventListener('click', function(e) { if (!profileBtn.contains(e.target) && !profileDropdown.contains(e.target)) { profileDropdown.classList.remove('active'); } });
        }

        function openPaymentModal(resId, dpAmount) {
            document.getElementById('modalResId').value = resId;
            document.getElementById('modalAmountDisplay').innerText = '₱' + new Intl.NumberFormat().format(dpAmount);
            document.getElementById('paymentModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
            document.body.style.overflow = 'auto';
            document.getElementById('dp_receipt').value = '';
            document.getElementById('fileDisplay').innerHTML = '<i class="fa-solid fa-cloud-arrow-up"></i> Choose receipt image...';
        }

        window.addEventListener('click', function(event) {
            if (event.target.classList.contains('modal-overlay')) {
                closeModal(event.target.id);
            }
        });

        function updateFileName(input) {
            const display = document.getElementById('fileDisplay');
            if (input.files && input.files[0]) {
                display.innerHTML = '<i class="fa-solid fa-image" style="color: var(--primary);"></i> <span style="color:#2D3748;">' + input.files[0].name + '</span>';
                display.style.borderColor = 'var(--primary)';
            } else {
                display.innerHTML = '<i class="fa-solid fa-cloud-arrow-up"></i> Choose receipt image...';
                display.style.borderColor = '#E2E8F0';
            }
        }
    </script>
</body>
</html>