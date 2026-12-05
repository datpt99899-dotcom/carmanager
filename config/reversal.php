<?php
// UC-07: Đảo đơn bán đã hoàn tất — quản lý đề xuất kèm lý do, chủ showroom duyệt (khác người đề xuất).
// Khi duyệt, trong MỘT transaction: đơn → DAO (giải phóng khóa xe), giữ nguyên giavon_chot, hủy phải thu còn mở,
// ghi CHI HOAN_TIEN_BAN bằng số tiền đã thu ròng, xe SOLD → NEW, giấy tờ phải xác minh lại.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/finance.php';
require_once __DIR__ . '/purchase.php';

function reversal_status_labels(): array { return ['CHO_DUYET' => 'Chờ duyệt', 'DA_DUYET' => 'Đã duyệt (đã đảo)', 'TU_CHOI' => 'Bị từ chối']; }
function reversal_status_classes(): array { return ['CHO_DUYET' => 'status-deposited', 'DA_DUYET' => 'status-ready', 'TU_CHOI' => 'status-cancel']; }

/** Tiền đã thu RÒNG từ khách/ngân hàng cho một phiếu bán (cọc + thanh toán + giải ngân − hoàn cọc − đảo giải ngân). */
function reversal_net_received(PDO $pdo, int $maphieuban): float {
    $st = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN loaiphieu = 'THU' THEN sotien ELSE -sotien END), 0) FROM giaodichtaichinh
                         WHERE maphieuban = ? AND loai_nghiepvu IN ('COC_BAN','THANH_TOAN_BAN','THU_BAN_CU','THU_CONG_NO','DAO_THU_CONG_NO','HOAN_COC','HOAN_TIEN_BAN','HOAN_NGAN_HANG')");
    $st->execute([$maphieuban]);
    return round((float)$st->fetchColumn(), 2);
}

/** Tách số tiền đã thu ròng của một đơn: phần của KHÁCH (cọc + thanh toán) và phần NGÂN HÀNG đã giải ngân — hoàn lại đúng bên đã đưa tiền. */
function reversal_split_received(PDO $pdo, int $maphieuban): array {
    $st = $pdo->prepare("SELECT loai_nghiepvu, COALESCE(SUM(CASE WHEN loaiphieu = 'THU' THEN sotien ELSE -sotien END), 0) AS s FROM giaodichtaichinh
                         WHERE maphieuban = ? AND loai_nghiepvu IN ('COC_BAN','THANH_TOAN_BAN','THU_BAN_CU','THU_CONG_NO','DAO_THU_CONG_NO','HOAN_COC','HOAN_TIEN_BAN','HOAN_NGAN_HANG') GROUP BY loai_nghiepvu");
    $st->execute([$maphieuban]);
    $khach = 0.0; $bank = 0.0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (in_array($r['loai_nghiepvu'], ['THU_CONG_NO', 'DAO_THU_CONG_NO', 'HOAN_NGAN_HANG'], true)) $bank += (float)$r['s']; else $khach += (float)$r['s'];
    }
    return ['khach' => round($khach, 2), 'ngan_hang' => round($bank, 2)];
}

function reversal_request(PDO $pdo, int $maphieuban, string $lydo, int $nv): int {
    $lydo = trim($lydo);
    if (mb_strlen($lydo) < 10 || mb_strlen($lydo) > 255) throw new RuntimeException('Phải nhập lý do đảo đơn (10–255 ký tự).');
    $st = $pdo->prepare('SELECT trangthai_giaodich FROM phieuban WHERE maphieuban = ? FOR UPDATE'); $st->execute([$maphieuban]);
    $s = $st->fetchColumn();
    if ($s === false) throw new RuntimeException('Không tìm thấy phiếu bán.');
    if ($s !== 'SOLD') throw new RuntimeException('Chỉ đảo được đơn đã bán (đang ở trạng thái "Đã bán").');
    $ex = $pdo->prepare("SELECT COUNT(*) FROM dao_don_ban WHERE maphieuban = ? AND trangthai = 'CHO_DUYET'"); $ex->execute([$maphieuban]);
    if ((int)$ex->fetchColumn() > 0) throw new RuntimeException('Đơn này đã có yêu cầu đảo đang chờ duyệt.');
    $pdo->prepare('INSERT INTO dao_don_ban (maphieuban, lydo, nguoi_dexuat) VALUES (?,?,?)')->execute([$maphieuban, $lydo, $nv]);
    $id = (int)$pdo->lastInsertId();
    audit_log($pdo, 'DE_XUAT_DAO_DON', 'dao_don_ban', $id, ['maphieuban' => $maphieuban, 'lydo' => $lydo]);
    return $id;
}

