<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/finance.php';
require_perm('tc.xem');

$month = (string)($_GET['month'] ?? date('Y-m')); if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$loai = (string)($_GET['loai'] ?? ''); $types = ledger_type_labels();
$kw = trim((string)($_GET['kw'] ?? ''));
$fromSql = 'FROM giaodichtaichinh g JOIN nhanvien n ON n.manhanvien = g.manhanvien WHERE g.ngaygiaodich >= ? AND g.ngaygiaodich < ?';
$params = [$month . '-01', date('Y-m-d', strtotime($month . '-01 +1 month'))];
if (isset($types[$loai])) { $fromSql .= ' AND g.loai_nghiepvu = ?'; $params[] = $loai; }
if ($kw !== '') {
  $kwId = preg_match('/^TC-?0*(\d+)$/i', $kw, $km) ? (int)$km[1] : (ctype_digit($kw) ? (int)$kw : 0);
  $like = '%' . $kw . '%';
  if ($kwId > 0) { $fromSql .= ' AND (g.magiaodich = ? OR g.noidung LIKE ? OR n.hoten LIKE ?)'; array_push($params, $kwId, $like, $like); }
  else { $fromSql .= ' AND (g.noidung LIKE ? OR n.hoten LIKE ?)'; array_push($params, $like, $like); }
}

// Tính tổng thu/chi toàn bộ kỳ khớp bộ lọc (không phụ thuộc trang hiện tại)
$sumSt = $pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN g.loaiphieu='THU' THEN g.sotien ELSE 0 END),0) thu, COALESCE(SUM(CASE WHEN g.loaiphieu='CHI' THEN g.sotien ELSE 0 END),0) chi $fromSql");
$sumSt->execute($params);
$sumRow = $sumSt->fetch();
$totalRows = (int)($sumRow['c'] ?? 0);
$thu = (float)($sumRow['thu'] ?? 0);
$chi = (float)($sumRow['chi'] ?? 0);

