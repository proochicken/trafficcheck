# TrafficCheck

Website tra cứu phương tiện vi phạm giao thông, viết bằng **PHP thuần + MySQL + Bootstrap 5 + AJAX**.
Giải thích chức năng và code chi tiết nằm trong **[HUONG_DAN.md](HUONG_DAN.md)**.

**Bản chạy online (dự phòng):** https://wordpress-trafficcheck.infinityfreeapp.com/trafficcheck/

---

## Chạy trên một máy khác (ví dụ máy ở trường) – 3 bước

### Bước 1 – Lấy code về

Chọn **một** trong hai cách:

- **Tải ZIP (không cần cài gì):** vào https://github.com/proochicken/trafficcheck → nút xanh **Code** → **Download ZIP** → chuột phải file ZIP → **Extract All**.
  Giải nén ra đâu cũng được (Desktop, Downloads…). Thư mục tên `trafficcheck-main` cũng không sao.
- **Dùng Git:** `git clone https://github.com/proochicken/trafficcheck.git`

### Bước 2 – Có XAMPP

- Máy đã cài XAMPP (thường ở `C:\xampp`): không cần làm gì thêm.
- Máy **chưa có XAMPP**: bỏ qua bước 1 và 3, dùng **bản đầy đủ** ở mục bên dưới.

> Nếu XAMPP Control Panel đang mở và Apache/MySQL đã được bật thì cứ để nguyên – script sẽ dùng luôn.

### Bước 3 – Nhấp đúp `setup.bat`

Script tự làm hết, trình duyệt sẽ tự mở trang web khi xong.

- Nếu Windows hiện **"Windows protected your PC"**: bấm **More info** → **Run anyway**.
- Nếu máy trường hỏi mật khẩu MySQL: gõ mật khẩu root của máy đó, script sẽ tự ghi vào `config.php`.

**Tài khoản cán bộ:** `admin / admin123` hoặc `canbo / canbo123`
**Biển số để thử tra cứu:** `51A-123.45`, `59B1-234.56`, `30H-678.90`

---

## Máy KHÔNG có XAMPP: bản đầy đủ (không cần cài gì)

1. Vào https://github.com/proochicken/trafficcheck/releases → tải **trafficcheck-full.zip** (~145 MB, đã kèm Apache, PHP, MySQL, phpMyAdmin).
2. Chuột phải → **Extract All**. Nên giải nén vào đường dẫn **không dấu, không khoảng trắng**, ví dụ `C:\tc` hoặc `D:\tc`.
3. Nhấp đúp **`CHAY_TRAFFICCHECK.bat`**.

Script sẽ: kiểm tra Visual C++ Runtime (thiếu thì tự mở link tải `vc_redist.x64.exe`) → sửa đường dẫn XAMPP theo chỗ bạn giải nén → gọi `setup.bat` (bật MySQL, Apache, import database, mở trình duyệt).

---

## `setup.bat` làm những gì?

| # | Việc | Vì sao |
|---|------|--------|
| 1 | Tìm thư mục XAMPP (ổ C → L), không thấy thì hỏi đường dẫn | Máy mỗi nơi cài một chỗ |
| 2 | Chép project vào `xampp\htdocs\trafficcheck` | `config.php` đặt `BASE_URL = '/trafficcheck'`, tên thư mục phải đúng |
| 3 | Bật MySQL (nếu chưa chạy), chờ tới khi sẵn sàng | |
| 4 | Thử đăng nhập `root` không mật khẩu; nếu không được thì hỏi mật khẩu và sửa `config.php` | Một số máy đặt mật khẩu cho root |
| 5 | Import `database.sql` (tạo database + 6 bảng + dữ liệu mẫu). Nếu database đã có thì hỏi có import lại không | |
| 6 | Bật Apache. Cổng 80 bị chiếm (IIS, Skype, VMware…) thì tự chuyển sang **8080**; cổng 443 bị chiếm thì chuyển HTTPS sang 4433 | Lỗi hay gặp nhất trên máy lạ |
| 7 | Mở `http://localhost/trafficcheck/` (hoặc `http://localhost:8080/trafficcheck/`) | |

File cấu hình Apache bị sửa đều được sao lưu thành `*.bak` bên cạnh.

---

## Xử lý lỗi

| Hiện tượng | Cách xử lý |
|---|---|
| Không tìm thấy XAMPP | Gõ đường dẫn khi được hỏi, ví dụ `D:\xampp` |
| MySQL không khởi động được | Mở XAMPP Control Panel → **Start** dòng MySQL → bấm **Logs** xem lỗi. Hay gặp nhất: máy có sẵn một MySQL khác chiếm cổng 3306 → tắt service đó trong `services.msc` |
| Apache không khởi động được | XAMPP Control Panel → **Config** (dòng Apache) → `httpd.conf` → đổi `Listen 80` thành một cổng khác, ví dụ `Listen 8081` → Start lại → mở `http://localhost:8081/trafficcheck/` |
| Trang báo lỗi kết nối database / "Access denied" | Mở `C:\xampp\htdocs\trafficcheck\config.php`, sửa dòng `$db_pass = '';` |
| Trang trắng hoặc 404 | Kiểm tra thư mục đúng là `htdocs\trafficcheck` và địa chỉ có `/trafficcheck/` |
| Font khác so với máy nhà | Máy không có Internet nên không tải được Google Font, web tự dùng Arial (vẫn là sans-serif) |
| Máy chặn chạy file `.bat` | Làm theo mục **Làm thủ công** bên dưới |

---

## Làm thủ công (khi không chạy được script)

1. Chép thư mục code vào `C:\xampp\htdocs\` và **đổi tên** thành `trafficcheck`.
2. Mở **XAMPP Control Panel** → **Start** Apache và MySQL.
3. Mở `http://localhost/phpmyadmin` → tab **Import** → **Choose File** → chọn `database.sql` → **Import / Go**.
4. Mở `http://localhost/trafficcheck/`.

---

## Tắt sau khi báo cáo

XAMPP Control Panel → **Stop** Apache và MySQL, hoặc chạy `apache_stop.bat` và `mysql_stop.bat` trong thư mục XAMPP.

---

## Cập nhật code lên GitHub (trên máy cá nhân)

Nhấp đúp `push_github.bat`: tự `git add` / `commit` / `push` lên https://github.com/proochicken/trafficcheck
(lần đầu sẽ mở trang tạo repo và yêu cầu đăng nhập GitHub).
