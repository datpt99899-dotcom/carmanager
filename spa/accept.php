<?php
// NGHIỆM THU phiếu spa (FR-11/FR-12, R-SoD-01): người nghiệm thu khác người lập và người cập nhật tiến độ.
// Chi phí chỉ phát sinh thật tại đây: ghi sổ đúng một lần, tính vào giá vốn xe; gửi lại/bấm hai lần không tạo thêm dòng sổ (TC-07).
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_once __DIR__ . '/../config/finance.php';
require_perm('spa.nghiemthu');
require_post();

$id = (int)($_POST['maphieuspa'] ?? 0);
$cachTra = (string)($_POST['cach_tra'] ?? 'bank');            // bank | cash = trả ngay; no = ghi nợ gara
$hanTra = trim((string)($_POST['han_tra'] ?? ''));
$nv = get_current_employee_id($pdo);
try {
  if ($nv <= 0) throw new RuntimeException('Tài khoản của bạn chưa có hồ sơ nhân viên.');
  $pdo->beginTransaction();
  $st = $pdo->prepare('SELECT * FROM phieuspa WHERE maphieuspa = ? FOR UPDATE'); $st->execute([$id]); $spa = $st->fetch();
  if (!$spa) throw new RuntimeException('Không tìm thấy phiếu spa.');
  if ($spa['trangthai'] === 'DONE') throw new RuntimeException('Phiếu này đã được nghiệm thu trước đó (không ghi sổ lần hai).');
  if ($spa['trangthai'] === 'CANCEL') throw new RuntimeException('Phiếu đã hủy nên không nghiệm thu được.');
  if ($v = spa_sod_violation($pdo, $spa, $nv)) throw new RuntimeException($v);

  $total = (float)$pdo->query('SELECT COALESCE(SUM(chiphi_thucte),0) FROM chitietspa WHERE maphieuspa = ' . (int)$id)->fetchColumn();
  $cnt = (int)$pdo->query('SELECT COUNT(*) FROM chitietspa WHERE maphieuspa = ' . (int)$id)->fetchColumn();
  if ($cnt === 0) throw new RuntimeException('Phiếu chưa có hạng mục nào để nghiệm thu.');
  spa_require_approval($pdo, $spa, max((float)$spa['tongchiphi_dukien'], $total));   // thực tế vượt số đã duyệt quá ngưỡng → duyệt bổ sung

  if (!in_array($cachTra, ['bank', 'cash', 'no'], true)) throw new RuntimeException('Cách thanh toán không hợp lệ.');
  if ($cachTra === 'no' && $total > 0) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hanTra) || !checkdate((int)substr($hanTra, 5, 2), (int)substr($hanTra, 8, 2), (int)substr($hanTra, 0, 4)) || $hanTra < date('Y-m-d')) throw new RuntimeException('Ghi nợ gara cần nhập hạn thanh toán hợp lệ (từ hôm nay trở đi).');
  }
  $pdo->prepare("UPDATE phieuspa SET trangthai='DONE', ngayhoantat=NOW(), nguoi_nghiemthu=?, ngay_nghiemthu=NOW() WHERE maphieuspa=?")->execute([$nv, $id]);
  $ghiNo = false;
  if ($total > 0) {
    if ($cachTra === 'no') {   // ghi nhận chi phí vào giá vốn ngay, tiền chỉ ra khi kế toán trả gara (công nợ phải trả)
      $g = $pdo->prepare('SELECT d.madoitac, d.tendoitac FROM phieuspa s JOIN doitac d ON d.madoitac = s.madoitac WHERE s.maphieuspa = ?'); $g->execute([$id]); $gara = $g->fetch(PDO::FETCH_ASSOC);
      debt_create($pdo, 'PHAI_TRA', 'DOI_TAC', $gara ? (int)$gara['madoitac'] : null, $gara ? $gara['tendoitac'] : 'Gara', null, null, $total, $hanTra, $nv, 'Chi phí spa phiếu #' . $id, $id);
      $ghiNo = true;
    } else {
      ledger_add($pdo, 'CHI', 'CHI_SPA', $total, 'Chi phí Spa xe (nghiệm thu phiếu #' . $id . ')', $cachTra, $nv, ['maphieuspa' => $id]);
    }
  }
  recalc_car_spa_cost($pdo, (int)$spa['maxe']);
  sync_car_status_from_spa($pdo, (int)$spa['maxe'], $nv);
  audit_log($pdo, 'NGHIEM_THU_SPA', 'phieuspa', $id, ['maxe' => (int)$spa['maxe'], 'tong_chi_phi' => $total, 'cach_tra' => $ghiNo ? 'ghi nợ gara' : 'trả ngay', 'nguoi_lap' => (int)$spa['nguoi_lap'], 'nguoi_capnhat' => (int)$spa['nguoi_capnhat_cuoi']]);
  $pdo->commit();
  flash_set('success', $ghiNo ? 'Đã nghiệm thu phiếu spa. Chi phí ' . money($total) . ' đã tính vào giá vốn xe và ghi nợ gara đến hạn ' . date('d/m/Y', strtotime($hanTra)) . ' (kế toán trả ở trang Công nợ).' : 'Đã nghiệm thu phiếu spa. Chi phí ' . money($total) . ' đã vào sổ và được tính vào giá vốn xe.');
} catch (RuntimeException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  flash_set('error', $e->getMessage());
} catch (PDOException $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('spa/accept: ' . $e->getMessage());
  flash_set('error', 'Không nghiệm thu được. Vui lòng thử lại.');
}
redirect('spa/form.php?id=' . $id);
