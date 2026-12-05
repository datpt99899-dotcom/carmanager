<?php
// Lõi nghiệp vụ TÀI CHÍNH: công nợ phải thu (ngân hàng giải ngân) / phải trả (mua chịu), chi phí bán hàng, đảo bút toán.
// Mọi hàm chạy trong transaction của nơi gọi và khóa dòng (FOR UPDATE) trước khi đọc-rồi-ghi.
require_once __DIR__ . '/helpers.php';

function debt_status_labels(): array { return ['MO' => 'Chưa thanh toán', 'TRA_MOT_PHAN' => 'Đã thanh toán một phần', 'DA_THANH_TOAN' => 'Đã thanh toán đủ', 'DA_HUY' => 'Đã hủy (đảo đơn)']; }
function debt_status_classes(): array { return ['MO' => 'status-cancel', 'TRA_MOT_PHAN' => 'status-spa', 'DA_THANH_TOAN' => 'status-ready', 'DA_HUY' => 'status-cancel']; }
function expense_types(): array { return ['HOA_HONG' => 'Hoa hồng môi giới/nhân viên', 'QUANG_CAO' => 'Quảng cáo', 'GIAO_XE' => 'Giao xe/vận chuyển', 'KHAC' => 'Khác']; }
function expense_status_labels(): array { return ['CHO_XAC_NHAN' => 'Chờ xác nhận', 'DA_XAC_NHAN' => 'Đã xác nhận', 'TU_CHOI' => 'Từ chối', 'DA_DAO' => 'Đã đảo']; }
function expense_status_classes(): array { return ['CHO_XAC_NHAN' => 'status-spa', 'DA_XAC_NHAN' => 'status-ready', 'TU_CHOI' => 'status-cancel', 'DA_DAO' => 'status-cancel']; }
function ledger_type_labels(): array {
    return ['COC_BAN' => 'Thu cọc bán xe', 'THANH_TOAN_BAN' => 'Thu tiền bán xe', 'THU_BAN_CU' => 'Thu bán xe (dữ liệu cũ)', 'HOAN_COC' => 'Hoàn cọc cho khách',
            'CHI_SPA' => 'Chi phí spa', 'CHI_SPA_CU' => 'Chi phí spa (dữ liệu cũ)', 'COC_MUA' => 'Chi cọc mua xe', 'THANH_TOAN_MUA' => 'Thanh toán mua xe',
            'HOAN_COC_MUA' => 'Chủ xe hoàn cọc', 'THU_CONG_NO' => 'Thu công nợ (ngân hàng)', 'TRA_CONG_NO_MUA' => 'Trả công nợ mua xe', 'TRA_CONG_NO_SPA' => 'Trả công nợ gara (spa)', 'HOAN_NGAN_HANG' => 'Hoàn tiền ngân hàng do đảo đơn bán',
            'CHI_PHI_BAN' => 'Chi phí bán hàng', 'HOAN_TIEN_BAN' => 'Hoàn tiền do đảo đơn bán', 'DAO_THU_CONG_NO' => 'Đảo: thu công nợ', 'DAO_TRA_CONG_NO' => 'Đảo: trả công nợ', 'DAO_CHI_PHI_BAN' => 'Đảo: chi phí bán hàng', 'KHAC' => 'Khác'];
}
/** Loại dòng sổ được phép đảo bút toán (những loại có thể khôi phục đúng trạng thái công nợ/chi phí). */
function ledger_reversible_types(): array { return ['THU_CONG_NO', 'TRA_CONG_NO_MUA', 'TRA_CONG_NO_SPA', 'CHI_PHI_BAN']; }

function debt_compute_status(float $goc, float $da): string {
    if ($da <= 0.004) return 'MO';
    return $da + 0.004 >= $goc ? 'DA_THANH_TOAN' : 'TRA_MOT_PHAN';
}

