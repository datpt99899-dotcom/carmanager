<?php
// Tách lớp truy vấn & tính toán cho các màn hình lớn (purchases/view, cars/view, transactions/index)
// giúp trang hiển thị gọn nhẹ, dễ bảo trì và dễ viết unit test cho các công thức tài chính.
require_once __DIR__ . '/helpers.php';

/**
 * Hàm thuần tính biên lợi nhuận dự toán thu mua:
 * - max_buy (trần mua tối đa) = giá bán kỳ vọng - chi phí sau mua - chi phí bán - chi phí vốn/thuế - lợi nhuận mục tiêu
 * - gross (lợi nhuận gộp)     = giá bán kỳ vọng - giá đề xuất mua - chi phí sau mua
 * - net   (lợi nhuận ròng)    = gross - chi phí bán - chi phí vốn/thuế
 * - roi   (tỷ suất %)         = gross / (giá đề xuất mua + chi phí sau mua) * 100
 */
function purchase_calc_margins(array $ver): array {
    $dx  = (float)($ver['gia_dexuat_mua'] ?? 0);
    $kv  = (float)($ver['gia_ban_kyvong'] ?? 0);
    $sm  = (float)($ver['chiphi_sau_mua'] ?? 0);
    $cb  = (float)($ver['chiphi_ban'] ?? 0);
    $vt  = (float)($ver['chiphi_von_thue'] ?? 0);
    $mt  = (float)($ver['loinhuan_muctieu'] ?? 0);
    $maxBuy = $kv - $sm - $cb - $vt - $mt;
    $gross  = $kv - $dx - $sm;
    $net    = $gross - $cb - $vt;
    $den    = $dx + $sm;
    $roi    = $den > 0 ? ($gross / $den * 100.0) : null;
    return [
        'max_buy' => $maxBuy,
        'gross'   => $gross,
        'net'     => $net,
        'roi'     => $roi,
    ];
}

/** Hàm thuần tính lợi nhuận một phiếu bán: giá chốt - giá vốn - chi phí bán hàng. */
function sale_calc_profit(float $giaBanChot, float $giaVon, float $chiPhiBan = 0.0): float {
    return $giaBanChot - $giaVon - $chiPhiBan;
}

/** Nạp toàn bộ dữ liệu cho trang chi tiết Đề xuất thu mua (purchases/view.php). */
function purchase_view_load(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT p.*, x.bienso, x.sokhung, x.hangxe, x.dongxe, x.namsanxuat, x.odo, x.mausac, x.trangthai AS trangthai_xe, n.hoten AS nguoilap, d.hoten AS nguoiduyet_ten
                         FROM phieunhap p JOIN xe x ON x.maxe = p.maxe JOIN nhanvien n ON n.manhanvien = p.manhanvien LEFT JOIN nhanvien d ON d.manhanvien = p.nguoiduyet WHERE p.maphieunhap = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) return null;

    $ver = purchase_latest_version($pdo, $id);
    $vs = $pdo->prepare('SELECT v.*, n.hoten FROM phienban_dexuat v JOIN nhanvien n ON n.manhanvien = v.nguoitao WHERE v.maphieunhap = ? ORDER BY v.sophienban DESC');
    $vs->execute([$id]);
    $versions = $vs->fetchAll();

    $ks = $pdo->prepare('SELECT k.*, n.hoten FROM kiemdinh_xe k JOIN nhanvien n ON n.manhanvien = k.nguoikiemdinh WHERE k.maphieunhap = ? ORDER BY k.makiemdinh DESC');
    $ks->execute([$id]);
    $inspections = $ks->fetchAll();

    $items = [];
    foreach ($inspections as $k) {
        $s = $pdo->prepare('SELECT * FROM hangmuc_kiemdinh WHERE makiemdinh = ? ORDER BY mahangmuc');
        $s->execute([$k['makiemdinh']]);
        $items[$k['makiemdinh']] = $s->fetchAll();
    }
    $suggest = 0.0;
    if ($inspections) {
        foreach ($items[$inspections[0]['makiemdinh']] as $it) $suggest += (float)$it['chiphi_dukien'];
    }

    $log = $pdo->prepare("SELECT k.thoigian, k.hanhdong, k.chitiet, COALESCE(NULLIF(n.hoten, ''), t.tendangnhap) AS ten_hienthi
                          FROM nhatky_hethong k LEFT JOIN taikhoan t ON t.mataikhoan = k.mataikhoan LEFT JOIN nhanvien n ON n.mataikhoan = t.mataikhoan
                          WHERE k.doituong = 'phieunhap' AND k.madoituong = ? ORDER BY k.manhatky DESC LIMIT 30");
    $log->execute([$id]);
    $events = $log->fetchAll();

    $margins = $ver ? purchase_calc_margins($ver) : ['max_buy' => null, 'gross' => null, 'net' => null, 'roi' => null];
    return [
        'p'           => $p,
        'ver'         => $ver,
        'versions'    => $versions,
        'inspections' => $inspections,
        'items'       => $items,
        'suggest'     => $suggest,
        'events'      => $events,
        'gross'       => $margins['gross'],
        'net'         => $margins['net'],
        'roi'         => $margins['roi'],
    ];
}

