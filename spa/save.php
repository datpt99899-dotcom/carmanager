<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('spa.sua');
require_post();

// Luồng trạng thái phiếu spa. DONE và CANCEL là trạng thái cuối: phiếu bị khóa, không sửa/xóa được nữa.
const SPA_NEXT = [
  'NEW'         => ['OPEN', 'IN_PROGRESS', 'DONE'],   // phiếu mới tạo
  'OPEN'        => ['IN_PROGRESS', 'DONE', 'CANCEL'],
  'IN_PROGRESS' => ['OPEN', 'DONE', 'CANCEL'],
  'DONE'        => [],
  'CANCEL'      => [],
];

$maphieuspa = (int)($_POST['maphieuspa'] ?? 0);
$maxePost = (int)($_POST['maxe'] ?? 0);
$madoitac = (int)($_POST['madoitac'] ?? 0);
$garaMoi = trim((string)($_POST['gara_tu_nhap'] ?? ''));
$ngaybatdau = trim((string)($_POST['ngaybatdau'] ?? date('Y-m-d')));
$ngayketthuc = trim((string)($_POST['ngayketthuc_dukien'] ?? ''));
$tongchiphi_dukien = parse_money_input($_POST['tongchiphi_dukien'] ?? '') ?? 0.0;
$trangthaiMoi = trim((string)($_POST['trangthai'] ?? 'OPEN'));
$ghichu = trim((string)($_POST['ghichu'] ?? ''));
$hangmucs = (array)($_POST['hangmuc_congviec'] ?? []);
$costs = (array)($_POST['chiphi_thucte'] ?? []);
$notes = (array)($_POST['ghichu_ct'] ?? []);
$manhanvien = get_current_employee_id($pdo);
$back = $maphieuspa ? 'spa/form.php?id=' . $maphieuspa : 'spa/form.php?maxe=' . $maxePost;

