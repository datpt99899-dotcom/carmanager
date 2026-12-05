<?php
// Đã đóng đăng ký công khai: trước đây bất kỳ ai cũng tự tạo được tài khoản và (do các trang chỉ kiểm tra "đã đăng nhập")
// truy cập được cả chức năng xóa xe/khách, đặt cọc, bán. Tài khoản nay do quản trị viên cấp tại admin/users.php.
require_once __DIR__ . '/../config/helpers.php';
flash_set('info', 'Đăng ký công khai đã đóng. Vui lòng liên hệ quản trị viên để được cấp tài khoản.');
redirect('auth/login.php');
