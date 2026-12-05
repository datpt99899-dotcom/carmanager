<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_perm('chinhsach.xem');

$DEFS = [ // mã => [nhãn, kiểu, ghi chú]
  'HAN_MUC_DUYET_MUA' => ['Hạn mức Quản lý tự duyệt mua xe (đ)', 'money', 'Đề xuất có giá đề xuất vượt mức này chỉ Tổng Giám đốc duyệt được.'],
  'HAN_HIEU_LUC_DE_XUAT_MUA' => ['Số ngày hiệu lực của đề xuất đã duyệt', 'int', 'Quá hạn mà chưa hoàn tất mua thì đề xuất tự hết hạn (trừ khi đã chi cọc).'],
  'MAKER_CHECKER' => ['Người duyệt phải khác người lập', 'bool', 'Bật (khuyến nghị): người duyệt/nghiệm thu/xác minh phải khác người lập. Tắt: cho phép tự duyệt (showroom chỉ có một người thao tác).'],
  'NGUONG_TON_LAU' => ['Ngưỡng xe tồn lâu (ngày)', 'days', 'Xe tồn quá số ngày này bị cảnh báo ở Tồn kho và Tổng quan. Từ 1 đến 730 ngày.'],
  'GIAY_TO_BAT_BUOC' => ['Giấy tờ bắt buộc trước khi lên bán', 'doclist', 'Tick các loại giấy tờ phải được xác minh xong thì xe mới đưa lên bán được. Không tick gì = không bắt buộc.'],
  'HAN_MUC_SPA_TU_DUYET' => ['Hạn mức spa tự duyệt (đ)', 'money', 'Dự toán spa vượt mức này phải được duyệt trước khi chuyển sang "Đang thực hiện".'],
  'NGUONG_VUOT_DU_TOAN_SPA' => ['Ngưỡng vượt dự toán spa đã duyệt (%)', 'pct', 'Chi phí thực tế vượt số đã duyệt quá tỷ lệ này thì phải duyệt bổ sung trước khi nghiệm thu (0–100).'],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_perm('chinhsach.sua'); require_post();
  $ma = (string)($_POST['ma'] ?? ''); $val = trim((string)($_POST['gia_tri'] ?? '')); $from = trim((string)($_POST['hieuluc_tu'] ?? date('Y-m-d')));
  try {
    if (!isset($DEFS[$ma])) throw new RuntimeException('Chính sách không hợp lệ.');
    $type = $DEFS[$ma][1];
    if ($type === 'money' && !(ctype_digit($val) && (float)$val <= 1e12)) throw new RuntimeException('Giá trị phải là số nguyên không âm (đồng).');
    if ($type === 'int' && !(ctype_digit($val) && (int)$val >= 1 && (int)$val <= 90)) throw new RuntimeException('Giá trị phải từ 1 đến 90 ngày.');
    if ($type === 'bool' && !in_array($val, ['0', '1'], true)) throw new RuntimeException('Giá trị không hợp lệ.');
    if ($type === 'days' && !(ctype_digit($val) && (int)$val >= 1 && (int)$val <= 730)) throw new RuntimeException('Giá trị phải từ 1 đến 730 ngày.');
    if ($type === 'pct' && !(ctype_digit($val) && (int)$val <= 100)) throw new RuntimeException('Giá trị phải là số nguyên từ 0 đến 100.');
    if ($type === 'doclist') {
      $pick = array_values(array_filter((array)($_POST['docs'] ?? []), fn($c) => is_string($c)));
      foreach ($pick as $c) if (!isset(giayto_loai()[$c])) throw new RuntimeException('Loại giấy tờ không hợp lệ.');
      $val = implode(',', array_keys(array_intersect_key(giayto_loai(), array_flip($pick))));
    }
    if ($from < date('Y-m-d')) throw new RuntimeException('Ngày hiệu lực không được ở quá khứ.');
    $pdo->beginTransaction();
    policy_set($pdo, $ma, $val, $from, (int)$_SESSION['user']['id']);
    $pdo->commit();
    flash_set('success', 'Đã đặt phiên bản chính sách mới có hiệu lực từ ' . date('d/m/Y', strtotime($from)) . '.');
  } catch (RuntimeException $e) { if ($pdo->inTransaction()) $pdo->rollBack(); flash_set('error', $e->getMessage()); }
  catch (PDOException $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('chinhsach: ' . $e->getMessage()); flash_set('error', 'Không lưu được chính sách.'); }
  redirect('admin/chinhsach.php');
}
$hist = $pdo->query('SELECT * FROM chinhsach_hieuluc ORDER BY ma, hieuluc_tu DESC')->fetchAll();
$title = 'Chính sách';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head"><div><h1 class="page-title">Chính sách vận hành</h1>
  <p class="page-subtitle">Các ngưỡng và quy tắc vận hành của showroom. Mỗi thay đổi có hiệu lực từ ngày bạn chọn; các lần thay đổi trước được giữ lại để tra cứu.</p></div></div>
