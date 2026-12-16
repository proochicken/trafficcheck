<?php
/**
 * CONFIG.PHP - được require ở đầu MỌI trang.
 * Gồm: thông tin kết nối, mở session, kết nối DB (PDO) và vài hàm dùng chung.
 */

define('BASE_URL', '/trafficcheck');   // http://localhost/trafficcheck
define('DEMO_MODE', true);             // true = hiện nút "Giả lập ngân hàng đã nhận tiền"

date_default_timezone_set('Asia/Ho_Chi_Minh');
session_start();

// ---------- Kết nối database ----------
$pdo = new PDO('mysql:host=127.0.0.1;dbname=trafficcheck;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // lỗi SQL -> ném Exception
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // mỗi dòng là mảng ['cột' => giá trị]
]);
$pdo->exec("SET time_zone = '+07:00'");

/** Chạy SQL bằng prepared statement (dấu ?) -> chống SQL Injection */
function db($sql, $params = [])
{
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

// ---------- Hàm tiện ích ----------

/** Escape HTML -> chống XSS. Dùng khi in dữ liệu ra trang: <?= e($x) ?> */
function e($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** 1500000 -> "1.500.000 ₫" */
function money($n)
{
    return number_format((float) $n, 0, ',', '.') . ' ₫';
}

/** "51a-123.45" -> "51A12345" (in hoa, bỏ mọi ký tự không phải chữ/số) */
function normalize_plate($plate)
{
    return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($plate)));
}

/** Biển hợp lệ: 2 số + 1-2 chữ (+ 1 số) + 4-5 số. VD 51A12345, 59B123456 */
function is_valid_plate($plate)
{
    return preg_match('/^[0-9]{2}[A-Z]{1,2}[0-9]?[0-9]{4,5}$/', $plate) === 1;
}

/** "51A12345" -> "51A-123.45" ; "59B123456" -> "59B1-234.56" */
function format_plate($plate)
{
    if (!preg_match('/^([0-9]{2}[A-Z]{1,2}[0-9]??)([0-9]{4,5})$/', $plate, $m)) {
        return $plate;
    }
    $num = strlen($m[2]) == 5 ? substr($m[2], 0, 3) . '.' . substr($m[2], 3) : $m[2];
    return $m[1] . '-' . $num;
}

/** Dịch giá trị ENUM trong database sang tiếng Việt */
const STATUS = [
    'pending'   => 'Chờ xác minh',
    'unpaid'    => 'Chưa nộp phạt',
    'paid'      => 'Đã nộp phạt',
    'cancelled' => 'Đã hủy',
];
const VEHICLE_TYPES = ['car' => 'Ô tô', 'motorbike' => 'Xe máy', 'truck' => 'Xe tải'];

/** Trả kết quả JSON cho AJAX rồi dừng */
function json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** CSRF token: chuỗi ngẫu nhiên của mỗi phiên, mọi request POST phải gửi kèm */
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
