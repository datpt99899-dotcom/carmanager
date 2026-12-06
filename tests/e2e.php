<?php
// Kiểm thử end-to-end qua HTTP thật. Chạy: php tests/e2e.php
// Cần: PHP có ext-curl, MySQL/MariaDB với tài khoản có quyền tạo CSDL (biến môi trường DB_HOST/DB_PORT/DB_USER/DB_PASS).
// Tạo CSDL riêng car_showroom_e2e, nạp bằng tools/migrate.php + tools/install.php, chạy máy chủ php -S tạm.
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__);
putenv('DB_NAME=car_showroom_e2e');
foreach (['DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306'] as $k => $v) if (getenv($k) === false) putenv("$k=$v");
define('DB_SKIP_CONNECT', true);
require $root . '/config/db.php';
$cfg = $__cfg; $cfg['db'] = 'car_showroom_e2e';
$boot = db_connect(array_merge($cfg, ['db' => 'mysql']));
$boot->exec('DROP DATABASE IF EXISTS car_showroom_e2e');

function sh(string $cmd): string { $o = shell_exec($cmd . ' 2>&1'); return (string)$o; }
echo "Dựng CSDL: " . trim(sh('php ' . escapeshellarg("$root/tools/migrate.php") . ' | tail -1')) . "\n";
$inst = sh('php ' . escapeshellarg("$root/tools/install.php"));
preg_match('/Mật khẩu tạm\s*:\s*(\S+)/u', $inst, $m);
$adminTemp = $m[1] ?? '';
$pdo = db_connect($cfg);

// máy chủ tạm
$port = random_int(20000, 40000);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root], [1 => ['file', '/tmp/e2e_srv.log', 'w'], 2 => ['file', '/tmp/e2e_srv.log', 'a']], $pp, $root, array_merge(getenv(), ['DB_NAME' => 'car_showroom_e2e']));
register_shutdown_function(function () use ($srv) { proc_terminate($srv); });
for ($i = 0; $i < 50; $i++) { $f = @fsockopen('127.0.0.1', $port); if ($f) { fclose($f); break; } usleep(100000); }
$BASE = "http://127.0.0.1:$port";

$pass = $fail = 0; $failures = [];
function ok(bool $c, string $name, string $extra = ''): void {
  global $pass, $fail, $failures, $LASTC;
  if (!$c && isset($LASTC) && preg_match_all("/showToast\('(error|info|success)', (\"(?:[^\"\\\\]|\\\\.)*\")/u", $LASTC->body, $mm)) {
    $extra .= ' | thông báo gần nhất: ' . implode(' / ', array_map(fn($x) => json_decode($x), $mm[2]));
  }
  if ($c) { $pass++; echo "  ✓ $name\n"; } else { $fail++; $failures[] = "$name $extra"; echo "  ✗ $name $extra\n"; }
}
function section(string $t): void { echo "\n== $t\n"; }

class Client {
  public string $jar; public int $code = 0; public string $body = ''; public string $loc = '';
  function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'cj'); }
  function req(string $method, string $path, array $data = [], bool $follow = true, array $files = []): string {
    $ch = curl_init($this->base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
      CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_MAXREDIRS => 5, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $files ? array_merge($data, $files) : http_build_query($data)); }
    $raw = curl_exec($ch); $GLOBALS['LASTC'] = $this;
    $this->code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $hdr = substr((string)$raw, 0, $hs); $this->body = substr((string)$raw, $hs);
    $this->loc = preg_match('/^Location:\s*(\S+)/mi', $hdr, $mm) ? $mm[1] : '';
    curl_close($ch);
    return $this->body;
  }
  function get(string $p, bool $f = true) { return $this->req('GET', $p, [], $f); }
  function token(): string { $this->get('/auth/change_password.php'); return preg_match('/name="_csrf" value="([a-f0-9]+)"/', $this->body, $m) ? $m[1] : ''; }
  function post(string $p, array $d = [], bool $f = true, bool $csrf = true) { if ($csrf) $d['_csrf'] = $this->token(); return $this->req('POST', $p, $d, $f); }
  function login(string $u, string $pw): bool {
    $this->get('/auth/login.php'); preg_match('/name="_csrf" value="([a-f0-9]+)"/', $this->body, $m);
    $this->req('POST', '/auth/login.php', ['username' => $u, 'password' => $pw, '_csrf' => $m[1] ?? ''], false);
    return $this->code === 302 && !str_contains($this->loc, 'login');
  }
}
function q(PDO $pdo, string $sql, array $p = []) { $s = $pdo->prepare($sql); $s->execute($p); return $s; }
function one(PDO $pdo, string $sql, array $p = []) { return q($pdo, $sql, $p)->fetchColumn(); }

// ------------------------------------------------------------------
section('1. Quản trị đầu tiên: mật khẩu tạm bắt buộc đổi');
$admin = new Client($BASE);
ok($adminTemp !== '', 'install.php tạo admin với mật khẩu ngẫu nhiên');
ok($admin->login('admin', 'admin') === false, 'đăng nhập sai không vào được');
ok($admin->login('admin', $adminTemp), 'đăng nhập bằng mật khẩu tạm');
$admin->get('/index.php', false);
ok(str_contains($admin->loc, 'change_password.php'), 'bị chuyển sang trang đổi mật khẩu bắt buộc');
$admin->post('/auth/change_password.php', ['mk_hientai' => $adminTemp, 'mk_moi' => 'ngan', 'mk_moi2' => 'ngan']);
ok(str_contains($admin->body, 'ít nhất 10 ký tự'), 'mật khẩu ngắn bị từ chối');
$ADMINPW = 'Admin-Mat-Khau-9x!';
$admin->post('/auth/change_password.php', ['mk_hientai' => $adminTemp, 'mk_moi' => $ADMINPW, 'mk_moi2' => $ADMINPW], false);
ok($admin->code === 302, 'đổi mật khẩu thành công');
$admin->get('/index.php'); ok($admin->code === 200 && str_contains($admin->body, 'Thủ Đô'), 'vào được trang chủ sau khi đổi');

section('2. Đăng ký công khai & seed đã đóng');
$anon = new Client($BASE);
$anon->get('/auth/register.php', false); ok($anon->code === 302 && str_contains($anon->loc, 'login'), 'register.php chuyển về đăng nhập');
$anon->get('/auth/seed.php', false); ok($anon->code === 404, 'seed.php trả 404 (không còn lộ mật khẩu mặc định)');
$anon->get('/cars/index.php', false); ok($anon->code === 302 && str_contains($anon->loc, 'login'), 'chưa đăng nhập không vào được danh sách xe');
$anon->get('/auth/login.php'); preg_match('/name="_csrf" value="([a-f0-9]+)"/', $anon->body, $mm);
$anon->req('POST', '/auth/login.php', ['username' => 'admin', 'password' => $ADMINPW], false);
ok($anon->code === 403, 'đăng nhập thiếu CSRF bị chặn');

section('3. Chống dò mật khẩu');
$c1 = new Client($BASE); $c1->get('/auth/login.php'); preg_match('/name="_csrf" value="([a-f0-9]+)"/', $c1->body, $m1);
$c1->req('POST', '/auth/login.php', ['username' => 'khong_ton_tai', 'password' => 'x', '_csrf' => $m1[1]]);
preg_match('/alert-danger">([^<]+)/u', $c1->body, $e1);
// tạo user thử để kiểm tra khóa
$admin->post('/admin/user_action.php', ['action' => 'create', 'username' => 'thu.khoa', 'hoten' => 'Thử Khóa', 'role' => 'staff']);
preg_match('/<code[^>]*>([^<]+)<\/code>/', $admin->body, $pwm); $thuKhoaPw = $pwm[1] ?? '';
$c2 = new Client($BASE);
for ($i = 0; $i < 5; $i++) { $c2->get('/auth/login.php'); preg_match('/name="_csrf" value="([a-f0-9]+)"/', $c2->body, $m2); $c2->req('POST', '/auth/login.php', ['username' => 'thu.khoa', 'password' => 'sai' . $i, '_csrf' => $m2[1]]); }
preg_match('/alert-danger">([^<]+)/u', $c2->body, $e2);
ok(isset($e1[1], $e2[1]) && $e1[1] === $e2[1], 'thông báo lỗi giống nhau cho tài khoản có/không tồn tại');
ok((int)one($pdo, "SELECT khoa_den > NOW() FROM taikhoan WHERE tendangnhap='thu.khoa'") === 1, 'sai 5 lần => khóa tạm 15 phút');
ok((new Client($BASE))->login('thu.khoa', $thuKhoaPw) === false, 'đúng mật khẩu nhưng đang khóa tạm => vẫn bị từ chối');
q($pdo, "UPDATE taikhoan SET khoa_den = NULL WHERE tendangnhap='thu.khoa'");
ok((new Client($BASE))->login('thu.khoa', $thuKhoaPw), 'hết khóa => đăng nhập được');
ok((int)one($pdo, "SELECT COUNT(*) FROM nhatky_hethong WHERE hanhdong='DANG_NHAP_THAT_BAI'") >= 6, 'các lần sai được ghi nhật ký');
ok(one($pdo, "SELECT COUNT(*) FROM nhatky_hethong WHERE chitiet LIKE '%{$ADMINPW}%' OR chitiet LIKE '%{$thuKhoaPw}%'") == 0, 'nhật ký không chứa mật khẩu');

section('4. Cấp tài khoản theo vai trò (qua giao diện quản trị)');
$roles = ['giamdoc' => 'gd', 'quanly' => 'ql', 'sales' => 'sl', 'thumua' => 'tm', 'kithuat' => 'kt', 'ketoan' => 'ke', 'staff' => 'nv'];
$cl = []; $pws = [];
foreach ($roles as $role => $u) {
  $admin->post('/admin/user_action.php', ['action' => 'create', 'username' => "u.$u", 'hoten' => "Người $role", 'role' => $role]);
  preg_match('/<code[^>]*>([^<]+)<\/code>/', $admin->body, $pwm); $tmp = $pwm[1] ?? '';
  $cl[$role] = new Client($BASE);
  $logged = $cl[$role]->login("u.$u", $tmp);
  $pws[$role] = 'Mat-Khau-Moi-' . $u . '-77';
  $cl[$role]->post('/auth/change_password.php', ['mk_hientai' => $tmp, 'mk_moi' => $pws[$role], 'mk_moi2' => $pws[$role]]);
  ok($logged && (int)one($pdo, "SELECT doimatkhau_batbuoc FROM taikhoan WHERE tendangnhap='u.$u'") === 0, "tạo + kích hoạt tài khoản $role");
}
$cl['admin'] = $admin;
ok((int)one($pdo, "SELECT COUNT(*) FROM nhanvien n JOIN taikhoan t USING(mataikhoan) WHERE t.tendangnhap LIKE 'u.%'") === 7, 'mỗi tài khoản mới có hồ sơ nhân viên');
$admin->post('/admin/user_action.php', ['action' => 'set_role', 'id' => one($pdo, "SELECT mataikhoan FROM taikhoan WHERE tendangnhap='admin'"), 'role' => 'staff']);
ok(one($pdo, "SELECT phanquyen FROM taikhoan WHERE tendangnhap='admin'") === 'admin', 'không tự đổi vai trò của chính mình');
$admin->post('/admin/user_action.php', ['action' => 'toggle_lock', 'id' => one($pdo, "SELECT mataikhoan FROM taikhoan WHERE tendangnhap='admin'")]);
ok((int)one($pdo, "SELECT trangthai FROM taikhoan WHERE tendangnhap='admin'") === 1, 'không tự khóa chính mình');

section('5. Ma trận quyền truy cập trang (trang gõ thẳng URL)');
$pages = ['/cars/index.php', '/customers/index.php', '/transactions/index.php', '/spa/index.php', '/reports/index.php', '/admin/users.php', '/admin/audit.php', '/purchases/index.php', '/admin/chinhsach.php'];
$exp = [ // 1 = vào được (200), 0 = bị chặn (302 về trang chủ)
  'giamdoc' => [1, 1, 1, 1, 1, 0, 1, 1, 1], 'quanly' => [1, 1, 1, 1, 1, 0, 0, 1, 1], 'sales' => [1, 1, 1, 0, 0, 0, 0, 0, 0], 'thumua' => [1, 0, 0, 0, 0, 0, 0, 1, 0],
  'kithuat' => [1, 0, 0, 1, 0, 0, 0, 1, 0], 'ketoan' => [0, 1, 1, 1, 1, 0, 0, 1, 1], 'admin' => [1, 1, 1, 1, 1, 1, 1, 1, 1], 'staff' => [0, 0, 0, 0, 0, 0, 0, 0, 0],
];
foreach ($exp as $role => $row) {
  $bad = [];
  foreach ($pages as $i => $pg) {
    $cl[$role]->get($pg, false);
    $allowed = $cl[$role]->code === 200;
    if ($allowed !== (bool)$row[$i]) $bad[] = "$pg=" . $cl[$role]->code;
  }
  ok(!$bad, "quyền trang của $role đúng bảng", implode(',', $bad));
}

section('6. Tấn công cũ: xóa bằng link GET / ghi thiếu CSRF / tài khoản staff gọi thẳng');
$car0 = null;
$cl['giamdoc']->post('/cars/save.php', ['bienso' => '30A-000.01', 'sokhung' => 'VINTEST0001', 'hangxe' => 'Toyota', 'dongxe' => 'Vios', 'namsanxuat' => 2020, 'odo' => 50000, 'giamua_vao' => 400000000, 'giaban_dukien' => '']);
$xeId = (int)one($pdo, "SELECT maxe FROM xe WHERE bienso='30A-000.01'");
ok($xeId > 0, 'thu mua tạo được xe');
$cl['admin']->req('GET', "/cars/delete.php?id=$xeId", [], false); ok($cl['admin']->code === 405 && (int)one($pdo, 'SELECT COUNT(*) FROM xe WHERE maxe=' . $xeId) === 1, 'xóa xe bằng link GET không còn hiệu lực (405)');
$cl['admin']->req('POST', '/cars/delete.php', ['id' => $xeId], false); ok($cl['admin']->code === 403, 'POST xóa thiếu CSRF bị chặn (403)');
$cl['staff']->post('/cars/delete.php', ['id' => $xeId], false); ok((int)one($pdo, 'SELECT COUNT(*) FROM xe WHERE maxe=' . $xeId) === 1, 'tài khoản staff gọi thẳng cars/delete.php không xóa được');
$cl['staff']->post('/customers/save.php', ['hoten' => 'Kẻ phá', 'sodienthoai' => '0911111111'], false); ok((int)one($pdo, "SELECT COUNT(*) FROM khachhang WHERE hoten='Kẻ phá'") === 0, 'staff không tạo được khách hàng');
$cl['staff']->post('/transactions/save_deposit.php', ['makhachhang' => 1, 'maxe' => $xeId, 'tiencoc_ban' => 1], false); ok((int)one($pdo, 'SELECT COUNT(*) FROM phieuban') === 0, 'staff không đặt cọc được');
$cl['sales']->post('/cars/delete.php', ['id' => $xeId], false); ok((int)one($pdo, 'SELECT COUNT(*) FROM xe WHERE maxe=' . $xeId) === 1, 'sales không có quyền xóa xe');

section('7. Xe: client không tự quyết trạng thái / giá vốn; kiểm tra dữ liệu');
$cl['giamdoc']->post('/cars/save.php', ['maxe' => $xeId, 'bienso' => '30A-000.01', 'sokhung' => 'VINTEST0001', 'hangxe' => 'Toyota', 'dongxe' => 'Vios', 'namsanxuat' => 2020, 'odo' => 50000,
  'giamua_vao' => 400000000, 'giaban_dukien' => 450000000, 'trangthai' => 'SOLD', 'giavon' => 1, 'tongchiphi_spa' => 999]);
$r = q($pdo, 'SELECT trangthai, giavon, tongchiphi_spa FROM xe WHERE maxe=?', [$xeId])->fetch();
ok($r['trangthai'] === 'NEW' && (float)$r['giavon'] == 400000000 && (float)$r['tongchiphi_spa'] == 0, 'bỏ qua trangthai/giavon/tongchiphi_spa do client gửi', json_encode($r));
$cl['giamdoc']->post('/cars/save.php', ['bienso' => '30A-000.01', 'sokhung' => 'VINX', 'hangxe' => 'Kia', 'dongxe' => 'Morning', 'namsanxuat' => 2020, 'odo' => 1, 'giamua_vao' => 1]);
ok(str_contains($cl['giamdoc']->body, 'Biển số này đã có') && $cl['giamdoc']->code === 200, 'trùng biển số: báo lỗi thân thiện (không lỗi 500)');
$cl['giamdoc']->post('/cars/save.php', ['bienso' => '30A-999.99', 'sokhung' => 'VINY', 'hangxe' => 'Kia', 'dongxe' => 'Morning', 'namsanxuat' => 1800, 'odo' => 1, 'giamua_vao' => 1]);
ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE bienso='30A-999.99'") === 0 && str_contains($cl['giamdoc']->body, 'Năm sản xuất không hợp lệ'), 'năm sản xuất vô lý bị từ chối');
$cl['giamdoc']->post('/cars/save.php', ['bienso' => '30A-999.98', 'sokhung' => 'VINZ', 'hangxe' => 'Kia', 'dongxe' => 'Morning', 'namsanxuat' => 2020, 'odo' => 1, 'giamua_vao' => -5]);
ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE bienso='30A-999.98'") === 0, 'giá mua âm bị từ chối');
$cl['sales']->get("/cars/view.php?id=$xeId"); ok(!str_contains($cl['sales']->body, 'Giá vốn'), 'sales không thấy giá vốn');
$cl['giamdoc']->get("/cars/view.php?id=$xeId"); ok(str_contains($cl['giamdoc']->body, 'Giá vốn'), 'giám đốc thấy giá vốn');
// upload
$bad = tempnam(sys_get_temp_dir(), 'x') . '.jpg'; file_put_contents($bad, '<?php echo "pwn"; ?>');
$png = tempnam(sys_get_temp_dir(), 'x') . '.png'; file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$base = ['bienso' => '30A-UP.01', 'sokhung' => 'VINUP1', 'hangxe' => 'Kia', 'dongxe' => 'Seltos', 'namsanxuat' => 2021, 'odo' => 1, 'giamua_vao' => 1, '_csrf' => $cl['giamdoc']->token()];
$cl['giamdoc']->req('POST', '/cars/save.php', $base, true, ['hinhanh_file' => new CURLFile($bad, 'image/jpeg', 'shell.jpg')]);
ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE bienso='30A-UP.01'") === 0, 'tệp PHP đội lốt .jpg bị từ chối');
$base['_csrf'] = $cl['giamdoc']->token();
$cl['giamdoc']->req('POST', '/cars/save.php', $base, true, ['hinhanh_file' => new CURLFile($png, 'image/png', 'a.png')]);
$img = one($pdo, "SELECT hinhanh FROM xe WHERE bienso='30A-UP.01'");
ok($img && str_starts_with($img, 'uploads/cars/') && str_ends_with($img, '.png'), 'ảnh PNG hợp lệ được lưu với tên ngẫu nhiên');
if ($img) @unlink("$root/$img");

