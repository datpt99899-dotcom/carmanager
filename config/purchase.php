<?php
// Lõi nghiệp vụ THU MUA (đề xuất → kiểm định → dự toán → duyệt → chi cọc → hoàn tất). Dùng chung cho các trang purchases/*.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/finance.php';

function purchase_is_valid_date(string $dt): bool {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) === 1
        && checkdate((int)substr($dt, 5, 2), (int)substr($dt, 8, 2), (int)substr($dt, 0, 4));
}

function purchase_action_permissions(): array {
    return [
        'add_inspection' => 'kiemdinh.tao', 'add_version' => 'mua.tao', 'submit' => 'mua.tao', 'reopen_edit' => 'mua.tao',
        'approve' => 'mua.duyet', 'reject' => 'mua.duyet', 'need_more' => 'mua.duyet', 'cancel' => 'mua.huy',
        'pay_deposit' => 'mua.chi', 'refund_deposit' => 'mua.chi', 'complete' => 'mua.hoantat', 'reopen_new' => 'xe.molai',
    ];
}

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

// ---------------- Xử lý các thao tác nghiệp vụ thu mua (chạy trong transaction của nơi gọi) ----------------
function purchase_require_note(string $note, int $min = 5): void {
    if (mb_strlen($note) < $min || mb_strlen($note) > 255) {
        throw new RuntimeException("Vui lòng nhập lý do ({$min}–255 ký tự).");
    }
}

function purchase_assert_not_own_decision(PDO $pdo, array $p, int $nv): void {
    if (policy_value($pdo, 'MAKER_CHECKER', '1') === '1' && (int)$p['manhanvien'] === $nv) {
        throw new RuntimeException('Người lập đề xuất không được tự duyệt/từ chối đề xuất của chính mình (chính sách tách nhiệm vụ).');
    }
}

function purchase_add_inspection(PDO $pdo, array $p, array $input, int $nv, string $note, string $today): string {
    $id = (int)$p['maphieunhap'];
    if (!in_array($p['trangthai'], ['NHAP', 'CAN_BO_SUNG'], true)) throw new RuntimeException('Chỉ ghi kiểm định khi đề xuất ở trạng thái Nháp hoặc Cần bổ sung.');
    $ketqua = (string)($input['ketqua'] ?? '');
    $ngay = trim((string)($input['ngaykiemdinh'] ?? $today));
    if (!in_array($ketqua, ['DAT', 'DAT_CO_DIEU_KIEN', 'KHONG_DAT'], true)) throw new RuntimeException('Kết quả kiểm định không hợp lệ.');
    if (!purchase_is_valid_date($ngay) || $ngay > $today) throw new RuntimeException('Ngày kiểm định không hợp lệ (không được ở tương lai).');
    $rows = []; $serious = 0;
    foreach ((array)($input['hm_ten'] ?? []) as $i => $ten) {
        $ten = trim((string)$ten); if ($ten === '') continue;
        $muc = (string)($input['hm_mucdo'][$i] ?? 'BINH_THUONG');
        $cp = $input['hm_chiphi'][$i] ?? 0;
        if (!in_array($muc, ['BINH_THUONG', 'LUU_Y', 'NGHIEM_TRONG'], true)) throw new RuntimeException('Mức độ hạng mục không hợp lệ.');
        if (!is_numeric($cp) || (float)$cp < 0 || (float)$cp > 1e11) throw new RuntimeException('Chi phí dự kiến của "' . $ten . '" không hợp lệ.');
        if (mb_strlen($ten) > 100) throw new RuntimeException('Tên hạng mục tối đa 100 ký tự.');
        if ($muc === 'NGHIEM_TRONG') $serious = 1;
        $rows[] = [trim((string)($input['hm_nhom'][$i] ?? '')) ?: 'Chung', $ten, trim((string)($input['hm_tinhtrang'][$i] ?? '')) ?: null, $muc, (float)$cp];
    }
    if (!$rows) throw new RuntimeException('Phải có ít nhất một hạng mục kiểm định.');
    $pdo->prepare('INSERT INTO kiemdinh_xe (maxe, maphieunhap, nguoikiemdinh, ngaykiemdinh, ketqua, co_loi_nghiem_trong, ghichu) VALUES (?,?,?,?,?,?,?)')
        ->execute([$p['maxe'], $id, $nv, $ngay, $ketqua, $serious, $note !== '' ? $note : null]);
    $kd = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO hangmuc_kiemdinh (makiemdinh, nhom, ten_hangmuc, tinhtrang, mucdo, chiphi_dukien) VALUES (?,?,?,?,?,?)');
    foreach ($rows as $r) $ins->execute(array_merge([$kd], $r));
    audit_log($pdo, 'KIEM_DINH_XE', 'phieunhap', $id, ['ketqua' => $ketqua, 'so_hangmuc' => count($rows), 'loi_nghiem_trong' => $serious]);
    return 'Đã ghi nhận kiểm định.';
}

