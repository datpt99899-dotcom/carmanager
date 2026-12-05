<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

function invoice_payment_label(string $method): string {
    return [
        'cash' => 'Tiền mặt',
        'bank' => 'Chuyển khoản',
        'loan' => 'Trả góp / vay ngân hàng',
    ][$method] ?? $method;
}

function invoice_company_info(): array {
    return showroom_info();
}

function invoice_fetch_sale(PDO $pdo, int $maphieuban): ?array {
    $sql = "SELECT p.*, 
                   x.hangxe, x.dongxe, x.bienso, x.namsanxuat, x.mausac, x.odo, x.sokhung, x.somay,
                   k.hoten AS tenkhach, k.sodienthoai AS sdtkhach, k.email AS emailkhach, k.diachi AS diachikhach, k.socccd,
                   n.hoten AS tennhanvien,
                   b.ngaybangiao, b.noidungbangiao
            FROM phieuban p
            JOIN xe x ON x.maxe = p.maxe
            JOIN khachhang k ON k.makhachhang = p.makhachhang
            LEFT JOIN nhanvien n ON n.manhanvien = p.manhanvien
            LEFT JOIN bangiaoxe b ON b.maphieuban = p.maphieuban
            WHERE p.maphieuban = ?
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$maphieuban]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function invoice_fetch_receipt(PDO $pdo, int $maphieuban, string $type): ?array {
    $sale = invoice_fetch_sale($pdo, $maphieuban);
    if (!$sale) return null;

    // Tìm theo loại nghiệp vụ (bản cũ so khớp chuỗi tiếng Việt trong 'noidung' nên rất dễ vỡ).
    $kinds = $type === 'sale' ? ['THANH_TOAN_BAN', 'THU_BAN_CU'] : ['COC_BAN'];
    $in = implode(',', array_fill(0, count($kinds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM giaodichtaichinh WHERE maphieuban = ? AND loai_nghiepvu IN ($in) ORDER BY magiaodich DESC LIMIT 1");
    $stmt->execute(array_merge([$maphieuban], $kinds));
    $tx = $stmt->fetch();
    if (!$tx) return null;

    // Dòng "thu bán xe" của dữ liệu cũ ghi toàn bộ giá bán (đã gồm tiền cọc): hiển thị đúng phần khách trả thêm.
    if ($tx['loai_nghiepvu'] === 'THU_BAN_CU') {
        $tx['sotien'] = max(0, round((float)$sale['giaban_chot'] - (float)$sale['tiencoc_ban'], 2));
    }
    return ['sale' => $sale, 'tx' => $tx, 'type' => $type];
}
