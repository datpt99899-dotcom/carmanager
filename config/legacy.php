<?php
// Chuẩn hóa dữ liệu "lạ" (nhập tay, bản cũ) về đúng MÃ mà ứng dụng dùng. Chỉ đổi những giá trị NHẬN RA ĐƯỢC chắc chắn
// (không phân biệt hoa thường/dấu/khoảng trắng); giá trị không nhận ra được thì chỉ báo, không tự đổi.

/** Bỏ dấu tiếng Việt, về chữ thường, chỉ giữ a-z0-9: "Sẵn sàng bán" → "sansangban". */
function legacy_key(string $s): string {
    $map = ['à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
            'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e','ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
            'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
            'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u','ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y','đ'=>'d'];
    return preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower(trim($s), 'UTF-8'), $map));
}

/** Bảng "cột trạng thái" cần chuẩn hóa: [bảng, cột] => [mã chuẩn => [các cách viết khác (đã legacy_key)]]. */
function legacy_columns(): array {
    return [
        'xe.trangthai' => [
            'READY' => ['ready','sansangban','sansang','available','conhang','forsale','dangban','sanbansang'],
            'NEW' => ['new','moinhap','nhapkho','instock','stock','tonkho','moi','chuaspa'],
            'SPA' => ['spa','dangspa','inspa','dangsuachua','suachua','dangsua','chospa'],
            'DEPOSITED' => ['deposited','dacoc','datcoc','reserved','coc','dangcoc','giucho'],
            'SOLD' => ['sold','daban','hoantatban','dagiao','dabangiao'],
            'PROPOSED' => ['proposed','dexuatmua','dexuat'],
            'BUYING' => ['buying','chomua','dangmua'],
            'REJECTED' => ['rejected','khongmua','tuchoimua'],
        ],
        'phieuban.trangthai_giaodich' => [
            'DEPOSITED' => ['deposited','dacoc','datcoc','coc','dangcoc'],
            'SOLD' => ['sold','daban','hoantat','hoanthanh','completed'],
            'CANCEL' => ['cancel','cancelled','canceled','dahuy','huy','huycoc'],
            'DAO' => ['dao','dadao','reversed'],
        ],
        'phieuspa.trangthai' => [
            'OPEN' => ['open','moi','new','chuabatdau','dangcho','chothuchien'],
            'IN_PROGRESS' => ['inprogress','dangthuchien','dangsua','dangxuly','processing','dangchay'],
            'DONE' => ['done','hoantat','hoanthanh','completed','dahoantat','daxong'],
            'CANCEL' => ['cancel','cancelled','canceled','huy','dahuy'],
        ],
        'taikhoan.phanquyen' => [
            'giamdoc' => ['giamdoc','tonggiamdoc','director','ceo','chusowroom','chu'],
            'quanly' => ['quanly','manager','quanlyshowroom','truongphong'],
            'sales' => ['sales','banhang','nhanvienbanhang','kinhdoanh','nhanvienkinhdoanh','sale'],
            'thumua' => ['thumua','purchasing','buyer','nhanvienthumua'],
            'kithuat' => ['kithuat','kythuat','technician','ktv','kithuatvien','kythuatvien'],
            'ketoan' => ['ketoan','accountant','accounting','finance','taichinh'],
            'admin' => ['admin','administrator','quantri','quantrivien'],
            'staff' => ['staff','nhanvien','user','nhanviengeneral'],
        ],
        'congno.trangthai' => [
            'MO' => ['mo','open','chuathanhtoan','conno'],
            'TRA_MOT_PHAN' => ['tramotphan','partial','dathanhtoanmotphan'],
            'DA_THANH_TOAN' => ['dathanhtoan','dathanhtoanđu','paid','dathu','datra','hoantat'],
            'DA_HUY' => ['dahuy','cancel','cancelled','huy'],
        ],
    ];
}

/** Quét các cột trên. Trả về mảng: [['cot'=>..., 'gia_tri'=>..., 'so_dong'=>n, 'chuan'=>mã|null, 'hop_le'=>bool], ...]. */
function legacy_scan(PDO $pdo): array {
    $out = [];
    foreach (legacy_columns() as $col => $map) {
        [$tbl, $c] = explode('.', $col);
        try { $rows = $pdo->query("SELECT BINARY `$c` AS v, COUNT(*) n FROM `$tbl` GROUP BY BINARY `$c`")->fetchAll(PDO::FETCH_ASSOC); }   // BINARY: tách cả "ready"/"READY"/"READY " (so sánh PHP phân biệt hoa thường)
        catch (Throwable $e) { $out[] = ['cot' => $col, 'gia_tri' => '(không đọc được: ' . $e->getMessage() . ')', 'so_dong' => 0, 'chuan' => null, 'hop_le' => true, 'loi' => true]; continue; }
        foreach ($rows as $r) {
            $v = (string)$r['v'];
            $exact = in_array($v, array_keys($map), true);
            $chuan = null;
            if (!$exact) {
                $k = legacy_key($v);
                foreach ($map as $code => $aliases) { if ($k === legacy_key($code) || in_array($k, $aliases, true)) { $chuan = $code; break; } }
            }
            $out[] = ['cot' => $col, 'gia_tri' => $v, 'so_dong' => (int)$r['n'], 'chuan' => $exact ? $v : $chuan, 'hop_le' => $exact];
        }
    }
    return $out;
}

/** Áp dụng đổi về mã chuẩn cho các giá trị nhận ra được. Trả về số dòng đã sửa theo cột. */
function legacy_fix(PDO $pdo): array {
    $done = [];
    foreach (legacy_scan($pdo) as $r) {
        if ($r['hop_le'] || $r['chuan'] === null || !empty($r['loi'])) continue;
        [$tbl, $c] = explode('.', $r['cot']);
        // So sánh BINARY để đổi đúng cả trường hợp chỉ khác hoa/thường hoặc khoảng trắng.
        $st = $pdo->prepare("UPDATE `$tbl` SET `$c` = ? WHERE BINARY `$c` = BINARY ?");
        $st->execute([$r['chuan'], $r['gia_tri']]);
        $done[] = ['cot' => $r['cot'], 'tu' => $r['gia_tri'], 'thanh' => $r['chuan'], 'so_dong' => $st->rowCount()];
    }
    return $done;
}