/** Tìm hoặc tạo đối tác (ngân hàng...) theo tên; trả về madoitac. */
function ensure_partner(PDO $pdo, string $name, string $type): int {
    $name = trim($name);
    $st = $pdo->prepare('SELECT madoitac FROM doitac WHERE tendoitac = ? AND loai_doitac = ? LIMIT 1');
    $st->execute([$name, $type]);
    $id = $st->fetchColumn();
    if ($id) return (int)$id;
    $pdo->prepare('INSERT INTO doitac (tendoitac, loai_doitac) VALUES (?, ?)')->execute([$name, $type]);
    return (int)$pdo->lastInsertId();
}

/** Tạo khoản công nợ. */
function debt_create(PDO $pdo, string $loai, string $doituong, ?int $madoitac, string $ten, ?int $maphieuban, ?int $maphieunhap, float $goc, string $han, int $nv, string $ghichu = '', ?int $maphieuspa = null): int {
    if ($goc <= 0) throw new RuntimeException('Số tiền công nợ phải lớn hơn 0.');
    $pdo->prepare('INSERT INTO congno (loai, doituong, madoitac, ten_doituong, maphieuban, maphieunhap, maphieuspa, sotien_goc, han_thanhtoan, ghichu, manhanvien) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$loai, $doituong, $madoitac, $ten, $maphieuban, $maphieunhap, $maphieuspa, $goc, $han, $ghichu !== '' ? $ghichu : null, $nv]);
    $id = (int)$pdo->lastInsertId();
    audit_log($pdo, 'TAO_CONG_NO', 'congno', $id, ['loai' => $loai, 'doituong' => $ten, 'sotien' => $goc, 'han' => $han]);
    return $id;
}

/** Ghi nhận thanh toán một khoản công nợ (thu từ ngân hàng / trả người bán). */
function debt_pay(PDO $pdo, int $macongno, float $amount, string $method, int $nv): array {
    $st = $pdo->prepare('SELECT * FROM congno WHERE macongno = ? FOR UPDATE'); $st->execute([$macongno]); $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) throw new RuntimeException('Không tìm thấy khoản công nợ.');
    if ($c['trangthai'] === 'DA_HUY') throw new RuntimeException('Khoản công nợ này đã bị hủy do đảo đơn bán.');
    if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức thanh toán không hợp lệ.');
    if ($amount <= 0) throw new RuntimeException('Số tiền phải lớn hơn 0.');
    $con = round((float)$c['sotien_goc'] - (float)$c['da_thanh_toan'], 2);
    if ($amount > $con + 0.004) throw new RuntimeException('Số tiền ' . money($amount) . ' lớn hơn số còn lại của khoản công nợ (' . money($con) . ').');
    $thu = $c['loai'] === 'PHAI_THU';
    ledger_add($pdo, $thu ? 'THU' : 'CHI', $thu ? 'THU_CONG_NO' : ($c['maphieuspa'] ? 'TRA_CONG_NO_SPA' : 'TRA_CONG_NO_MUA'), $amount,
        ($thu ? 'Thu công nợ từ ' : 'Trả công nợ cho ') . $c['ten_doituong'], $method, $nv, ['macongno' => $macongno, 'maphieuban' => $c['maphieuban'], 'maphieunhap' => $c['maphieunhap'], 'maphieuspa' => $c['maphieuspa']]);
    $da = round((float)$c['da_thanh_toan'] + $amount, 2);
    $pdo->prepare('UPDATE congno SET da_thanh_toan = ?, trangthai = ? WHERE macongno = ?')->execute([$da, debt_compute_status((float)$c['sotien_goc'], $da), $macongno]);
    audit_log($pdo, $thu ? 'THU_CONG_NO' : 'TRA_CONG_NO', 'congno', $macongno, ['sotien' => $amount, 'hinhthuc' => $method, 'con_lai' => round($con - $amount, 2)]);
    return $c;
}