/** Nạp toàn bộ dữ liệu cho trang Chi tiết xe (cars/view.php). */
function car_view_load(PDO $pdo, int $id): ?array {
    $stmt = $pdo->prepare('SELECT * FROM xe WHERE maxe = ? LIMIT 1');
    $stmt->execute([$id]);
    $car = $stmt->fetch();
    if (!$car) return null;

    $idXe = (int)$car['maxe'];
    $blockers = car_ready_blockers($pdo, $idXe);

    $hist = $pdo->prepare('SELECT h.*, a.hoten AS ten_nv FROM lichsu_gia_xe h LEFT JOIN nhanvien a ON a.manhanvien = h.nguoi_dexuat WHERE h.maxe = ? ORDER BY h.malichsu DESC LIMIT 15');
    $hist->execute([$idXe]);

    $docCnt = $pdo->prepare("SELECT COUNT(*) total, COALESCE(SUM(trangthai_xacminh='DA_KIEM_TRA'),0) ok FROM giayto_xe WHERE maxe = ?");
    $docCnt->execute([$idXe]);

    $relBuy = $relSpa = $relTx = [];
    if (can('mua.xem')) {
        $q = $pdo->prepare('SELECT maphieunhap, trangthai, tenchuxe FROM phieunhap WHERE maxe = ? ORDER BY maphieunhap DESC');
        $q->execute([$idXe]);
        $relBuy = $q->fetchAll();
    }
    if (can('spa.xem')) {
        $q = $pdo->prepare("SELECT s.maphieuspa, s.trangthai, s.duyet_trangthai, s.ngaybatdau, d.tendoitac, (SELECT COALESCE(SUM(chiphi_thucte),0) FROM chitietspa WHERE maphieuspa = s.maphieuspa) AS chiphi FROM phieuspa s LEFT JOIN doitac d ON d.madoitac = s.madoitac WHERE s.maxe = ? ORDER BY s.maphieuspa DESC");
        $q->execute([$idXe]);
        $relSpa = $q->fetchAll();
    }
    if (can('gd.xem')) {
        $q = $pdo->prepare('SELECT p.maphieuban, p.makhachhang, p.giaban_chot, p.trangthai_giaodich, p.ngaytao, k.hoten FROM phieuban p JOIN khachhang k ON k.makhachhang = p.makhachhang WHERE p.maxe = ? ORDER BY maphieuban DESC');
        $q->execute([$idXe]);
        $relTx = $q->fetchAll();
    }
    $q = $pdo->prepare('SELECT l.trangthai_cu, l.trangthai_moi, l.thoigianthaydoi, l.ghichu, n.hoten FROM trangthaixe_log l LEFT JOIN nhanvien n ON n.manhanvien = l.manhanvien WHERE l.maxe = ? ORDER BY l.malog DESC LIMIT 12');
    $q->execute([$idXe]);
    $relLog = $q->fetchAll();

    $activeDepId = 0;
    foreach ($relTx as $txRow) {
        if (($txRow['trangthai_giaodich'] ?? '') === 'DEPOSITED') { $activeDepId = (int)$txRow['maphieuban']; break; }
    }

    return [
        'car'         => $car,
        'idXe'        => $idXe,
        'blockers'    => $blockers,
        'hist'        => $hist->fetchAll(),
        'docCnt'      => $docCnt->fetch(),
        'relBuy'      => $relBuy,
        'relSpa'      => $relSpa,
        'relTx'       => $relTx,
        'relLog'      => $relLog,
        'gallery'     => car_images_list($pdo, $idXe),
        'activeDepId' => $activeDepId,
    ];
}

