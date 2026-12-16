<?php
/**
 * PHẦN ĐẦU TRANG (dùng chung cho mọi trang).
 * Trang gọi đặt trước: $title = tiêu đề, $menu = mục menu đang mở.
 */
$loggedIn = !empty($_SESSION['user_id']);
$menu = $menu ?? '';
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'TrafficCheck') ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;600;800&display=swap" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/style.css" rel="stylesheet">
    <script>
        // Truyền thông tin từ PHP sang JavaScript
        const APP = { base: "<?= BASE_URL ?>", csrf: "<?= $_SESSION['csrf'] ?>" };
    </script>
</head>
<body>
<nav class="navbar navbar-expand-md navbar-dark site-nav">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/">
            <i class="bi bi-sign-stop-fill text-warning"></i> Traffic<span class="text-warning">Check</span>
        </a>
        <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item"><a class="nav-link <?= $menu == 'lookup' ? 'active' : '' ?>" href="<?= BASE_URL ?>/">Tra cứu</a></li>
                <?php if ($loggedIn): ?>
                    <li class="nav-item"><a class="nav-link <?= $menu == 'violations' ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/">Hồ sơ vi phạm</a></li>
                    <li class="nav-item"><a class="nav-link <?= $menu == 'vehicles' ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/vehicles.php">Phương tiện</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/logout.php">Đăng xuất (<?= e($_SESSION['full_name']) ?>)</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/login.php"><i class="bi bi-person-lock"></i> Cán bộ đăng nhập</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
