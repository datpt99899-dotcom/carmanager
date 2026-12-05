<?php
// Lõi nghiệp vụ ĐỢT 4: giấy tờ xe, giá niêm yết/giá sàn + lịch sử giá, tồn kho & tuổi tồn, duyệt/nghiệm thu spa.
// Mọi hàm chạy trong transaction của nơi gọi (nếu có ghi) và dùng chính sách ở bảng chinhsach_hieuluc.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/purchase.php';

// ---------------- Giấy tờ xe (FR-26) ----------------
function giayto_loai(): array {
    return ['CA_VET' => 'Giấy đăng ký xe (cà vẹt)', 'DANG_KIEM' => 'Giấy chứng nhận kiểm định (đăng kiểm)', 'BAO_HIEM' => 'Bảo hiểm trách nhiệm dân sự',
            'HOP_DONG_MUA' => 'Hợp đồng/giấy tờ mua bán từ chủ cũ', 'GIAY_TO_CHU_CU' => 'Giấy tờ tùy thân chủ cũ', 'SO_BAO_HANH' => 'Sổ bảo hành/bảo dưỡng'];
}
function giayto_xacminh_labels(): array { return ['CHUA_KIEM_TRA' => 'Chưa kiểm tra', 'DA_KIEM_TRA' => 'Đã xác minh', 'KHONG_HOP_LE' => 'Không hợp lệ']; }
function giayto_xacminh_classes(): array { return ['CHUA_KIEM_TRA' => 'status-spa', 'DA_KIEM_TRA' => 'status-ready', 'KHONG_HOP_LE' => 'status-cancel']; }

/** Che bớt số giấy tờ: chỉ giữ 4 ký tự cuối; số đầy đủ KHÔNG được lưu. */
function giayto_mask(string $raw): string {
    $s = preg_replace('/\s+/u', '', trim($raw));
    if ($s === '') return '';
    $len = mb_strlen($s);
    return $len <= 4 ? str_repeat('*', $len) : str_repeat('*', min(8, $len - 4)) . mb_substr($s, -4);
}

/** Danh sách mã giấy tờ bắt buộc theo chính sách GIAY_TO_BAT_BUOC (chỉ nhận mã hợp lệ). */
function car_required_docs(PDO $pdo): array {
    $raw = (string)policy_value($pdo, 'GIAY_TO_BAT_BUOC', '');
    $out = [];
    foreach (explode(',', $raw) as $c) { $c = strtoupper(trim($c)); if ($c !== '' && isset(giayto_loai()[$c])) $out[$c] = true; }
    return array_keys($out);
}

/** Các lý do KHÔNG cho đưa xe lên bán (rỗng = đủ điều kiện về giấy tờ). Mỗi phần tử là một câu tiếng Việt. */
function car_ready_blockers(PDO $pdo, int $maxe): array {
    $req = car_required_docs($pdo);
    if (!$req) return [];
    $st = $pdo->prepare('SELECT loai, trangthai_xacminh, ngayhethan FROM giayto_xe WHERE maxe = ?');
    $st->execute([$maxe]);
    $have = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $have[$r['loai']] = $r;
    $today = date('Y-m-d'); $out = [];
    foreach ($req as $code) {
        $lb = giayto_loai()[$code];
        if (!isset($have[$code])) { $out[] = "$lb: chưa nhập"; continue; }
        $r = $have[$code];
        if ($r['trangthai_xacminh'] === 'KHONG_HOP_LE') $out[] = "$lb: được đánh dấu không hợp lệ";
        elseif ($r['trangthai_xacminh'] !== 'DA_KIEM_TRA') $out[] = "$lb: chưa được xác minh";
        elseif ($r['ngayhethan'] !== null && $r['ngayhethan'] < $today) $out[] = "$lb: đã hết hạn (" . date('d/m/Y', strtotime($r['ngayhethan'])) . ')';
    }
    return $out;
}

/** Ném RuntimeException nếu xe chưa đủ điều kiện lên bán về giấy tờ. */
function car_require_ready_docs(PDO $pdo, int $maxe): void {
    $b = car_ready_blockers($pdo, $maxe);
    if ($b) throw new RuntimeException('Chưa thể đưa xe lên bán, còn giấy tờ bắt buộc chưa đạt — ' . implode('; ', $b) . '.');
}

// ---------------- Giá niêm yết / giá sàn / lịch sử giá (FR-14) ----------------
function price_type_labels(): array { return ['NIEM_YET' => 'Giá niêm yết', 'SAN' => 'Giá sàn']; }

function car_price_log(PDO $pdo, int $maxe, string $loai, ?float $cu, ?float $moi, int $nv, string $lydo, ?int $nguoiDuyet = null): void {
    $pdo->prepare('INSERT INTO lichsu_gia_xe (maxe, loai_gia, gia_cu, gia_moi, nguoi_dexuat, nguoi_duyet, lydo) VALUES (?,?,?,?,?,?,?)')
        ->execute([$maxe, $loai, $cu, $moi, $nv > 0 ? $nv : null, $nguoiDuyet ?? ($nv > 0 ? $nv : null), $lydo !== '' ? mb_substr($lydo, 0, 255) : null]);
}

