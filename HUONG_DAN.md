# TrafficCheck – Hướng dẫn (bản rút gọn)

Web tra cứu phương tiện vi phạm giao thông: **PHP thuần + MySQL + Bootstrap 5 + AJAX**, font sans-serif (Be Vietnam Pro, dự phòng Arial).

## 1. Cách chạy
1. Chép thư mục vào `C:\xampp\htdocs\trafficcheck`, bật **Apache** và **MySQL** trong XAMPP.
2. Vào phpMyAdmin → **Import** → chọn `database.sql` → **Go** (tạo database + 6 bảng + dữ liệu mẫu).
3. Mở `http://localhost/trafficcheck`.
   - Biển số thử: `51A-123.45`, `59B1-234.56`, `30H-678.90`.
   - Tài khoản cán bộ: `admin / admin123` hoặc `canbo / canbo123`.

## 2. Chức năng
**Người dân (không cần đăng nhập)**
- Tra cứu theo biển số bằng AJAX. Gõ `51a 123 45` hay `51A-123.45` đều ra cùng một xe.
- Xem chi tiết hồ sơ: lỗi, thời gian, địa điểm (có link Google Maps), ảnh bằng chứng.
- **Nộp phạt bằng mã QR** (phần sáng tạo):
  - Chọn phương thức, hệ thống tạo mã QR có đếm ngược 15 phút.
  - Trong lúc chờ, cứ 3 giây trang tự hỏi server xem đã thanh toán chưa.
  - Khi thanh toán xong, biên lai hiện ra và in được.
  - Nút "Giả lập" đóng vai ngân hàng để demo.

**Cán bộ (đăng nhập)**
- **Hồ sơ vi phạm**: 4 thẻ thống kê, tìm kiếm, lọc theo trạng thái. **Thêm / sửa / xóa** hồ sơ và tải ảnh trong form modal. Chọn loại lỗi thì tiền phạt tự điền.
- **Phương tiện**: **thêm / sửa / xóa** xe.

## 3. Các file (chỉ ~12 file)
```
config.php            kết nối DB + các hàm dùng chung (mọi trang đều require file này)
database.sql          tạo 6 bảng + dữ liệu mẫu
includes/header.php   menu đầu trang      includes/footer.php   chân trang + nạp JS
assets/style.css      giao diện           assets/app.js         hàm JS dùng chung (api(), toast()...)

index.php             trang tra cứu
violation.php         chi tiết hồ sơ + nộp phạt QR
api.php               API cho người dân: search, pay_create, pay_status, pay_simulate
login.php / logout.php

admin/index.php       quản lý hồ sơ vi phạm (CRUD)
admin/vehicles.php    quản lý phương tiện (CRUD)
admin/api.php         API cho cán bộ: list, get, save, delete, delete_image, vehicle_list/save/delete
```
Mỗi trang gồm phần HTML ở trên và đoạn `<script>` của chính trang đó ở cuối file, nên đọc từ trên xuống là hiểu hết trang.

## 4. AJAX hoạt động thế nào (quan trọng nhất)
```
Trang (HTML + <script>) ──fetch()──► api.php?action=...  ──SQL──► MySQL
          ▲                               │
          └──────── JSON {ok, ...} ───────┘   JS lấy JSON vẽ lại bảng/kết quả, KHÔNG tải lại trang
```
Toàn bộ việc gọi server nằm trong một hàm `api()` ở `assets/app.js`:
```js
async function api(path, data = null) {
  const options = { headers: { "X-CSRF-Token": APP.csrf } };
  if (data) {                                  // có data -> gửi POST
    options.method = "POST";
    options.body = data instanceof FormData ? data : new URLSearchParams(data);
  }
  const res = await fetch(APP.base + "/" + path, options);
  const json = await res.json();
  if (!json.ok) throw new Error(json.message);  // server báo lỗi -> ném lỗi
  return json;
}
```
Phía PHP, mỗi API nhận `action` rồi chạy đúng đoạn xử lý, cuối cùng gọi `json([...])` để trả kết quả.

