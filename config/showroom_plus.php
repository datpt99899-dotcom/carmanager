<?php
// Lõi nghiệp vụ mở rộng cho showroom ô tô cũ:
// Album ảnh & mẫu tin đăng bán, danh mục hãng/dòng + thông số xe cũ, CRM lịch hẹn & gợi ý xe, cảnh báo giấy tờ & sang tên.
require_once __DIR__ . '/helpers.php';

// ---------------- 1. Album nhiều ảnh & Tin đăng bán ----------------
function car_image_groups(): array {
    return [
        'NGOAI_THAT' => 'Ngoại thất',
        'NOI_THAT'   => 'Nội thất',
        'KHOANG_MAY' => 'Khoang máy',
        'GIAY_TO'    => 'Giấy tờ / ODO',
        'KHAC'       => 'Khác',
    ];
}

function car_images_list(PDO $pdo, int $maxe): array {
    try {
        $st = $pdo->prepare('SELECT * FROM hinhanh_xe WHERE maxe = ? ORDER BY la_anh_chinh DESC, thu_tu ASC, id ASC');
        $st->execute([$maxe]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

/** Lưu một file ảnh xe hợp lệ từ $_FILES; trả về đường dẫn tương đối 'uploads/cars/...' hoặc ném RuntimeException. */
function car_upload_image_file(array $file): string {
    if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Tải ảnh lên thất bại.');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmp) || filesize($tmp) > 8 * 1024 * 1024) {
        throw new RuntimeException('Ảnh không hợp lệ hoặc vượt quá 8MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($extMap[$mime]) || @getimagesize($tmp) === false) {
        throw new RuntimeException('Ảnh chỉ hỗ trợ JPG, PNG, WEBP hoặc GIF hợp lệ.');
    }
    $dir = dirname(__DIR__) . '/uploads/cars';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'car_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
    if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
        throw new RuntimeException('Không thể lưu ảnh lên máy chủ.');
    }
    return 'uploads/cars/' . $name;
}

/** Tạo nội dung bài đăng bán xe chuẩn showroom để sales copy gửi Zalo/Facebook. */
function car_build_share_post(array $car): string {
    $title = trim(($car['hangxe'] ?? '') . ' ' . ($car['dongxe'] ?? '') . (!empty($car['phien_ban']) ? ' ' . $car['phien_ban'] : '') . ' ' . ($car['namsanxuat'] ?? ''));
    $lines = [];
    $lines[] = '🚗 ' . mb_strtoupper($title, 'UTF-8');
    if ((float)($car['giaban_dukien'] ?? 0) > 0) {
        $lines[] = '💰 Giá chào bán: ' . money($car['giaban_dukien']) . ' (có thương lượng / hỗ trợ trả góp)';
    }
    $lines[] = '━━━━━━━━━━━━━━━━━━━━';
    $lines[] = '• Năm sản xuất: ' . ($car['namsanxuat'] ?? '—');
    $lines[] = '• ODO: ' . number_format((int)($car['odo'] ?? 0), 0, ',', '.') . ' km';
    if (!empty($car['hop_so'])) $lines[] = '• Hộp số: ' . (car_transmission_options()[$car['hop_so']] ?? $car['hop_so']);
    if (!empty($car['nhien_lieu'])) $lines[] = '• Nhiên liệu: ' . (car_fuel_options()[$car['nhien_lieu']] ?? $car['nhien_lieu']);
    if (!empty($car['mausac'])) $lines[] = '• Màu sắc: ' . $car['mausac'];
    if (!empty($car['xuatxu'])) $lines[] = '• Xuất xứ: ' . $car['xuatxu'];
    if (!empty($car['so_doi_chu'])) $lines[] = '• Số đời chủ: ' . (int)$car['so_doi_chu'] . ' chủ';
    if (!empty($car['bienso'])) $lines[] = '• Biển số: ' . $car['bienso'];
    if (!empty($car['tinhtrang_phaply'])) $lines[] = '• Pháp lý: ' . $car['tinhtrang_phaply'];
    $lines[] = '';
    if (!empty($car['mota'])) {
        $lines[] = trim((string)$car['mota']);
    }
    $lines[] = '📞 Hotline: 0346.779.166 — Em Đạt';
    $lines[] = '✅ Cam kết không đâm đụng, không ngập nước, máy móc nguyên bản, hỗ trợ Bank lên tới 70% giá trị xe.';
    return implode("\n", $lines);
}

// ---------------- 2. Danh mục hãng/dòng & thông số xe cũ ----------------
function car_transmission_options(): array {
    return [
        'AT'  => 'Số tự động (AT)',
        'CVT' => 'Vô cấp (CVT)',
        'DCT' => 'Ly hợp kép (DCT)',
        'MT'  => 'Số sàn (MT)',
    ];
}

function car_fuel_options(): array {
    return [
        'XANG'   => 'Xăng',
        'DAU'    => 'Dầu (Diesel)',
        'HYBRID' => 'Hybrid',
        'DIEN'   => 'Điện (EV)',
    ];
}

function catalog_brands(PDO $pdo, bool $onlyActive = true): array {
    try {
        $where = $onlyActive ? 'WHERE dang_dung = 1' : '';
        return $pdo->query("SELECT id, ten, dang_dung FROM hang_xe $where ORDER BY ten")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function catalog_models(PDO $pdo, bool $onlyActive = true): array {
    try {
        $where = $onlyActive ? 'WHERE d.dang_dung = 1 AND h.dang_dung = 1' : '';
        return $pdo->query("SELECT d.id, d.hang_id, d.ten, d.dang_dung, h.ten AS ten_hang FROM dong_xe d JOIN hang_xe h ON h.id = d.hang_id $where ORDER BY h.ten, d.ten")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

// ---------------- 3. CRM nhẹ: Lịch hẹn & Gợi ý xe khớp nhu cầu ----------------
function crm_activity_types(): array {
    return [
        'XEM_XE' => 'Hẹn xem xe',
        'LAI_THU' => 'Hẹn lái thử',
        'TU_VAN' => 'Tư vấn / gọi điện',
    ];
}

function crm_activity_statuses(): array {
    return [
        'CHO_HEN' => 'Chờ hẹn',
        'DA_GAP'  => 'Đã gặp',
        'HUY'     => 'Đã hủy',
    ];
}

function crm_activity_status_classes(): array {
    return [
        'CHO_HEN' => 'status-deposited',
        'DA_GAP'  => 'status-ready',
        'HUY'     => 'status-cancel',
    ];
}

/** Danh sách xe đang READY khớp hãng quan tâm và/hoặc ngân sách của khách hàng. */
function crm_matching_cars(PDO $pdo, array $customer, int $limit = 6): array {
    $hang = trim((string)($customer['hang_quantam'] ?? ''));
    $tu = $customer['ngansach_tu'] !== null && $customer['ngansach_tu'] !== '' ? (float)$customer['ngansach_tu'] : 0.0;
    $den = $customer['ngansach_den'] !== null && $customer['ngansach_den'] !== '' ? (float)$customer['ngansach_den'] : 0.0;
    if ($hang === '' && $tu <= 0 && $den <= 0) return [];

    $where = ["trangthai = 'READY'"];
    $params = [];
    if ($hang !== '') {
        $where[] = 'hangxe LIKE ?';
        $params[] = '%' . $hang . '%';
    }
    if ($tu > 0) {
        $where[] = 'COALESCE(giaban_dukien, 0) >= ?';
        $params[] = $tu;
    }
    if ($den > 0) {
        $where[] = 'COALESCE(giaban_dukien, 0) > 0 AND giaban_dukien <= ?';
        $params[] = $den;
    }
    $sql = 'SELECT maxe, hangxe, dongxe, phien_ban, namsanxuat, bienso, odo, giaban_dukien, hinhanh
            FROM xe WHERE ' . implode(' AND ', $where) . ' ORDER BY giaban_dukien ASC, maxe DESC LIMIT ' . max(1, $limit);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Đếm lịch hẹn đang chờ từ hôm nay đến 3 ngày tới (hoặc quá giờ chưa xử lý). */
function crm_upcoming_appointments(PDO $pdo, int $daysAhead = 3, int $limit = 8): array {
    try {
        $st = $pdo->prepare("SELECT l.*, k.hoten AS ten_khach, k.sodienthoai, x.hangxe, x.dongxe, x.bienso, n.hoten AS ten_nv
                             FROM lichhen_khach l
                             JOIN khachhang k ON k.makhachhang = l.makhachhang
                             LEFT JOIN xe x ON x.maxe = l.maxe
                             LEFT JOIN nhanvien n ON n.manhanvien = l.manhanvien
                             WHERE l.trangthai = 'CHO_HEN' AND l.thoigian_hen <= DATE_ADD(NOW(), INTERVAL ? DAY)
                             ORDER BY l.thoigian_hen ASC LIMIT " . max(1, $limit));
        $st->execute([$daysAhead]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

// ---------------- 4. Cảnh báo giấy tờ sắp hết hạn & Theo dõi rút hồ sơ / sang tên ----------------
/** Danh sách giấy tờ của xe ĐANG TỒN KHO đã hết hạn hoặc sắp hết hạn trong $days ngày tới. */
function docs_expiring_rows(PDO $pdo, int $days = 30): array {
    try {
        $st = $pdo->prepare("SELECT g.magiayto, g.maxe, g.loai, g.ngayhethan, DATEDIFF(g.ngayhethan, CURDATE()) AS con_ngay,
                                    x.hangxe, x.dongxe, x.bienso, x.trangthai
                             FROM giayto_xe g
                             JOIN xe x ON x.maxe = g.maxe
                             WHERE x.trangthai IN ('NEW','SPA','READY','DEPOSITED')
                               AND g.ngayhethan IS NOT NULL
                               AND g.ngayhethan <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
                             ORDER BY g.ngayhethan ASC, g.magiayto ASC");
        $st->execute([$days]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function transfer_steps(): array {
    return [
        'CHO_RUT_HOSO' => 'Chờ rút hồ sơ gốc',
        'DA_RUT_HOSO'  => 'Đã rút hồ sơ gốc',
        'DA_NOP_THUE'  => 'Đã nộp thuế trước bạ',
        'DA_SANG_TEN'  => 'Đã bấm biển / Sang tên',
        'HOAN_TAT'     => 'Hoàn tất bàn giao giấy tờ',
    ];
}

function transfer_status_classes(): array {
    return [
        'CHO_RUT_HOSO' => 'status-cancel',
        'DA_RUT_HOSO'  => 'status-spa',
        'DA_NOP_THUE'  => 'status-deposited',
        'DA_SANG_TEN'  => 'status-new',
        'HOAN_TAT'     => 'status-ready',
    ];
}

function transfer_upsert(PDO $pdo, int $maphieuban, string $buoc, ?string $han, string $ghichu, int $nv): void {
    if (!isset(transfer_steps()[$buoc])) throw new RuntimeException('Bước xử lý hồ sơ không hợp lệ.');
    if ($han !== null && $han !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $han) || !checkdate((int)substr($han, 5, 2), (int)substr($han, 8, 2), (int)substr($han, 0, 4))) {
            throw new RuntimeException('Ngày hẹn dự kiến không hợp lệ.');
        }
    } else {
        $han = null;
    }
    $st = $pdo->prepare('SELECT trangthai_giaodich FROM phieuban WHERE maphieuban = ? FOR UPDATE');
    $st->execute([$maphieuban]);
    $status = $st->fetchColumn();
    if ($status === false) throw new RuntimeException('Không tìm thấy phiếu bán.');
    if ($status !== 'SOLD') throw new RuntimeException('Chỉ theo dõi rút hồ sơ / sang tên cho phiếu đã bán (SOLD).');

    $ghichu = trim($ghichu);
    $pdo->prepare("INSERT INTO sangten_hoso (maphieuban, buoc_hientai, han_dukien, ghichu, nguoi_capnhat)
                   VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE buoc_hientai = VALUES(buoc_hientai), han_dukien = VALUES(han_dukien),
                                           ghichu = VALUES(ghichu), nguoi_capnhat = VALUES(nguoi_capnhat), capnhat_luc = NOW()")
        ->execute([$maphieuban, $buoc, $han, $ghichu !== '' ? mb_substr($ghichu, 0, 500) : null, $nv > 0 ? $nv : null]);
    audit_log($pdo, 'CAP_NHAT_SANG_TEN', 'phieuban', $maphieuban, ['buoc' => $buoc, 'han' => $han]);
}