function purchase_add_version(PDO $pdo, array $p, ?array $ver, array $input, int $nv, string $note): string {
    $id = (int)$p['maphieunhap'];
    if ($p['trangthai'] !== 'NHAP') throw new RuntimeException('Chỉ lập dự toán khi đề xuất ở trạng thái Nháp.');
    $n = [];
    foreach (['gia_dexuat_mua', 'gia_ban_kyvong', 'chiphi_sau_mua', 'chiphi_ban', 'chiphi_von_thue', 'loinhuan_muctieu'] as $k) {
        $v = $input[$k] ?? '';
        if (!is_numeric($v) || (float)$v < 0 || (float)$v > 1e12) throw new RuntimeException('Giá trị "' . $k . '" không hợp lệ.');
        $n[$k] = (float)$v;
    }
    if ($n['gia_dexuat_mua'] <= 0 || $n['gia_ban_kyvong'] <= 0) throw new RuntimeException('Giá đề xuất mua và giá bán kỳ vọng phải lớn hơn 0.');
    $max = purchase_max_price($n['gia_ban_kyvong'], $n['chiphi_sau_mua'], $n['chiphi_ban'], $n['chiphi_von_thue'], $n['loinhuan_muctieu']);
    if ($max <= 0) throw new RuntimeException('Với các chi phí và lợi nhuận mục tiêu này, giá mua tối đa ≤ 0: không có phương án mua có lãi.');
    if ($n['gia_dexuat_mua'] > $max) throw new RuntimeException('Giá đề xuất mua (' . money($n['gia_dexuat_mua']) . ') vượt giá mua tối đa (' . money($max) . ').');
    $no = ($ver ? (int)$ver['sophienban'] : 0) + 1;
    $pdo->prepare('INSERT INTO phienban_dexuat (maphieunhap, sophienban, gia_dexuat_mua, gia_ban_kyvong, chiphi_sau_mua, chiphi_ban, chiphi_von_thue, loinhuan_muctieu, gia_mua_toida, ghichu, nguoitao) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$id, $no, $n['gia_dexuat_mua'], $n['gia_ban_kyvong'], $n['chiphi_sau_mua'], $n['chiphi_ban'], $n['chiphi_von_thue'], $n['loinhuan_muctieu'], $max, $note !== '' ? mb_substr($note, 0, 255) : null, $nv]);
    audit_log($pdo, 'LAP_DU_TOAN_MUA', 'phieunhap', $id, array_merge($n, ['phienban' => $no, 'gia_mua_toida' => $max]));
    return 'Đã lập dự toán phiên bản ' . $no . '. Giá mua tối đa: ' . money($max) . '.';
}

function purchase_submit(PDO $pdo, array $p, ?array $ver, int $nv): string {
    $id = (int)$p['maphieunhap'];
    if ($p['trangthai'] !== 'NHAP') throw new RuntimeException('Chỉ trình duyệt được đề xuất ở trạng thái Nháp.');
    $c = $pdo->prepare('SELECT COUNT(*) FROM kiemdinh_xe WHERE maphieunhap = ?'); $c->execute([$id]);
    if ((int)$c->fetchColumn() < 1) throw new RuntimeException('Cần ít nhất một biên bản kiểm định trước khi trình duyệt.');
    if (!$ver || (int)$ver['dakhoa'] === 1) throw new RuntimeException('Cần lập một phiên bản dự toán mới trước khi trình duyệt.');
    if ($p['hinhthucgiayto'] === null || $p['hinhthucgiayto'] === '') throw new RuntimeException('Chưa có hình thức giấy tờ.');
    $pdo->prepare('UPDATE phienban_dexuat SET dakhoa = 1 WHERE maphienban = ?')->execute([$ver['maphienban']]);
    $pdo->prepare('UPDATE phieunhap SET ngaytrinh = NOW() WHERE maphieunhap = ?')->execute([$id]);
    purchase_set_status($pdo, $id, 'CHO_DUYET', $nv, 'Trình duyệt dự toán v' . $ver['sophienban']);
    return 'Đã trình duyệt. Dự toán phiên bản ' . $ver['sophienban'] . ' đã khóa.';
}

function purchase_decide(PDO $pdo, array $p, ?array $ver, string $action, string $note, int $nv, string $role): string {
    $id = (int)$p['maphieunhap'];
    if ($action === 'approve') {
        if ($p['trangthai'] !== 'CHO_DUYET' || !$ver) throw new RuntimeException('Chỉ duyệt được đề xuất đang chờ duyệt.');
        purchase_assert_not_own_decision($pdo, $p, $nv);
        $limit = (float)policy_value($pdo, 'HAN_MUC_DUYET_MUA', '0');
        if ($role !== 'giamdoc' && (float)$ver['gia_dexuat_mua'] > $limit) {
            throw new RuntimeException('Giá đề xuất ' . money($ver['gia_dexuat_mua']) . ' vượt hạn mức duyệt của Quản lý (' . money($limit) . '). Cần Tổng Giám đốc duyệt.');
        }
        $days = max(1, (int)policy_value($pdo, 'HAN_HIEU_LUC_DE_XUAT_MUA', '7'));
        $pdo->prepare('UPDATE phieunhap SET nguoiduyet = ?, ngayduyet = NOW(), lydo_duyet = ?, han_hieu_luc = DATE_ADD(CURDATE(), INTERVAL ? DAY) WHERE maphieunhap = ?')
            ->execute([$nv, $note !== '' ? mb_substr($note, 0, 255) : null, $days, $id]);
        purchase_set_status($pdo, $id, 'DA_DUYET', $nv, $note);
        return 'Đã duyệt. Đề xuất có hiệu lực ' . $days . ' ngày; giá mua tối đa ' . money($ver['gia_mua_toida']) . '.';
    }
    if ($action === 'reject') {
        if ($p['trangthai'] !== 'CHO_DUYET') throw new RuntimeException('Chỉ từ chối được đề xuất đang chờ duyệt.');
        purchase_require_note($note);
        purchase_assert_not_own_decision($pdo, $p, $nv);
        $pdo->prepare('UPDATE phieunhap SET nguoiduyet = ?, ngayduyet = NOW(), lydo_duyet = ? WHERE maphieunhap = ?')->execute([$nv, $note, $id]);
        purchase_set_status($pdo, $id, 'TU_CHOI', $nv, $note);
        return 'Đã từ chối đề xuất. Xe chuyển sang "Không mua".';
    }
    if ($p['trangthai'] !== 'CHO_DUYET') throw new RuntimeException('Chỉ yêu cầu bổ sung với đề xuất đang chờ duyệt.');
    purchase_require_note($note);
    $pdo->prepare('UPDATE phieunhap SET lydo_duyet = ? WHERE maphieunhap = ?')->execute([$note, $id]);
    purchase_set_status($pdo, $id, 'CAN_BO_SUNG', $nv, $note);
    return 'Đã yêu cầu bổ sung thông tin.';
}

function purchase_pay_deposit(PDO $pdo, array $p, ?array $ver, array $input, int $nv, string $today): string {
    $id = (int)$p['maphieunhap'];
    if ($p['trangthai'] !== 'DA_DUYET' || !$ver) throw new RuntimeException('Chỉ chi cọc cho đề xuất đã duyệt.');
    if ($p['han_hieu_luc'] && $p['han_hieu_luc'] < $today) throw new RuntimeException('Đề xuất đã quá hạn hiệu lực; cần điều chỉnh và duyệt lại.');
    $amt = parse_money_input($input['sotien'] ?? '');
    $method = (string)($input['hinhthuc'] ?? '');
    if ($amt === null || $amt <= 0) throw new RuntimeException('Số tiền cọc phải lớn hơn 0.');
    if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức thanh toán không hợp lệ.');
    if ((float)$p['tiencoc_mua'] + $amt > (float)$ver['gia_mua_toida'] + 0.004) {
        throw new RuntimeException('Tổng tiền cọc không được vượt giá mua tối đa đã duyệt (' . money($ver['gia_mua_toida']) . ').');
    }
    ledger_add($pdo, 'CHI', 'COC_MUA', $amt, 'Chi tiền cọc mua xe cho chủ xe', $method, $nv, ['maphieunhap' => $id]);
    $pdo->prepare('UPDATE phieunhap SET tiencoc_mua = tiencoc_mua + ? WHERE maphieunhap = ?')->execute([$amt, $id]);
    audit_log($pdo, 'CHI_COC_MUA', 'phieunhap', $id, ['sotien' => $amt, 'hinhthuc' => $method]);
    return 'Đã ghi nhận chi cọc ' . money($amt) . '.';
}

function purchase_refund_deposit(PDO $pdo, array $p, array $input, string $note, int $nv): string {
    $id = (int)$p['maphieunhap'];
    if ($p['trangthai'] === 'HOAN_TAT') throw new RuntimeException('Đề xuất đã hoàn tất mua, không hoàn cọc được.');
    if ((float)$p['tiencoc_mua'] <= 0) throw new RuntimeException('Đề xuất này chưa chi cọc.');
    $method = (string)($input['hinhthuc'] ?? '');
    if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức nhận lại tiền không hợp lệ.');
    purchase_require_note($note);
    $amt = (float)$p['tiencoc_mua'];
    ledger_add($pdo, 'THU', 'HOAN_COC_MUA', $amt, 'Chủ xe hoàn lại tiền cọc mua xe', $method, $nv, ['maphieunhap' => $id]);
    $pdo->prepare('UPDATE phieunhap SET tiencoc_mua = 0 WHERE maphieunhap = ?')->execute([$id]);
    audit_log($pdo, 'HOAN_COC_MUA', 'phieunhap', $id, ['sotien' => $amt, 'lydo' => $note]);
    return 'Đã ghi nhận nhận lại ' . money($amt) . ' tiền cọc.';
}

function purchase_complete(PDO $pdo, array $p, ?array $ver, array $input, int $nv, string $today): string {
    $id = (int)$p['maphieunhap'];
    if ($p['trangthai'] !== 'DA_DUYET' || !$ver) throw new RuntimeException('Chỉ hoàn tất mua với đề xuất đã duyệt.');
    if (!$p['han_hieu_luc'] || $p['han_hieu_luc'] < $today) throw new RuntimeException('Đề xuất đã quá hạn hiệu lực. Hãy điều chỉnh và trình duyệt lại.');
    $price = parse_money_input($input['giamua_thucte'] ?? '');
    $method = (string)($input['hinhthuc'] ?? '');
    $ngaymua = trim((string)($input['ngaymua'] ?? $today));
    $congchung = trim((string)($input['ngaycongchung'] ?? ''));
    if ($price === null || $price <= 0) throw new RuntimeException('Giá mua thực tế phải lớn hơn 0.');
    if ($price > (float)$ver['gia_mua_toida'] + 0.004) throw new RuntimeException('Giá mua thực tế ' . money($price) . ' vượt giá mua tối đa đã duyệt (' . money($ver['gia_mua_toida']) . '). Hãy điều chỉnh giá và trình duyệt lại.');
    if ($price + 0.004 < (float)$p['tiencoc_mua']) throw new RuntimeException('Giá mua thực tế thấp hơn số tiền đã cọc cho chủ xe (' . money($p['tiencoc_mua']) . ').');
    if (!in_array($method, ['cash', 'bank'], true)) throw new RuntimeException('Hình thức thanh toán không hợp lệ.');
    if (!purchase_is_valid_date($ngaymua)) throw new RuntimeException('Ngày mua không hợp lệ.');
    if ($congchung !== '' && !purchase_is_valid_date($congchung)) throw new RuntimeException('Ngày công chứng không hợp lệ.');
    if ($ngaymua > $today) throw new RuntimeException('Ngày mua không được ở tương lai.');

    $conLai = round($price - (float)$p['tiencoc_mua'], 2);
    // Mua chịu: trả ngay một phần, phần còn lại thành CÔNG NỢ PHẢI TRẢ người bán (mặc định trả đủ như trước).
    $traNgay = ($input['thanhtoan_ngay'] ?? '') === '' ? $conLai : parse_money_input($input['thanhtoan_ngay']);
    if ($traNgay === null || $traNgay < 0 || $traNgay > $conLai + 0.004) throw new RuntimeException('Số tiền trả ngay phải từ 0 đến số còn lại sau cọc (' . money($conLai) . ').');
    $traNgay = min($traNgay, $conLai);
    $noMua = round($conLai - $traNgay, 2);
    $hanTra = trim((string)($input['han_tra'] ?? ''));
    if ($noMua > 0.004 && (!purchase_is_valid_date($hanTra) || $hanTra < $today)) {
        throw new RuntimeException('Còn nợ ' . money($noMua) . ' cho chủ xe: vui lòng nhập hạn thanh toán hợp lệ (từ hôm nay trở đi).');
    }

    $pdo->prepare('UPDATE phieunhap SET giamua_chot = ?, ngaynhap = ?, ngaycongchung = ?, ngayhoantat = NOW(), nguoihoantat = ? WHERE maphieunhap = ?')
        ->execute([$price, $ngaymua, $congchung !== '' ? $congchung : null, $nv, $id]);
    purchase_set_status($pdo, $id, 'HOAN_TAT', $nv, 'Hoàn tất mua giá ' . money($price));
    $pdo->prepare('UPDATE xe SET giamua_vao = ?, ngaynhap = ?, giaban_dukien = COALESCE(NULLIF(giaban_dukien, 0), ?) WHERE maxe = ?')
        ->execute([$price, $ngaymua, $ver['gia_ban_kyvong'], $p['maxe']]);
    $gx = $pdo->prepare('SELECT giaban_dukien FROM xe WHERE maxe = ?'); $gx->execute([$p['maxe']]); $gNew = (float)$gx->fetchColumn();
    $hx = $pdo->prepare("SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe = ? AND loai_gia = 'NIEM_YET'"); $hx->execute([$p['maxe']]);
    if ($gNew > 0 && (int)$hx->fetchColumn() === 0) car_price_log($pdo, (int)$p['maxe'], 'NIEM_YET', null, $gNew, $nv, 'Giá niêm yết ban đầu lấy từ dự toán thu mua');
    recalc_car_spa_cost($pdo, (int)$p['maxe']);
    if ($traNgay > 0) ledger_add($pdo, 'CHI', 'THANH_TOAN_MUA', $traNgay, 'Thanh toán tiền mua xe (phần trả ngay sau cọc)', $method, $nv, ['maphieunhap' => $id]);
    if ($noMua > 0.004) debt_create($pdo, 'PHAI_TRA', 'NGUOI_BAN', null, $p['tenchuxe'], null, $id, $noMua, $hanTra, $nv, 'Còn nợ tiền mua xe ' . $p['tenchuxe']);
    audit_log($pdo, 'HOAN_TAT_MUA', 'phieunhap', $id, ['maxe' => (int)$p['maxe'], 'giamua' => $price, 'gia_mua_toida' => (float)$ver['gia_mua_toida'], 'tiencoc' => (float)$p['tiencoc_mua'], 'chi_them' => max(0, $traNgay), 'con_no' => max(0, $noMua)]);
    return 'Đã hoàn tất mua xe. Xe đã vào kho (Mới nhập) với giá vốn ' . money($price) . '.' . ($noMua > 0.004 ? ' Còn nợ chủ xe ' . money($noMua) . ' (đã ghi vào Công nợ).' : '');
}

/**
 * Điều phối thao tác ghi của đề xuất mua trong transaction hiện tại.
 * Trả về ['message' => string, 'redirect' => string].
 */
function purchase_dispatch_action(PDO $pdo, int $id, string $action, array $input, int $nv, string $role): array {
    $today = date('Y-m-d');
    $note = trim((string)($input['note'] ?? ''));
    $st = $pdo->prepare('SELECT * FROM phieunhap WHERE maphieunhap = ? FOR UPDATE');
    $st->execute([$id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) throw new RuntimeException('Không tìm thấy đề xuất mua.');
    $ver = purchase_latest_version($pdo, $id);
    $redirect = 'purchases/view.php?id=' . $id;

    switch ($action) {
        case 'add_inspection': return ['message' => purchase_add_inspection($pdo, $p, $input, $nv, $note, $today), 'redirect' => $redirect];
        case 'add_version':    return ['message' => purchase_add_version($pdo, $p, $ver, $input, $nv, $note), 'redirect' => $redirect];
        case 'submit':         return ['message' => purchase_submit($pdo, $p, $ver, $nv), 'redirect' => $redirect];
        case 'approve':
        case 'reject':
        case 'need_more':      return ['message' => purchase_decide($pdo, $p, $ver, $action, $note, $nv, $role), 'redirect' => $redirect];
        case 'reopen_edit':
            if (!in_array($p['trangthai'], ['CAN_BO_SUNG', 'DA_DUYET'], true)) throw new RuntimeException('Không thể quay về Nháp từ trạng thái hiện tại.');
            $pdo->prepare('UPDATE phieunhap SET nguoiduyet = NULL, ngayduyet = NULL, han_hieu_luc = NULL WHERE maphieunhap = ?')->execute([$id]);
            purchase_set_status($pdo, $id, 'NHAP', $nv, $note !== '' ? $note : 'Quay về Nháp để chỉnh sửa/điều chỉnh giá');
            return ['message' => 'Đề xuất đã về Nháp. Hãy lập dự toán phiên bản mới và trình duyệt lại.', 'redirect' => $redirect];
        case 'cancel':
            purchase_require_note($note);
            if ((float)$p['tiencoc_mua'] > 0) throw new RuntimeException('Đã chi cọc ' . money($p['tiencoc_mua']) . ' cho chủ xe. Kế toán cần ghi nhận hoàn cọc trước khi hủy.');
            purchase_set_status($pdo, $id, 'DA_HUY', $nv, $note);
            return ['message' => 'Đã hủy đề xuất. Xe chuyển sang "Không mua".', 'redirect' => $redirect];
        case 'pay_deposit':    return ['message' => purchase_pay_deposit($pdo, $p, $ver, $input, $nv, $today), 'redirect' => $redirect];
        case 'refund_deposit': return ['message' => purchase_refund_deposit($pdo, $p, $input, $note, $nv), 'redirect' => $redirect];
        case 'complete':       return ['message' => purchase_complete($pdo, $p, $ver, $input, $nv, $today), 'redirect' => $redirect];
        case 'reopen_new':
            if (!in_array($p['trangthai'], ['TU_CHOI', 'HET_HAN', 'DA_HUY'], true)) throw new RuntimeException('Chỉ mở lại đề xuất đã từ chối/hết hạn/hủy.');
            $pdo->prepare("INSERT INTO phieunhap (maxe, manhanvien, tenchuxe, sdt_chuxe, giachao, hinhthucgiayto, ghichu, trangthai, giamua_chot, tiencoc_mua) VALUES (?,?,?,?,?,?,?, 'NHAP', 0, 0)")
                ->execute([$p['maxe'], $nv, $p['tenchuxe'], $p['sdt_chuxe'], $p['giachao'], $p['hinhthucgiayto'], 'Mở lại từ đề xuất #' . $id]);
            $newId = (int)$pdo->lastInsertId();
            car_set_status($pdo, (int)$p['maxe'], 'PROPOSED', $nv, 'Mở lại đề xuất mua #' . $newId);
            audit_log($pdo, 'MO_LAI_DE_XUAT_MUA', 'phieunhap', $newId, ['tu_de_xuat' => $id]);
            return ['message' => 'Đã mở lại thành đề xuất mới #' . $newId . '.', 'redirect' => 'purchases/view.php?id=' . $newId];
        default:
            throw new RuntimeException('Thao tác không hợp lệ.');
    }
}
