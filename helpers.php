<?php
// helpers.php
require_once 'config.php';

function getAllDepartments() {
    global $pdo;
    
    $sql = "SELECT * FROM departments ORDER BY name";
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getDashboardStats($userType, $userId = null) {
    global $pdo;
    $stats = [];
    
    if ($userType === 'admin') {
        // Admin dashboard stats
        $sql = "SELECT 
                (SELECT COUNT(*) FROM appointments WHERE DATE(appointment_date) = CURDATE()) as today_appointments,
                (SELECT COUNT(*) FROM appointments WHERE status = 'pending') as pending_appointments,
                (SELECT COUNT(*) FROM users WHERE user_type = 'patient') as total_patients,
                (SELECT COUNT(*) FROM users WHERE user_type = 'doctor') as total_doctors,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE MONTH(payment_date) = MONTH(CURDATE()) AND status = 'paid') as monthly_revenue,
                (SELECT COUNT(*) FROM messages WHERE is_read = 0 AND receiver_id IN (SELECT id FROM users WHERE user_type = 'admin')) as unread_messages";
                
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    } elseif ($userType === 'patient') {
        // Patient dashboard stats
        $sql = "SELECT 
                (SELECT COUNT(*) FROM appointments WHERE patient_id = :patient_id1 AND DATE(appointment_date) >= CURDATE() AND status IN ('approved', 'pending')) as upcoming_appointments,
                (SELECT COUNT(*) FROM appointments WHERE patient_id = :patient_id2 AND status = 'pending') as pending_appointments,
                (SELECT COUNT(*) FROM messages WHERE receiver_id = :patient_id3 AND is_read = 0) as unread_messages,
                (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE patient_id = :patient_id4 AND status = 'pending') as outstanding_payments";
                
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':patient_id1' => $userId,
            ':patient_id2' => $userId,
            ':patient_id3' => $userId,
            ':patient_id4' => $userId,
        ]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    return $stats;
}

function getPatientTests($patientId) {
    global $pdo;
    
    $sql = "SELECT pt.*, ts.name as test_name, ts.price,
                   CONCAT(u.first_name, ' ', u.last_name) as doctor_name
            FROM patient_tests pt
            JOIN tests_services ts ON pt.test_id = ts.id
            LEFT JOIN users u ON pt.doctor_id = u.id
            WHERE pt.patient_id = :patient_id
            ORDER BY pt.test_date DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
    $stmt->execute();
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getPatientPayments($patientId) {
    global $pdo;
    
    $sql = "SELECT p.*, a.id as appointment_id
            FROM payments p
            LEFT JOIN appointments a ON p.appointment_id = a.id
            WHERE p.patient_id = :patient_id
            ORDER BY p.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':patient_id', $patientId, PDO::PARAM_INT);
    $stmt->execute();
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