/**
 * Đảo bút toán: ghi dòng đối ứng (không sửa/xóa dòng gốc) và khôi phục trạng thái công nợ/chi phí.
 * Chỉ áp dụng cho các loại trong ledger_reversible_types(); mỗi dòng đảo được một lần (DB có ràng buộc duy nhất).
 */
function ledger_reverse(PDO $pdo, int $magiaodich, string $reason, int $nv): int {
    if (mb_strlen(trim($reason)) < 10 || mb_strlen($reason) > 200) throw new RuntimeException('Phải nhập lý do đảo bút toán (10–200 ký tự).');
    $st = $pdo->prepare('SELECT * FROM giaodichtaichinh WHERE magiaodich = ? FOR UPDATE'); $st->execute([$magiaodich]); $g = $st->fetch(PDO::FETCH_ASSOC);
    if (!$g) throw new RuntimeException('Không tìm thấy dòng sổ.');
    if (!in_array($g['loai_nghiepvu'], ledger_reversible_types(), true)) throw new RuntimeException('Loại giao dịch "' . (ledger_type_labels()[$g['loai_nghiepvu']] ?? $g['loai_nghiepvu']) . '" không đảo trực tiếp được (hãy dùng chức năng nghiệp vụ tương ứng, ví dụ Hủy cọc).');
    if ($g['dao_cua'] !== null) throw new RuntimeException('Đây đã là dòng đảo, không đảo tiếp được.');
    $ex = $pdo->prepare('SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua = ?'); $ex->execute([$magiaodich]);
    if ((int)$ex->fetchColumn() > 0) throw new RuntimeException('Dòng này đã được đảo trước đó.');
    $amount = (float)$g['sotien'];
    $map = ['THU_CONG_NO' => ['CHI', 'DAO_THU_CONG_NO'], 'TRA_CONG_NO_MUA' => ['THU', 'DAO_TRA_CONG_NO'], 'TRA_CONG_NO_SPA' => ['THU', 'DAO_TRA_CONG_NO'], 'CHI_PHI_BAN' => ['THU', 'DAO_CHI_PHI_BAN']];
    [$lp, $ln] = $map[$g['loai_nghiepvu']];
    $newId = ledger_add($pdo, $lp, $ln, $amount, 'Đảo bút toán #' . $magiaodich . ': ' . trim($reason), $g['hinhthucthanhtoan'], $nv,
        ['dao_cua' => $magiaodich, 'macongno' => $g['macongno'], 'machiphiban' => $g['machiphiban'], 'maphieuban' => $g['maphieuban'], 'maphieunhap' => $g['maphieunhap'], 'maphieuspa' => $g['maphieuspa']]);
    if ($g['macongno']) {
        $c = $pdo->prepare('SELECT * FROM congno WHERE macongno = ? FOR UPDATE'); $c->execute([$g['macongno']]); $cn = $c->fetch(PDO::FETCH_ASSOC);
        if ($cn && $cn['trangthai'] === 'DA_HUY') throw new RuntimeException('Khoản công nợ đã bị hủy do đảo đơn bán nên không đảo bút toán này được.');
        $da = max(0.0, round((float)$cn['da_thanh_toan'] - $amount, 2));
        $pdo->prepare('UPDATE congno SET da_thanh_toan = ?, trangthai = ? WHERE macongno = ?')->execute([$da, debt_compute_status((float)$cn['sotien_goc'], $da), $g['macongno']]);
    }
    if ($g['machiphiban']) {
        $pdo->prepare("UPDATE chiphi_ban SET trangthai = 'DA_DAO', lydo = ? WHERE machiphi = ? AND trangthai = 'DA_XAC_NHAN'")->execute([trim($reason), $g['machiphiban']]);
    }
    audit_log($pdo, 'DAO_BUT_TOAN', 'giaodichtaichinh', $magiaodich, ['dong_dao' => $newId, 'sotien' => $amount, 'loai' => $g['loai_nghiepvu'], 'lydo' => trim($reason)]);
    return $newId;
}