/** Nạp dữ liệu lọc & phân trang cho màn hình Giao dịch bán xe (transactions/index.php). */
function transactions_index_load(PDO $pdo, array $get): array {
    $customers = $pdo->query("SELECT makhachhang, hoten, sodienthoai FROM khachhang ORDER BY makhachhang DESC")->fetchAll();
    $carsReady = $pdo->query("SELECT maxe, hangxe, dongxe, bienso, giaban_dukien, hinhanh FROM xe WHERE trangthai='READY' ORDER BY maxe DESC")->fetchAll();
    $depositedRows = $pdo->query("SELECT p.maphieuban, p.maxe, p.giaban_chot, p.tiencoc_ban, p.hinhthucthanhtoan, x.hangxe, x.dongxe, x.bienso, k.hoten AS tenkhach FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang WHERE p.trangthai_giaodich='DEPOSITED' ORDER BY p.maphieuban DESC")->fetchAll();

    $fPhieu = (int)($get['maphieuban'] ?? 0);
    $fXe    = (int)($get['loc_xe'] ?? 0);
    $fKhach = (int)($get['loc_khach'] ?? 0);
    $fTab   = (string)($get['tab'] ?? '');
    $kw     = trim((string)($get['kw'] ?? ''));

    $wh = []; $pr = [];
    if ($fPhieu > 0) { $wh[] = 'p.maphieuban = ?'; $pr[] = $fPhieu; }
    if ($fXe > 0)    { $wh[] = 'p.maxe = ?'; $pr[] = $fXe; }
    if ($fKhach > 0) { $wh[] = 'p.makhachhang = ?'; $pr[] = $fKhach; }
    if ($fTab === 'coc') { $wh[] = "p.trangthai_giaodich = 'DEPOSITED'"; }
    elseif ($fTab === 'ban') { $wh[] = "p.trangthai_giaodich = 'SOLD'"; }
    elseif ($fTab === 'huy') { $wh[] = "p.trangthai_giaodich IN ('CANCEL','DAO')"; }
    if ($kw !== '') {
        $kwId = preg_match('/^PB-?0*(\d+)$/i', $kw, $km) ? (int)$km[1] : (ctype_digit($kw) ? (int)$kw : 0);
        $like = '%' . $kw . '%';
        if ($kwId > 0) {
            $wh[] = '(p.maphieuban = ? OR x.bienso LIKE ? OR x.hangxe LIKE ? OR x.dongxe LIKE ? OR k.hoten LIKE ? OR k.sodienthoai LIKE ?)';
            array_push($pr, $kwId, $like, $like, $like, $like, $like);
        } else {
            $wh[] = '(x.bienso LIKE ? OR x.hangxe LIKE ? OR x.dongxe LIKE ? OR k.hoten LIKE ? OR k.sodienthoai LIKE ?)';
            array_push($pr, $like, $like, $like, $like, $like);
        }
    }

    $fromSql = "FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang LEFT JOIN nhanvien n ON n.manhanvien = p.manhanvien"
             . ($wh ? ' WHERE ' . implode(' AND ', $wh) : '');
    $cntQ = $pdo->prepare("SELECT COUNT(*) $fromSql");
    $cntQ->execute($pr);
    $pg = paginate_info((int)$cntQ->fetchColumn(), 20);

    $rowsQ = $pdo->prepare("SELECT p.*, x.hangxe, x.dongxe, x.bienso, k.hoten AS tenkhach, n.hoten AS tennv $fromSql ORDER BY p.maphieuban DESC LIMIT " . (int)$pg['per'] . " OFFSET " . (int)$pg['offset']);
    $rowsQ->execute($pr);

    return [
        'customers'     => $customers,
        'carsReady'     => $carsReady,
        'depositedRows' => $depositedRows,
        'rows'          => $rowsQ->fetchAll(),
        'pg'            => $pg,
        'soldCnt'       => (int)$pdo->query("SELECT COUNT(*) FROM phieuban WHERE trangthai_giaodich='SOLD'")->fetchColumn(),
        'banks'         => $pdo->query("SELECT tendoitac FROM doitac WHERE loai_doitac = 'ngan_hang' ORDER BY tendoitac")->fetchAll(PDO::FETCH_COLUMN),
        'fPhieu'        => $fPhieu,
        'fXe'           => $fXe,
        'fKhach'        => $fKhach,
        'fTab'          => $fTab,
        'kw'            => $kw,
    ];
}
