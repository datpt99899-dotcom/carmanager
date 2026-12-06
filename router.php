<?php
// Bộ định tuyến bảo vệ cho máy chủ PHP tích hợp (php -S ... router.php).
// Thay thế vai trò của .htaccess khi không chạy dưới Apache: chặn đọc file cấu hình, CSDL, log, mã nguồn nhạy cảm và chặn chạy PHP trong uploads/.

$uriPath = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
$norm = str_replace('\\', '/', $uriPath);

// 1. Chặn path traversal, tập tin ẩn (dotfile: .git, .htaccess, .env...)
if (strpos($norm, '..') !== false || preg_match('#/\.#', $norm)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// 2. Chặn toàn bộ thư mục nội bộ / nhạy cảm
if (preg_match('#^/(config|database|partials|tools|tests|runtime|backups|docs)(/|$)#i', $norm)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// 3. Chặn các tệp nhạy cảm ở thư mục gốc
if (preg_match('#^/(schema\.sql|router\.php|[a-z0-9_-]+\.bat|README\.md|CHANGELOG\.md|LICENSE)$#i', $norm)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// 4. Trong thư mục uploads/: tuyệt đối không cho thực thi mã PHP
if (preg_match('#^/uploads/.*\.(php|phtml|phar|php[0-9])$#i', $norm)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// 5. Trả về false để PHP built-in server phục vụ tệp tĩnh / kịch bản PHP hợp lệ
$full = __DIR__ . $norm;
if ($norm !== '/' && is_file($full)) {
    return false;
}

if ($norm === '/' || is_dir($full)) {
    $idx = rtrim($full, '/') . '/index.php';
    if (is_file($idx)) {
        require $idx;
        return true;
    }
}

http_response_code(404);
echo '404 Not Found';
return true;
