<?php
// ĐĂNG XUẤT: xóa session rồi về trang chủ
require 'config.php';
session_destroy();
header('Location: ' . BASE_URL . '/');