try {
  if ($manhanvien <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngaybatdau) || !checkdate((int)substr($ngaybatdau, 5, 2), (int)substr($ngaybatdau, 8, 2), (int)substr($ngaybatdau, 0, 4))) throw new RuntimeException('Ngày bắt đầu không hợp lệ.');
  if ($ngayketthuc !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngayketthuc) || $ngayketthuc < $ngaybatdau)) throw new RuntimeException('Ngày kết thúc dự kiến không hợp lệ hoặc trước ngày bắt đầu.');
  if (!in_array($trangthaiMoi, ['OPEN', 'IN_PROGRESS', 'DONE', 'CANCEL'], true)) throw new RuntimeException('Trạng thái phiếu không hợp lệ.');
  if ($trangthaiMoi === 'DONE') throw new RuntimeException('Hoàn tất phiếu spa phải qua bước NGHIỆM THU (nút "Nghiệm thu" trên phiếu) do người khác người lập và người cập nhật tiến độ thực hiện.');
  if (mb_strlen($ghichu) > 2000 || mb_strlen($garaMoi) > 150) throw new RuntimeException('Ghi chú hoặc tên gara quá dài.');

  $detailRows = [];
  foreach ($hangmucs as $i => $nameRaw) {
    $name = trim((string)$nameRaw);
    if ($name === '') continue;
    $cRaw = trim((string)($costs[$i] ?? '0'));
    $c = $cRaw === '' ? 0.0 : parse_money_input($cRaw);
    if ($c === null || $c < 0 || $c > 1e11) throw new RuntimeException('Chi phí hạng mục "' . $name . '" không hợp lệ.');
    if (mb_strlen($name) > 100) throw new RuntimeException('Tên hạng mục tối đa 100 ký tự.');
    $detailRows[] = ['name' => $name, 'cost' => (float)$c, 'note' => trim((string)($notes[$i] ?? ''))];
  }
  if (empty($detailRows)) throw new RuntimeException('Phiếu Spa phải có ít nhất 1 hạng mục.');
  $total = array_sum(array_column($detailRows, 'cost'));

  $pdo->beginTransaction();
  if ($maphieuspa > 0) {
    $st = $pdo->prepare('SELECT * FROM phieuspa WHERE maphieuspa = ? FOR UPDATE'); $st->execute([$maphieuspa]); $old = $st->fetch();
    if (!$old) throw new RuntimeException('Không tìm thấy phiếu spa.');
    $maxe = (int)$old['maxe'];                // không cho đổi xe của phiếu đã tạo (bản cũ cho đổi nhưng không tính lại xe cũ)
    $current = $old['trangthai'];
  } else {
    $maxe = $maxePost;
    $current = 'NEW';
  }
  if (!in_array($current, ['NEW'], true) && $trangthaiMoi !== $current && !in_array($trangthaiMoi, SPA_NEXT[$current] ?? [], true)) {
    throw new RuntimeException('Phiếu đang ở trạng thái ' . $current . ' nên không thể chuyển sang ' . $trangthaiMoi . '.');
  }
  if ($current === 'NEW' && $trangthaiMoi === 'CANCEL') throw new RuntimeException('Không thể tạo mới một phiếu ở trạng thái đã hủy.');
  if (in_array($current, ['DONE', 'CANCEL'], true)) throw new RuntimeException('Phiếu spa đã ' . ($current === 'DONE' ? 'hoàn tất' : 'hủy') . ' nên bị khóa, không thể chỉnh sửa.');

  $spaCtx = $maphieuspa > 0 ? $old : ['duyet_trangthai' => 'KHONG_CAN', 'tongchiphi_duyet' => null];
  $amount = max($tongchiphi_dukien, $total);
  if ($trangthaiMoi === 'IN_PROGRESS') spa_require_approval($pdo, $spaCtx, $amount);   // vượt hạn mức phải được duyệt TRƯỚC khi phát sinh (TC-06)
  $resetDuyet = $maphieuspa > 0 && $old['duyet_trangthai'] === 'CHO_DUYET' && abs($amount - (float)$old['tongchiphi_trinh']) > 0.004;
  $st = $pdo->prepare('SELECT trangthai, bienso FROM xe WHERE maxe = ? FOR UPDATE'); $st->execute([$maxe]); $car = $st->fetch();
  if (!$car) throw new RuntimeException('Không tìm thấy xe.');
  if (in_array($car['trangthai'], ['PROPOSED', 'BUYING', 'REJECTED'], true)) throw new RuntimeException('Xe ' . $car['bienso'] . ' chưa được mua/nhập kho nên không thể mở phiếu Spa.');
  if ($maphieuspa <= 0 && in_array($car['trangthai'], ['SOLD', 'DEPOSITED'], true)) throw new RuntimeException('Xe ' . $car['bienso'] . ' đã cọc/đã bán nên không thể mở phiếu Spa mới.');
  if ($madoitac <= 0) $madoitac = ensure_default_garage($pdo, $garaMoi !== '' ? $garaMoi : 'Gara liên kết');

  if ($maphieuspa > 0) {
    $pdo->prepare("UPDATE phieuspa SET madoitac=?, manhanvien=?, nguoi_capnhat_cuoi=?, ngaybatdau=?, ngayketthuc_dukien=?, tongchiphi_dukien=?, trangthai=?, ghichu=?" . ($resetDuyet ? ", duyet_trangthai='KHONG_CAN', tongchiphi_trinh=NULL" : '') . " WHERE maphieuspa=?")
        ->execute([$madoitac, $manhanvien, $manhanvien, $ngaybatdau, $ngayketthuc ?: null, $tongchiphi_dukien, $trangthaiMoi, $ghichu, $maphieuspa]);
    $pdo->prepare('DELETE FROM chitietspa WHERE maphieuspa = ?')->execute([$maphieuspa]); // phiếu chưa chốt nên còn được thay hạng mục
  } else {
    $pdo->prepare("INSERT INTO phieuspa (maxe, madoitac, manhanvien, nguoi_lap, nguoi_capnhat_cuoi, ngaybatdau, ngayketthuc_dukien, tongchiphi_dukien, trangthai, ghichu) VALUES (?,?,?,?,?,?,?,?,?,?)")
        ->execute([$maxe, $madoitac, $manhanvien, $manhanvien, $manhanvien, $ngaybatdau, $ngayketthuc ?: null, $tongchiphi_dukien, $trangthaiMoi, $ghichu]);
    $maphieuspa = (int)$pdo->lastInsertId();
  }
  $ins = $pdo->prepare('INSERT INTO chitietspa (maphieuspa, hangmuc_congviec, chiphi_thucte, ghichu) VALUES (?,?,?,?)');
  foreach ($detailRows as $r) $ins->execute([$maphieuspa, $r['name'], $r['cost'], $r['note'] ?: null]);

  recalc_car_spa_cost($pdo, $maxe);
  sync_car_status_from_spa($pdo, $maxe, $manhanvien);
  audit_log($pdo, 'LUU_PHIEU_SPA', 'phieuspa', $maphieuspa, ['maxe' => $maxe, 'tu' => $current, 'den' => $trangthaiMoi, 'tong_chi_phi' => $total]);
  $pdo->commit();
  flash_set('success', 'Đã lưu phiếu Spa.' . (!empty($resetDuyet) ? ' Dự toán đã thay đổi nên yêu cầu duyệt cũ bị hủy, hãy trình duyệt lại nếu cần.' : ''));
  redirect('spa/index.php');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('spa/save: ' . $e->getMessage());
  flash_set('error', 'Không thể lưu phiếu Spa. Vui lòng thử lại.');
}
redirect($back);