// Các phần 1–16 chạy với "giấy tờ bắt buộc" = không (không bắt buộc); phần 17 (đợt 4) bật lại và kiểm tra riêng.
$pdo->exec("UPDATE chinhsach_hieuluc SET gia_tri = '' WHERE ma = 'GIAY_TO_BAT_BUOC'");
section('8. Đưa lên bán, Spa, giá vốn');
$cl['thumua']->post('/cars/status.php', ['maxe' => $xeId, 'to' => 'READY'], false); ok(one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xeId") === 'READY', 'đưa xe lên bán (có giá bán)');
$cl['giamdoc']->post('/cars/save.php', ['bienso' => '30A-000.02', 'sokhung' => 'VINTEST0002', 'hangxe' => 'Honda', 'dongxe' => 'City', 'namsanxuat' => 2021, 'odo' => 1, 'giamua_vao' => 300000000]);
$xe2 = (int)one($pdo, "SELECT maxe FROM xe WHERE bienso='30A-000.02'");
$cl['thumua']->post('/cars/status.php', ['maxe' => $xe2, 'to' => 'READY'], false);
ok(one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xe2") === 'NEW', 'xe chưa có giá bán không đưa lên bán được');
ok((int)one($pdo, "SELECT COUNT(*) FROM trangthaixe_log WHERE maxe=$xeId AND trangthai_moi='READY'") === 1, 'chuyển trạng thái được ghi lịch sử');
$cl['kithuat']->post('/spa/save.php', ['maxe' => $xeId, 'ngaybatdau' => date('Y-m-d'), 'trangthai' => 'IN_PROGRESS', 'gara_tu_nhap' => 'Gara Thử', 'hangmuc_congviec' => ['Sơn', 'Đánh bóng'], 'chiphi_thucte' => ['3000000', '2000000']]);
$spa = (int)one($pdo, "SELECT maphieuspa FROM phieuspa WHERE maxe=$xeId");
ok(one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xeId") === 'SPA', 'tạo phiếu spa đang làm => xe chuyển SPA');
ok((float)one($pdo, "SELECT giavon FROM xe WHERE maxe=$xeId") == 400000000, 'spa chưa hoàn tất KHÔNG vào giá vốn');
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa=$spa") === 0, 'chưa ghi chi phí vào sổ khi spa chưa xong');
$cl['kithuat']->post('/spa/save.php', ['maphieuspa' => $spa, 'maxe' => $xeId, 'ngaybatdau' => date('Y-m-d'), 'trangthai' => 'DONE', 'madoitac' => one($pdo, "SELECT madoitac FROM phieuspa WHERE maphieuspa=$spa"), 'hangmuc_congviec' => ['Sơn', 'Đánh bóng'], 'chiphi_thucte' => ['3000000', '2000000']]);
ok(one($pdo, "SELECT trangthai FROM phieuspa WHERE maphieuspa=$spa") === 'IN_PROGRESS', 'không hoàn tất spa qua form lưu: phải qua bước Nghiệm thu');
$cl['kithuat']->post('/spa/accept.php', ['maphieuspa' => $spa], false);
ok(one($pdo, "SELECT trangthai FROM phieuspa WHERE maphieuspa=$spa") === 'IN_PROGRESS', 'kỹ thuật viên không có quyền nghiệm thu');
$cl['giamdoc']->post('/spa/accept.php', ['maphieuspa' => $spa]);
ok((float)one($pdo, "SELECT giavon FROM xe WHERE maxe=$xeId") == 405000000, 'spa hoàn tất => giá vốn = 400tr + 5tr');
ok(one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xeId") === 'READY', 'hết spa mở => xe về READY');
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa=$spa AND loai_nghiepvu='CHI_SPA' AND sotien=5000000") === 1, 'chi phí spa ghi sổ đúng một lần');
$cl['kithuat']->post('/spa/save.php', ['maphieuspa' => $spa, 'maxe' => $xeId, 'ngaybatdau' => date('Y-m-d'), 'trangthai' => 'DONE', 'hangmuc_congviec' => ['Sơn'], 'chiphi_thucte' => ['1']]);
ok((float)one($pdo, "SELECT giavon FROM xe WHERE maxe=$xeId") == 405000000 && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa=$spa") === 1, 'phiếu spa đã hoàn tất bị khóa, không sửa được');
$cl['kithuat']->post('/spa/save.php', ['maxe' => $xeId, 'ngaybatdau' => date('Y-m-d'), 'trangthai' => 'CANCEL', 'hangmuc_congviec' => ['X'], 'chiphi_thucte' => ['1']]);
ok((int)one($pdo, "SELECT COUNT(*) FROM phieuspa WHERE maxe=$xeId") === 1, 'không tạo mới phiếu ở trạng thái đã hủy');

section('9. Khách hàng');
$cl['sales']->post('/customers/save.php', ['hoten' => 'Nguyễn Văn A', 'sodienthoai' => '0901234567', 'socccd' => '001234567890']);
$kh = (int)one($pdo, "SELECT makhachhang FROM khachhang WHERE hoten='Nguyễn Văn A'"); ok($kh > 0, 'sales tạo khách hàng hợp lệ');
$cl['sales']->post('/customers/save.php', ['hoten' => 'Khách Lỗi', 'sodienthoai' => 'abc']); ok((int)one($pdo, "SELECT COUNT(*) FROM khachhang WHERE hoten='Khách Lỗi'") === 0, 'số điện thoại sai bị từ chối');
$cl['sales']->post('/customers/save.php', ['hoten' => 'Khách Trùng', 'sodienthoai' => '0907654321', 'socccd' => '001234567890']);
ok(str_contains($cl['sales']->body, 'CCCD') && (int)one($pdo, "SELECT COUNT(*) FROM khachhang WHERE hoten='Khách Trùng'") === 0, 'trùng CCCD: báo lỗi thân thiện');

section('10. Đặt cọc → hủy cọc → bán lại → bán xe (sổ tài chính)');
$dep = fn(Client $c, array $o = []) => $c->post('/transactions/save_deposit.php', array_merge(['makhachhang' => $kh, 'maxe' => $xeId, 'giaban_chot' => '450000000', 'tiencoc_ban' => '50000000', 'hinhthucthanhtoan' => 'cash'], $o));
$dep($cl['sales'], ['tiencoc_ban' => '500000000']); ok((int)one($pdo, 'SELECT COUNT(*) FROM phieuban') === 0 && str_contains($cl['sales']->body, 'không được lớn hơn giá bán'), 'cọc lớn hơn giá bán bị từ chối (có thông báo)');
$dep($cl['sales'], ['tiencoc_ban' => '0']); ok((int)one($pdo, 'SELECT COUNT(*) FROM phieuban') === 0, 'cọc bằng 0 bị từ chối');
$dep($cl['sales']); $p1 = (int)one($pdo, 'SELECT MAX(maphieuban) FROM phieuban');
ok(one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xeId") === 'DEPOSITED' && one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban=$p1 AND loai_nghiepvu='COC_BAN' AND sotien=50000000") == 1, 'đặt cọc: xe DEPOSITED + ghi sổ THU cọc 50tr');
$dep($cl['sales']); ok((int)one($pdo, 'SELECT COUNT(*) FROM phieuban') === 1 && str_contains($cl['sales']->body, 'không ở trạng thái'), 'xe đã cọc không đặt cọc lần hai được');
$cl['sales']->post('/transactions/cancel_deposit.php', ['maphieuban' => $p1, 'xuly_coc' => 'REFUND', 'lydohuy' => 'Khách đổi ý'], false);
ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$p1") === 'DEPOSITED', 'sales KHÔNG có quyền hủy cọc');
$cl['ketoan']->post('/transactions/cancel_deposit.php', ['maphieuban' => $p1, 'xuly_coc' => 'REFUND', 'lydohuy' => 'ngắn']); ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$p1") === 'DEPOSITED', 'hủy cọc thiếu lý do bị từ chối');
$cl['ketoan']->post('/transactions/cancel_deposit.php', ['maphieuban' => $p1, 'xuly_coc' => 'REFUND', 'lydohuy' => 'Khách đổi ý, hoàn cọc']);
ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$p1") === 'CANCEL' && one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xeId") === 'READY', 'kế toán hủy cọc: phiếu CANCEL, xe về READY');
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban=$p1 AND loai_nghiepvu='HOAN_COC' AND loaiphieu='CHI' AND sotien=50000000") === 1, 'hoàn cọc ghi CHI 50tr');
$cl['ketoan']->post('/transactions/cancel_deposit.php', ['maphieuban' => $p1, 'xuly_coc' => 'REFUND', 'lydohuy' => 'hủy lần hai']);
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban=$p1 AND loai_nghiepvu='HOAN_COC'") === 1, 'không hoàn cọc hai lần');
$dep($cl['sales'], ['tiencoc_ban' => '30000000']); $p2 = (int)one($pdo, 'SELECT MAX(maphieuban) FROM phieuban');
ok($p2 > $p1 && one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xeId") === 'DEPOSITED', 'sau khi hủy, xe được đặt cọc lại (bán lại)');
$cl['giamdoc']->post('/transactions/cancel_deposit.php', ['maphieuban' => $p2, 'xuly_coc' => 'FORFEIT', 'lydohuy' => 'Khách bỏ cọc không liên lạc']);
ok(one($pdo, "SELECT xuly_coc FROM phieuban WHERE maphieuban=$p2") === 'FORFEIT' && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban=$p2") === 1, 'tịch thu cọc: không sinh dòng tiền mới (chỉ còn dòng THU cọc)');
$dep($cl['sales'], ['tiencoc_ban' => '30000000']); $p3 = (int)one($pdo, 'SELECT MAX(maphieuban) FROM phieuban');
$sale = fn(array $o = []) => $cl['sales']->post('/transactions/save_sale.php', array_merge(['maphieuban' => $p3, 'giaban_chot' => '450000000', 'hinhthucthanhtoan' => 'bank', 'noidungbangiao' => 'Đủ chìa khóa, giấy tờ'], $o));
$sale(['giaban_chot' => '10000000']); ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$p3") === 'DEPOSITED', 'giá bán thấp hơn tiền đã cọc bị từ chối');
$sale();
ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$p3") === 'SOLD' && one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xeId") === 'SOLD', 'xác nhận bán: phiếu SOLD, xe SOLD');
ok((float)one($pdo, "SELECT sotien FROM giaodichtaichinh WHERE maphieuban=$p3 AND loai_nghiepvu='THANH_TOAN_BAN'") == 420000000, 'sổ ghi THU phần CÒN LẠI = 450tr − 30tr cọc = 420tr');
ok((float)one($pdo, "SELECT SUM(sotien) FROM giaodichtaichinh WHERE maphieuban=$p3 AND loaiphieu='THU'") == 450000000, 'tổng thu của phiếu = đúng giá bán (cọc không bị tính hai lần)');
ok((float)one($pdo, "SELECT giavon_chot FROM phieuban WHERE maphieuban=$p3") == 405000000, 'giá vốn được chụp lại lúc bán');
ok((int)one($pdo, "SELECT COUNT(*) FROM bangiaoxe WHERE maphieuban=$p3") === 1, 'biên bản bàn giao được tạo');
$cl['sales']->post('/transactions/save_sale.php', ['maphieuban' => $p3, 'giaban_chot' => '450000000', 'hinhthucthanhtoan' => 'cash']);
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban=$p3 AND loai_nghiepvu='THANH_TOAN_BAN'") === 1, 'không bán hai lần một phiếu');
$cl['giamdoc']->post('/cars/save.php', ['maxe' => $xeId, 'bienso' => '30A-000.01', 'sokhung' => 'VINTEST0001', 'hangxe' => 'Toyota', 'dongxe' => 'Vios', 'namsanxuat' => 2020, 'odo' => 50000, 'giamua_vao' => 1, 'giaban_dukien' => 450000000]);
ok((float)one($pdo, "SELECT giavon FROM xe WHERE maxe=$xeId") == 405000000, 'xe đã bán: sửa giá mua không làm đổi giá vốn/lợi nhuận');
$cl['admin']->post('/cars/delete.php', ['id' => $xeId]); ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE maxe=$xeId") === 1, 'không xóa được xe đã có giao dịch');
$cl['admin']->post('/customers/delete.php', ['id' => $kh]); ok((int)one($pdo, "SELECT COUNT(*) FROM khachhang WHERE makhachhang=$kh") === 1, 'không xóa được khách đã có phiếu');

section('11. Hóa đơn & báo cáo');
$cl['sales']->get("/transactions/invoice_sale.php?id=$p3", false); ok($cl['sales']->code === 200, 'sales in được hóa đơn bán');
$cl['sales']->get("/transactions/invoice_receipt.php?id=$p3&type=sale"); ok(str_contains($cl['sales']->body, '420 triệu'), 'phiếu thu thanh toán hiển thị đúng 420 triệu');
$cl['thumua']->get("/transactions/invoice_sale.php?id=$p3", false); ok($cl['thumua']->code === 302, 'thu mua không in được hóa đơn bán');
$cl['giamdoc']->get('/reports/index.php'); ok($cl['giamdoc']->code === 200 && str_contains($cl['giamdoc']->body, '30A-000.01'), 'báo cáo hiển thị xe vừa bán');
ok(str_contains($cl['giamdoc']->body, '45 triệu') , 'lợi nhuận = 450tr − 405tr = 45 triệu');

section('12. Đồng thời: hai nhân viên cùng đặt cọc một xe');
$cl['giamdoc']->post('/cars/save.php', ['bienso' => '30A-RACE.1', 'sokhung' => 'VINRACE1', 'hangxe' => 'Mazda', 'dongxe' => 'CX5', 'namsanxuat' => 2022, 'odo' => 1, 'giamua_vao' => 100000000, 'giaban_dukien' => 150000000]);
$xr = (int)one($pdo, "SELECT maxe FROM xe WHERE bienso='30A-RACE.1'"); $cl['thumua']->post('/cars/status.php', ['maxe' => $xr, 'to' => 'READY'], false);
$cl['giamdoc']->post('/customers/save.php', ['hoten' => 'Khách Đua', 'sodienthoai' => '0988888888']); $khr = (int)one($pdo, "SELECT makhachhang FROM khachhang WHERE hoten='Khách Đua'");
$tok = [$cl['sales']->token(), $cl['giamdoc']->token()]; $who = [$cl['sales'], $cl['giamdoc']];
$mh = curl_multi_init(); $hs = [];
foreach ($who as $i => $c) {
  $h = curl_init("$BASE/transactions/save_deposit.php");
  curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar,
    CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $tok[$i], 'makhachhang' => $khr, 'maxe' => $xr, 'giaban_chot' => '150000000', 'tiencoc_ban' => '10000000', 'hinhthucthanhtoan' => 'cash'])]);
  curl_multi_add_handle($mh, $h); $hs[] = $h;
}
do { curl_multi_exec($mh, $run); curl_multi_select($mh); } while ($run > 0);
ok((int)one($pdo, "SELECT COUNT(*) FROM phieuban WHERE maxe=$xr AND trangthai_giaodich='DEPOSITED'") === 1 && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh g JOIN phieuban p USING(maphieuban) WHERE p.maxe=$xr AND g.loai_nghiepvu='COC_BAN'") === 1, 'chỉ một phiếu cọc thắng, không có dòng thu thừa');

section('13. Nhật ký & hiển thị tiền');
foreach (['DAT_COC', 'HUY_COC', 'XAC_NHAN_BAN', 'DOI_TRANG_THAI_XE', 'TAO_TAI_KHOAN', 'DOI_MAT_KHAU'] as $a) ok((int)one($pdo, 'SELECT COUNT(*) FROM nhatky_hethong WHERE hanhdong=?', [$a]) > 0, "có nhật ký $a");
try { $pdo->exec("UPDATE nhatky_hethong SET hanhdong='x' LIMIT 1"); ok(false, 'nhật ký không sửa được'); } catch (PDOException $e) { ok(true, 'nhật ký không sửa được (trigger chặn)'); }
try { $pdo->exec('DELETE FROM nhatky_hethong LIMIT 1'); ok(false, 'nhật ký không xóa được'); } catch (PDOException $e) { ok(true, 'nhật ký không xóa được (trigger chặn)'); }
require_once $root . '/config/helpers.php';
$cases = [[25500000, '25 triệu 500 nghìn'], [1500000, '1 triệu 500 nghìn'], [0, '0'], [25000000, '25 triệu'], [1999999999, '1.999.999.999 đ'], [750000, '750 nghìn'], [-3000000, '-3 triệu'], [1000000000, '1 tỷ'], [1250000000, '1 tỷ 250 triệu'], [12345.5, '12.345,50 đ']];
foreach ($cases as [$in, $out]) { $got = money($in); ok($got === $out, "money($in) = \"$out\"", "nhận \"$got\""); }


section('14. XSS qua dữ liệu người dùng & hết phiên khi không hoạt động');
$evil = '<svg onload=a()>';
$cl['giamdoc']->post('/cars/save.php', ['bienso' => $evil, 'sokhung' => 'VINXSS1', 'hangxe' => 'Kia', 'dongxe' => 'Seltos', 'namsanxuat' => 2021, 'odo' => 1, 'giamua_vao' => 1]);
$xx = (int)one($pdo, "SELECT maxe FROM xe WHERE sokhung='VINXSS1'");
$cl['sales']->post('/transactions/save_deposit.php', ['makhachhang' => $kh, 'maxe' => $xx, 'tiencoc_ban' => '1000', 'giaban_chot' => '2000']); // xe NEW => lỗi có chứa biển số
$pos = strpos($cl['sales']->body, $evil);
ok($xx > 0 && $pos === false, 'thông báo có chứa biển số độc hại KHÔNG bị chèn thô vào trang', $pos === false ? '' : 'ngữ cảnh: ' . substr($cl['sales']->body, max(0, $pos - 120), 260));
ok(str_contains($cl['sales']->body, '\\u003Csvg'), 'ký tự < trong thông báo được mã hóa \\u003C (không thể đóng/mở thẻ)');
$cl['thumua']->get('/cars/index.php'); $pos2 = strpos($cl['thumua']->body, $evil);
ok($pos2 === false && str_contains($cl['thumua']->body, '&lt;svg'), 'danh sách xe thoát HTML cho biển số', $pos2 === false ? '' : 'ngữ cảnh: ' . substr($cl['thumua']->body, max(0, $pos2 - 120), 260));
// hết phiên: lùi last_activity trong tệp phiên 31 phút
$cookie = file_get_contents($cl['kithuat']->jar); preg_match('/carshowroom_sid\s+(\S+)/', $cookie, $sm);
$sf = rtrim(session_save_path() ?: sys_get_temp_dir(), '/') . '/sess_' . ($sm[1] ?? 'x');
$found = $sm && is_file($sf);
if ($found) { file_put_contents($sf, preg_replace_callback('/last_activity\|i:(\d+);/', fn($m) => 'last_activity|i:' . ($m[1] - 31 * 60) . ';', file_get_contents($sf))); }
$cl['kithuat']->get('/spa/index.php', false);
ok($found && $cl['kithuat']->code === 302 && str_contains($cl['kithuat']->loc, 'login'), 'phiên bị hủy sau 30 phút không hoạt động', $found ? '' : '(không tìm thấy tệp phiên ' . $sf . ')');

section('15. Thu mua: đề xuất → kiểm định → dự toán → duyệt → chi cọc → hoàn tất');
$cl['kithuat'] = new Client($BASE); // phiên cũ đã bị chủ ý hủy ở mục 14 (kiểm thử hết phiên)
ok($cl['kithuat']->login('u.kt', $pws['kithuat']), 'đăng nhập lại tài khoản kỹ thuật');
$today = date('Y-m-d');
$carPost = fn(string $vin, string $plate, array $o = []) => array_merge(['bienso' => $plate, 'sokhung' => $vin, 'hangxe' => 'Hyundai', 'dongxe' => 'Accent', 'namsanxuat' => 2019, 'odo' => 60000,
  'tenchuxe' => 'Chủ xe ' . $vin, 'sdt_chuxe' => '0912345678', 'giachao' => '520000000', 'hinhthucgiayto' => 'cong_chung'], $o);
$inspect = fn(int $id, array $o = []) => $cl['kithuat']->post('/purchases/action.php', array_merge(['id' => $id, 'action' => 'add_inspection', 'ketqua' => 'DAT_CO_DIEU_KIEN', 'ngaykiemdinh' => $today, 'note' => 'Xe tạm ổn',
  'hm_nhom' => ['Động cơ', 'Nội thất'], 'hm_ten' => ['Rò dầu nhẹ', 'Ghế mòn'], 'hm_tinhtrang' => ['Rỉ nhẹ', 'Mòn'], 'hm_mucdo' => ['LUU_Y', 'BINH_THUONG'], 'hm_chiphi' => ['5000000', '10000000']], $o));
$verPost = fn(array $o = []) => array_merge(['action' => 'add_version', 'gia_dexuat_mua' => '480000000', 'gia_ban_kyvong' => '560000000', 'chiphi_sau_mua' => '15000000', 'chiphi_ban' => '5000000', 'chiphi_von_thue' => '0', 'loinhuan_muctieu' => '40000000'], $o);
$act = fn(Client $c, int $id, string $action, array $o = []) => $c->post('/purchases/action.php', array_merge(['id' => $id, 'action' => $action], $o));
$pst = fn(int $id) => (string)one($pdo, 'SELECT trangthai FROM phieunhap WHERE maphieunhap=?', [$id]);
$xst = fn(string $vin) => (string)one($pdo, 'SELECT trangthai FROM xe WHERE sokhung=?', [$vin]);
$idOf = fn(string $vin) => (int)one($pdo, 'SELECT MAX(p.maphieunhap) FROM phieunhap p JOIN xe x USING(maxe) WHERE x.sokhung=?', [$vin]);
$mk = function (Client $by, string $vin, string $plate, array $ver = [], bool $submit = true) use ($carPost, $inspect, $verPost, $act, $idOf): int {
  $by->post('/purchases/save.php', $carPost($vin, $plate)); $id = $idOf($vin);
  $inspect($id); $by->post('/purchases/action.php', array_merge(['id' => $id], $verPost($ver)));
  if ($submit) $act($by, $id, 'submit');
  return $id;
};

// --- A. Luồng đầy đủ ---
$cl['thumua']->post('/purchases/save.php', $carPost('VINMUA001', '29A-MUA.01'));
$A = $idOf('VINMUA001');
ok($A > 0 && $xst('VINMUA001') === 'PROPOSED' && $pst($A) === 'NHAP', 'thu mua lập đề xuất: xe PROPOSED, đề xuất NHAP');
ok((float)one($pdo, "SELECT giamua_vao FROM xe WHERE sokhung='VINMUA001'") == 0, 'chưa mua nên giá mua vào của xe = 0');
$cl['thumua']->post('/purchases/save.php', $carPost('VINMUA001', '29A-KHAC.99'));
ok((int)one($pdo, "SELECT COUNT(*) FROM phieunhap p JOIN xe x USING(maxe) WHERE x.sokhung='VINMUA001'") === 1 && str_contains($cl['thumua']->body, 'đã có trong hệ thống'), 'trùng số khung: không tạo đề xuất thứ hai, báo lỗi rõ');
$cl['thumua']->post('/purchases/save.php', $carPost('VINMUA999', '29A-MUA.99', ['sdt_chuxe' => 'abc']));
ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE sokhung='VINMUA999'") === 0, 'số điện thoại chủ xe sai bị từ chối');
$act($cl['thumua'], $A, 'submit'); ok($pst($A) === 'NHAP' && str_contains($cl['thumua']->body, 'kiểm định'), 'không trình duyệt khi chưa có kiểm định/dự toán');
$inspect($A, ['ketqua' => 'KHONG_RA_GI']); ok((int)one($pdo, "SELECT COUNT(*) FROM kiemdinh_xe WHERE maphieunhap=$A") === 0, 'kết quả kiểm định không hợp lệ bị từ chối');
$cl['thumua']->post('/purchases/action.php', ['id' => $A, 'action' => 'add_inspection', 'ketqua' => 'DAT', 'ngaykiemdinh' => $today, 'hm_ten' => ['x'], 'hm_chiphi' => ['0']]);
ok((int)one($pdo, "SELECT COUNT(*) FROM kiemdinh_xe WHERE maphieunhap=$A") === 0, 'thu mua không có quyền ghi kiểm định');
$inspect($A); ok((int)one($pdo, "SELECT COUNT(*) FROM hangmuc_kiemdinh h JOIN kiemdinh_xe k USING(makiemdinh) WHERE k.maphieunhap=$A") === 2 && (int)one($pdo, "SELECT co_loi_nghiem_trong FROM kiemdinh_xe WHERE maphieunhap=$A") === 0, 'kỹ thuật ghi kiểm định 2 hạng mục');
$cl['thumua']->get("/purchases/view.php?id=$A"); ok(str_contains($cl['thumua']->body, 'value="15000000"'), 'chi phí sau mua được gợi ý = tổng chi phí kiểm định (15 triệu)');
$cl['thumua']->post('/purchases/action.php', array_merge(['id' => $A], $verPost(['gia_dexuat_mua' => '520000000'])));
ok((int)one($pdo, "SELECT COUNT(*) FROM phienban_dexuat WHERE maphieunhap=$A") === 0 && str_contains($cl['thumua']->body, 'vượt giá mua tối đa'), 'giá đề xuất 520tr > giá mua tối đa 500tr bị từ chối');
$cl['thumua']->post('/purchases/action.php', array_merge(['id' => $A], $verPost(['gia_ban_kyvong' => '100000000'])));
ok((int)one($pdo, "SELECT COUNT(*) FROM phienban_dexuat WHERE maphieunhap=$A") === 0, 'dự toán không có lãi (giá mua tối đa ≤ 0) bị từ chối');
$cl['thumua']->post('/purchases/action.php', array_merge(['id' => $A], $verPost()));
ok((float)one($pdo, "SELECT gia_mua_toida FROM phienban_dexuat WHERE maphieunhap=$A") == 500000000, 'giá mua tối đa = 560 − 15 − 5 − 0 − 40 = 500 triệu');
$cl['thumua']->get("/purchases/view.php?id=$A"); ok(str_contains($cl['thumua']->body, '65 triệu') && str_contains($cl['thumua']->body, '13,13%') && str_contains($cl['thumua']->body, '60 triệu'), 'mua 480tr: lợi nhuận gộp 65tr, ROI gộp 13,13%, sau chi phí bán 60tr');
$cl['kithuat']->get("/purchases/view.php?id=$A"); ok(!str_contains($cl['kithuat']->body, 'Giá mua tối đa') && !str_contains($cl['kithuat']->body, '480'), 'kỹ thuật không thấy số liệu giá của đề xuất');
$act($cl['thumua'], $A, 'submit');
ok($pst($A) === 'CHO_DUYET' && (int)one($pdo, "SELECT dakhoa FROM phienban_dexuat WHERE maphieunhap=$A") === 1, 'trình duyệt: CHO_DUYET và dự toán bị khóa');
$cl['thumua']->post('/purchases/action.php', array_merge(['id' => $A], $verPost(['gia_dexuat_mua' => '470000000'])));
ok((int)one($pdo, "SELECT COUNT(*) FROM phienban_dexuat WHERE maphieunhap=$A") === 1, 'sau khi trình duyệt không thêm/sửa dự toán được');
$act($cl['thumua'], $A, 'approve'); ok($pst($A) === 'CHO_DUYET', 'thu mua không có quyền duyệt');
$act($cl['ketoan'], $A, 'approve'); ok($pst($A) === 'CHO_DUYET', 'kế toán không có quyền duyệt');
$act($cl['admin'], $A, 'approve'); ok($pst($A) === 'CHO_DUYET', 'admin không có quyền duyệt (tách quản trị khỏi quyết định mua)');
$act($cl['quanly'], $A, 'approve');
ok($pst($A) === 'CHO_DUYET' && str_contains($cl['quanly']->body, 'hạn mức'), 'giá 480tr vượt hạn mức 300tr: Quản lý không được duyệt');
$act($cl['giamdoc'], $A, 'approve', ['note' => 'Đồng ý']);
ok($pst($A) === 'DA_DUYET' && $xst('VINMUA001') === 'BUYING', 'Tổng giám đốc duyệt: DA_DUYET, xe BUYING');
ok(one($pdo, "SELECT han_hieu_luc FROM phieunhap WHERE maphieunhap=$A") === date('Y-m-d', strtotime('+7 days')), 'hiệu lực 7 ngày theo chính sách');
ok(one($pdo, "SELECT COUNT(*) FROM phieunhap WHERE maphieunhap=$A AND nguoiduyet IS NOT NULL AND ngayduyet IS NOT NULL") == 1, 'ghi nhận người duyệt và ngày duyệt');
$act($cl['thumua'], $A, 'pay_deposit', ['sotien' => '50000000', 'hinhthuc' => 'bank']); ok((float)one($pdo, "SELECT tiencoc_mua FROM phieunhap WHERE maphieunhap=$A") == 0, 'thu mua không có quyền chi cọc');
$act($cl['ketoan'], $A, 'pay_deposit', ['sotien' => '600000000', 'hinhthuc' => 'bank']); ok((float)one($pdo, "SELECT tiencoc_mua FROM phieunhap WHERE maphieunhap=$A") == 0, 'cọc vượt giá mua tối đa bị từ chối');
$act($cl['ketoan'], $A, 'pay_deposit', ['sotien' => '50000000', 'hinhthuc' => 'bank']);
ok((float)one($pdo, "SELECT tiencoc_mua FROM phieunhap WHERE maphieunhap=$A") == 50000000 && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieunhap=$A AND loai_nghiepvu='COC_MUA' AND loaiphieu='CHI' AND sotien=50000000") === 1, 'kế toán chi cọc 50tr: ghi sổ CHI COC_MUA');
$act($cl['thumua'], $A, 'cancel', ['note' => 'Muốn hủy thử']); ok($pst($A) === 'DA_DUYET' && str_contains($cl['thumua']->body, 'chi cọc'), 'đã chi cọc thì không hủy được (phải hoàn cọc trước)');
$act($cl['thumua'], $A, 'complete', ['giamua_thucte' => '510000000', 'hinhthuc' => 'bank', 'ngaymua' => $today]); ok($pst($A) === 'DA_DUYET' && str_contains($cl['thumua']->body, 'vượt giá mua tối đa'), 'giá mua thực tế 510tr > 500tr bị từ chối');
$act($cl['thumua'], $A, 'complete', ['giamua_thucte' => '40000000', 'hinhthuc' => 'bank', 'ngaymua' => $today]); ok($pst($A) === 'DA_DUYET', 'giá mua thấp hơn tiền đã cọc bị từ chối');
$act($cl['thumua'], $A, 'complete', ['giamua_thucte' => '485000000', 'hinhthuc' => 'bank', 'ngaymua' => date('Y-m-d', strtotime('+3 days'))]); ok($pst($A) === 'DA_DUYET', 'ngày mua ở tương lai bị từ chối');
$act($cl['thumua'], $A, 'complete', ['giamua_thucte' => '485000000', 'hinhthuc' => 'bank', 'ngaymua' => $today, 'ngaycongchung' => $today]);
$xr = q($pdo, "SELECT trangthai, giamua_vao, giavon, giaban_dukien FROM xe WHERE sokhung='VINMUA001'")->fetch();
ok($pst($A) === 'HOAN_TAT' && $xr['trangthai'] === 'NEW' && (float)$xr['giamua_vao'] == 485000000 && (float)$xr['giavon'] == 485000000, 'hoàn tất mua: xe vào kho NEW, giá mua và giá vốn = 485 triệu', json_encode($xr));
ok((float)$xr['giaban_dukien'] == 560000000, 'giá bán dự kiến được lấy từ dự toán');
ok((int)one($pdo, "SELECT COUNT(*) FROM lichsu_gia_xe l JOIN xe x USING(maxe) WHERE x.sokhung='VINMUA001' AND l.loai_gia='NIEM_YET' AND l.gia_moi=560000000") === 1, 'hoàn tất mua: giá niêm yết lấy từ dự toán được ghi vào lịch sử giá');
ok((int)one($pdo, "SELECT COUNT(*) FROM trangthaixe_log l JOIN xe x USING(maxe) WHERE x.sokhung='VINMUA001' AND l.trangthai_moi='PROPOSED' AND l.trangthai_cu=''") === 1, 'lịch sử trạng thái xe có dòng đầu tiên khi tạo từ đề xuất mua');
ok((float)one($pdo, "SELECT sotien FROM giaodichtaichinh WHERE maphieunhap=$A AND loai_nghiepvu='THANH_TOAN_MUA'") == 435000000 && (float)one($pdo, "SELECT SUM(sotien) FROM giaodichtaichinh WHERE maphieunhap=$A AND loaiphieu='CHI'") == 485000000, 'sổ chi: cọc 50tr + thanh toán còn lại 435tr = đúng giá mua 485tr');
$act($cl['thumua'], $A, 'complete', ['giamua_thucte' => '485000000', 'hinhthuc' => 'bank', 'ngaymua' => $today]);
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieunhap=$A AND loai_nghiepvu='THANH_TOAN_MUA'") === 1, 'không hoàn tất hai lần (không chi tiền hai lần)');
$cl['giamdoc']->get('/cars/index.php'); ok(str_contains($cl['giamdoc']->body, '29A-MUA.01'), 'xe vừa mua xuất hiện trong kho');
$cl['thumua']->post('/cars/status.php', ['maxe' => one($pdo, "SELECT maxe FROM xe WHERE sokhung='VINMUA001'"), 'to' => 'READY'], false);
ok($xst('VINMUA001') === 'READY', 'xe vừa mua tiếp tục luồng bán hàng bình thường (đưa lên bán)');

// --- B. Tách nhiệm vụ: người lập không tự duyệt ---
$B = $mk($cl['quanly'], 'VINMUA002', '29A-MUA.02', ['gia_dexuat_mua' => '100000000', 'gia_ban_kyvong' => '150000000', 'chiphi_sau_mua' => '5000000', 'chiphi_ban' => '3000000', 'loinhuan_muctieu' => '10000000']);
ok($pst($B) === 'CHO_DUYET', 'Quản lý lập và trình đề xuất 100tr');
$act($cl['quanly'], $B, 'approve'); ok($pst($B) === 'CHO_DUYET' && str_contains($cl['quanly']->body, 'tự duyệt'), 'người lập không được tự duyệt đề xuất của mình');
$act($cl['quanly'], $B, 'reject', ['note' => 'Tự từ chối thử']); ok($pst($B) === 'CHO_DUYET', 'người lập cũng không tự từ chối');
$act($cl['giamdoc'], $B, 'approve'); ok($pst($B) === 'DA_DUYET', 'Tổng giám đốc duyệt đề xuất của Quản lý');

// --- C. Bổ sung → chỉnh sửa → từ chối → mở lại ---
$C = $mk($cl['thumua'], 'VINMUA003', '29A-MUA.03');
$act($cl['giamdoc'], $C, 'need_more', ['note' => '']); ok($pst($C) === 'CHO_DUYET', 'yêu cầu bổ sung phải có nội dung');
$act($cl['giamdoc'], $C, 'need_more', ['note' => 'Bổ sung ảnh gầm xe']); ok($pst($C) === 'CAN_BO_SUNG' && $xst('VINMUA003') === 'PROPOSED', 'yêu cầu bổ sung: CAN_BO_SUNG, xe vẫn PROPOSED');
$act($cl['thumua'], $C, 'reopen_edit'); ok($pst($C) === 'NHAP', 'thu mua quay về Nháp để chỉnh sửa');
$cl['thumua']->post('/purchases/action.php', array_merge(['id' => $C], $verPost(['gia_dexuat_mua' => '470000000'])));
ok((int)one($pdo, "SELECT COUNT(*) FROM phienban_dexuat WHERE maphieunhap=$C") === 2, 'lập dự toán phiên bản 2 (phiên bản 1 vẫn được giữ)');
$act($cl['thumua'], $C, 'submit'); $act($cl['giamdoc'], $C, 'reject', ['note' => 'Giá chưa hợp lý']);
ok($pst($C) === 'TU_CHOI' && $xst('VINMUA003') === 'REJECTED', 'từ chối: TU_CHOI, xe REJECTED (Không mua)');
$act($cl['thumua'], $C, 'reopen_new'); ok($pst($C) === 'TU_CHOI' && (int)one($pdo, "SELECT COUNT(*) FROM phieunhap p JOIN xe x USING(maxe) WHERE x.sokhung='VINMUA003'") === 1, 'thu mua không có quyền mở lại');
$cl['thumua']->post('/purchases/save.php', $carPost('VINMUA003', '29A-MUA.03')); ok((int)one($pdo, "SELECT COUNT(*) FROM phieunhap p JOIN xe x USING(maxe) WHERE x.sokhung='VINMUA003'") === 1, 'thu mua không tự mở lại xe "Không mua" qua form tạo mới');
$act($cl['quanly'], $C, 'reopen_new'); $C2 = $idOf('VINMUA003');
ok($C2 > $C && $pst($C2) === 'NHAP' && $xst('VINMUA003') === 'PROPOSED', 'Quản lý mở lại thành đề xuất mới, xe PROPOSED');
$act($cl['quanly'], $C, 'reopen_new'); ok($idOf('VINMUA003') === $C2, 'không mở lại hai lần (đề xuất cũ đã được thay thế)');

// --- D. Hết hạn hiệu lực ---
q($pdo, 'UPDATE phieunhap SET han_hieu_luc = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE maphieunhap = ?', [$B]);
$cl['thumua']->get('/purchases/index.php');
ok($pst($B) === 'HET_HAN' && $xst('VINMUA002') === 'REJECTED', 'đề xuất đã duyệt quá hạn tự hết hạn, xe về "Không mua"');
$D = $mk($cl['thumua'], 'VINMUA004', '29A-MUA.04', ['gia_dexuat_mua' => '200000000', 'gia_ban_kyvong' => '260000000', 'chiphi_sau_mua' => '5000000', 'chiphi_ban' => '3000000', 'loinhuan_muctieu' => '20000000']);
$act($cl['giamdoc'], $D, 'approve'); $act($cl['ketoan'], $D, 'pay_deposit', ['sotien' => '10000000', 'hinhthuc' => 'cash']);
q($pdo, 'UPDATE phieunhap SET han_hieu_luc = DATE_SUB(CURDATE(), INTERVAL 2 DAY) WHERE maphieunhap = ?', [$D]);
$cl['thumua']->get('/purchases/index.php');
ok($pst($D) === 'DA_DUYET' && str_contains($cl['thumua']->body, 'QUÁ HẠN'), 'đã chi cọc thì không tự hết hạn, được gắn cờ QUÁ HẠN');
$act($cl['thumua'], $D, 'complete', ['giamua_thucte' => '190000000', 'hinhthuc' => 'bank', 'ngaymua' => $today]); ok($pst($D) === 'DA_DUYET' && str_contains($cl['thumua']->body, 'quá hạn'), 'quá hạn hiệu lực không hoàn tất mua được');
$act($cl['ketoan'], $D, 'refund_deposit', ['note' => 'Chủ xe hoàn cọc', 'hinhthuc' => 'cash']);
ok((float)one($pdo, "SELECT tiencoc_mua FROM phieunhap WHERE maphieunhap=$D") == 0 && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieunhap=$D AND loai_nghiepvu='HOAN_COC_MUA' AND loaiphieu='THU' AND sotien=10000000") === 1, 'kế toán ghi nhận chủ xe hoàn cọc: THU HOAN_COC_MUA');
$cl['thumua']->get('/purchases/index.php'); ok($pst($D) === 'HET_HAN', 'hết cọc thì đề xuất quá hạn tự hết hạn');

// --- E. Điều chỉnh giá sau khi duyệt ---
$E = $mk($cl['thumua'], 'VINMUA005', '29A-MUA.05', ['gia_dexuat_mua' => '200000000', 'gia_ban_kyvong' => '260000000', 'chiphi_sau_mua' => '5000000', 'chiphi_ban' => '3000000', 'loinhuan_muctieu' => '20000000']);
$act($cl['giamdoc'], $E, 'approve'); $act($cl['thumua'], $E, 'reopen_edit', ['note' => 'Chủ xe đòi giá khác']);
ok($pst($E) === 'NHAP' && $xst('VINMUA005') === 'PROPOSED' && one($pdo, "SELECT han_hieu_luc FROM phieunhap WHERE maphieunhap=$E") === null, 'điều chỉnh giá: về Nháp, xe về PROPOSED, hết hiệu lực cũ');
$act($cl['thumua'], $E, 'cancel', ['note' => 'Chủ xe bán cho người khác']); ok($pst($E) === 'DA_HUY' && $xst('VINMUA005') === 'REJECTED', 'hủy đề xuất: DA_HUY, xe REJECTED');

// --- F. Nhập xe tồn trực tiếp & khóa xe chưa nhập kho ---
$cl['thumua']->get('/cars/form.php', false); ok($cl['thumua']->code === 302, 'thu mua không còn mở form thêm xe trực tiếp');
$cl['thumua']->post('/cars/save.php', ['bienso' => '29A-TT.01', 'sokhung' => 'VINTT001', 'hangxe' => 'Kia', 'dongxe' => 'K3', 'namsanxuat' => 2020, 'odo' => 1, 'giamua_vao' => 1], false);
ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE sokhung='VINTT001'") === 0, 'thu mua không lách quy trình bằng cách POST thêm xe trực tiếp');
$cl['quanly']->post('/cars/save.php', ['bienso' => '29A-TT.02', 'sokhung' => 'VINTT002', 'hangxe' => 'Kia', 'dongxe' => 'K3', 'namsanxuat' => 2020, 'odo' => 1, 'giamua_vao' => 300000000], false);
ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE sokhung='VINTT002'") === 1, 'Quản lý vẫn nhập được xe tồn có sẵn');
$xp = (int)one($pdo, "SELECT maxe FROM xe WHERE sokhung='VINMUA003'");
$cl['giamdoc']->post('/cars/save.php', ['maxe' => $xp, 'bienso' => '29A-MUA.03', 'sokhung' => 'VINMUA003', 'hangxe' => 'Hyundai', 'dongxe' => 'Accent', 'namsanxuat' => 2019, 'odo' => 1, 'giamua_vao' => 123456789]);
ok((float)one($pdo, "SELECT giamua_vao FROM xe WHERE maxe=$xp") == 0, 'xe chưa mua xong: không sửa được giá mua vào');
$cl['kithuat']->post('/spa/save.php', ['maxe' => $xp, 'ngaybatdau' => $today, 'trangthai' => 'OPEN', 'hangmuc_congviec' => ['X'], 'chiphi_thucte' => ['1']]);
ok((int)one($pdo, "SELECT COUNT(*) FROM phieuspa WHERE maxe=$xp") === 0, 'xe chưa nhập kho không mở được phiếu spa');
$cl['sales']->post('/transactions/save_deposit.php', ['makhachhang' => $kh, 'maxe' => $xp, 'tiencoc_ban' => '1000', 'giaban_chot' => '2000'], false);
ok((int)one($pdo, "SELECT COUNT(*) FROM phieuban WHERE maxe=$xp") === 0, 'xe chưa nhập kho không đặt cọc bán được');

// --- G. Chính sách ---
$F = $mk($cl['thumua'], 'VINMUA006', '29A-MUA.06');
$act($cl['quanly'], $F, 'approve'); ok($pst($F) === 'CHO_DUYET', 'trước khi nâng hạn mức: Quản lý không duyệt được 480tr');
$cl['ketoan']->post('/admin/chinhsach.php', ['ma' => 'HAN_MUC_DUYET_MUA', 'gia_tri' => '600000000', 'hieuluc_tu' => $today]);
ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='HAN_MUC_DUYET_MUA'") === 1, 'kế toán không có quyền sửa chính sách');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'HAN_MUC_DUYET_MUA', 'gia_tri' => 'abc', 'hieuluc_tu' => $today]); ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='HAN_MUC_DUYET_MUA'") === 1, 'giá trị chính sách sai bị từ chối');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'HAN_MUC_DUYET_MUA', 'gia_tri' => '600000000', 'hieuluc_tu' => date('Y-m-d', strtotime('-1 day'))]); ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='HAN_MUC_DUYET_MUA'") === 1, 'không đặt chính sách có hiệu lực ở quá khứ');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'HAN_MUC_DUYET_MUA', 'gia_tri' => '600000000', 'hieuluc_tu' => $today]);
ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='HAN_MUC_DUYET_MUA'") === 2 && one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='HAN_MUC_DUYET_MUA' AND hieuluc_den IS NULL AND la_tam=0") == 1, 'giám đốc đặt hạn mức 600tr: phiên bản mới, phiên bản cũ được đóng và giữ lại');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'HAN_MUC_DUYET_MUA', 'gia_tri' => '700000000', 'hieuluc_tu' => $today]); ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='HAN_MUC_DUYET_MUA'") === 2, 'không đặt hai phiên bản trùng ngày hiệu lực');
$act($cl['quanly'], $F, 'approve'); ok($pst($F) === 'DA_DUYET', 'sau khi nâng hạn mức: Quản lý duyệt được 480tr');
$cl['giamdoc']->get('/admin/chinhsach.php'); ok($cl['giamdoc']->code === 200 && str_contains($cl['giamdoc']->body, '600 triệu'), 'trang chính sách hiển thị giá trị hiện hành');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'MAKER_CHECKER', 'gia_tri' => '0', 'hieuluc_tu' => $today]);
$H = $mk($cl['quanly'], 'VINMUA007', '29A-MUA.07', ['gia_dexuat_mua' => '100000000', 'gia_ban_kyvong' => '150000000', 'chiphi_sau_mua' => '5000000', 'chiphi_ban' => '3000000', 'loinhuan_muctieu' => '10000000']);
$act($cl['quanly'], $H, 'approve'); ok($pst($H) === 'DA_DUYET', 'tắt chính sách tách nhiệm vụ thì người lập được tự duyệt (showroom nhỏ)');
ok((int)one($pdo, "SELECT COUNT(*) FROM nhatky_hethong WHERE hanhdong IN ('DAT_CHINH_SACH','LAP_DU_TOAN_MUA','KIEM_DINH_XE','HOAN_TAT_MUA','CHI_COC_MUA','HOAN_COC_MUA','MO_LAI_DE_XUAT_MUA','DOI_TRANG_THAI_DE_XUAT_MUA')") >= 8, 'mọi bước thu mua đều được ghi nhật ký');

