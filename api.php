<?php
/**
 * API CÔNG KHAI (người dân dùng, không cần đăng nhập) - trả về JSON cho AJAX
 *
 *   GET  ?action=search&plate=51A-123.45     tra cứu theo biển số
 *   POST action=pay_create  violation_id, method   tạo mã QR thanh toán (hiệu lực 15 phút)
 *   GET  ?action=pay_status&code=TC...       hỏi trạng thái (JS hỏi mỗi 3 giây)
 *   POST action=pay_simulate code            giả lập ngân hàng báo đã nhận tiền (DEMO)
 */
require 'config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Mọi request POST phải gửi đúng CSRF token
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '') !== $_SESSION['csrf']) {
    json(['ok' => false, 'message' => 'Phiên đã hết hạn, hãy tải lại trang.'], 403);
}

// Mã QR quá 15 phút -> đánh dấu hết hạn
db("UPDATE payments SET status = 'expired' WHERE status = 'pending' AND expires_at < NOW()");

// ============================================================
if ($action === 'search') {
    $plate = normalize_plate($_GET['plate'] ?? '');
    if (!is_valid_plate($plate)) {
        json(['ok' => false, 'message' => 'Biển số không hợp lệ. VD: 51A-123.45']);
    }

    $vehicle = db('SELECT * FROM vehicles WHERE license_plate = ?', [$plate])->fetch();
    if (!$vehicle) {
        json(['ok' => true, 'vehicle' => null]);
    }

    // Không lấy hồ sơ 'pending' (chưa được cán bộ xác minh)
    $violations = db(
        "SELECT v.id, v.occurred_at, v.location, v.fine_amount, v.status, t.name AS type_name
         FROM violations v JOIN violation_types t ON t.id = v.violation_type_id
         WHERE v.vehicle_id = ? AND v.status <> 'pending'
         ORDER BY v.occurred_at DESC",
        [$vehicle['id']]
    )->fetchAll();

    json(['ok' => true, 'vehicle' => $vehicle, 'violations' => $violations]);
}

// ============================================================
if ($action === 'pay_create') {
    $id = (int) $_POST['violation_id'];
    $method = $_POST['method'] === 'gateway' ? 'gateway' : 'bank_transfer';
    $provider = $method === 'gateway' ? 'MoMo' : 'VietQR';

    $v = db('SELECT * FROM violations WHERE id = ?', [$id])->fetch();
    if (!$v || $v['status'] !== 'unpaid') {
        json(['ok' => false, 'message' => 'Hồ sơ này không cần thanh toán.']);
    }

    // Hủy các mã cũ còn đang chờ, rồi tạo mã mới
    db("UPDATE payments SET status = 'cancelled' WHERE violation_id = ? AND status = 'pending'", [$id]);
    $code = 'TC' . random_int(1000000000, 9999999999);
    db("INSERT INTO payments (violation_id, payment_code, amount, method, provider, status, expires_at)
        VALUES (?, ?, ?, ?, ?, 'pending', NOW() + INTERVAL 15 MINUTE)",
        [$id, $code, $v['fine_amount'], $method, $provider]);

    json(['ok' => true, 'code' => $code, 'seconds' => 15 * 60]);
}

// ============================================================
if ($action === 'pay_status') {
    $p = db('SELECT status, paid_at, provider_transaction_id FROM payments WHERE payment_code = ?',
        [$_GET['code'] ?? ''])->fetch();
    json(['ok' => (bool) $p, 'payment' => $p]);
}

// ============================================================
if ($action === 'pay_simulate' && DEMO_MODE) {
    $p = db("SELECT * FROM payments WHERE payment_code = ? AND status = 'pending'", [$_POST['code'] ?? ''])->fetch();
    if (!$p) {
        json(['ok' => false, 'message' => 'Mã thanh toán không còn hiệu lực.']);
    }
    // 2 câu UPDATE trong 1 transaction: cùng thành công hoặc cùng không
    $pdo->beginTransaction();
    db("UPDATE payments SET status = 'succeeded', paid_at = NOW(), provider_transaction_id = ? WHERE id = ?",
        ['FT' . random_int(1000000000, 9999999999), $p['id']]);
    db("UPDATE violations SET status = 'paid' WHERE id = ?", [$p['violation_id']]);
    $pdo->commit();
    json(['ok' => true]);
}

json(['ok' => false, 'message' => 'Thao tác không hợp lệ.'], 400);