<?php foreach ($DEFS as $ma => [$lb, $type, $gc]): $cur = policy_row($pdo, $ma); ?>
  <div class="card form-card mb-3">
    <div class="d-flex justify-content-between flex-wrap gap-2"><div><b><?= e($lb) ?></b><div class="small text-muted"><?= e($gc) ?></div></div>
      <div class="text-end"><span class="fs-5 fw-bold"><?= $cur ? e(policy_display_value($type, (string)$cur['gia_tri'])) : '—' ?></span>
        <?php if ($cur && (int)$cur['la_tam'] === 1): ?><div class="text-warning small fw-bold">Chưa xác nhận — hãy đặt số thực tế</div><?php endif; ?></div></div>
    <?php if (can('chinhsach.sua')): ?>
    <form method="post" class="row g-2 mt-2"><?= csrf_field() ?><input type="hidden" name="ma" value="<?= e($ma) ?>">
      <?php if ($type === 'doclist'): $curDocs = $cur ? array_filter(array_map('trim', explode(',', (string)$cur['gia_tri']))) : []; ?>
      <div class="col-md-4 d-flex flex-column gap-1"><?php foreach (giayto_loai() as $c => $lbl): ?><label class="form-check small"><input class="form-check-input me-2" type="checkbox" name="docs[]" value="<?= e($c) ?>" <?= in_array($c, $curDocs, true) ? 'checked' : '' ?>><?= e($lbl) ?></label><?php endforeach; ?></div>
      <?php elseif ($type === 'bool'): ?>
      <div class="col-md-4"><select class="form-select" name="gia_tri"><option value="1" <?= ($cur['gia_tri'] ?? '1') === '1' ? 'selected' : '' ?>>Bật</option><option value="0" <?= ($cur['gia_tri'] ?? '1') === '0' ? 'selected' : '' ?>>Tắt</option></select></div>
      <?php else: ?>
      <div class="col-md-4"><input class="form-control" name="gia_tri" required placeholder="Giá trị mới" inputmode="numeric"></div>
      <?php endif; ?>
      <div class="col-md-4"><input class="form-control" type="date" name="hieuluc_tu" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d')) ?>" required></div>
      <div class="col-md-4 d-grid"><button class="btn btn-outline-primary">Đặt phiên bản mới</button></div>
    </form><?php endif; ?>
  </div>
<?php endforeach; ?>
<h5 class="mt-4">Lịch sử phiên bản</h5>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Chính sách</th><th>Giá trị</th><th>Hiệu lực từ</th><th>Đến</th></tr></thead><tbody>
<?php foreach ($hist as $h): if (!isset($DEFS[$h['ma']])) continue; $t = $DEFS[$h['ma']][1]; ?><tr><td><?= e($DEFS[$h['ma']][0]) ?></td><td><?= e(policy_display_value($t, (string)preg_replace('/\s*\(tạm\)$/u', '', (string)$h['gia_tri']))) ?><?= (int)$h['la_tam'] ? ' <span class="text-warning small">(chưa xác nhận)</span>' : '' ?></td><td><?= e(date('d/m/Y', strtotime($h['hieuluc_tu']))) ?></td><td><?= $h['hieuluc_den'] ? e(date('d/m/Y', strtotime($h['hieuluc_den']))) : 'hiện tại' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
