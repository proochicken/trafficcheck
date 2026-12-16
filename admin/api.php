<?php
/**
 * API QUẢN TRỊ (phải đăng nhập) - trả JSON cho AJAX
 *
 *  Hồ sơ vi phạm:   list, get, save, delete, delete_image
 *  Phương tiện:     vehicle_list, vehicle_save, vehicle_delete
 */
require '../config.php';

// 1. Kiểm tra đã đăng nhập chưa
if (empty($_SESSION['user_id'])) {
    json(['ok' => false, 'message' => 'Bạn cần đăng nhập.'], 401);
}
// 2. Request POST (thêm/sửa/xóa) phải có CSRF token đúng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '') !== $_SESSION['csrf']) {
    json(['ok' => false, 'message' => 'Phiên đã hết hạn, hãy tải lại trang.'], 403);
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {

    // ==================== HỒ SƠ VI PHẠM ====================

    case 'list':   // danh sách + tìm kiếm + lọc trạng thái
        $q = '%' . trim($_GET['q'] ?? '') . '%';
        $plate = '%' . normalize_plate($_GET['q'] ?? '') . '%';
        $status = $_GET['status'] ?? '';

        $rows = db(
            "SELECT v.id, v.occurred_at, v.location, v.fine_amount, v.status,
                    x.license_plate, t.name AS type_name
             FROM violations v
             JOIN vehicles x        ON x.id = v.vehicle_id
             JOIN violation_types t ON t.id = v.violation_type_id
             WHERE (x.license_plate LIKE ? OR v.location LIKE ?)
               AND (? = '' OR v.status = ?)
             ORDER BY v.occurred_at DESC",
            [$plate, $q, $status, $status]
        )->fetchAll();

        // Số liệu cho 4 thẻ thống kê
        $stats = db("SELECT COUNT(*) AS total,
                            SUM(status = 'pending') AS pending,
                            SUM(status = 'unpaid')  AS unpaid,
                            SUM(CASE WHEN status = 'paid' THEN fine_amount ELSE 0 END) AS collected
                     FROM violations")->fetch();

        json(['ok' => true, 'rows' => $rows, 'stats' => $stats]);

    case 'get':    // lấy 1 hồ sơ để đổ vào form sửa
        $v = db('SELECT * FROM violations WHERE id = ?',
            [(int) $_GET['id']])->fetch();
        $v['images'] = db('SELECT id, file_path FROM violation_evidence WHERE violation_id = ?', [$v['id']])->fetchAll();
        json(['ok' => true, 'violation' => $v]);

    case 'save':   // thêm (id = 0) hoặc sửa (id > 0)
        $id = (int) $_POST['id'];

        // --- Kiểm tra dữ liệu ---
        if (trim($_POST['location']) === '' || !ctype_digit($_POST['fine_amount']) || !$_POST['occurred_at']) {
            json(['ok' => false, 'message' => 'Vui lòng nhập đủ thời gian, địa điểm và số tiền phạt hợp lệ.']);
        }
        $status = in_array($_POST['status'], ['pending', 'unpaid', 'cancelled']) ? $_POST['status'] : 'pending';
        if ($id && db('SELECT status FROM violations WHERE id = ?', [$id])->fetchColumn() === 'paid') {
            $status = 'paid';    // hồ sơ đã nộp tiền thì giữ nguyên trạng thái
        }

        $data = [
            (int) $_POST['vehicle_id'],
            (int) $_POST['violation_type_id'],
            str_replace('T', ' ', $_POST['occurred_at']),     // "2026-10-05T07:30" -> "2026-10-05 07:30"
            trim($_POST['location']),
            $_POST['latitude'] !== '' ? $_POST['latitude'] : null,
            $_POST['longitude'] !== '' ? $_POST['longitude'] : null,
            
            $_POST['fine_amount'],
            $status,
        ];

        if ($id == 0) {
            $data[] = $_SESSION['user_id'];       // created_by = cán bộ đang đăng nhập
            db('INSERT INTO violations (vehicle_id, violation_type_id, occurred_at, location, latitude, longitude, fine_amount, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $data);
            $id = $pdo->lastInsertId();
        } else {
            $data[] = $id;
            db('UPDATE violations SET vehicle_id = ?, violation_type_id = ?, occurred_at = ?, location = ?,
                       latitude = ?, longitude = ?, fine_amount = ?, status = ? WHERE id = ?', $data);
        }

        // --- Lưu ảnh bằng chứng (nếu có chọn) ---
        foreach ($_FILES['images']['tmp_name'] ?? [] as $tmp) {
            if (!is_uploaded_file($tmp)) continue;
            // Kiểm tra NỘI DUNG file có phải ảnh thật không (không tin đuôi file)
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png'][mime_content_type($tmp)] ?? null;
            if (!$ext) {
                json(['ok' => false, 'message' => 'Đã lưu hồ sơ, nhưng chỉ nhận ảnh JPG/PNG.']);
            }
            $path = 'uploads/evidence/' . bin2hex(random_bytes(8)) . '.' . $ext;   // tên ngẫu nhiên
            move_uploaded_file($tmp, '../' . $path);
            db('INSERT INTO violation_evidence (violation_id, file_path) VALUES (?, ?)', [$id, $path]);
        }
        json(['ok' => true]);

    case 'delete':
        $id = (int) $_POST['id'];
        if (db('SELECT status FROM violations WHERE id = ?', [$id])->fetchColumn() === 'paid') {
            json(['ok' => false, 'message' => 'Hồ sơ đã nộp phạt, không được xóa.']);
        }
        // Ảnh và thanh toán của hồ sơ tự xóa theo nhờ ON DELETE CASCADE
        db('DELETE FROM violations WHERE id = ?', [$id]);
        json(['ok' => true]);

    case 'delete_image':
        $path = db('SELECT file_path FROM violation_evidence WHERE id = ?', [(int) $_POST['id']])->fetchColumn();
        if ($path && strpos($path, 'demo_') === false) {
            @unlink('../' . $path);       // xóa file trên ổ đĩa (giữ lại ảnh mẫu demo_*)
        }
        db('DELETE FROM violation_evidence WHERE id = ?', [(int) $_POST['id']]);
        json(['ok' => true]);

    // ==================== PHƯƠNG TIỆN ====================

    case 'vehicle_list':
        $rows = db(
            "SELECT x.*, COUNT(v.id) AS total
             FROM vehicles x LEFT JOIN violations v ON v.vehicle_id = x.id
             WHERE x.license_plate LIKE ? OR x.brand LIKE ?
             GROUP BY x.id ORDER BY x.id DESC",
            ['%' . normalize_plate($_GET['q'] ?? '') . '%', '%' . trim($_GET['q'] ?? '') . '%']
        )->fetchAll();
        json(['ok' => true, 'rows' => $rows]);

    case 'vehicle_save':
        $id = (int) $_POST['id'];
        $plate = normalize_plate($_POST['license_plate']);
        if (!is_valid_plate($plate)) {
            json(['ok' => false, 'message' => 'Biển số không hợp lệ. VD: 51A-123.45']);
        }
        if (!isset(VEHICLE_TYPES[$_POST['vehicle_type']])) {
            json(['ok' => false, 'message' => 'Loại xe không hợp lệ.']);
        }
        if (db('SELECT COUNT(*) FROM vehicles WHERE license_plate = ? AND id <> ?', [$plate, $id])->fetchColumn()) {
            json(['ok' => false, 'message' => 'Biển số này đã tồn tại.']);
        }
        $data = [$plate, $_POST['vehicle_type'], trim($_POST['brand']), trim($_POST['color'])];
        if ($id == 0) {
            db('INSERT INTO vehicles (license_plate, vehicle_type, brand, color) VALUES (?, ?, ?, ?)', $data);
        } else {
            $data[] = $id;
            db('UPDATE vehicles SET license_plate = ?, vehicle_type = ?, brand = ?, color = ? WHERE id = ?', $data);
        }
        json(['ok' => true]);

    case 'vehicle_delete':
        $id = (int) $_POST['id'];
        if (db('SELECT COUNT(*) FROM violations WHERE vehicle_id = ?', [$id])->fetchColumn()) {
            json(['ok' => false, 'message' => 'Xe đang có hồ sơ vi phạm, không thể xóa.']);
        }
        db('DELETE FROM vehicles WHERE id = ?', [$id]);
        json(['ok' => true]);
}

json(['ok' => false, 'message' => 'Thao tác không hợp lệ.'], 400);
