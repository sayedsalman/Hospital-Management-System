<?php
// patient.php
session_start();
require_once 'config.php';
require_once 'auth.php';
require_once 'appointments.php';
require_once 'helpers.php';

// Check if user is logged in and is a patient
if (!isLoggedIn() || getUserType() !== 'patient') {
    header('Location: login.php');
    exit();
}

$patientId = $_SESSION['user_id'];
$patientName = $_SESSION['user_name'];

// Handle form submissions
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['book_appointment'])) {
        $appointmentData = [
            'patient_id' => $patientId,
            'doctor_id' => $_POST['doctor'],
            'department_id' => $_POST['department'],
            'appointment_date' => $_POST['appointment_date'],
            'appointment_time' => $_POST['appointment_time'],
            'notes' => $_POST['notes'] ?? ''
        ];
        
        $result = bookAppointment($appointmentData);
        if (is_numeric($result)) {
            $success = 'Appointment booked successfully!';
        } else {
            $error = $result;
        }
    } elseif (isset($_POST['update_profile'])) {
        $result = updatePatientProfile($patientId, $_POST);
        if ($result === true) {
            $success = 'Profile updated successfully!';
            // Update session name if changed
            if (!empty($_POST['first_name']) && !empty($_POST['last_name'])) {
                $_SESSION['user_name'] = $_POST['first_name'] . ' ' . $_POST['last_name'];
                $patientName = $_SESSION['user_name'];
            }
        } else {
            $error = $result;
        }
    } elseif (isset($_POST['change_password'])) {
        $result = changePassword($patientId, $_POST);
        if ($result === true) {
            $success = 'Password changed successfully!';
        } else {
            $error = $result;
        }
    } elseif (isset($_POST['upload_prescription'])) {
        $result = uploadPrescription($patientId, $_FILES['prescription_file']);
        if ($result === true) {
            $success = 'Prescription uploaded successfully!';
        } else {
            $error = $result;
        }
    }
}

// Get patient data
$appointments = getPatientAppointments($patientId);
$departments = getAllDepartments();
$tests = getPatientTests($patientId);
$payments = getPatientPayments($patientId);
$messages = getPatientMessages($patientId);
$activityLogs = getPatientActivityLogs($patientId);
$patientProfile = getPatientProfile($patientId);
$dashboardStats = getDashboardStats('patient', $patientId);

// Get next appointment
$nextAppointment = getNextAppointment($patientId);

// Function to get patient profile
function getPatientProfile($patientId) {
    global $pdo;
    
    $sql = "SELECT first_name, last_name, email, phone, date_of_birth, gender, address 
            FROM users WHERE id = :patient_id";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
    $stmt->execute();
    
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Function to update patient profile
function updatePatientProfile($patientId, $data) {
    global $pdo;
    
    try {
        $sql = "UPDATE users SET first_name = :first_name, last_name = :last_name, 
                email = :email, phone = :phone, date_of_birth = :date_of_birth, 
                gender = :gender, address = :address WHERE id = :patient_id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':first_name', $data['first_name'], PDO::PARAM_STR);
        $stmt->bindParam(':last_name', $data['last_name'], PDO::PARAM_STR);
        $stmt->bindParam(':email', $data['email'], PDO::PARAM_STR);
        $stmt->bindParam(':phone', $data['phone'], PDO::PARAM_STR);
        $stmt->bindParam(':date_of_birth', $data['date_of_birth'], PDO::PARAM_STR);
        $stmt->bindParam(':gender', $data['gender'], PDO::PARAM_STR);
        $stmt->bindParam(':address', $data['address'], PDO::PARAM_STR);
        $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
        
        $stmt->execute();
        
        // Log activity
        logActivity($patientId, 'profile_update', 'Patient updated profile');
        
        return true;
    } catch (Exception $e) {
        return "Profile update failed: " . $e->getMessage();
    }
}

// Function to change password
function changePassword($patientId, $data) {
    global $pdo;
    
    // Verify current password
    $sql = "SELECT password FROM users WHERE id = :patient_id";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
    $stmt->execute();
    
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!password_verify($data['current_password'], $user['password'])) {
        return "Current password is incorrect";
    }
    
    if ($data['new_password'] !== $data['confirm_password']) {
        return "New passwords do not match";
    }
    
    if (strlen($data['new_password']) < 6) {
        return "Password must be at least 6 characters long";
    }
    
    try {
        $hashedPassword = password_hash($data['new_password'], PASSWORD_DEFAULT);
        
        $sql = "UPDATE users SET password = :password WHERE id = :patient_id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':password', $hashedPassword, PDO::PARAM_STR);
        $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
        
        $stmt->execute();
        
        // Log activity
        logActivity($patientId, 'password_change', 'Patient changed password');
        
        return true;
    } catch (Exception $e) {
        return "Password change failed: " . $e->getMessage();
    }
}