if (($_GET['export'] ?? '') === 'csv') {
  require_perm('bc.xuat');
  $expSt = $pdo->prepare("SELECT g.*, n.hoten $fromSql ORDER BY g.magiaodich DESC");
  $expSt->execute($params);
  $expRows = $expSt->fetchAll();
  audit_log($pdo, 'XUAT_SO_THU_CHI', 'giaodichtaichinh', null, ['month' => $month, 'loai' => $loai, 'so_dong' => count($expRows)]);
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="so-thu-chi-' . $month . '.csv"');
  $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
  $safe = fn($v) => (is_string($v) && $v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
  fputcsv($out, ['Mã GD', 'Thời điểm', 'Loại phiếu', 'Nghiệp vụ', 'Nội dung', 'Hình thức', 'Số tiền', 'Người ghi']);
  foreach ($expRows as $r) {
    fputcsv($out, [
      doc_code('TC', $r['magiaodich']),
      $r['ngaygiaodich'],
      $r['loaiphieu'],
      $safe($types[$r['loai_nghiepvu']] ?? $r['loai_nghiepvu']),
      $safe($r['noidung']),
      ['cash' => 'Tiền mặt', 'bank' => 'Chuyển khoản', 'loan' => 'Trả góp'][$r['hinhthucthanhtoan']] ?? $r['hinhthucthanhtoan'],
      (float)$r['sotien'],
      $safe($r['hoten']),
    ]);
  }
  exit;
}

$pg = paginate_info($totalRows, 30);
$st = $pdo->prepare("SELECT g.*, n.hoten, (SELECT COUNT(*) FROM giaodichtaichinh r WHERE r.dao_cua = g.magiaodich) AS da_dao $fromSql ORDER BY g.magiaodich DESC LIMIT " . (int)$pg['per'] . " OFFSET " . (int)$pg['offset']);
$st->execute($params);
$rows = $st->fetchAll();

$title = 'Sổ giao dịch';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Sổ thu chi <span class="help-tip" title="Sổ giao dịch chỉ cho phép ghi thêm (không sửa/xóa) để minh bạch tài chính. Nếu nhập nhầm, dùng nút Đảo bút toán để ghi dòng đối ứng.">?</span></h1>
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <form class="d-flex align-items-center gap-2 flex-wrap" method="get">
      <input class="form-control form-control-sm" type="month" name="month" value="<?= e($month) ?>" style="width:150px" onchange="this.form.submit()">
      <select class="form-select form-select-sm" name="loai" style="width:185px" onchange="this.form.submit()">
        <option value="">Mọi loại giao dịch</option>
        <?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>" <?= $loai === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
      <div class="input-group input-group-sm" style="width:200px">
        <input class="form-control form-control-sm" name="kw" value="<?= e($kw) ?>" placeholder="Tìm TC-, nội dung...">
        <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
      </div>
    </form>
    <?php if (can('bc.xuat')): ?>
      <a class="btn btn-sm btn-outline-secondary" href="<?= url('finance/ledger.php?' . http_build_query(array_filter(['month' => $month, 'loai' => $loai !== '' ? $loai : null, 'kw' => $kw !== '' ? $kw : null, 'export' => 'csv']))) ?>"><i class="bi bi-download"></i>Xuất CSV</a>
    <?php endif; ?>
  </div>
</div>
<div class="quick-grid mb-3"><div class="stat-tile"><small>Tổng thu</small><b class="text-success"><?= e(money($thu)) ?></b></div><div class="stat-tile"><small>Tổng chi</small><b class="text-danger"><?= e(money($chi)) ?></b></div><div class="stat-tile"><small>Chênh lệch thu − chi</small><b><?= e(money($thu - $chi)) ?></b></div></div>
<section class="panel p-0 overflow-hidden"><div class="table-responsive"><table class="table align-middle table-sm mb-0"><thead><tr><th>#</th><th>Thời điểm</th><th>Loại</th><th>Nội dung</th><th>Chứng từ</th><th>Hình thức</th><th class="text-end">Thu</th><th class="text-end">Chi</th><th>Người ghi</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $ok = in_array($r['loai_nghiepvu'], ledger_reversible_types(), true) && $r['dao_cua'] === null && (int)$r['da_dao'] === 0; ?>
<tr class="<?= (int)$r['da_dao'] ? 'text-muted' : '' ?>"><td><span class="doc-code"><?= e(doc_code('TC', $r['magiaodich'])) ?></span></td><td class="text-nowrap small"><?= e(date('d/m/Y H:i', strtotime($r['ngaygiaodich']))) ?></td>
  <td><?= e($types[$r['loai_nghiepvu']] ?? $r['loai_nghiepvu']) ?><?= (int)$r['da_dao'] ? ' <span class="badge text-bg-secondary">đã đảo</span>' : '' ?></td>
  <td class="small" style="max-width:300px"><?= e($r['noidung']) ?></td>
  <td class="small text-nowrap"><?php
    if ($r['maphieuban'] && can('gd.xem')) echo '<a class="doc-code" href="' . e(url('transactions/index.php?maphieuban=' . (int)$r['maphieuban'])) . '">' . e(doc_code('PB', $r['maphieuban'])) . '</a>';
    elseif ($r['maphieunhap'] && can('mua.xem')) echo '<a class="doc-code" href="' . e(url('purchases/view.php?id=' . (int)$r['maphieunhap'])) . '">' . e(doc_code('PN', $r['maphieunhap'])) . '</a>';
    elseif ($r['maphieuspa'] && can('spa.xem')) echo '<a class="doc-code" href="' . e(url('spa/form.php?id=' . (int)$r['maphieuspa'])) . '">' . e(doc_code('SPA', $r['maphieuspa'])) . '</a>';
    elseif ($r['maphieuban']) echo '<span class="doc-code">' . e(doc_code('PB', $r['maphieuban'])) . '</span>';
    elseif ($r['maphieunhap']) echo '<span class="doc-code">' . e(doc_code('PN', $r['maphieunhap'])) . '</span>';
    elseif ($r['maphieuspa']) echo '<span class="doc-code">' . e(doc_code('SPA', $r['maphieuspa'])) . '</span>';
    else echo '—'; ?></td><td class="small"><?= e(['cash' => 'Tiền mặt', 'bank' => 'Chuyển khoản', 'loan' => 'Trả góp'][$r['hinhthucthanhtoan']] ?? $r['hinhthucthanhtoan']) ?></td>
  <td class="text-end text-success"><?= $r['loaiphieu'] === 'THU' ? e(money($r['sotien'])) : '' ?></td><td class="text-end text-danger"><?= $r['loaiphieu'] === 'CHI' ? e(money($r['sotien'])) : '' ?></td>
  <td class="small"><?= e($r['hoten']) ?></td>
  <td><?php if ($ok && can('tc.dao')): ?>
    <form method="post" action="<?= url('finance/action.php') ?>" class="d-flex gap-1" onsubmit="return confirm('Đảo bút toán này?');"><?= csrf_field() ?><input type="hidden" name="back" value="ledger"><input type="hidden" name="action" value="reverse"><input type="hidden" name="magiaodich" value="<?= (int)$r['magiaodich'] ?>">
      <input class="form-control form-control-sm" style="width:150px" name="note" required minlength="10" maxlength="200" placeholder="Lý do đảo (≥10 ký tự)"><button class="btn btn-sm btn-outline-warning">Đảo</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="10" class="text-center text-muted py-4">Không có giao dịch trong kỳ.</td></tr><?php endif; ?>
</tbody></table></div><?= render_pagination($pg) ?></section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
