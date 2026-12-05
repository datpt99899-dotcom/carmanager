<?php
// Lõi nghiệp vụ THU MUA (đề xuất → kiểm định → dự toán → duyệt → chi cọc → hoàn tất). Dùng chung cho các trang purchases/*.
require_once __DIR__ . '/helpers.php';

// ---------------- Chính sách có hiệu lực theo thời gian ----------------
function policy_row(PDO $pdo, string $ma, ?string $date = null): ?array {
    $st = $pdo->prepare('SELECT * FROM chinhsach_hieuluc WHERE ma = ? AND hieuluc_tu <= ? AND (hieuluc_den IS NULL OR hieuluc_den >= ?) ORDER BY hieuluc_tu DESC LIMIT 1');
    $d = $date ?: date('Y-m-d');
    $st->execute([$ma, $d, $d]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
function policy_value(PDO $pdo, string $ma, $default = null, ?string $date = null) {
    $r = policy_row($pdo, $ma, $date);
    return $r ? $r['gia_tri'] : $default;
}
/** Đặt phiên bản chính sách mới có hiệu lực từ $from; đóng khoảng cũ, không cho chồng lấn. */
function policy_set(PDO $pdo, string $ma, string $value, string $from, int $userId, string $note = ''): void {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !checkdate((int)substr($from, 5, 2), (int)substr($from, 8, 2), (int)substr($from, 0, 4))) throw new RuntimeException('Ngày hiệu lực không hợp lệ.');
    $st = $pdo->prepare('SELECT machinhsach, hieuluc_tu FROM chinhsach_hieuluc WHERE ma = ? ORDER BY hieuluc_tu DESC LIMIT 1 FOR UPDATE');
    $st->execute([$ma]);
    $last = $st->fetch();
    if ($last) {
        if ($from <= $last['hieuluc_tu']) throw new RuntimeException('Ngày hiệu lực phải sau phiên bản gần nhất (' . $last['hieuluc_tu'] . ').');
        $pdo->prepare('UPDATE chinhsach_hieuluc SET hieuluc_den = ? WHERE machinhsach = ?')->execute([date('Y-m-d', strtotime($from . ' -1 day')), $last['machinhsach']]);
    }
    $pdo->prepare('INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu, nguoitao) VALUES (?,?,0,?,?,?)')->execute([$ma, $value, $from, $note !== '' ? $note : null, $userId]);
    audit_log($pdo, 'DAT_CHINH_SACH', 'chinhsach', null, ['ma' => $ma, 'gia_tri' => $value, 'tu' => $from]);
}

// ---------------- Công thức dự toán ----------------
/** Giá mua tối đa = giá bán kỳ vọng − chi phí sau mua − chi phí bán − chi phí vốn/thuế − lợi nhuận mục tiêu (thiết kế v3, mục 10). */
function purchase_max_price(float $giaBan, float $sauMua, float $chiPhiBan, float $vonThue, float $loiNhuan): float {
    return round($giaBan - $sauMua - $chiPhiBan - $vonThue - $loiNhuan, 2);
}

// ---------------- Chuyển trạng thái đề xuất mua ----------------
function purchase_transitions(): array {
    return [
        'NHAP'        => ['CHO_DUYET', 'DA_HUY'],
        'CHO_DUYET'   => ['DA_DUYET', 'TU_CHOI', 'CAN_BO_SUNG', 'DA_HUY'],
        'CAN_BO_SUNG' => ['NHAP', 'DA_HUY'],
        'DA_DUYET'    => ['HOAN_TAT', 'NHAP', 'HET_HAN', 'DA_HUY'],
        'TU_CHOI' => [], 'HET_HAN' => [], 'DA_HUY' => [], 'HOAN_TAT' => [],
    ];
}
function purchase_status_labels(): array {
    return ['NHAP' => 'Nháp', 'CHO_DUYET' => 'Chờ duyệt', 'CAN_BO_SUNG' => 'Cần bổ sung', 'DA_DUYET' => 'Đã duyệt', 'TU_CHOI' => 'Từ chối',
            'HET_HAN' => 'Hết hạn', 'DA_HUY' => 'Đã hủy', 'HOAN_TAT' => 'Hoàn tất'];
}
function purchase_status_classes(): array {
    return ['NHAP' => 'status-new', 'CHO_DUYET' => 'status-spa', 'CAN_BO_SUNG' => 'status-spa', 'DA_DUYET' => 'status-deposited', 'TU_CHOI' => 'status-cancel',
            'HET_HAN' => 'status-cancel', 'DA_HUY' => 'status-cancel', 'HOAN_TAT' => 'status-sold'];
}
/** Trạng thái xe tương ứng khi đề xuất chuyển sang $new (null = không đổi). */
function purchase_car_target(string $new): ?string {
    return ['DA_DUYET' => 'BUYING', 'NHAP' => 'PROPOSED', 'TU_CHOI' => 'REJECTED', 'HET_HAN' => 'REJECTED', 'DA_HUY' => 'REJECTED', 'HOAN_TAT' => 'NEW'][$new] ?? null;
}

/**
 * Đổi trạng thái đề xuất mua: khóa dòng, kiểm tra bảng chuyển, đồng bộ trạng thái xe, ghi nhật ký.
 * Chạy trong transaction của nơi gọi. Trả về dòng phieunhap (trước khi đổi). Ném RuntimeException nếu không hợp lệ.
 */
function purchase_set_status(PDO $pdo, int $id, string $new, int $nvId, string $note = ''): array {
    $st = $pdo->prepare('SELECT * FROM phieunhap WHERE maphieunhap = ? FOR UPDATE');
    $st->execute([$id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) throw new RuntimeException('Không tìm thấy đề xuất mua.');
    $old = $p['trangthai'];
    if (!in_array($new, purchase_transitions()[$old] ?? [], true)) {
        $l = purchase_status_labels();
        throw new RuntimeException('Đề xuất đang ở trạng thái "' . ($l[$old] ?? $old) . '" nên không thể chuyển sang "' . ($l[$new] ?? $new) . '".');
    }
    $pdo->prepare('UPDATE phieunhap SET trangthai = ? WHERE maphieunhap = ?')->execute([$new, $id]);
    $target = purchase_car_target($new);
    if ($target) car_set_status($pdo, (int)$p['maxe'], $target, $nvId, 'Đề xuất mua #' . $id . ': ' . ($note !== '' ? $note : $new));
    audit_log($pdo, 'DOI_TRANG_THAI_DE_XUAT_MUA', 'phieunhap', $id, ['tu' => $old, 'den' => $new, 'ghichu' => $note]);
    return $p;
}

/** Phiên bản dự toán mới nhất của đề xuất. */
function purchase_latest_version(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT * FROM phienban_dexuat WHERE maphieunhap = ? ORDER BY sophienban DESC LIMIT 1');
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Hết hạn đề xuất đã duyệt quá hạn hiệu lực. Chạy khi truy cập trang thu mua và bằng tools/chay_tacvu.php.
 * Đề xuất ĐÃ CHI CỌC cho chủ xe thì không tự hết hạn (cần kế toán xử lý tiền cọc trước) và được đánh dấu "quá hạn" trên giao diện.
 */
function purchase_expire_due(PDO $pdo): int {
    $ids = $pdo->query("SELECT maphieunhap FROM phieunhap WHERE trangthai = 'DA_DUYET' AND han_hieu_luc IS NOT NULL AND han_hieu_luc < CURDATE() AND tiencoc_mua <= 0")->fetchAll(PDO::FETCH_COLUMN);
    $n = 0;
    foreach ($ids as $id) {
        try {
            $pdo->beginTransaction();
            purchase_set_status($pdo, (int)$id, 'HET_HAN', 0, 'Quá hạn hiệu lực');
            $pdo->commit();
            $n++;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('purchase_expire_due #' . $id . ': ' . $e->getMessage());
        }
    }
    return $n;
}
