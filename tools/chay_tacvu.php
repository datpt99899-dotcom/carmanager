<?php
// Dùng: php tools/chay_tacvu.php  — chạy các tác vụ định kỳ (nên đặt lịch mỗi giờ: Task Scheduler/cron).
// Hiện có: hết hạn đề xuất mua quá hạn hiệu lực. Các trang thu mua cũng tự chạy khi mở nên không bắt buộc đặt lịch.
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/purchase.php';
echo 'Đã hết hạn ' . purchase_expire_due($pdo) . " đề xuất mua quá hạn.\n";