/** Duyệt hoặc từ chối. Trả về mảng thông tin (sotien_hoan, maxe) khi duyệt. */
function reversal_decide(PDO $pdo, int $madao, bool $approve, string $note, int $nv): array {
    $note = trim($note);
    $st = $pdo->prepare('SELECT * FROM dao_don_ban WHERE madao = ? FOR UPDATE'); $st->execute([$madao]); $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) throw new RuntimeException('Không tìm thấy yêu cầu đảo đơn.');
    if ($r['trangthai'] !== 'CHO_DUYET') throw new RuntimeException('Yêu cầu này đã được xử lý.');
    if ((int)policy_value($pdo, 'MAKER_CHECKER', 1) === 1 && (int)$r['nguoi_dexuat'] === $nv) throw new RuntimeException('Người duyệt phải khác người đề xuất đảo đơn (tách nhiệm vụ).');
    if (!$approve) {
        if (mb_strlen($note) < 5) throw new RuntimeException('Phải nhập lý do từ chối (ít nhất 5 ký tự).');
        $pdo->prepare("UPDATE dao_don_ban SET trangthai='TU_CHOI', nguoi_duyet=?, ngay_duyet=NOW(), ghichu_duyet=? WHERE madao=?")->execute([$nv, mb_substr($note, 0, 255), $madao]);
        audit_log($pdo, 'TU_CHOI_DAO_DON', 'dao_don_ban', $madao, ['maphieuban' => (int)$r['maphieuban'], 'lydo' => $note]);
        return ['sotien_hoan' => 0.0, 'maxe' => 0];
    }
    $mp = (int)$r['maphieuban'];
    $st = $pdo->prepare('SELECT * FROM phieuban WHERE maphieuban = ? FOR UPDATE'); $st->execute([$mp]); $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p || $p['trangthai_giaodich'] !== 'SOLD') throw new RuntimeException('Đơn không còn ở trạng thái "Đã bán" nên không đảo được.');
    $maxe = (int)$p['maxe'];

    // 1) Đơn → DAO. Cột khoa_xe_hieu_luc tự về NULL nên giải phóng khóa xe; giavon_chot GIỮ NGUYÊN (snapshot gốc).
    $pdo->prepare("UPDATE phieuban SET trangthai_giaodich='DAO', ngayhuy=NOW(), lydohuy=?, nguoihuy=? WHERE maphieuban=?")->execute([mb_substr($r['lydo'], 0, 255), $nv, $mp]);

    // 2) Phải thu còn mở của đơn này bị hủy; phần ngân hàng ĐÃ giải ngân (nếu có) được tính vào số hoàn bên dưới.
    // Chỉ khoản CÒN MỞ (chưa thu / thu một phần) mới bị hủy; khoản đã thu đủ giữ nguyên "Đã thanh toán" (tiền đã thu được hoàn lại qua dòng HOAN_TIEN_BAN).
    $cn = $pdo->prepare("SELECT macongno FROM congno WHERE maphieuban = ? AND loai = 'PHAI_THU' AND trangthai IN ('MO','TRA_MOT_PHAN') FOR UPDATE"); $cn->execute([$mp]);
    foreach ($cn->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $pdo->prepare("UPDATE congno SET trangthai='DA_HUY', ghichu = CONCAT(COALESCE(ghichu,''), ' [Hủy do đảo đơn #', ?, ']') WHERE macongno = ?")->execute([$mp, $cid]);
    }

    // 3) Hoàn tiền đúng bên: phần khách đã trả → hoàn cho khách; phần ngân hàng đã giải ngân → hoàn lại ngân hàng (2 dòng CHI riêng).
    $sp = reversal_split_received($pdo, $mp);
    $bn = $pdo->prepare("SELECT ten_doituong FROM congno WHERE maphieuban = ? AND loai = 'PHAI_THU' ORDER BY macongno LIMIT 1"); $bn->execute([$mp]); $tenNH = (string)($bn->fetchColumn() ?: 'ngân hàng');
    if ($sp['khach'] > 0.004) ledger_add($pdo, 'CHI', 'HOAN_TIEN_BAN', $sp['khach'], 'Hoàn tiền cho khách do đảo đơn bán #' . $mp . ': ' . mb_substr($r['lydo'], 0, 100), 'bank', $nv, ['maphieuban' => $mp]);
    if ($sp['ngan_hang'] > 0.004) ledger_add($pdo, 'CHI', 'HOAN_NGAN_HANG', $sp['ngan_hang'], 'Hoàn lại ' . $tenNH . ' khoản đã giải ngân do đảo đơn bán #' . $mp, 'bank', $nv, ['maphieuban' => $mp]);
    $net = round($sp['khach'] + $sp['ngan_hang'], 2);

    // 4) Xe về kho (Mới nhập) và phải kiểm định lại giấy tờ trước khi lên bán.
    car_set_status($pdo, $maxe, 'NEW', $nv, 'Đảo đơn bán #' . $mp);
    $pdo->prepare("UPDATE giayto_xe SET trangthai_xacminh='CHUA_KIEM_TRA', nguoixacminh=NULL, ngayxacminh=NULL WHERE maxe = ?")->execute([$maxe]);
    $pdo->prepare("UPDATE xe SET ngay_nhap_lai = CURDATE() WHERE maxe = ?")->execute([$maxe]);   // tuổi tồn tính lại từ ngày xe được trả về kho

    $pdo->prepare("UPDATE dao_don_ban SET trangthai='DA_DUYET', nguoi_duyet=?, ngay_duyet=NOW(), ghichu_duyet=?, sotien_hoan=? WHERE madao=?")
        ->execute([$nv, $note !== '' ? mb_substr($note, 0, 255) : null, max(0, $net), $madao]);
    audit_log($pdo, 'DUYET_DAO_DON', 'dao_don_ban', $madao, ['maphieuban' => $mp, 'maxe' => $maxe, 'hoan_tien' => max(0, $net), 'hoan_khach' => $sp['khach'], 'hoan_ngan_hang' => $sp['ngan_hang'], 'giavon_chot_giu_nguyen' => $p['giavon_chot']]);
    return ['sotien_hoan' => max(0.0, $net), 'hoan_khach' => max(0.0, $sp['khach']), 'hoan_ngan_hang' => max(0.0, $sp['ngan_hang']), 'maxe' => $maxe];
}