$I = $mk($cl['thumua'], 'VINMUA008', '29A-MUA.08', ['gia_dexuat_mua' => '500000000'], false);
$cl['thumua']->get("/purchases/view.php?id=$I");
ok(str_contains($cl['thumua']->body, '45 triệu') && str_contains($cl['thumua']->body, '8,74%') && str_contains($cl['thumua']->body, '40 triệu'), 'kịch bản tài liệu (mua đúng giá tối đa 500tr): lợi nhuận gộp 45tr, ROI 45/515 = 8,74%, sau chi phí bán 40tr');

$ready = (int)one($pdo, "SELECT maxe FROM xe WHERE sokhung='VINMUA001'"); $prop = (int)one($pdo, "SELECT maxe FROM xe WHERE sokhung='VINMUA008'"); $soldX = (int)one($pdo, "SELECT maxe FROM xe WHERE bienso='30A-000.01'");
$cl['giamdoc']->get('/index.php');
ok(str_contains($cl['giamdoc']->body, 'view.php?id=' . $ready . '"') && !str_contains($cl['giamdoc']->body, 'view.php?id=' . $prop . '"') && !str_contains($cl['giamdoc']->body, 'view.php?id=' . $soldX . '"'), 'trang chủ "Tin bán xe": chỉ hiện xe đang bán, không hiện xe chưa mua xong hay xe đã bán');