Ví dụ luồng **Thêm hồ sơ** (`admin/index.php`):
1. Bấm "Thêm hồ sơ" → `openForm(0)` reset form và mở modal.
2. Bấm "Lưu" → `e.preventDefault()` chặn tải trang → `new FormData(form)` gom dữ liệu kèm ảnh.
3. `api("admin/api.php", data)` gửi lên với `action=save`.
4. PHP kiểm tra dữ liệu → `INSERT` (vì `id = 0`) → lưu ảnh → trả `{ok: true}`.
5. JS đóng modal, hiện toast, gọi `load()` để vẽ lại bảng.

## 5. Database (6 bảng)
- `violations` là bảng chính, nối với `vehicles`, `violation_types`, `users` (cán bộ lập, cột `created_by`).
- Một hồ sơ có nhiều ảnh (`violation_evidence`) và nhiều lần thanh toán (`payments`).
- Trạng thái hồ sơ:
  - `pending` (chờ xác minh, người dân chưa thấy)
  - `unpaid` (chưa nộp)
  - `paid` (đã nộp, chỉ đạt được khi thanh toán thành công)
  - `cancelled` (đã hủy)
- Không cho xóa xe đang có hồ sơ (khóa ngoại `RESTRICT`). Xóa hồ sơ thì ảnh và thanh toán của nó tự xóa theo (`CASCADE`).
- Biển số lưu dạng chuẩn hóa `51A12345` (hàm `normalize_plate`), lúc hiển thị mới định dạng thành `51A-123.45` (hàm `format_plate`).

## 6. Bảo mật cơ bản
| Chống | Cách làm |
|---|---|
| SQL Injection | Mọi câu SQL dùng dấu `?` qua hàm `db()` (prepared statement) |
| XSS | PHP in dữ liệu qua `e()`, JS chèn HTML qua `escapeHtml()` |
| CSRF | Mọi request POST phải gửi token trong header `X-CSRF-Token` |
| Lộ mật khẩu | Lưu bản băm `password_hash`, kiểm tra bằng `password_verify` |
| Upload file độc | Kiểm tra nội dung file là ảnh JPG/PNG thật, đổi tên ngẫu nhiên, `uploads/.htaccess` cấm chạy PHP |
| Truy cập trái phép | Trang và API admin đều kiểm tra `$_SESSION['user_id']` |

## 7. Câu hỏi thầy hay hỏi
- **AJAX là gì, dùng ở đâu?** Là cách gửi request ngầm bằng `fetch()` rồi nhận JSON, không tải lại trang. Em dùng ở: tra cứu; tạo mã QR và kiểm tra trạng thái thanh toán; tải bảng, tìm kiếm, thêm, sửa, xóa trong trang cán bộ.
- **Sao trang thanh toán tự biết đã trả tiền?** `setInterval` chạy hàm `tick()` mỗi giây để giảm đồng hồ, và cứ 3 giây gọi `pay_status` một lần (kỹ thuật *polling*). Khi server trả `succeeded` thì hiện biên lai.
- **Transaction để làm gì?** Khi thanh toán thành công phải sửa 2 bảng (`payments` và `violations`). Đặt 2 câu UPDATE giữa `beginTransaction()` và `commit()` thì cả hai cùng được ghi, hoặc không câu nào được ghi.
- **GET và POST?** GET dùng để đọc dữ liệu (`action=list`). POST dùng khi thay đổi dữ liệu (`save`, `delete`) và phải kèm CSRF token.
- **`FormData` và `URLSearchParams` khác nhau thế nào?** `FormData` gửi được cả file (dùng cho form có ảnh). `URLSearchParams` chỉ gửi dữ liệu dạng `key=value`.
- **Bootstrap dùng gì?** Grid (`row`, `col-md-*`) để giao diện co giãn trên điện thoại, cùng Navbar, Card, Table, Modal (form và mã QR), Toast (thông báo), Badge, Form controls và Bootstrap Icons.