/**
 * Đổi giá niêm yết (xe.giaban_dukien) hoặc giá sàn (xe.giasan) và ghi lịch sử. Giá sàn không được vượt giá niêm yết.
 * Trả về true nếu có thay đổi thật.
 */
function car_price_set(PDO $pdo, int $maxe, string $loai, ?float $moi, int $nv, string $lydo): bool {
    if (!isset(price_type_labels()[$loai])) throw new RuntimeException('Loại giá không hợp lệ.');
    if (mb_strlen(trim($lydo)) < 5 || mb_strlen($lydo) > 255) throw new RuntimeException('Phải nhập lý do đổi giá (5–255 ký tự).');
    if ($moi !== null && ($moi < 0 || $moi > 1e12)) throw new RuntimeException('Giá không hợp lệ.');
    $st = $pdo->prepare('SELECT giaban_dukien, giasan, trangthai FROM xe WHERE maxe = ? FOR UPDATE'); $st->execute([$maxe]); $x = $st->fetch(PDO::FETCH_ASSOC);
    if (!$x) throw new RuntimeException('Không tìm thấy xe.');
    if ($x['trangthai'] === 'SOLD') throw new RuntimeException('Xe đã bán: không đổi giá được nữa.');
    $moi = ($moi !== null && $moi > 0) ? round($moi, 2) : null;
    if ($loai === 'NIEM_YET') {
        if ($moi === null) throw new RuntimeException('Giá niêm yết phải lớn hơn 0.');
        if ((float)$x['giasan'] > 0 && $moi + 0.004 < (float)$x['giasan']) throw new RuntimeException('Giá niêm yết không được thấp hơn giá sàn hiện tại (' . money($x['giasan']) . '). Hãy hạ giá sàn trước.');
        $cu = $x['giaban_dukien'] !== null ? (float)$x['giaban_dukien'] : null; $col = 'giaban_dukien';
    } else {
        if ($moi !== null && (float)$x['giaban_dukien'] > 0 && $moi > (float)$x['giaban_dukien'] + 0.004) throw new RuntimeException('Giá sàn không được cao hơn giá niêm yết (' . money($x['giaban_dukien']) . ').');
        $cu = $x['giasan'] !== null ? (float)$x['giasan'] : null; $col = 'giasan';
    }
    if (($cu === null && $moi === null) || ($cu !== null && $moi !== null && abs($cu - $moi) < 0.005)) return false;
    $pdo->prepare("UPDATE xe SET $col = ? WHERE maxe = ?")->execute([$moi, $maxe]);
    car_price_log($pdo, $maxe, $loai, $cu, $moi, $nv, trim($lydo));
    audit_log($pdo, 'DOI_GIA_XE', 'xe', $maxe, ['loai' => $loai, 'cu' => $cu, 'moi' => $moi, 'lydo' => trim($lydo)]);
    return true;
}

/** Chặn bán dưới giá sàn trừ người có quyền gd.duoigiasan. $maxe đã được khóa bởi nơi gọi. */
function car_check_price_floor(PDO $pdo, int $maxe, float $price): void {
    $st = $pdo->prepare('SELECT giasan FROM xe WHERE maxe = ?'); $st->execute([$maxe]);
    $floor = (float)($st->fetchColumn() ?: 0);
    if ($floor > 0 && $price + 0.004 < $floor && !can('gd.duoigiasan')) {
        throw new RuntimeException('Giá bán ' . money($price) . ' thấp hơn giá sàn của xe (' . money($floor) . '). Chỉ Quản lý/Giám đốc được bán dưới giá sàn hoặc điều chỉnh giá sàn.');
    }
}

// ---------------- Tồn kho & tuổi tồn (FR-13) ----------------
const STOCK_STATUSES = ['NEW', 'SPA', 'READY', 'DEPOSITED'];

/** Biểu thức SQL tuổi tồn (ngày) của alias x: ngày nhập kho, nếu thiếu thì lấy ngày xe xuất hiện đầu tiên trong nhật ký trạng thái. */
function stock_age_sql(): string {
    return "DATEDIFF(CURDATE(), COALESCE(x.ngay_nhap_lai, x.ngaynhap, (SELECT DATE(MIN(l.thoigianthaydoi)) FROM trangthaixe_log l WHERE l.maxe = x.maxe)))";
}