section('16. Tài chính: bán trả góp, công nợ, chi phí bán hàng, đảo bút toán, mua chịu');
q($pdo, "UPDATE chinhsach_hieuluc SET gia_tri = '1' WHERE ma = 'MAKER_CHECKER' AND hieuluc_den IS NULL"); // bật lại tách nhiệm vụ cho mục này
$sum = fn(string $sql, array $p = []) => round((float)one($pdo, $sql, $p), 2);
$plus = fn(int $d) => date('Y-m-d', strtotime("+$d days"));
$cl['giamdoc']->post('/cars/save.php', ['bienso' => 'FIN-LOAN.1', 'sokhung' => 'VINFIN001', 'hangxe' => 'Toyota', 'dongxe' => 'Camry', 'namsanxuat' => 2021, 'odo' => 30000, 'giamua_vao' => 300000000, 'giaban_dukien' => 400000000]);
$xl = (int)one($pdo, "SELECT maxe FROM xe WHERE sokhung='VINFIN001'");
$cl['giamdoc']->post('/cars/status.php', ['maxe' => $xl, 'to' => 'READY'], false);

// --- A. Cọc: hình thức nhận cọc tách khỏi hình thức dự kiến ---
$dep($cl['sales'], ['maxe' => $xl, 'giaban_chot' => '400000000', 'tiencoc_ban' => '40000000', 'hinhthucthanhtoan' => 'loan', 'hinhthuc_coc' => 'loan']);
ok((int)one($pdo, "SELECT COUNT(*) FROM phieuban WHERE maxe=$xl") === 0 && str_contains($cl['sales']->body, 'Trả góp'), 'tiền cọc không thể nhận bằng "Trả góp" (lỗi bản cũ)');
$dep($cl['sales'], ['maxe' => $xl, 'giaban_chot' => '400000000', 'tiencoc_ban' => '40000000', 'hinhthucthanhtoan' => 'loan', 'hinhthuc_coc' => 'bank']);
$PL = (int)one($pdo, "SELECT MAX(maphieuban) FROM phieuban WHERE maxe=$xl");
ok(one($pdo, "SELECT hinhthuc_coc FROM phieuban WHERE maphieuban=$PL") === 'bank' && one($pdo, "SELECT hinhthucthanhtoan FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu='COC_BAN'") === 'bank' && one($pdo, "SELECT hinhthucthanhtoan FROM phieuban WHERE maphieuban=$PL") === 'loan', 'cọc ghi nhận "chuyển khoản"; hình thức dự kiến cho phần còn lại vẫn là "trả góp"');

// --- B. Bán trả góp ---
$saleLoan = fn(array $o = []) => $cl['sales']->post('/transactions/save_sale.php', array_merge(['maphieuban' => $PL, 'giaban_chot' => '400000000', 'hinhthucthanhtoan' => 'loan', 'trangthaivay' => 'APPROVED',
  'ngan_hang' => 'Vietcombank', 'tien_vay' => '300000000', 'han_giai_ngan' => $plus(10), 'hinhthuc_thu' => 'bank'], $o));
