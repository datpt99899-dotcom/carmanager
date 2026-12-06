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
<div class="page-head">
  <h1 class="page-title">Chính sách vận hành</h1>
  <a class="btn btn-outline-secondary" href="<?= url('admin/caidat.php') ?>"><i class="bi bi-arrow-left"></i>Cài đặt</a>
</div>

<section class="panel p-0 overflow-hidden mb-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Quy tắc / Chính sách</th><th>Giá trị đang áp dụng</th><th class="text-end" style="width:140px">Thao tác</th></tr></thead>
      <tbody>
        <?php foreach ($DEFS as $ma => [$lb, $type, $gc]): $cur = policy_row($pdo, $ma); ?>
        <tr>
          <td>
            <b><?= e($lb) ?></b>
            <div class="small text-muted"><?= e($gc) ?></div>
          </td>
          <td class="text-nowrap">
            <span class="fw-bold text-primary"><?= $cur ? e(policy_display_value($type, (string)$cur['gia_tri'])) : '—' ?></span>
            <?php if ($cur && (int)$cur['la_tam'] === 1): ?><div class="text-warning small fw-semibold">Chưa xác nhận</div><?php endif; ?>
          </td>
          <td class="text-end">
            <?php if (can('chinhsach.sua')): ?>
              <button type="button" class="btn btn-sm btn-outline-primary"
                      data-pol-ma="<?= e($ma) ?>" data-pol-lb="<?= e($lb) ?>"
                      data-pol-type="<?= e($type) ?>" data-pol-val="<?= e((string)($cur['gia_tri'] ?? '')) ?>">Điều chỉnh</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="mb-2">
  <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#polHistBox"><i class="bi bi-clock-history me-1"></i>Xem lịch sử thay đổi chính sách (<?= count($hist) ?>)</button>
</div>
<div class="collapse" id="polHistBox">
  <section class="panel p-0 overflow-hidden">
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Chính sách</th><th>Giá trị</th><th>Hiệu lực từ</th><th>Đến</th></tr></thead><tbody>
    <?php foreach ($hist as $h): if (!isset($DEFS[$h['ma']])) continue; $t = $DEFS[$h['ma']][1]; ?>
      <tr><td><?= e($DEFS[$h['ma']][0]) ?></td><td><?= e(policy_display_value($t, (string)preg_replace('/\s*\(tạm\)$/u', '', (string)$h['gia_tri']))) ?></td><td><?= e(date('d/m/Y', strtotime($h['hieuluc_tu']))) ?></td><td><?= $h['hieuluc_den'] ? e(date('d/m/Y', strtotime($h['hieuluc_den']))) : 'Hiện tại' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
</div>

<?php if (can('chinhsach.sua')): ?>
<div class="modal fade" id="modalEditPolicy" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?><input type="hidden" name="ma" id="polMaInput" value="">
      <div class="modal-header"><h5 class="modal-title" id="polModalTitle">Điều chỉnh chính sách</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12" id="polValWrap"></div>
          <div class="col-12"><label class="form-label">Áp dụng từ ngày *</label><input class="form-control" type="date" name="hieuluc_tu" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d')) ?>" required></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button><button class="btn btn-primary">Lưu phiên bản mới</button></div>
    </form>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var docLabels = <?= json_encode(giayto_loai(), JSON_UNESCAPED_UNICODE) ?>;
  document.querySelectorAll('[data-pol-ma]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var ma = btn.dataset.polMa, lb = btn.dataset.polLb, type = btn.dataset.polType, val = btn.dataset.polVal || '';
      document.getElementById('polMaInput').value = ma;
      document.getElementById('polModalTitle').textContent = lb;
      var wrap = document.getElementById('polValWrap');
      if (type === 'bool') {
        wrap.innerHTML = '<label class="form-label">Trạng thái</label><select class="form-select" name="gia_tri"><option value="1"' + (val === '1' ? ' selected' : '') + '>Bật</option><option value="0"' + (val === '0' ? ' selected' : '') + '>Tắt</option></select>';
      } else if (type === 'doclist') {
        var cur = val.split(',').map(function(s){ return s.trim(); });
        var html = '<label class="form-label">Chọn giấy tờ bắt buộc</label><div class="d-flex flex-column gap-1">';
        Object.keys(docLabels).forEach(function (k) {
          html += '<label class="form-check small"><input class="form-check-input me-2" type="checkbox" name="docs[]" value="' + k + '"' + (cur.indexOf(k) >= 0 ? ' checked' : '') + '>' + docLabels[k] + '</label>';
        });
        wrap.innerHTML = html + '</div>';
      } else {
        var moneyAttr = type === 'money' ? ' data-money' : '';
        wrap.innerHTML = '<label class="form-label">Giá trị mới *</label><input class="form-control" name="gia_tri"' + moneyAttr + ' inputmode="numeric" required value="' + val.replace(/"/g, '&quot;') + '">';
      }
      new bootstrap.Modal(document.getElementById('modalEditPolicy')).show();
    });
  });
});
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
