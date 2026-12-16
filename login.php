<?php
/**
 * ĐĂNG NHẬP CÁN BỘ
 * Mật khẩu trong DB là bản băm bcrypt -> kiểm tra bằng password_verify()
 */
require 'config.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = db('SELECT * FROM users WHERE username = ? AND is_active = 1', [$_POST['username']])->fetch();

    if ($user && password_verify($_POST['password'], $user['password_hash'])) {
        session_regenerate_id(true);               // đổi mã phiên mới cho an toàn
        $_SESSION['user_id'] = $user['id'];        // đánh dấu "đã đăng nhập"
        $_SESSION['full_name'] = $user['full_name'];
        header('Location: ' . BASE_URL . '/admin/');
        exit;
    }
    $error = 'Sai tên đăng nhập hoặc mật khẩu.';
}

$title = 'Đăng nhập';
require 'includes/header.php';
?>
<div class="container my-5" style="max-width: 400px">
    <div class="card card-body p-4">
        <h4 class="text-center mb-4"><i class="bi bi-person-badge"></i> Đăng nhập cán bộ</h4>
        <?php if ($error): ?><div class="alert alert-danger py-2"><?= $error ?></div><?php endif; ?>
        <form method="post">
            <input class="form-control mb-3" name="username" placeholder="Tên đăng nhập" required autofocus>
            <input class="form-control mb-3" name="password" type="password" placeholder="Mật khẩu" required>
            <button class="btn btn-primary w-100">Đăng nhập</button>
        </form>
        <p class="small text-muted mt-3 mb-0">Tài khoản thử: <b>admin / admin123</b> hoặc <b>canbo / canbo123</b></p>
    </div>
</div>
<?php require 'includes/footer.php'; ?>
</body>
</html>