$still = fn(string $why) => ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$PL") === 'DEPOSITED' && (int)one($pdo, "SELECT COUNT(*) FROM congno WHERE maphieuban=$PL") === 0, $why);
foreach (['PENDING' => 'đang chờ duyệt', 'REJECTED' => 'bị từ chối', '' => 'không có trạng thái vay'] as $tt => $lb) { $saleLoan(['trangthaivay' => $tt]); $still("bán trả góp khi khoản vay $lb bị từ chối"); }
$saleLoan(['ngan_hang' => '']); $still('thiếu tên ngân hàng bị từ chối');
$saleLoan(['tien_vay' => '361000000']); $still('số tiền vay lớn hơn phần còn phải trả sau cọc bị từ chối');
$saleLoan(['tien_vay' => '0']); $still('số tiền vay bằng 0 bị từ chối');
$saleLoan(['han_giai_ngan' => date('Y-m-d', strtotime('-1 day'))]); $still('hạn giải ngân ở quá khứ bị từ chối');
$saleLoan(['han_giai_ngan' => '2026-13-40']); $still('hạn giải ngân không hợp lệ bị từ chối');
$saleLoan();
ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$PL") === 'SOLD' && one($pdo, "SELECT trangthai FROM xe WHERE maxe=$xl") === 'SOLD', 'ngân hàng đã duyệt: bán trả góp thành công');
ok($sum("SELECT sotien FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu='THANH_TOAN_BAN'") == 60000000, 'sổ chỉ THU phần khách tự trả ngay: 400 − 40 cọc − 300 vay = 60 triệu');
ok($sum("SELECT SUM(sotien) FROM giaodichtaichinh WHERE maphieuban=$PL AND loaiphieu='THU'") == 100000000, 'tiền đã thu thực tế mới 100 triệu (cọc 40 + 60); 300 triệu ngân hàng chưa giải ngân KHÔNG bị tính là đã thu');
$cn = q($pdo, "SELECT * FROM congno WHERE maphieuban=$PL AND loai='PHAI_THU'")->fetch();
ok($cn && (float)$cn['sotien_goc'] == 300000000 && $cn['trangthai'] === 'MO' && $cn['ten_doituong'] === 'Vietcombank' && $cn['han_thanhtoan'] === $plus(10), 'tạo công nợ phải thu 300 triệu từ Vietcombank, hạn giải ngân đúng');
ok((int)one($pdo, "SELECT COUNT(*) FROM doitac WHERE tendoitac='Vietcombank' AND loai_doitac='ngan_hang'") === 1 && (int)one($pdo, "SELECT nganhang_hotro FROM phieuban WHERE maphieuban=$PL") > 0, 'ngân hàng được lưu thành đối tác và gắn vào phiếu bán');
$CN = (int)$cn['macongno'];