/** Danh sách xe tồn kho kèm tuổi tồn; $status lọc theo trạng thái (rỗng = tất cả trạng thái tồn). */
function stock_rows(PDO $pdo, string $status = ''): array {
    $in = "'" . implode("','", STOCK_STATUSES) . "'";
    $sql = "SELECT x.maxe, x.bienso, x.hangxe, x.dongxe, x.namsanxuat, x.trangthai, x.giamua_vao, x.tongchiphi_spa, x.giavon, x.giaban_dukien, x.giasan, x.ngaynhap, x.ngay_nhap_lai,
                   " . stock_age_sql() . " AS tuoi_ton
            FROM xe x WHERE x.trangthai " . ($status !== '' && in_array($status, STOCK_STATUSES, true) ? "= " . $pdo->quote($status) : "IN ($in)") . "
            ORDER BY (tuoi_ton IS NULL), tuoi_ton DESC, x.maxe DESC";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/** Phân nhóm tuổi tồn: 0–30, 31–60, 61–90, >90 ngày và "chưa rõ" (thiếu ngày nhập). */
function stock_buckets(array $rows): array {
    $b = ['0-30' => ['label' => '0–30 ngày', 'n' => 0, 'v' => 0.0], '31-60' => ['label' => '31–60 ngày', 'n' => 0, 'v' => 0.0],
          '61-90' => ['label' => '61–90 ngày', 'n' => 0, 'v' => 0.0], '90+' => ['label' => 'Trên 90 ngày', 'n' => 0, 'v' => 0.0], '?' => ['label' => 'Chưa rõ ngày nhập', 'n' => 0, 'v' => 0.0]];
    foreach ($rows as $r) {
        $a = $r['tuoi_ton'];
        $k = $a === null ? '?' : ($a <= 30 ? '0-30' : ($a <= 60 ? '31-60' : ($a <= 90 ? '61-90' : '90+')));
        $b[$k]['n']++; $b[$k]['v'] += (float)$r['giavon'];
    }
    return $b;
}

function stock_old_threshold(PDO $pdo): int { return max(1, (int)policy_value($pdo, 'NGUONG_TON_LAU', 60)); }

// ---------------- Spa: duyệt dự toán & nghiệm thu (FR-10, FR-11, R-SoD-01) ----------------
function spa_approval_labels(): array { return ['KHONG_CAN' => 'Không cần duyệt', 'CHO_DUYET' => 'Chờ duyệt', 'DA_DUYET' => 'Đã duyệt', 'TU_CHOI' => 'Bị từ chối']; }
function spa_approval_classes(): array { return ['KHONG_CAN' => 'status-new', 'CHO_DUYET' => 'status-deposited', 'DA_DUYET' => 'status-ready', 'TU_CHOI' => 'status-cancel']; }

/** Số tiền dùng để so hạn mức: lớn hơn giữa dự toán và tổng chi phí các hạng mục. */
function spa_amount(PDO $pdo, int $maphieuspa): float {
    $st = $pdo->prepare('SELECT COALESCE(tongchiphi_dukien,0) FROM phieuspa WHERE maphieuspa = ?'); $st->execute([$maphieuspa]);
    $d = (float)$st->fetchColumn();
    $st = $pdo->prepare('SELECT COALESCE(SUM(chiphi_thucte),0) FROM chitietspa WHERE maphieuspa = ?'); $st->execute([$maphieuspa]);
    return max($d, (float)$st->fetchColumn());
}
function spa_limit(PDO $pdo): float { return (float)policy_value($pdo, 'HAN_MUC_SPA_TU_DUYET', 5000000); }

/**
 * Kiểm tra điều kiện "phát sinh" chi phí (chuyển sang đang thực hiện / nghiệm thu): vượt hạn mức phải có duyệt,
 * và thực tế không được vượt số đã duyệt quá ngưỡng %. Ném RuntimeException nếu chưa đạt.
 */
function spa_require_approval(PDO $pdo, array $spa, float $amount): void {
    $limit = spa_limit($pdo);
    if ($amount <= $limit + 0.004) return;
    if (($spa['duyet_trangthai'] ?? 'KHONG_CAN') !== 'DA_DUYET') {
        throw new RuntimeException('Dự toán ' . money($amount) . ' vượt hạn mức tự duyệt (' . money($limit) . '): phải trình duyệt và được duyệt trước khi thực hiện.');
    }
    $pct = (float)policy_value($pdo, 'NGUONG_VUOT_DU_TOAN_SPA', 10);
    $approved = (float)($spa['tongchiphi_duyet'] ?? 0);
    if ($amount > $approved * (1 + $pct / 100) + 0.004) {
        throw new RuntimeException('Chi phí ' . money($amount) . ' vượt số đã duyệt (' . money($approved) . ') quá ' . rtrim(rtrim(number_format($pct, 1, ',', ''), '0'), ',') . '%: phải trình duyệt bổ sung.');
    }
}

/** Tách nhiệm vụ (R-SoD-01): người nghiệm thu khác người lập và người cập nhật tiến độ (khi chính sách MAKER_CHECKER = 1). */
function spa_sod_violation(PDO $pdo, array $spa, int $nv): ?string {
    if ((int)policy_value($pdo, 'MAKER_CHECKER', 1) !== 1) return null;
    if ((int)$spa['nguoi_lap'] === $nv) return 'Người nghiệm thu phải khác người lập phiếu spa (tách nhiệm vụ).';
    if ((int)$spa['nguoi_capnhat_cuoi'] === $nv) return 'Người nghiệm thu phải khác người cập nhật tiến độ gần nhất (tách nhiệm vụ).';
    return null;
}