// Function to get patient messages
function getPatientMessages($patientId) {
    global $pdo;
    
    $sql = "SELECT m.*, CONCAT(u.first_name, ' ', u.last_name) as sender_name
            FROM messages m
            JOIN users u ON m.sender_id = u.id
            WHERE m.receiver_id = :patient_id
            ORDER BY m.created_at DESC
            LIMIT 10";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
    $stmt->execute();
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get patient activity logs
function getPatientActivityLogs($patientId) {
    global $pdo;
    
    $sql = "SELECT activity_type, description, created_at 
            FROM activity_logs 
            WHERE user_id = :patient_id 
            ORDER BY created_at DESC 
            LIMIT 10";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
    $stmt->execute();
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get next appointment
function getNextAppointment($patientId) {
    global $pdo;
    
    $sql = "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as doctor_name, d.name as department_name
            FROM appointments a
            JOIN users u ON a.doctor_id = u.id
            JOIN departments d ON a.department_id = d.id
            WHERE a.patient_id = :patient_id 
            AND a.appointment_date >= CURDATE() 
            AND a.status IN ('approved', 'pending')
            ORDER BY a.appointment_date ASC, a.appointment_time ASC
            LIMIT 1";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
    $stmt->execute();
    
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Function to upload prescription
function uploadPrescription($patientId, $file) {
    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'application/pdf'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return "File upload error: " . $file['error'];
    }
    
    if (!in_array($file['type'], $allowedTypes)) {
        return "Only JPG, PNG, and PDF files are allowed";
    }
    
    if ($file['size'] > $maxSize) {
        return "File size must be less than 5MB";
    }
    
    $uploadDir = 'uploads/prescriptions/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    $fileName = 'prescription_' . $patientId . '_' . time() . '_' . basename($file['name']);
    $filePath = $uploadDir . $fileName;
    
    if (move_uploaded_file($file['tmp_name'], $filePath)) {
        // Log activity
        logActivity($patientId, 'prescription_upload', 'Patient uploaded prescription: ' . $fileName);
        return true;
    } else {
        return "Failed to upload file";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard | HealthPoint Hospital</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #1a73e8;
            --primary-dark: #0d47a1;
            --secondary: #34a853;
            --accent: #fbbc05;
            --warning: #f9a825;
            --danger: #ea4335;
            --light: #f8f9fa;
            --dark: #202124;
            --gray: #5f6368;
            --light-gray: #dadce0;
            --sidebar-width: 250px;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            color: var(--dark);
            line-height: 1.6;
            background-color: #f5f7fa;
            display: flex;
            min-height: 100vh;
        }
        
        /* Notification Styles */
        .notification {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }
        
        .notification.success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
            display: block;
        }
        
        .notification.error {
            background-color: #ffebee;
            color: #c62828;
            border: 1px solid #ffcdd2;
            display: block;
        }
        
        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: white;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 100;
            transition: all 0.3s;
        }
        
        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .sidebar-header i {
            font-size: 1.8rem;
            color: var(--primary);
        }
        
        .sidebar-header h2 {
            font-size: 1.3rem;
            color: var(--primary);
        }
        
        .sidebar-menu {
            padding: 20px 0;
        }
        
        .menu-item {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: var(--dark);
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }
        
        .menu-item i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }
        
        .menu-item:hover, .menu-item.active {
            background-color: rgba(26, 115, 232, 0.1);
            color: var(--primary);
            border-left-color: var(--primary);
        }
        
        .menu-item.active {
            font-weight: 600;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            padding: 20px;
            transition: all 0.3s;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .header h1 {
            color: var(--primary);
            font-size: 1.8rem;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        /* Dashboard Widgets */
        .dashboard-widgets {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .widget {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s;
        }
        
        .widget:hover {
            transform: translateY(-5px);
        }
        
        .widget-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .widget-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        .widget-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .widget-icon.primary {
            background-color: var(--primary);
        }
        
        .widget-icon.secondary {
            background-color: var(--secondary);
        }
        
        .widget-icon.warning {
            background-color: var(--warning);
        }
        
        .widget-icon.danger {
            background-color: var(--danger);
        }
        
        .widget-content {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .widget-footer {
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        /* Content Sections */
        .content-section {
            background: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
            display: none;
        }
        
        .content-section.active {
            display: block;
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .section-title {
            font-size: 1.4rem;
            color: var(--primary);
        }
        
        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th, .data-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .data-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--gray);
        }
        
        .data-table tr:hover {
            background-color: #f8f9fa;
        }
        
        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-pending {
            background-color: #fff8e1;
            color: #f57f17;
        }
        
        .status-approved {
            background-color: #e8f5e9;
            color: #2e7d32;
        }
        
        .status-rejected {
            background-color: #ffebee;
            color: #c62828;
        }
        
        .status-completed {
            background-color: #e3f2fd;
            color: #1565c0;
        }
        
        .status-cancelled {
            background-color: #f5f5f5;
            color: #757575;
        }
        
        /* Button Styles */
        .btn {
            padding: 8px 15px;
            border-radius: 5px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            border: none;
            font-size: 0.9rem;
        }
        
        .btn-primary {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
        }
        
        .btn-outline {
            background-color: transparent;
            color: var(--primary);
            border: 1px solid var(--primary);
        }
        
        .btn-outline:hover {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-sm {
            padding: 5px 10px;
            font-size: 0.8rem;
        }
        
        /* Form Styles */
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--light-gray);
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        /* Appointment List */
        .appointment-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .appointment-card {
            background: white;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 4px solid var(--primary);
        }
        
        .appointment-info h3 {
            margin-bottom: 5px;
        }
        
        .appointment-meta {
            display: flex;
            gap: 15px;
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        /* Messages */
        .messages-container {
            display: flex;
            height: 500px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            overflow: hidden;
        }
        
        .conversations-sidebar {
            width: 300px;
            border-right: 1px solid var(--light-gray);
            overflow-y: auto;
        }
        
        .conversation-item {
            padding: 15px;
            border-bottom: 1px solid var(--light-gray);
            cursor: pointer;
            transition: background-color 0.3s;
        }
        
        .conversation-item:hover, .conversation-item.active {
            background-color: #f5f7fa;
        }
        
        .conversation-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }
        
        .conversation-sender {
            font-weight: 600;
        }
        
        .conversation-time {
            font-size: 0.8rem;
            color: var(--gray);
        }
        
        .conversation-preview {
            font-size: 0.9rem;
            color: var(--gray);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .chat-area {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .chat-header {
            padding: 15px;
            border-bottom: 1px solid var(--light-gray);
            background-color: #f8f9fa;
        }
        
        .chat-messages {
            flex: 1;
            padding: 15px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .message {
            max-width: 70%;
            padding: 10px 15px;
            border-radius: 18px;
            position: relative;
        }
        
        .message.sent {
            align-self: flex-end;
            background-color: var(--primary);
            color: white;
            border-bottom-right-radius: 5px;
        }
        
        .message.received {
            align-self: flex-start;
            background-color: #f1f1f1;
            color: var(--dark);
            border-bottom-left-radius: 5px;
        }
        
        .message-time {
            font-size: 0.7rem;
            margin-top: 5px;
            text-align: right;
            opacity: 0.8;
        }
        
        .chat-input {
            padding: 15px;
            border-top: 1px solid var(--light-gray);
            display: flex;
            gap: 10px;
        }
        
        .chat-input input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid var(--light-gray);
            border-radius: 20px;
        }
        
        /* Test Reports */
        .test-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .test-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border-left: 4px solid var(--secondary);
        }
        
        .test-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .test-name {
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .test-date {
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        .test-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        /* Profile */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background-color: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: bold;
        }
        
        .profile-info h2 {
            margin-bottom: 5px;
        }
        
        .profile-info p {
            color: var(--gray);
        }
        
        /* Activity Log */
        .activity-timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .activity-timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background-color: var(--light-gray);
        }
        
        .activity-item {
            position: relative;
            margin-bottom: 25px;
        }
        
        .activity-item::before {
            content: '';
            position: absolute;
            left: -20px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background-color: var(--primary);
        }
        
        .activity-time {
            font-size: 0.9rem;
            color: var(--gray);
            margin-bottom: 5px;
        }
        
        /* Mobile Responsive */
        .mobile-header {
            display: none;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: white;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }
        
        .menu-toggle {
            font-size: 1.5rem;
            cursor: pointer;
        }
        
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .mobile-header {
                display: flex;
            }
        }
        
        @media (max-width: 768px) {
            .dashboard-widgets {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .messages-container {
                flex-direction: column;
                height: 600px;
            }
            
            .conversations-sidebar {
                width: 100%;
                height: 200px;
                border-right: none;
                border-bottom: 1px solid var(--light-gray);
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <i class="fas fa-hospital"></i>
            <h2>HealthPoint Patient</h2>
        </div>
        <div class="sidebar-menu">
            <a href="#" class="menu-item active" data-section="dashboard">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="#" class="menu-item" data-section="book-appointment">
                <i class="fas fa-calendar-plus"></i>
                <span>Book Appointment</span>
            </a>
            <a href="#" class="menu-item" data-section="appointments">
                <i class="fas fa-calendar-alt"></i>
                <span>My Appointments</span>
            </a>
            <a href="#" class="menu-item" data-section="tests">
                <i class="fas fa-flask"></i>
                <span>Tests & Reports</span>
            </a>
            <a href="#" class="menu-item" data-section="payments">
                <i class="fas fa-credit-card"></i>
                <span>Payments & Receipts</span>
            </a>
            <a href="#" class="menu-item" data-section="messages">
                <i class="fas fa-comments"></i>
                <span>Messages</span>
            </a>
            <a href="#" class="menu-item" data-section="profile">
                <i class="fas fa-user"></i>
                <span>Profile Settings</span>
            </a>
            <a href="#" class="menu-item" data-section="activity">
                <i class="fas fa-history"></i>
                <span>Activity Log</span>
            </a>
            <a href="#" class="menu-item" id="logoutBtn">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>

    <!-- Mobile Header -->
    <div class="mobile-header">
        <div class="menu-toggle" id="menuToggle">
            <i class="fas fa-bars"></i>
        </div>
        <div class="logo">
            <h2>HealthPoint Patient</h2>
        </div>
        <div class="user-avatar"><?php echo substr($patientName, 0, 2); ?></div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <h1 id="pageTitle">Patient Dashboard</h1>
            <div class="user-info">
                <span><?php echo htmlspecialchars($patientName); ?></span>
                <div class="user-avatar"><?php echo substr($patientName, 0, 2); ?></div>
            </div>
        </div>

        <!-- Notifications -->
        <?php if ($error): ?>
            <div class="notification error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="notification success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <!-- Dashboard Section -->
        <div class="content-section active" id="dashboard">
            <div class="dashboard-widgets">
                <div class="widget">
                    <div class="widget-header">
                        <div class="widget-title">Upcoming Appointments</div>
                        <div class="widget-icon primary">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                    </div>
                    <div class="widget-content"><?php echo $dashboardStats['upcoming_appointments'] ?? 0; ?></div>
                    <div class="widget-footer">
                        <?php if ($nextAppointment): ?>
                            Next: <?php echo date('M j, g:i A', strtotime($nextAppointment['appointment_date'] . ' ' . $nextAppointment['appointment_time'])); ?>
                        <?php else: ?>
                            No upcoming appointments
                        <?php endif; ?>
                    </div>
                </div>
                <div class="widget">
                    <div class="widget-header">
                        <div class="widget-title">Pending Appointments</div>
                        <div class="widget-icon warning">
                            <i class="fas fa-clock"></i>
                        </div>
                    </div>
                    <div class="widget-content"><?php echo $dashboardStats['pending_appointments'] ?? 0; ?></div>
                    <div class="widget-footer">Waiting for approval</div>
                </div>
                <div class="widget">
                    <div class="widget-header">
                        <div class="widget-title">Unread Messages</div>
                        <div class="widget-icon secondary">
                            <i class="fas fa-envelope"></i>
                        </div>
                    </div>
                    <div class="widget-content"><?php echo $dashboardStats['unread_messages'] ?? 0; ?></div>
                    <div class="widget-footer">From hospital staff</div>
                </div>
                <div class="widget">
                    <div class="widget-header">
                        <div class="widget-title">Outstanding Payments</div>
                        <div class="widget-icon danger">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <div class="widget-content">$<?php echo number_format($dashboardStats['outstanding_payments'] ?? 0, 2); ?></div>
                    <div class="widget-footer">Due in 5 days</div>
                </div>
            </div>

            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Recent Appointments</h2>
                    <a href="#" class="btn btn-outline view-all-appointments">View All</a>
                </div>
                <div class="appointment-list">
                    <?php if (empty($appointments)): ?>
                        <div class="appointment-card">
                            <div class="appointment-info">
                                <h3>No appointments found</h3>
                                <div class="appointment-meta">
                                    <span>Book your first appointment to get started</span>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach (array_slice($appointments, 0, 2) as $appointment): ?>
                            <div class="appointment-card">
                                <div class="appointment-info">
                                    <h3><?php echo htmlspecialchars($appointment['doctor_name']); ?> - <?php echo htmlspecialchars($appointment['department_name']); ?></h3>
                                    <div class="appointment-meta">
                                        <span><i class="far fa-calendar"></i> <?php echo date('M j, Y g:i A', strtotime($appointment['appointment_date'] . ' ' . $appointment['appointment_time'])); ?></span>
                                        <span><i class="fas fa-map-marker-alt"></i> Room <?php echo rand(100, 400); ?></span>
                                    </div>
                                </div>
                                <div class="appointment-status">
                                    <span class="status-badge status-<?php echo $appointment['status']; ?>"><?php echo ucfirst($appointment['status']); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Book Appointment Section -->
        <div class="content-section" id="book-appointment">
            <div class="section-header">
                <h2 class="section-title">Book New Appointment</h2>
            </div>
            <form id="appointmentForm" method="POST">
                <input type="hidden" name="book_appointment" value="1">
                <div class="form-row">
                    <div class="form-group">
                        <label for="department" class="form-label">Department</label>
                        <select id="department" name="department" class="form-control" required>
                            <option value="">Select Department</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="doctor" class="form-label">Doctor</label>
                        <select id="doctor" name="doctor" class="form-control" required>
                            <option value="">Select Doctor</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="appointmentDate" class="form-label">Preferred Date</label>
                        <input type="date" id="appointmentDate" name="appointment_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="appointmentTime" class="form-label">Preferred Time</label>
                        <select id="appointmentTime" name="appointment_time" class="form-control" required>
                            <option value="">Select Time</option>
                            <option value="09:00">09:00 AM</option>
                            <option value="10:00">10:00 AM</option>
                            <option value="11:00">11:00 AM</option>
                            <option value="12:00">12:00 PM</option>
                            <option value="14:00">02:00 PM</option>
                            <option value="15:00">03:00 PM</option>
                            <option value="16:00">04:00 PM</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="notes" class="form-label">Notes (Optional)</label>
                    <textarea id="notes" name="notes" class="form-control" rows="4" placeholder="Describe your symptoms or any specific concerns..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Book Appointment</button>
            </form>
        </div>

        <!-- My Appointments Section -->
        <div class="content-section" id="appointments">
            <div class="section-header">
                <h2 class="section-title">My Appointments</h2>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Doctor</th>
                            <th>Department</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($appointments)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center;">No appointments found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($appointments as $appointment): ?>
                                <tr>
                                    <td><?php echo date('M j, Y', strtotime($appointment['appointment_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($appointment['doctor_name']); ?></td>
                                    <td><?php echo htmlspecialchars($appointment['department_name']); ?></td>
                                    <td><span class="status-badge status-<?php echo $appointment['status']; ?>"><?php echo ucfirst($appointment['status']); ?></span></td>
                                    <td>
                                        <button class="btn btn-outline btn-sm view-appointment" data-id="<?php echo $appointment['id']; ?>">View</button>
                                        <?php if ($appointment['status'] === 'pending' || $appointment['status'] === 'approved'): ?>
                                            <button class="btn btn-outline btn-sm cancel-appointment" data-id="<?php echo $appointment['id']; ?>">Cancel</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tests & Reports Section -->
        <div class="content-section" id="tests">
            <div class="section-header">
                <h2 class="section-title">Tests & Lab Reports</h2>
            </div>
            <div class="test-list">
                <?php if (empty($tests)): ?>
                    <div class="test-card">
                        <div class="test-header">
                            <div>
                                <div class="test-name">No tests found</div>
                                <div class="test-date">You haven't taken any tests yet</div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($tests as $test): ?>
                        <div class="test-card">
                            <div class="test-header">
                                <div>
                                    <div class="test-name"><?php echo htmlspecialchars($test['test_name']); ?></div>
                                    <div class="test-date">Requested: <?php echo date('M j, Y', strtotime($test['test_date'])); ?></div>
                                </div>
                                <span class="status-badge status-<?php echo $test['status']; ?>"><?php echo ucfirst($test['status']); ?></span>
                            </div>
                            <?php if ($test['status'] === 'completed'): ?>
                                <div class="test-actions">
                                    <button class="btn btn-primary btn-sm download-report" data-id="<?php echo $test['id']; ?>">Download Report</button>
                                </div>
                            <?php else: ?>
                                <div class="test-actions">
                                    <button class="btn btn-outline btn-sm" disabled>Download Report</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="form-group" style="margin-top: 30px;">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="upload_prescription" value="1">
                    <label for="prescriptionUpload" class="form-label">Upload Prescription (Optional)</label>
                    <input type="file" id="prescriptionUpload" name="prescription_file" class="form-control" accept="image/*,.pdf">
                    <button type="submit" class="btn btn-primary" style="margin-top: 10px;">Upload Prescription</button>
                </form>
            </div>
        </div>

        <!-- Payments & Receipts Section -->
        <div class="content-section" id="payments">
            <div class="section-header">
                <h2 class="section-title">Payments & Receipts</h2>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Amount</th>
                            <th>Appointment ID</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payments)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center;">No payments found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td><?php echo date('M j, Y', strtotime($payment['created_at'])); ?></td>
                                    <td><?php echo htmlspecialchars($payment['description']); ?></td>
                                    <td>$<?php echo number_format($payment['amount'], 2); ?></td>
                                    <td><?php echo $payment['appointment_id'] ? 'APT-' . $payment['appointment_id'] : 'N/A'; ?></td>
                                    <td><span class="status-badge status-<?php echo $payment['status']; ?>"><?php echo ucfirst($payment['status']); ?></span></td>
                                    <td>
                                        <?php if ($payment['status'] === 'paid'): ?>
                                            <button class="btn btn-primary btn-sm download-receipt" data-id="<?php echo $payment['id']; ?>">Download Receipt</button>
                                        <?php else: ?>
                                            <button class="btn btn-outline btn-sm pay-now" data-id="<?php echo $payment['id']; ?>">Pay Now</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Messages Section -->
        <div class="content-section" id="messages">
            <div class="section-header">
                <h2 class="section-title">Messages</h2>
            </div>
            <div class="messages-container">
                <div class="conversations-sidebar">
                    <?php if (empty($messages)): ?>
                        <div class="conversation-item">
                            <div class="conversation-header">
                                <div class="conversation-sender">No messages</div>
                            </div>
                            <div class="conversation-preview">You don't have any messages yet</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($messages as $index => $message): ?>
                            <div class="conversation-item <?php echo $index === 0 ? 'active' : ''; ?>" data-id="<?php echo $message['id']; ?>">
                                <div class="conversation-header">
                                    <div class="conversation-sender"><?php echo htmlspecialchars($message['sender_name']); ?></div>
                                    <div class="conversation-time"><?php echo date('M j, g:i A', strtotime($message['created_at'])); ?></div>
                                </div>
                                <div class="conversation-preview"><?php echo htmlspecialchars(substr($message['message'], 0, 50)); ?>...</div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="chat-area">
                    <div class="chat-header">
                        <h3 id="chatWith">Select a conversation</h3>
                    </div>
                    <div class="chat-messages" id="chatMessages">
                        <div class="message received">
                            Please select a conversation to view messages
                            <div class="message-time"><?php echo date('g:i A'); ?></div>
                        </div>
                    </div>
                    <div class="chat-input">
                        <input type="text" placeholder="Type your message..." id="messageInput">
                        <button class="btn btn-primary" id="sendMessage">Send</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Profile Settings Section -->
        <div class="content-section" id="profile">
            <div class="profile-header">
                <div class="profile-avatar"><?php echo substr($patientName, 0, 2); ?></div>
                <div class="profile-info">
                    <h2><?php echo htmlspecialchars($patientName); ?></h2>
                    <p>Patient since <?php echo date('F Y', strtotime('-1 year')); ?></p>
                </div>
            </div>
            <form id="profileForm" method="POST">
                <input type="hidden" name="update_profile" value="1">
                <div class="form-row">
                    <div class="form-group">
                        <label for="firstName" class="form-label">First Name</label>
                        <input type="text" id="firstName" name="first_name" class="form-control" value="<?php echo htmlspecialchars($patientProfile['first_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="lastName" class="form-label">Last Name</label>
                        <input type="text" id="lastName" name="last_name" class="form-control" value="<?php echo htmlspecialchars($patientProfile['last_name'] ?? ''); ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="email" class="form-control" value="<?php echo htmlspecialchars($patientProfile['email'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="tel" id="phone" name="phone" class="form-control" value="<?php echo htmlspecialchars($patientProfile['phone'] ?? ''); ?>" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="dob" class="form-label">Date of Birth</label>
                        <input type="date" id="dob" name="date_of_birth" class="form-control" value="<?php echo htmlspecialchars($patientProfile['date_of_birth'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="gender" class="form-label">Gender</label>
                        <select id="gender" name="gender" class="form-control" required>
                            <option value="male" <?php echo ($patientProfile['gender'] ?? '') === 'male' ? 'selected' : ''; ?>>Male</option>
                            <option value="female" <?php echo ($patientProfile['gender'] ?? '') === 'female' ? 'selected' : ''; ?>>Female</option>
                            <option value="other" <?php echo ($patientProfile['gender'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
                            <option value="prefer-not-to-say" <?php echo ($patientProfile['gender'] ?? '') === 'prefer-not-to-say' ? 'selected' : ''; ?>>Prefer not to say</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="address" class="form-label">Address</label>
                    <textarea id="address" name="address" class="form-control" rows="3"><?php echo htmlspecialchars($patientProfile['address'] ?? ''); ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Update Profile</button>
            </form>
            
            <div class="section-header" style="margin-top: 40px;">
                <h2 class="section-title">Change Password</h2>
            </div>
            <form id="passwordForm" method="POST">
                <input type="hidden" name="change_password" value="1">
                <div class="form-row">
                    <div class="form-group">
                        <label for="currentPassword" class="form-label">Current Password</label>
                        <input type="password" id="currentPassword" name="current_password" class="form-control" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="newPassword" class="form-label">New Password</label>
                        <input type="password" id="newPassword" name="new_password" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="confirmPassword" class="form-label">Confirm New Password</label>
                        <input type="password" id="confirmPassword" name="confirm_password" class="form-control" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Change Password</button>
            </form>
        </div>

        <!-- Activity Log Section -->
        <div class="content-section" id="activity">
            <div class="section-header">
                <h2 class="section-title">Activity Log</h2>
            </div>
            <div class="activity-timeline">
                <?php if (empty($activityLogs)): ?>
                    <div class="activity-item">
                        <div class="activity-time">No activity found</div>
                        <div class="activity-desc">Your activity log will appear here</div>
                    </div>
                <?php else: ?>
                    <?php foreach ($activityLogs as $activity): ?>
                        <div class="activity-item">
                            <div class="activity-time"><?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?></div>
                            <div class="activity-desc"><?php echo htmlspecialchars($activity['description']); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // DOM Elements
        const sidebar = document.getElementById('sidebar');
        const menuToggle = document.getElementById('menuToggle');
        const menuItems = document.querySelectorAll('.menu-item');
        const contentSections = document.querySelectorAll('.content-section');
        const pageTitle = document.getElementById('pageTitle');
        
        // Toggle mobile menu
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
        });
        
        // Navigation between sections
        menuItems.forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                
                // Handle logout separately
                if (item.id === 'logoutBtn') {
                    if (confirm('Are you sure you want to logout?')) {
                        window.location.href = 'logout.php';
                    }
                    return;
                }
                
                // Update active menu item
                menuItems.forEach(i => i.classList.remove('active'));
                item.classList.add('active');
                
                // Show corresponding section
                const sectionId = item.getAttribute('data-section');
                contentSections.forEach(section => {
                    section.classList.remove('active');
                    if (section.id === sectionId) {
                        section.classList.add('active');
                    }
                });
                
                // Update page title
                const sectionTitle = item.querySelector('span').textContent;
                pageTitle.textContent = sectionTitle;
                
                // Close mobile menu after selection
                if (window.innerWidth <= 992) {
                    sidebar.classList.remove('active');
                }
            });
        });
        
        // Department selection updates doctors list
        const departmentSelect = document.getElementById('department');
        const doctorSelect = document.getElementById('doctor');
        
        departmentSelect.addEventListener('change', () => {
            const departmentId = departmentSelect.value;
            doctorSelect.innerHTML = '<option value="">Select Doctor</option>';
            
            if (departmentId) {
                fetch('ajax.php?action=get_doctors&department_id=' + departmentId)
                    .then(response => response.json())
                    .then(data => {
                        data.forEach(doctor => {
                            const option = document.createElement('option');
                            option.value = doctor.id;
                            option.textContent = doctor.name + ' - ' + doctor.specialty;
                            doctorSelect.appendChild(option);
                        });
                    })
                    .catch(error => {
                        console.error('Error fetching doctors:', error);
                    });
            }
        });
        
        // Appointment actions
        document.querySelectorAll('.cancel-appointment').forEach(button => {
            button.addEventListener('click', function() {
                const appointmentId = this.getAttribute('data-id');
                if (confirm('Are you sure you want to cancel this appointment?')) {
                    fetch('ajax.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'action=cancel_appointment&appointment_id=' + appointmentId
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Appointment cancelled successfully');
                            location.reload();
                        } else {
                            alert('Error: ' + data.message);
                        }
                    })
                    .catch(error => {
                        alert('Error: ' + error);
                    });
                }
            });
        });
        
        // Test report downloads
        document.querySelectorAll('.download-report').forEach(button => {
            button.addEventListener('click', function() {
                const testId = this.getAttribute('data-id');
                alert('Downloading test report for ID: ' + testId);
                // In a real implementation, this would download the file
            });
        });
        
        // Payment actions
        document.querySelectorAll('.download-receipt').forEach(button => {
            button.addEventListener('click', function() {
                const paymentId = this.getAttribute('data-id');
                alert('Downloading receipt for payment ID: ' + paymentId);
                // In a real implementation, this would download the receipt
            });
        });
        
        document.querySelectorAll('.pay-now').forEach(button => {
            button.addEventListener('click', function() {
                const paymentId = this.getAttribute('data-id');
                alert('Redirecting to payment gateway for payment ID: ' + paymentId);
                // In a real implementation, this would redirect to payment page
            });
        });
        
        // Set minimum date for appointment to today
        const today = new Date().toISOString().split('T')[0];
        document.getElementById('appointmentDate').setAttribute('min', today);
        
        // Close mobile menu when clicking outside
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 992 && 
                !sidebar.contains(e.target) && 
                !menuToggle.contains(e.target) && 
                sidebar.classList.contains('active')) {
                sidebar.classList.remove('active');
            }
        });
        
        // Message functionality
        const conversationItems = document.querySelectorAll('.conversation-item');
        const chatWith = document.getElementById('chatWith');
        const chatMessages = document.getElementById('chatMessages');
        const messageInput = document.getElementById('messageInput');
        const sendMessage = document.getElementById('sendMessage');
        
        conversationItems.forEach(item => {
            item.addEventListener('click', function() {
                conversationItems.forEach(i => i.classList.remove('active'));
                this.classList.add('active');
                
                const senderName = this.querySelector('.conversation-sender').textContent;
                chatWith.textContent = senderName;
                
                // Load messages for this conversation
                const messageId = this.getAttribute('data-id');
                loadMessages(messageId);
            });
        });
        
        function loadMessages(messageId) {
            // In a real implementation, this would fetch messages from the server
            chatMessages.innerHTML = `
                <div class="message received">
                    Hello, I have a question about my test results from last week.
                    <div class="message-time">10:30 AM</div>
                </div>
                <div class="message sent">
                    Hello, I'd be happy to help. Which test results are you referring to?
                    <div class="message-time">10:32 AM</div>
                </div>
                <div class="message received">
                    The Complete Blood Count test I did on November 5th.
                    <div class="message-time">10:33 AM</div>
                </div>
            `;
        }
        
        sendMessage.addEventListener('click', function() {
            const message = messageInput.value.trim();
            if (message) {
                const messageElement = document.createElement('div');
                messageElement.className = 'message sent';
                messageElement.innerHTML = `
                    ${message}
                    <div class="message-time">${new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</div>
                `;
                chatMessages.appendChild(messageElement);
                messageInput.value = '';
                chatMessages.scrollTop = chatMessages.scrollHeight;
                
                // In a real implementation, this would send the message to the server
            }
        });
        
        messageInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                sendMessage.click();
            }
        });
        
        // Auto-hide notifications after 5 seconds
        setTimeout(() => {
            const notifications = document.querySelectorAll('.notification');
            notifications.forEach(notification => {
                notification.style.display = 'none';
            });
        }, 5000);
    </script>
</body>
</html>