// --- C. Thu công nợ (ngân hàng giải ngân) ---
$fin = fn(Client $c, string $action, array $o = []) => $c->post('/finance/action.php', array_merge(['action' => $action, 'back' => 'debts'], $o));
$fin($cl['sales'], 'collect', ['macongno' => $CN, 'sotien' => '100000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$CN") == 0, 'nhân viên bán hàng không có quyền ghi nhận ngân hàng giải ngân');
$fin($cl['thumua'], 'collect', ['macongno' => $CN, 'sotien' => '100000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$CN") == 0, 'thu mua không có quyền ghi nhận thu công nợ');
$fin($cl['ketoan'], 'collect', ['macongno' => $CN, 'sotien' => '100000000', 'hinhthuc' => 'bank']);
$g1 = (int)one($pdo, "SELECT MAX(magiaodich) FROM giaodichtaichinh WHERE macongno=$CN AND loai_nghiepvu='THU_CONG_NO'");
ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$CN") == 100000000 && one($pdo, "SELECT trangthai FROM congno WHERE macongno=$CN") === 'TRA_MOT_PHAN' && $g1 > 0, 'kế toán ghi nhận giải ngân đợt 1: 100 triệu, công nợ TRA_MOT_PHAN');
$fin($cl['ketoan'], 'collect', ['macongno' => $CN, 'sotien' => '250000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$CN") == 100000000 && str_contains($cl['ketoan']->body, 'lớn hơn số còn lại'), 'thu vượt số còn lại bị từ chối');
foreach (['0', '-5', 'abc'] as $bad) { $fin($cl['ketoan'], 'collect', ['macongno' => $CN, 'sotien' => $bad, 'hinhthuc' => 'bank']); }
ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$CN") == 100000000, 'số tiền 0, âm hoặc không phải số bị từ chối');
$fin($cl['ketoan'], 'pay', ['macongno' => $CN, 'sotien' => '1000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$CN") == 100000000, 'không "trả" một khoản phải thu (sai loại công nợ)');
$fin($cl['giamdoc'], 'collect', ['macongno' => $CN, 'sotien' => '200000000', 'hinhthuc' => 'cash']);
ok(one($pdo, "SELECT trangthai FROM congno WHERE macongno=$CN") === 'DA_THANH_TOAN' && $sum("SELECT SUM(sotien) FROM giaodichtaichinh WHERE maphieuban=$PL AND loaiphieu='THU'") == 400000000, 'giải ngân đủ: công nợ tất toán, tổng thu của phiếu = đúng giá bán 400 triệu');
$fin($cl['ketoan'], 'collect', ['macongno' => $CN, 'sotien' => '1000000', 'hinhthuc' => 'bank']); ok($sum("SELECT SUM(sotien) FROM giaodichtaichinh WHERE macongno=$CN AND loai_nghiepvu='THU_CONG_NO'") == 300000000, 'công nợ đã tất toán không thu thêm được');

// --- D. Đảo bút toán (sổ chỉ thêm) ---
$rev = fn(Client $c, int $gid, string $why) => $fin($c, 'reverse', ['magiaodich' => $gid, 'note' => $why, 'back' => 'ledger']);
$rev($cl['sales'], $g1, 'Nhập nhầm số tiền đợt 1'); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua=$g1") === 0, 'nhân viên bán hàng không có quyền đảo bút toán');
$rev($cl['ketoan'], $g1, 'ngắn'); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua=$g1") === 0, 'đảo bút toán thiếu lý do (≥10 ký tự) bị từ chối');
$rev($cl['ketoan'], $g1, 'Nhập nhầm số tiền đợt 1, ngân hàng chưa giải ngân');
$r1 = q($pdo, "SELECT * FROM giaodichtaichinh WHERE dao_cua=$g1")->fetch();
ok($r1 && $r1['loaiphieu'] === 'CHI' && $r1['loai_nghiepvu'] === 'DAO_THU_CONG_NO' && (float)$r1['sotien'] == 100000000 && (int)$r1['macongno'] === $CN, 'đảo bút toán: thêm dòng CHI 100 triệu đối ứng, giữ nguyên dòng gốc');
ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$CN") == 200000000 && one($pdo, "SELECT trangthai FROM congno WHERE macongno=$CN") === 'TRA_MOT_PHAN', 'công nợ được khôi phục về còn 100 triệu chưa thu');
$rev($cl['ketoan'], $g1, 'Đảo lần hai thử xem sao'); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua=$g1") === 1, 'một dòng chỉ đảo được một lần');
$rev($cl['ketoan'], (int)$r1['magiaodich'], 'Đảo chính dòng đảo thử xem'); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua=" . (int)$r1['magiaodich']) === 0, 'không đảo được dòng đã là bút toán đảo');
$gc = (int)one($pdo, "SELECT magiaodich FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu='COC_BAN'");
$rev($cl['giamdoc'], $gc, 'Thử đảo tiền cọc trực tiếp'); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua=$gc") === 0 && str_contains($cl['giamdoc']->body, 'Hủy cọc'), 'giao dịch cọc không đảo trực tiếp (phải dùng chức năng Hủy cọc)');
foreach (['UPDATE giaodichtaichinh SET sotien = 1 WHERE magiaodich = ' . $g1, 'DELETE FROM giaodichtaichinh WHERE magiaodich = ' . $g1] as $bad) {
  try { $pdo->exec($bad); ok(false, 'sổ giao dịch chỉ thêm: ' . substr($bad, 0, 12)); } catch (PDOException $e) { ok(true, 'sổ giao dịch chỉ thêm: DB chặn ' . substr($bad, 0, 6)); }
}
$fin($cl['ketoan'], 'collect', ['macongno' => $CN, 'sotien' => '100000000', 'hinhthuc' => 'bank']); // thu lại đúng số
ok(one($pdo, "SELECT trangthai FROM congno WHERE macongno=$CN") === 'DA_THANH_TOAN', 'thu lại sau khi đảo: công nợ tất toán');

// --- E. Chi phí bán hàng (có xác nhận) ---
$exp = fn(Client $c, array $o = []) => $fin($c, 'add_expense', array_merge(['maphieuban' => $PL, 'loai' => 'HOA_HONG', 'sotien' => '8000000', 'note' => 'Hoa hồng môi giới', 'back' => 'expenses'], $o));
$nExp = fn() => (int)one($pdo, 'SELECT COUNT(*) FROM chiphi_ban');
$b0 = $nExp();
$exp($cl['thumua']); ok($nExp() === $b0, 'thu mua không có quyền ghi chi phí bán hàng');
$exp($cl['sales'], ['loai' => 'RUBBISH']); $exp($cl['sales'], ['sotien' => '0']); $exp($cl['sales'], ['sotien' => '900000000']); $exp($cl['sales'], ['maphieuban' => $p1]);
ok($nExp() === $b0, 'chi phí sai loại / số tiền 0 / vượt giá bán / gắn phiếu đã hủy đều bị từ chối');
$exp($cl['sales']); $E1 = (int)one($pdo, 'SELECT MAX(machiphi) FROM chiphi_ban');
ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E1") === 'CHO_XAC_NHAN' && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE machiphiban=$E1") === 0, 'chi phí mới ở trạng thái chờ xác nhận và CHƯA ghi sổ');
$fin($cl['sales'], 'confirm_expense', ['id' => $E1, 'hinhthuc' => 'bank', 'back' => 'expenses']); ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E1") === 'CHO_XAC_NHAN', 'nhân viên bán hàng không có quyền xác nhận chi phí');
$fin($cl['ketoan'], 'confirm_expense', ['id' => $E1, 'hinhthuc' => 'bank', 'back' => 'expenses']);
ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E1") === 'DA_XAC_NHAN' && $sum("SELECT sotien FROM giaodichtaichinh WHERE machiphiban=$E1 AND loai_nghiepvu='CHI_PHI_BAN' AND loaiphieu='CHI'") == 8000000, 'kế toán xác nhận: ghi sổ CHI 8 triệu');
$fin($cl['ketoan'], 'confirm_expense', ['id' => $E1, 'hinhthuc' => 'bank', 'back' => 'expenses']); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE machiphiban=$E1") === 1, 'không xác nhận hai lần (không chi tiền hai lần)');
$exp($cl['ketoan'], ['loai' => 'QUANG_CAO', 'sotien' => '2000000', 'note' => 'Quảng cáo']); $E2 = (int)one($pdo, 'SELECT MAX(machiphi) FROM chiphi_ban');
$fin($cl['ketoan'], 'confirm_expense', ['id' => $E2, 'hinhthuc' => 'bank', 'back' => 'expenses']); ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E2") === 'CHO_XAC_NHAN' && str_contains($cl['ketoan']->body, 'tự xác nhận'), 'người lập không được tự xác nhận chi phí của mình');
$fin($cl['giamdoc'], 'confirm_expense', ['id' => $E2, 'hinhthuc' => 'cash', 'back' => 'expenses']); ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E2") === 'DA_XAC_NHAN', 'người khác (giám đốc) xác nhận được');
$exp($cl['sales'], ['loai' => 'GIAO_XE', 'sotien' => '1500000', 'note' => 'Giao xe']); $E3 = (int)one($pdo, 'SELECT MAX(machiphi) FROM chiphi_ban');
$fin($cl['ketoan'], 'reject_expense', ['id' => $E3, 'note' => '', 'back' => 'expenses']); ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E3") === 'CHO_XAC_NHAN', 'từ chối chi phí phải có lý do');
$fin($cl['ketoan'], 'reject_expense', ['id' => $E3, 'note' => 'Không có chứng từ', 'back' => 'expenses']); ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E3") === 'TU_CHOI' && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE machiphiban=$E3") === 0, 'từ chối chi phí: không ghi sổ');
$ge2 = (int)one($pdo, "SELECT magiaodich FROM giaodichtaichinh WHERE machiphiban=$E2 AND dao_cua IS NULL");
$rev($cl['ketoan'], $ge2, 'Quảng cáo đã hoàn tiền lại'); 
ok(one($pdo, "SELECT trangthai FROM chiphi_ban WHERE machiphi=$E2") === 'DA_DAO' && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua=$ge2 AND loai_nghiepvu='DAO_CHI_PHI_BAN' AND loaiphieu='THU' AND sotien=2000000") === 1, 'đảo chi phí đã xác nhận: chi phí DA_DAO, sổ thêm dòng THU đối ứng 2 triệu');
$exp($cl['sales']); ok($nExp() === $b0 + 4 || $nExp() === $b0 + 3 + 1, 'có thể ghi thêm chi phí khác cho cùng phiếu');

// --- F. Mua chịu: công nợ phải trả người bán ---
ok((int)one($pdo, "SELECT COUNT(*) FROM congno WHERE maphieunhap=$A") === 0, 'mua trả đủ (mặc định) không tạo công nợ');
$P = $mk($cl['thumua'], 'VINFIN002', '29A-FIN.02', ['gia_dexuat_mua' => '300000000', 'gia_ban_kyvong' => '380000000', 'chiphi_sau_mua' => '15000000', 'chiphi_ban' => '5000000', 'chiphi_von_thue' => '0', 'loinhuan_muctieu' => '20000000']);
$act($cl['giamdoc'], $P, 'approve'); ok($pst($P) === 'DA_DUYET', 'đề xuất mua chịu được duyệt (giá tối đa 340 triệu)');
$comp = fn(array $o = []) => $act($cl['thumua'], $P, 'complete', array_merge(['giamua_thucte' => '300000000', 'hinhthuc' => 'bank', 'ngaymua' => $today], $o));
$comp(['thanhtoan_ngay' => '100000000']); ok($pst($P) === 'DA_DUYET' && str_contains($cl['thumua']->body, 'hạn thanh toán'), 'còn nợ chủ xe mà không nhập hạn thanh toán bị từ chối');
$comp(['thanhtoan_ngay' => '100000000', 'han_tra' => date('Y-m-d', strtotime('-1 day'))]); ok($pst($P) === 'DA_DUYET', 'hạn trả nợ ở quá khứ bị từ chối');
$comp(['thanhtoan_ngay' => '400000000', 'han_tra' => $plus(20)]); ok($pst($P) === 'DA_DUYET', 'trả ngay nhiều hơn giá mua bị từ chối');
$comp(['thanhtoan_ngay' => '-1', 'han_tra' => $plus(20)]); ok($pst($P) === 'DA_DUYET', 'số tiền trả ngay âm bị từ chối');
$comp(['thanhtoan_ngay' => '100000000', 'han_tra' => $plus(20)]);
$pn = q($pdo, "SELECT * FROM congno WHERE maphieunhap=$P AND loai='PHAI_TRA'")->fetch();
ok($pst($P) === 'HOAN_TAT' && $pn && (float)$pn['sotien_goc'] == 200000000 && $pn['ten_doituong'] === 'Chủ xe VINFIN002' && $pn['han_thanhtoan'] === $plus(20), 'mua chịu: hoàn tất, công nợ phải trả chủ xe 200 triệu đúng hạn');
ok($sum("SELECT SUM(sotien) FROM giaodichtaichinh WHERE maphieunhap=$P AND loaiphieu='CHI'") == 100000000 && $sum("SELECT giavon FROM xe WHERE sokhung='VINFIN002'") == 300000000 && $xst('VINFIN002') === 'NEW', 'sổ chỉ chi 100 triệu đã trả; giá vốn xe ghi đủ 300 triệu; xe vào kho');
$PN = (int)$pn['macongno'];
$fin($cl['thumua'], 'pay', ['macongno' => $PN, 'sotien' => '50000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$PN") == 0, 'thu mua không có quyền trả công nợ');
$fin($cl['ketoan'], 'pay', ['macongno' => $PN, 'sotien' => '50000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$PN") == 50000000 && one($pdo, "SELECT trangthai FROM congno WHERE macongno=$PN") === 'TRA_MOT_PHAN', 'kế toán trả đợt 1 50 triệu');
$cl['ketoan']->get('/finance/debts.php'); ok(str_contains($cl['ketoan']->body, 'Chủ xe VINFIN002') && !str_contains($cl['ketoan']->body, 'Vietcombank') && str_contains($cl['ketoan']->body, '150 triệu'), 'trang công nợ hiện khoản còn nợ chủ xe (còn 150 triệu), ẩn khoản ngân hàng đã tất toán');
$fin($cl['ketoan'], 'pay', ['macongno' => $PN, 'sotien' => '200000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$PN") == 50000000, 'trả vượt số còn nợ bị từ chối');
$fin($cl['ketoan'], 'collect', ['macongno' => $PN, 'sotien' => '1000000', 'hinhthuc' => 'bank']); ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$PN") == 50000000, 'không "thu" một khoản phải trả (sai loại công nợ)');
$fin($cl['giamdoc'], 'pay', ['macongno' => $PN, 'sotien' => '150000000', 'hinhthuc' => 'bank']);
ok(one($pdo, "SELECT trangthai FROM congno WHERE macongno=$PN") === 'DA_THANH_TOAN' && $sum("SELECT SUM(sotien) FROM giaodichtaichinh WHERE maphieunhap=$P AND loaiphieu='CHI'") == 300000000, 'trả đủ: tất toán; tổng chi của đề xuất = đúng giá mua 300 triệu');
$gp = (int)one($pdo, "SELECT MIN(magiaodich) FROM giaodichtaichinh WHERE macongno=$PN AND loai_nghiepvu='TRA_CONG_NO_MUA'");
$rev($cl['ketoan'], $gp, 'Trả nhầm tài khoản, đã được hoàn lại');
ok($sum("SELECT da_thanh_toan FROM congno WHERE macongno=$PN") == 150000000 && (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE dao_cua=$gp AND loai_nghiepvu='DAO_TRA_CONG_NO' AND loaiphieu='THU'") === 1, 'đảo khoản trả nhầm: còn nợ lại 50 triệu, sổ thêm dòng THU đối ứng');

// --- G. Đồng thời: hai kế toán cùng trả đúng 50 triệu còn nợ ---
$before = (int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE macongno=$PN AND loai_nghiepvu='TRA_CONG_NO_MUA'");
$tk = [$cl['ketoan']->token(), $cl['giamdoc']->token()]; $who = [$cl['ketoan'], $cl['giamdoc']];
$mh = curl_multi_init();
foreach ($who as $i => $c) {
  $h = curl_init("$BASE/finance/action.php");
  curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar,
    CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $tk[$i], 'action' => 'pay', 'macongno' => $PN, 'sotien' => '50000000', 'hinhthuc' => 'bank', 'back' => 'debts'])]);
  curl_multi_add_handle($mh, $h);
}
do { curl_multi_exec($mh, $run); curl_multi_select($mh); } while ($run > 0);
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE macongno=$PN AND loai_nghiepvu='TRA_CONG_NO_MUA'") === $before + 1 && $sum("SELECT da_thanh_toan FROM congno WHERE macongno=$PN") == 200000000, 'hai người cùng trả 50 triệu: chỉ một khoản được ghi, không trả quá số nợ');
$bad = q($pdo, "SELECT c.macongno FROM congno c WHERE ROUND(c.da_thanh_toan - (SELECT COALESCE(SUM(CASE WHEN g.dao_cua IS NULL THEN g.sotien ELSE -g.sotien END),0) FROM giaodichtaichinh g WHERE g.macongno = c.macongno), 2) <> 0")->fetchAll();
ok(!$bad, 'đối soát: số đã thanh toán của MỌI khoản công nợ khớp đúng tổng các dòng sổ (trừ dòng đảo)');

// --- H. Báo cáo, trang và phân quyền ---
$mon = date('Y-m');
$expected = $sum("SELECT SUM(p.giaban_chot - COALESCE(p.giavon_chot, 0)) FROM phieuban p WHERE p.trangthai_giaodich='SOLD' AND DATE_FORMAT(p.ngayban,'%Y-%m')='$mon'") - $sum("SELECT COALESCE(SUM(c.sotien),0) FROM chiphi_ban c JOIN phieuban p USING(maphieuban) WHERE c.trangthai='DA_XAC_NHAN' AND p.trangthai_giaodich='SOLD' AND DATE_FORMAT(p.ngayban,'%Y-%m')='$mon'");
$cl['giamdoc']->get("/reports/index.php?month=$mon");
ok(str_contains($cl['giamdoc']->body, money($expected)) && str_contains($cl['giamdoc']->body, 'Chi phí bán hàng'), 'báo cáo: lãi/lỗ đã trừ chi phí bán hàng đã xác nhận (' . money($expected) . ')', 'kỳ vọng ' . money($expected));
ok(str_contains($cl['giamdoc']->body, 'phải thu 0') && str_contains($cl['giamdoc']->body, 'phải trả 0'), 'báo cáo hiển thị công nợ hiện tại (đều đã tất toán: phải thu 0, phải trả 0)');
$ep = ['/finance/debts.php' => ['giamdoc' => 1, 'quanly' => 1, 'ketoan' => 1, 'admin' => 1, 'sales' => 0, 'thumua' => 0, 'kithuat' => 0, 'staff' => 0],
       '/finance/expenses.php' => ['giamdoc' => 1, 'quanly' => 1, 'ketoan' => 1, 'admin' => 1, 'sales' => 1, 'thumua' => 0, 'kithuat' => 0, 'staff' => 0],
       '/finance/ledger.php' => ['giamdoc' => 1, 'quanly' => 1, 'ketoan' => 1, 'admin' => 1, 'sales' => 0, 'thumua' => 0, 'kithuat' => 0, 'staff' => 0]];
foreach ($ep as $page => $roles) { $bad = []; foreach ($roles as $r => $want) { $cl[$r]->get($page, false); if (($cl[$r]->code === 200) !== (bool)$want) $bad[] = "$r=" . $cl[$r]->code; } ok(!$bad, "quyền truy cập $page đúng bảng", implode(',', $bad)); }
$cl['ketoan']->get('/finance/ledger.php?month=' . $mon); ok($cl['ketoan']->code === 200 && str_contains($cl['ketoan']->body, 'Đảo') && str_contains($cl['ketoan']->body, 'đã đảo'), 'sổ giao dịch hiển thị nút đảo và đánh dấu dòng đã đảo');
$cl['ketoan']->get('/finance/ledger.php?month=khong-hop-le&loai=XYZ'); ok($cl['ketoan']->code === 200, 'tham số tháng/loại không hợp lệ không gây lỗi');
$cl['ketoan']->get('/finance/debts.php'); ok(!str_contains($cl['ketoan']->body, 'Vietcombank') && !str_contains($cl['ketoan']->body, 'Chủ xe VINFIN002'), 'khi mọi khoản đã tất toán, trang công nợ không còn liệt kê khoản nào');
$cl['ketoan']->get('/finance/debts.php?all=1'); ok(str_contains($cl['ketoan']->body, 'Vietcombank') && str_contains($cl['ketoan']->body, 'Chủ xe VINFIN002'), 'tuỳ chọn hiện cả các khoản đã tất toán');
foreach (['TAO_CONG_NO', 'THU_CONG_NO', 'TRA_CONG_NO', 'DAO_BUT_TOAN', 'TAO_CHI_PHI_BAN', 'XAC_NHAN_CHI_PHI_BAN', 'TU_CHOI_CHI_PHI_BAN'] as $a) ok((int)one($pdo, 'SELECT COUNT(*) FROM nhatky_hethong WHERE hanhdong=?', [$a]) > 0, "có nhật ký $a");
$cl['sales']->get('/purchases/index.php', false); ok($cl['sales']->code === 302, 'nhân viên bán hàng không vào được trang thu mua');
$cl['staff']->post('/purchases/save.php', $carPost('VINSTAFF1', '29A-ST.01'), false); ok((int)one($pdo, "SELECT COUNT(*) FROM xe WHERE sokhung='VINSTAFF1'") === 0, 'staff không tạo được đề xuất mua');


// =====================================================================
section('17. Đợt 4: tồn kho & tuổi tồn, giá/giá sàn, giấy tờ, spa duyệt/nghiệm thu, đảo đơn bán');
$pdo->exec("DELETE FROM chinhsach_hieuluc WHERE ma IN ('MAKER_CHECKER','GIAY_TO_BAT_BUOC','NGUONG_TON_LAU')");
$pdo->exec("INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu) VALUES ('MAKER_CHECKER','1',0,'2020-01-01',''),('GIAY_TO_BAT_BUOC','CA_VET,DANG_KIEM',0,'2020-01-01',''),('NGUONG_TON_LAU','60',0,'2020-01-01','')");
$mkCar = function (string $vin, string $bs, array $o = []) use ($cl, $pdo) {
  $cl['giamdoc']->post('/cars/save.php', array_merge(['bienso' => $bs, 'sokhung' => $vin, 'hangxe' => 'Toyota', 'dongxe' => 'Camry', 'namsanxuat' => 2021, 'odo' => 1000, 'giamua_vao' => 300000000, 'giaban_dukien' => 400000000], $o));
  return (int)one($pdo, 'SELECT maxe FROM xe WHERE sokhung=?', [$vin]);
};
$carSt = fn(int $id) => one($pdo, "SELECT trangthai FROM xe WHERE maxe=$id");
$doc = fn(string $who, int $id, string $act, string $loai, array $o = []) => $cl[$who]->post('/cars/doc_action.php', array_merge(['maxe' => $id, 'action' => $act, 'loai' => $loai], $o));
$docSt = fn(int $id, string $loai) => one($pdo, 'SELECT trangthai_xacminh FROM giayto_xe WHERE maxe=? AND loai=?', [$id, $loai]);
$price = fn(string $who, int $id, string $loai, string $v, string $why = 'Điều chỉnh theo thị trường') => $cl[$who]->post('/cars/price.php', ['maxe' => $id, 'loai_gia' => $loai, 'gia_moi' => $v, 'lydo' => $why]);

// --- A. Tồn kho & tuổi tồn (FR-13) ---
$a = $mkCar('VIND4A001', '30D-4A.001', ['ngaynhap' => date('Y-m-d', strtotime('-100 days'))]);
ok($a > 0 && (int)one($pdo, "SELECT DATEDIFF(CURDATE(), ngaynhap) FROM xe WHERE maxe=$a") === 100, 'nhập xe tồn A với ngày nhập cách đây 100 ngày');
$sumStock = (float)one($pdo, "SELECT SUM(giavon) FROM xe WHERE trangthai IN ('NEW','SPA','READY','DEPOSITED')");
$cl['giamdoc']->get('/inventory/index.php');
ok($cl['giamdoc']->code === 200 && str_contains($cl['giamdoc']->body, '30D-4A.001') && str_contains($cl['giamdoc']->body, money($sumStock)), 'tồn kho: có xe A và TỔNG giá vốn khớp SUM(giavon) = ' . money($sumStock));
ok(str_contains($cl['giamdoc']->body, '100 ngày'), 'tồn kho: hiển thị đúng tuổi tồn 100 ngày');
$cl['giamdoc']->get('/inventory/index.php?tonlau=1');
ok(str_contains($cl['giamdoc']->body, '30D-4A.001'), 'lọc "chỉ xe tồn lâu" (> 60 ngày) có xe A');
$cl['sales']->get('/inventory/index.php');
ok($cl['sales']->code === 200 && !str_contains($cl['sales']->body, 'Giá trị tồn (giá vốn)') && !str_contains($cl['sales']->body, money($sumStock)), 'sales xem được tồn kho nhưng KHÔNG thấy giá vốn / giá trị tồn');
$cl['giamdoc']->get('/inventory/index.php?export=csv');
ok(str_starts_with($cl['giamdoc']->body, "\xEF\xBB\xBF") && str_contains($cl['giamdoc']->body, '30D-4A.001') && str_contains($cl['giamdoc']->body, 'Giá vốn'), 'xuất CSV tồn kho (UTF-8 có BOM, có cột giá vốn cho người có quyền)');
ok((int)one($pdo, "SELECT COUNT(*) FROM nhatky_hethong WHERE hanhdong='XUAT_TON_KHO'") >= 1, 'xuất dữ liệu được ghi nhật ký');
$cl['sales']->get('/inventory/index.php?export=csv', false);
ok($cl['sales']->code !== 200 || !str_contains($cl['sales']->body, 'Biển số,'), 'sales KHÔNG xuất được CSV (thiếu quyền bc.xuat)');
foreach (['/inventory/index.php' => ['giamdoc' => 1, 'quanly' => 1, 'sales' => 1, 'thumua' => 1, 'kithuat' => 1, 'ketoan' => 0, 'staff' => 0]] as $page => $rolesX) { $bad = []; foreach ($rolesX as $r => $want) { $cl[$r]->get($page, false); if (($cl[$r]->code === 200) !== (bool)$want) $bad[] = "$r=" . $cl[$r]->code; } ok(!$bad, "quyền truy cập $page đúng bảng", implode(',', $bad)); }

// --- B. Giá niêm yết / giá sàn / lịch sử giá (FR-14) ---
$price('quanly', $a, 'SAN', '380000000');
ok((float)one($pdo, "SELECT giasan FROM xe WHERE maxe=$a") == 380000000 && (int)one($pdo, "SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe=$a AND loai_gia='SAN' AND gia_moi=380000000 AND nguoi_dexuat IS NOT NULL") === 1, 'đặt giá sàn 380tr + ghi lịch sử (người đổi, lý do)');
$price('giamdoc', $a, 'SAN', '500000000');
ok((float)one($pdo, "SELECT giasan FROM xe WHERE maxe=$a") == 380000000, 'giá sàn cao hơn giá niêm yết bị từ chối');
$price('giamdoc', $a, 'NIEM_YET', '370000000');
ok((float)one($pdo, "SELECT giaban_dukien FROM xe WHERE maxe=$a") == 400000000, 'giá niêm yết thấp hơn giá sàn bị từ chối');
$price('giamdoc', $a, 'NIEM_YET', '410000000', 'ab');
ok((float)one($pdo, "SELECT giaban_dukien FROM xe WHERE maxe=$a") == 400000000, 'đổi giá thiếu lý do bị từ chối');
$cl['sales']->post('/cars/price.php', ['maxe' => $a, 'loai_gia' => 'NIEM_YET', 'gia_moi' => '390000000', 'lydo' => 'Sales tự đổi giá'], false);
ok((float)one($pdo, "SELECT giaban_dukien FROM xe WHERE maxe=$a") == 400000000, 'sales không có quyền đổi giá');
$price('giamdoc', $a, 'NIEM_YET', '420000000');
ok((float)one($pdo, "SELECT giaban_dukien FROM xe WHERE maxe=$a") == 420000000 && (int)one($pdo, "SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe=$a AND loai_gia='NIEM_YET' AND gia_cu=400000000 AND gia_moi=420000000") === 1, 'đổi giá niêm yết 400tr → 420tr: có dòng lịch sử giá cũ/mới');
$cl['sales']->get("/cars/view.php?id=$a");
ok(!str_contains($cl['sales']->body, 'Giá sàn'), 'sales không thấy giá sàn trên hồ sơ xe');
$cl['giamdoc']->get("/cars/view.php?id=$a");
ok(str_contains($cl['giamdoc']->body, 'Lịch sử giá') && str_contains($cl['giamdoc']->body, 'Giá sàn'), 'giám đốc thấy giá sàn và lịch sử giá');

// --- C. Giấy tờ xe (FR-26): thiếu giấy tờ bắt buộc thì không lên bán ---
$cl['thumua']->post('/cars/status.php', ['maxe' => $a, 'to' => 'READY']);
ok($carSt($a) === 'NEW' && str_contains($cl['thumua']->body, 'giấy tờ'), 'thiếu giấy tờ bắt buộc: KHÔNG đưa xe lên bán (có thông báo lý do)');
$doc('sales', $a, 'save', 'CA_VET', ['so_tham_chieu' => 'AB123456789']);
ok((int)one($pdo, "SELECT COUNT(*) FROM giayto_xe WHERE maxe=$a") === 0, 'sales không có quyền nhập giấy tờ');
$cl['sales']->get("/cars/documents.php?id=$a"); ok($cl['sales']->code === 200, 'sales xem được hồ sơ giấy tờ');
$doc('thumua', $a, 'save', 'CA_VET', ['so_tham_chieu' => 'AB123456789', 'ngaycap' => '2022-01-01', 'ngayhethan' => date('Y-m-d', strtotime('+1 year'))]);
$sv = (string)one($pdo, "SELECT so_tham_chieu FROM giayto_xe WHERE maxe=$a AND loai='CA_VET'");
ok($sv !== '' && !str_contains($sv, 'AB1234') && str_ends_with($sv, '6789'), 'số giấy tờ được CHE BỚT khi lưu (' . $sv . '), không lưu số đầy đủ');
ok($docSt($a, 'CA_VET') === 'CHUA_KIEM_TRA', 'giấy tờ mới nhập ở trạng thái chưa xác minh');
$doc('thumua', $a, 'verify', 'CA_VET'); ok($docSt($a, 'CA_VET') === 'CHUA_KIEM_TRA', 'người nhập không có quyền xác minh');
$doc('quanly', $a, 'verify', 'CA_VET'); ok($docSt($a, 'CA_VET') === 'DA_KIEM_TRA', 'quản lý xác minh giấy tờ đạt');
$doc('kithuat', $a, 'save', 'CA_VET', ['so_tham_chieu' => '', 'ngaycap' => '2022-01-01', 'ngayhethan' => date('Y-m-d', strtotime('+2 year'))]);
ok($docSt($a, 'CA_VET') === 'CHUA_KIEM_TRA', 'sửa nội dung giấy tờ đã xác minh → phải xác minh lại');
$doc('kithuat', $a, 'save', 'DANG_KIEM', ['ngaycap' => date('Y-m-d'), 'ngayhethan' => date('Y-m-d', strtotime('+6 month'))]);
$doc('kithuat', $a, 'verify', 'DANG_KIEM'); ok($docSt($a, 'DANG_KIEM') === 'CHUA_KIEM_TRA', 'tách nhiệm vụ: người nhập không tự xác minh giấy tờ của mình');
$doc('giamdoc', $a, 'verify', 'DANG_KIEM'); $doc('quanly', $a, 'verify', 'CA_VET');
ok($docSt($a, 'DANG_KIEM') === 'DA_KIEM_TRA' && $docSt($a, 'CA_VET') === 'DA_KIEM_TRA', 'đủ 2 giấy tờ bắt buộc đã xác minh');
$cl['thumua']->post('/cars/status.php', ['maxe' => $a, 'to' => 'READY']);
ok($carSt($a) === 'READY', 'đủ giấy tờ bắt buộc → đưa xe lên bán được');
$b = $mkCar('VIND4B001', '30D-4B.001');
$nvAny = (int)one($pdo, 'SELECT MIN(manhanvien) FROM nhanvien');
$ins = $pdo->prepare("INSERT INTO giayto_xe (maxe, loai, so_tham_chieu, ngayhethan, trangthai_xacminh, nguoitao) VALUES (?,?,?,?,?,?)");
$ins->execute([$b, 'CA_VET', '****1111', null, 'DA_KIEM_TRA', $nvAny]); $ins->execute([$b, 'DANG_KIEM', '****2222', date('Y-m-d', strtotime('-1 day')), 'DA_KIEM_TRA', $nvAny]);
$cl['thumua']->post('/cars/status.php', ['maxe' => $b, 'to' => 'READY']);
ok($carSt($b) === 'NEW' && str_contains($cl['thumua']->body, 'hết hạn'), 'giấy tờ đã hết hạn: không đưa lên bán được');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'GIAY_TO_BAT_BUOC', 'docs' => ['XYZ'], 'hieuluc_tu' => $today]);
ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='GIAY_TO_BAT_BUOC'") === 1, 'chính sách giấy tờ: mã không hợp lệ bị từ chối');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'GIAY_TO_BAT_BUOC', 'hieuluc_tu' => $today]);
$cl['thumua']->post('/cars/status.php', ['maxe' => $b, 'to' => 'READY']);
ok($carSt($b) === 'READY', 'đặt chính sách "không bắt buộc giấy tờ" → xe B lên bán được');
$pdo->exec("DELETE FROM chinhsach_hieuluc WHERE ma='GIAY_TO_BAT_BUOC'");
$pdo->exec("INSERT INTO chinhsach_hieuluc (ma, gia_tri, la_tam, hieuluc_tu, ghichu) VALUES ('GIAY_TO_BAT_BUOC','CA_VET,DANG_KIEM',0,'2020-01-01','')");

// --- D. Giá sàn khi đặt cọc / bán ---
$dpA = fn(string $who, array $o = []) => $cl[$who]->post('/transactions/save_deposit.php', array_merge(['makhachhang' => $kh, 'maxe' => $a, 'giaban_chot' => '400000000', 'tiencoc_ban' => '40000000', 'hinhthucthanhtoan' => 'cash'], $o));
$dpA('sales', ['giaban_chot' => '370000000', 'tiencoc_ban' => '37000000']);
ok((int)one($pdo, "SELECT COUNT(*) FROM phieuban WHERE maxe=$a") === 0 && str_contains($cl['sales']->body, 'giá sàn'), 'sales KHÔNG cọc dưới giá sàn (có thông báo)');
$dpA('quanly', ['giaban_chot' => '370000000', 'tiencoc_ban' => '37000000']); $pq = (int)one($pdo, "SELECT MAX(maphieuban) FROM phieuban WHERE maxe=$a");
ok($pq > 0 && $carSt($a) === 'DEPOSITED', 'quản lý ĐƯỢC cọc dưới giá sàn');
$cl['quanly']->post('/transactions/cancel_deposit.php', ['maphieuban' => $pq, 'xuly_coc' => 'REFUND', 'lydohuy' => 'Khách đổi ý, hoàn cọc']);
ok($carSt($a) === 'READY', 'hủy cọc xong xe về Sẵn sàng bán (giấy tờ đã đạt)');
$dpA('sales'); $pA = (int)one($pdo, "SELECT MAX(maphieuban) FROM phieuban WHERE maxe=$a AND trangthai_giaodich='DEPOSITED'");
ok($pA > 0 && $carSt($a) === 'DEPOSITED', 'sales cọc đúng giá 400tr (≥ giá sàn)');
$cl['sales']->post('/transactions/save_sale.php', ['maphieuban' => $pA, 'giaban_chot' => '370000000', 'hinhthucthanhtoan' => 'cash']);
ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$pA") === 'DEPOSITED', 'sales KHÔNG chốt bán dưới giá sàn');
$cl['sales']->post('/transactions/save_sale.php', ['maphieuban' => $pA, 'giaban_chot' => '400000000', 'hinhthucthanhtoan' => 'cash']);
ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$pA") === 'SOLD' && $carSt($a) === 'SOLD', 'chốt bán 400tr thành công');
$doc('thumua', $a, 'delete', 'CA_VET'); ok($docSt($a, 'CA_VET') === 'DA_KIEM_TRA', 'xe đã bán: hồ sơ giấy tờ bị khóa');

// --- E. Đảo đơn bán (UC-07) ---
$gvChot = (float)one($pdo, "SELECT giavon_chot FROM phieuban WHERE maphieuban=$pA");
$rq = fn(string $who, int $p, string $why) => $cl[$who]->post('/transactions/reversal_action.php', ['action' => 'request', 'maphieuban' => $p, 'lydo' => $why]);
$dec = fn(string $who, int $d, string $act, string $note = '') => $cl[$who]->post('/transactions/reversal_action.php', ['action' => $act, 'madao' => $d, 'ghichu_duyet' => $note]);
$cl['sales']->post('/transactions/reversal_action.php', ['action' => 'request', 'maphieuban' => $pA, 'lydo' => 'Khách trả xe do lỗi hộp số'], false);
ok((int)one($pdo, 'SELECT COUNT(*) FROM dao_don_ban') === 0, 'sales không có quyền đề xuất đảo đơn');
$rq('quanly', $pA, 'ngắn'); ok((int)one($pdo, 'SELECT COUNT(*) FROM dao_don_ban') === 0, 'đề xuất đảo thiếu lý do bị từ chối');
$rq('quanly', $pA, 'Khách trả xe do lỗi hộp số'); $dA = (int)one($pdo, 'SELECT MAX(madao) FROM dao_don_ban');
ok($dA > 0 && one($pdo, "SELECT trangthai FROM dao_don_ban WHERE madao=$dA") === 'CHO_DUYET', 'quản lý đề xuất đảo đơn → chờ duyệt');
$rq('giamdoc', $pA, 'Đề xuất trùng lặp lần hai'); ok((int)one($pdo, "SELECT COUNT(*) FROM dao_don_ban WHERE maphieuban=$pA AND trangthai='CHO_DUYET'") === 1, 'mỗi đơn chỉ có một yêu cầu đảo đang chờ');
$dec('quanly', $dA, 'approve'); ok(one($pdo, "SELECT trangthai FROM dao_don_ban WHERE madao=$dA") === 'CHO_DUYET' && one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$pA") === 'SOLD', 'quản lý KHÔNG duyệt được đảo đơn (chỉ chủ showroom)');
$cl['sales']->get("/transactions/invoice_sale.php?id=$pA"); ok(!str_contains($cl['sales']->body, 'KHÔNG CÒN HIỆU LỰC'), 'đơn chưa đảo: hóa đơn bình thường');
$dec('giamdoc', $dA, 'approve', 'Đồng ý hoàn tiền cho khách');
ok(one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$pA") === 'DAO' && $carSt($a) === 'NEW', 'duyệt đảo: đơn → DAO, xe về "Mới nhập"');
ok((float)one($pdo, "SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban=$pA AND loai_nghiepvu='HOAN_TIEN_BAN' AND loaiphieu='CHI'") == 400000000, 'ghi CHI hoàn tiền đúng số đã thu ròng (400tr)');
ok(abs((float)one($pdo, "SELECT SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END) FROM giaodichtaichinh WHERE maphieuban=$pA")) < 0.01, 'đối soát: tổng thu − tổng chi của đơn đã đảo = 0');
ok((float)one($pdo, "SELECT giavon_chot FROM phieuban WHERE maphieuban=$pA") == $gvChot, 'giá vốn chốt của đơn gốc được GIỮ NGUYÊN sau khi đảo');
ok($docSt($a, 'CA_VET') === 'CHUA_KIEM_TRA' && $docSt($a, 'DANG_KIEM') === 'CHUA_KIEM_TRA', 'xe trả về phải xác minh lại giấy tờ');
ok((float)one($pdo, "SELECT sotien_hoan FROM dao_don_ban WHERE madao=$dA") == 400000000 && one($pdo, "SELECT trangthai FROM dao_don_ban WHERE madao=$dA") === 'DA_DUYET', 'yêu cầu đảo ghi nhận số hoàn và đã duyệt');
$dec('giamdoc', $dA, 'approve'); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban=$pA AND loai_nghiepvu='HOAN_TIEN_BAN'") === 1, 'duyệt lần hai không hoàn tiền thêm lần nữa');
$cl['sales']->get("/transactions/invoice_sale.php?id=$pA"); ok(str_contains($cl['sales']->body, 'KHÔNG CÒN HIỆU LỰC'), 'hóa đơn của đơn đã đảo hiện cảnh báo hết hiệu lực');
$cl['thumua']->post('/cars/status.php', ['maxe' => $a, 'to' => 'READY']); ok($carSt($a) === 'NEW', 'xe sau đảo chưa lên bán lại được khi chưa xác minh lại giấy tờ');
$doc('giamdoc', $a, 'verify', 'DANG_KIEM'); $doc('quanly', $a, 'verify', 'CA_VET');
$cl['thumua']->post('/cars/status.php', ['maxe' => $a, 'to' => 'READY']); ok($carSt($a) === 'READY', 'xác minh lại giấy tờ xong → lên bán lại được');
$dpA('sales'); ok((int)one($pdo, "SELECT COUNT(*) FROM phieuban WHERE maxe=$a AND trangthai_giaodich='DEPOSITED'") === 1 && $carSt($a) === 'DEPOSITED', 'đơn đã đảo không còn khóa xe: bán/cọc lại được');
$rq('quanly', $p3, 'Khách phản hồi xe không đúng mô tả'); $d3 = (int)one($pdo, 'SELECT MAX(madao) FROM dao_don_ban');
$dec('giamdoc', $d3, 'reject', 'abc'); ok(one($pdo, "SELECT trangthai FROM dao_don_ban WHERE madao=$d3") === 'CHO_DUYET', 'từ chối thiếu lý do bị từ chối');
$dec('giamdoc', $d3, 'reject', 'Không đủ cơ sở để đảo đơn');
ok(one($pdo, "SELECT trangthai FROM dao_don_ban WHERE madao=$d3") === 'TU_CHOI' && one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$p3") === 'SOLD', 'từ chối đảo: đơn giữ nguyên "Đã bán"');
$rq('giamdoc', $p3, 'Giám đốc tự đề xuất để thử tách nhiệm vụ'); $d4 = (int)one($pdo, 'SELECT MAX(madao) FROM dao_don_ban');
$dec('giamdoc', $d4, 'approve'); ok(one($pdo, "SELECT trangthai FROM dao_don_ban WHERE madao=$d4") === 'CHO_DUYET' && one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$p3") === 'SOLD', 'tách nhiệm vụ: người đề xuất không tự duyệt đảo đơn');
foreach (['/transactions/reversals.php' => ['giamdoc' => 1, 'quanly' => 1, 'ketoan' => 1, 'admin' => 1, 'sales' => 0, 'thumua' => 0, 'kithuat' => 0, 'staff' => 0]] as $page => $rolesX) { $bad = []; foreach ($rolesX as $r => $want) { $cl[$r]->get($page, false); if (($cl[$r]->code === 200) !== (bool)$want) $bad[] = "$r=" . $cl[$r]->code; } ok(!$bad, "quyền truy cập $page đúng bảng", implode(',', $bad)); }

// --- F. Spa: duyệt dự toán vượt hạn mức, nghiệm thu tách nhiệm vụ (FR-10/11, R-SoD-01) ---
$c = $mkCar('VIND4C001', '30D-4C.001');
$spaPost = fn(string $who, array $o = []) => $cl[$who]->post('/spa/save.php', array_merge(['maxe' => $c, 'ngaybatdau' => $today, 'trangthai' => 'OPEN', 'gara_tu_nhap' => 'Gara D4', 'hangmuc_congviec' => ['Sơn', 'Đồng'], 'chiphi_thucte' => ['5000000', '3000000']], $o));
$spaPost('kithuat', ['trangthai' => 'IN_PROGRESS']);
ok((int)one($pdo, "SELECT COUNT(*) FROM phieuspa WHERE maxe=$c") === 0, 'dự toán 8tr vượt hạn mức 5tr: KHÔNG vào thẳng "đang thực hiện"');
$spaPost('kithuat'); $s = (int)one($pdo, "SELECT maphieuspa FROM phieuspa WHERE maxe=$c");
$kt = (int)one($pdo, "SELECT manhanvien FROM nhanvien n JOIN taikhoan t ON t.mataikhoan=n.mataikhoan WHERE t.tendangnhap='u.kt'");
ok($s > 0 && (int)one($pdo, "SELECT nguoi_lap FROM phieuspa WHERE maphieuspa=$s") === $kt && (int)one($pdo, "SELECT nguoi_capnhat_cuoi FROM phieuspa WHERE maphieuspa=$s") === $kt, 'phiếu spa mở ở trạng thái OPEN, ghi nhận người lập = kỹ thuật viên');
$mdt = (int)one($pdo, "SELECT madoitac FROM phieuspa WHERE maphieuspa=$s");
$upd = fn(string $who, array $o = []) => $spaPost($who, array_merge(['maphieuspa' => $s, 'madoitac' => $mdt], $o));
$spSt = fn() => one($pdo, "SELECT trangthai FROM phieuspa WHERE maphieuspa=$s");
$upd('kithuat', ['trangthai' => 'IN_PROGRESS']); ok($spSt() === 'OPEN', 'chưa được duyệt thì không chuyển được sang đang thực hiện');
$ap = fn(string $who, string $act, string $note = '') => $cl[$who]->post('/spa/approval.php', ['maphieuspa' => $s, 'action' => $act, 'ghichu_duyet' => $note]);
$ap('kithuat', 'submit'); ok(one($pdo, "SELECT duyet_trangthai FROM phieuspa WHERE maphieuspa=$s") === 'CHO_DUYET' && (float)one($pdo, "SELECT tongchiphi_trinh FROM phieuspa WHERE maphieuspa=$s") == 8000000, 'trình duyệt dự toán 8tr → chờ duyệt');
$ap('kithuat', 'approve'); ok(one($pdo, "SELECT duyet_trangthai FROM phieuspa WHERE maphieuspa=$s") === 'CHO_DUYET', 'kỹ thuật viên không có quyền duyệt dự toán');
$ap('quanly', 'reject', 'x'); ok(one($pdo, "SELECT duyet_trangthai FROM phieuspa WHERE maphieuspa=$s") === 'CHO_DUYET', 'từ chối thiếu lý do bị từ chối');
$ap('quanly', 'approve'); ok(one($pdo, "SELECT duyet_trangthai FROM phieuspa WHERE maphieuspa=$s") === 'DA_DUYET' && (float)one($pdo, "SELECT tongchiphi_duyet FROM phieuspa WHERE maphieuspa=$s") == 8000000, 'quản lý duyệt dự toán 8tr');
$upd('kithuat', ['trangthai' => 'IN_PROGRESS', 'chiphi_thucte' => ['6000000', '3000000']]);
ok($spSt() === 'OPEN' && (float)one($pdo, "SELECT COALESCE(SUM(chiphi_thucte),0) FROM chitietspa WHERE maphieuspa=$s") == 8000000, 'chi phí 9tr vượt số đã duyệt quá 10%: bị chặn, dữ liệu không đổi');
$upd('kithuat', ['trangthai' => 'IN_PROGRESS']); ok($spSt() === 'IN_PROGRESS' && $carSt($c) === 'SPA', 'sau khi được duyệt: chuyển sang đang thực hiện, xe → SPA');
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa=$s") === 0, 'chưa nghiệm thu: chưa có dòng sổ chi phí spa');
$upd('quanly', ['trangthai' => 'IN_PROGRESS']);
$cl['quanly']->post('/spa/accept.php', ['maphieuspa' => $s]);
ok($spSt() === 'IN_PROGRESS', 'R-SoD-01: người cập nhật tiến độ gần nhất không tự nghiệm thu');
$cl['kithuat']->post('/spa/accept.php', ['maphieuspa' => $s], false); ok($spSt() === 'IN_PROGRESS', 'kỹ thuật viên không có quyền nghiệm thu');
$cl['ketoan']->post('/spa/accept.php', ['maphieuspa' => $s]);
ok($spSt() === 'DONE' && (int)one($pdo, "SELECT nguoi_nghiemthu FROM phieuspa WHERE maphieuspa=$s") !== $kt && (int)one($pdo, "SELECT nguoi_nghiemthu FROM phieuspa WHERE maphieuspa=$s") > 0, 'kế toán (người thứ ba) nghiệm thu thành công');
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa=$s AND loai_nghiepvu='CHI_SPA' AND sotien=8000000") === 1 && (float)one($pdo, "SELECT giavon FROM xe WHERE maxe=$c") == 308000000, 'chi phí 8tr ghi sổ một lần, giá vốn xe = 300tr + 8tr');
$cl['ketoan']->post('/spa/accept.php', ['maphieuspa' => $s]); ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa=$s AND loai_nghiepvu='CHI_SPA'") === 1, 'nghiệm thu lần hai không ghi sổ thêm');
ok($carSt($c) === 'NEW', 'hết spa nhưng xe thiếu giấy tờ bắt buộc → về "Mới nhập", KHÔNG tự lên bán');

// --- G. Chính sách mới, tổng quan, đối soát ---
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'NGUONG_TON_LAU', 'gia_tri' => '0', 'hieuluc_tu' => $today]); ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='NGUONG_TON_LAU'") === 1, 'ngưỡng tồn lâu = 0 bị từ chối');
$cl['giamdoc']->post('/admin/chinhsach.php', ['ma' => 'NGUONG_VUOT_DU_TOAN_SPA', 'gia_tri' => '150', 'hieuluc_tu' => $today]); ok((int)one($pdo, "SELECT COUNT(*) FROM chinhsach_hieuluc WHERE ma='NGUONG_VUOT_DU_TOAN_SPA'") === 1, 'ngưỡng vượt dự toán > 100% bị từ chối');
$cl['giamdoc']->get('/index.php');
ok($cl['giamdoc']->code === 200 && str_contains($cl['giamdoc']->body, 'Xe tồn lâu') && str_contains($cl['giamdoc']->body, 'đảo đơn chờ duyệt'), 'Tổng quan hiển thị "Xe tồn lâu" và việc "đảo đơn chờ duyệt"');
$cl['giamdoc']->get('/admin/caidat.php'); ok($cl['giamdoc']->code === 200, 'trang Cài đặt mở được');
$bad = q($pdo, "SELECT c.macongno FROM congno c WHERE ROUND(c.da_thanh_toan - (SELECT COALESCE(SUM(CASE WHEN g.dao_cua IS NULL THEN g.sotien ELSE -g.sotien END),0) FROM giaodichtaichinh g WHERE g.macongno = c.macongno), 2) <> 0")->fetchAll();
ok(!$bad, 'đối soát cuối: công nợ vẫn khớp sổ giao dịch sau các nghiệp vụ đợt 4');


// =====================================================================
section('18. Chuẩn hóa dữ liệu trạng thái/vai trò nhập tay hoặc từ bản cũ (migration 009, tools/kiemtra_du_lieu.php)');
require_once __DIR__ . '/../config/legacy.php';
ok(legacy_key('Sẵn sàng bán') === 'sansangban' && legacy_key(' Đang  SPA ') === 'dangspa', 'legacy_key bỏ dấu/hoa thường/khoảng trắng');
$vx = $mkCar('VINLEG001', '30L-001.01'); $vy = $mkCar('VINLEG002', '30L-002.02'); $vz = $mkCar('VINLEG003', '30L-003.03');
$pdo->prepare("UPDATE xe SET trangthai=? WHERE maxe=?")->execute(['Sẵn sàng bán', $vx]);
$pdo->prepare("UPDATE xe SET trangthai=? WHERE maxe=?")->execute(['ready ', $vy]);
$pdo->prepare("UPDATE xe SET trangthai=? WHERE maxe=?")->execute(['Trạng thái bí ẩn', $vz]);
$cl['giamdoc']->get('/cars/index.php?status=READY');
ok(!str_contains($cl['giamdoc']->body, '30L-001.01'), 'trước khi chuẩn hóa: xe ghi "Sẵn sàng bán" bằng chữ KHÔNG hiện khi lọc READY (tái hiện lỗi người dùng gặp)');
$scan = legacy_scan($pdo); $sx = array_values(array_filter($scan, fn($r) => $r['cot'] === 'xe.trangthai' && !$r['hop_le']));
ok(count($sx) === 3 && count(array_filter($sx, fn($r) => $r['chuan'] === 'READY')) === 2 && count(array_filter($sx, fn($r) => $r['chuan'] === null)) === 1, 'quét phát hiện 2 giá trị đổi được về READY và 1 giá trị lạ không đoán bừa');
$fixed = legacy_fix($pdo);
ok($carSt($vx) === 'READY' && (string)one($pdo, "SELECT BINARY trangthai FROM xe WHERE maxe=$vy") === 'READY', 'chuẩn hóa: "Sẵn sàng bán" và "ready " → READY (đúng hoa thường)');
ok((string)one($pdo, "SELECT trangthai FROM xe WHERE maxe=$vz") === 'Trạng thái bí ẩn', 'giá trị không nhận ra được thì GIỮ NGUYÊN để người dùng tự xem');
$cl['giamdoc']->get('/cars/index.php?status=READY');
ok(str_contains($cl['giamdoc']->body, '30L-001.01') && str_contains($cl['giamdoc']->body, '30L-002.02'), 'sau chuẩn hóa: lọc "Sẵn sàng bán" hiện đủ xe');
$cl['giamdoc']->get('/spa/form.php'); ok(str_contains($cl['giamdoc']->body, '30L-001.01'), 'ô chọn xe của phiếu spa có xe vừa chuẩn hóa');
$cl['giamdoc']->get('/cars/index.php?status=SPA&kw=zzz-khong-co');
ok(str_contains($cl['giamdoc']->body, 'Hiện trong hệ thống') && str_contains($cl['giamdoc']->body, 'không hợp lệ'), 'danh sách trống: gợi ý thống kê trạng thái hiện có và cảnh báo trạng thái không chuẩn');
$pdo->prepare("UPDATE xe SET trangthai='NEW' WHERE maxe=?")->execute([$vz]);


// =====================================================================
section('19. Liên kết giữa các phân hệ & giao diện không lộ mã hậu trường');
$khId = (int)one($pdo, 'SELECT makhachhang FROM phieuban WHERE trangthai_giaodich IN (\'SOLD\',\'DEPOSITED\') ORDER BY maphieuban DESC LIMIT 1');
$pbRow = q($pdo, "SELECT p.maphieuban, p.maxe, p.makhachhang FROM phieuban p WHERE p.trangthai_giaodich='SOLD' ORDER BY p.maphieuban DESC LIMIT 1")->fetch();
$cl['giamdoc']->get('/customers/index.php');
ok(str_contains($cl['giamdoc']->body, 'customers/view.php?id='), 'danh sách khách hàng dẫn vào hồ sơ khách');
$cl['giamdoc']->get('/customers/view.php?id=' . $pbRow['makhachhang']);
ok($cl['giamdoc']->code === 200 && str_contains($cl['giamdoc']->body, 'Lịch sử giao dịch') && str_contains($cl['giamdoc']->body, 'cars/view.php?id=' . $pbRow['maxe']), 'hồ sơ khách: có lịch sử giao dịch và liên kết sang xe');
$cl['sales']->get('/customers/view.php?id=' . $pbRow['makhachhang']); ok($cl['sales']->code === 200 && !str_contains($cl['sales']->body, 'Công nợ phải thu'), 'sales xem được hồ sơ khách, không thấy công nợ');
$cl['giamdoc']->get('/customers/view.php?id=999999', false); ok($cl['giamdoc']->code !== 500, 'hồ sơ khách không tồn tại: không lỗi hệ thống');
$cl['giamdoc']->get('/cars/view.php?id=' . $pbRow['maxe']);
ok(str_contains($cl['giamdoc']->body, 'Giao dịch của xe') && str_contains($cl['giamdoc']->body, 'transactions/index.php?maphieuban=' . $pbRow['maphieuban']) && str_contains($cl['giamdoc']->body, 'Lịch sử trạng thái'), 'chi tiết xe: nối sang phiếu bán/cọc và lịch sử trạng thái');
$cl['giamdoc']->get('/transactions/index.php?maphieuban=' . $pbRow['maphieuban']);
ok(substr_count($cl['giamdoc']->body, 'invoice_sale.php?id=') >= 1 && !str_contains($cl['giamdoc']->body, 'invoice_sale.php?id=' . ($pbRow['maphieuban'] + 100)) && str_contains($cl['giamdoc']->body, 'Đang xem các phiếu số'), 'danh sách giao dịch lọc theo một phiếu (đi từ công nợ/sổ giao dịch/báo cáo)');
$cl['giamdoc']->get('/transactions/index.php?loc_khach=' . $pbRow['makhachhang']); ok(str_contains($cl['giamdoc']->body, 'của một khách hàng'), 'lọc phiếu theo khách hàng');
$cl['giamdoc']->get('/finance/ledger.php'); ok(str_contains($cl['giamdoc']->body, 'Chứng từ') && str_contains($cl['giamdoc']->body, 'transactions/index.php?maphieuban='), 'sổ giao dịch: cột chứng từ dẫn về phiếu gốc');
$cl['giamdoc']->get('/finance/debts.php?all=1'); ok(str_contains($cl['giamdoc']->body, 'transactions/index.php?maphieuban=') || str_contains($cl['giamdoc']->body, 'purchases/view.php?id='), 'công nợ: dẫn về phiếu bán / đề xuất mua gốc');
$cl['giamdoc']->get('/spa/index.php'); ok(str_contains($cl['giamdoc']->body, 'cars/view.php?id='), 'danh sách spa: dẫn về hồ sơ xe');
$cl['giamdoc']->get('/reports/index.php'); ok(str_contains($cl['giamdoc']->body, 'customers/view.php?id=') && str_contains($cl['giamdoc']->body, 'cars/view.php?id='), 'báo cáo: bảng phiếu bán dẫn sang khách và xe');
$cl['giamdoc']->get('/admin/audit.php'); $ab = $cl['giamdoc']->body;
ok(!preg_match('/\b[A-Z][A-Z0-9]*_[A-Z0-9_]{2,}\b/', strip_tags($ab)) && !str_contains($ab, '{"') && !preg_match('/\b\d{1,3}(\.\d{1,3}){3}\b/', strip_tags($ab)), 'nhật ký hoạt động: không lộ mã hành động, JSON hay địa chỉ IP');
$cl['giamdoc']->get('/admin/chinhsach.php'); $pb = strip_tags($cl['giamdoc']->body);
ok(!preg_match('/\b[A-Z][A-Z0-9]*_[A-Z0-9_]{2,}\b/', $pb) && !str_contains($pb, 'CSDL') && !str_contains($pb, 'SỐ TẠM'), 'trang Chính sách: không lộ mã chính sách / thuật ngữ kỹ thuật');
$cl['giamdoc']->get('/spa/form.php'); ok(!preg_match('/\((NEW|SPA|READY|DEPOSITED|SOLD)\)/', $cl['giamdoc']->body), 'ô chọn xe của phiếu spa dùng nhãn tiếng Việt, không lộ mã trạng thái');
$cl['giamdoc']->get('/index.php'); ok(!preg_match('/>\s*DAO\s*</', $cl['giamdoc']->body), 'Tổng quan: không lộ mã trạng thái "DAO"');
$stPL = one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$PL"); $stCN = one($pdo, "SELECT trangthai FROM congno WHERE macongno=$CN");
$khPart = (float)one($pdo, "SELECT COALESCE(SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END),0) FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu IN ('COC_BAN','THANH_TOAN_BAN','THU_BAN_CU','HOAN_COC')");
$nhPart = (float)one($pdo, "SELECT COALESCE(SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END),0) FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu IN ('THU_CONG_NO','DAO_THU_CONG_NO')");
$xePL = (int)one($pdo, "SELECT maxe FROM phieuban WHERE maphieuban=$PL");
$rq('quanly', $PL, 'Khách trả xe, kiểm tra đảo đơn có khoản ngân hàng đã thu đủ'); $dPL = (int)one($pdo, 'SELECT MAX(madao) FROM dao_don_ban'); $dec('giamdoc', $dPL, 'approve');
ok($stPL === 'SOLD' && one($pdo, "SELECT trangthai_giaodich FROM phieuban WHERE maphieuban=$PL") === 'DAO' && $stCN === 'DA_THANH_TOAN' && one($pdo, "SELECT trangthai FROM congno WHERE macongno=$CN") === 'DA_THANH_TOAN', 'đảo đơn: khoản ngân hàng đã thu đủ giữ nguyên "đã thanh toán" (không bị đổi thành đã hủy)', "$stPL / $stCN");
ok($nhPart > 0 && abs((float)one($pdo, "SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu='HOAN_TIEN_BAN'") - $khPart) < 0.01 && abs((float)one($pdo, "SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu='HOAN_NGAN_HANG'") - $nhPart) < 0.01, 'đảo đơn: hoàn đúng bên — phần khách trả hoàn cho khách, phần ngân hàng đã giải ngân hoàn lại ngân hàng', "$khPart / $nhPart");
ok(abs((float)one($pdo, "SELECT SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END) FROM giaodichtaichinh WHERE maphieuban=$PL AND loai_nghiepvu IN ('COC_BAN','THANH_TOAN_BAN','THU_BAN_CU','THU_CONG_NO','DAO_THU_CONG_NO','HOAN_COC','HOAN_TIEN_BAN','HOAN_NGAN_HANG')")) < 0.01, 'đối soát đơn đã đảo: tổng thu − tổng chi = 0 (khách và ngân hàng)');
ok(one($pdo, "SELECT ngay_nhap_lai FROM xe WHERE maxe=$xePL") === $today && (int)one($pdo, "SELECT DATEDIFF(CURDATE(), COALESCE(ngay_nhap_lai, ngaynhap)) FROM xe WHERE maxe=$xePL") === 0, 'xe trả về kho: tuổi tồn tính lại từ ngày đảo đơn (0 ngày), không tính từ ngày mua gốc');
$cl['giamdoc']->get('/inventory/index.php'); ok(str_contains($cl['giamdoc']->body, 'nhập lại sau đảo đơn'), 'Tồn kho ghi chú "nhập lại sau đảo đơn"');

// --- Spa: ghi nợ gara thay vì trả ngay ---
$gx = $mkCar('VINGARA01', '30G-001.01'); $gSp = fn(string $who, array $o = []) => $cl[$who]->post('/spa/save.php', array_merge(['maxe' => $gx, 'ngaybatdau' => $today, 'trangthai' => 'IN_PROGRESS', 'gara_tu_nhap' => 'Gara Ghi Nợ', 'hangmuc_congviec' => ['Sơn', 'Đánh bóng'], 'chiphi_thucte' => ['3000000', '1000000']], $o));
$gSp('kithuat'); $gsp = (int)one($pdo, "SELECT MAX(maphieuspa) FROM phieuspa WHERE maxe=$gx");
$giavonTruoc = (float)one($pdo, "SELECT giavon FROM xe WHERE maxe=$gx");
$cl['ketoan']->post('/spa/accept.php', ['maphieuspa' => $gsp, 'cach_tra' => 'no', 'han_tra' => date('Y-m-d', strtotime('-1 day'))]);
ok(one($pdo, "SELECT trangthai FROM phieuspa WHERE maphieuspa=$gsp") === 'IN_PROGRESS' && (int)one($pdo, "SELECT COUNT(*) FROM congno WHERE maphieuspa=$gsp") === 0, 'ghi nợ gara với hạn trả đã qua bị từ chối');
$cl['ketoan']->post('/spa/accept.php', ['maphieuspa' => $gsp, 'cach_tra' => 'no', 'han_tra' => date('Y-m-d', strtotime('+10 days'))]);
$gcn = (int)one($pdo, "SELECT macongno FROM congno WHERE maphieuspa=$gsp AND loai='PHAI_TRA'");
ok(one($pdo, "SELECT trangthai FROM phieuspa WHERE maphieuspa=$gsp") === 'DONE' && $gcn > 0 && (float)one($pdo, "SELECT sotien_goc FROM congno WHERE macongno=$gcn") == 4000000, 'nghiệm thu ghi nợ gara: phát sinh phải trả 4tr theo phiếu spa');
ok((int)one($pdo, "SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa=$gsp AND loai_nghiepvu='CHI_SPA'") === 0 && (float)one($pdo, "SELECT giavon FROM xe WHERE maxe=$gx") == $giavonTruoc + 4000000, 'ghi nợ gara: chưa chi tiền nhưng chi phí đã tính vào giá vốn xe (+4tr)');
$cl['giamdoc']->get('/finance/debts.php'); ok(str_contains($cl['giamdoc']->body, 'spa/form.php?id=' . $gsp) && str_contains($cl['giamdoc']->body, 'Gara Ghi Nợ'), 'trang Công nợ hiện khoản phải trả gara kèm liên kết phiếu spa');
$cl['ketoan']->post('/spa/accept.php', ['maphieuspa' => $gsp, 'cach_tra' => 'no', 'han_tra' => date('Y-m-d', strtotime('+10 days'))]);
ok((int)one($pdo, "SELECT COUNT(*) FROM congno WHERE maphieuspa=$gsp") === 1, 'nghiệm thu lần hai không tạo thêm công nợ');
$cl['ketoan']->post('/finance/action.php', ['action' => 'pay', 'back' => 'debts', 'macongno' => $gcn, 'sotien' => '1500000', 'hinhthuc' => 'bank']);
$cl['ketoan']->post('/finance/action.php', ['action' => 'pay', 'back' => 'debts', 'macongno' => $gcn, 'sotien' => '3000000', 'hinhthuc' => 'bank']);
ok((float)one($pdo, "SELECT da_thanh_toan FROM congno WHERE macongno=$gcn") == 1500000, 'trả gara vượt số còn lại bị từ chối');
$cl['ketoan']->post('/finance/action.php', ['action' => 'pay', 'back' => 'debts', 'macongno' => $gcn, 'sotien' => '2500000', 'hinhthuc' => 'cash']);
ok(one($pdo, "SELECT trangthai FROM congno WHERE macongno=$gcn") === 'DA_THANH_TOAN' && (float)one($pdo, "SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuspa=$gsp AND loai_nghiepvu='TRA_CONG_NO_SPA' AND loaiphieu='CHI'") == 4000000, 'trả gara 2 đợt: tất toán, sổ ghi 4tr loại "Trả công nợ gara (spa)" gắn phiếu spa');
$cl['giamdoc']->get('/finance/ledger.php'); ok(str_contains($cl['giamdoc']->body, 'Trả công nợ gara (spa)') && str_contains($cl['giamdoc']->body, 'spa/form.php?id=' . $gsp), 'sổ giao dịch hiện dòng trả gara kèm chứng từ phiếu spa');

echo "\n== KẾT QUẢ: $pass đạt, $fail lỗi\n";
foreach ($failures as $f) echo "  LỖI: $f\n";
if (getenv('E2E_KEEP')) { echo "Giữ lại CSDL car_showroom_e2e (E2E_KEEP=1).\n"; } else { $boot->exec('DROP DATABASE IF EXISTS car_showroom_e2e'); }
exit($fail ? 1 : 0);
