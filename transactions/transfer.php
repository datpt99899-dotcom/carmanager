<?php
// Theo dõi tiến độ rút hồ sơ gốc & sang tên sau khi bán xe (gắn với các phiếu bán SOLD).
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/showroom_plus.php';
require_perm('gd.xem');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('gd.ban');
    require_post();
    $mp = (int)($_POST['maphieuban'] ?? 0);
    $buoc = (string)($_POST['buoc_hientai'] ?? '');
    $han = trim((string)($_POST['han_dukien'] ?? ''));
    $ghichu = trim((string)($_POST['ghichu'] ?? ''));
    $nv = get_current_employee_id($pdo);
    try {
        $pdo->beginTransaction();
        transfer_upsert($pdo, $mp, $buoc, $han !== '' ? $han : null, $ghichu, $nv);
        $pdo->commit();
        flash_set('success', 'Đã cập nhật tiến độ rút hồ sơ / sang tên cho phiếu #' . $mp . '.');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('transactions/transfer: ' . $e->getMessage());
        flash_set('error', 'Không cập nhật được tiến độ hồ sơ.');
    }
    redirect('transactions/transfer.php');
}

$onlyPending = !empty($_GET['chuaxong']);
$steps = transfer_steps();
$classes = transfer_status_classes();
$rows = $pdo->query("SELECT p.maphieuban, p.maxe, p.makhachhang, p.ngayban, x.hangxe, x.dongxe, x.bienso, k.hoten AS tenkhach, k.sodienthoai,
                            COALESCE(s.buoc_hientai, 'CHO_RUT_HOSO') AS buoc_hientai, s.han_dukien, s.ghichu, s.capnhat_luc, n.hoten AS nguoi_cn
                     FROM phieuban p
                     JOIN xe x ON x.maxe = p.maxe
                     JOIN khachhang k ON k.makhachhang = p.makhachhang
                     LEFT JOIN sangten_hoso s ON s.maphieuban = p.maphieuban
                     LEFT JOIN nhanvien n ON n.manhanvien = s.nguoi_capnhat
                     WHERE p.trangthai_giaodich = 'SOLD'
                     ORDER BY (COALESCE(s.buoc_hientai, 'CHO_RUT_HOSO') = 'HOAN_TAT'), p.maphieuban DESC")->fetchAll(PDO::FETCH_ASSOC);

$pendingCnt = count(array_filter($rows, fn($r) => $r['buoc_hientai'] !== 'HOAN_TAT'));
$doneCnt = count($rows) - $pendingCnt;
if ($onlyPending) $rows = array_values(array_filter($rows, fn($r) => $r['buoc_hientai'] !== 'HOAN_TAT'));

$title = 'Rút hồ sơ & sang tên';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">Rút hồ sơ &amp; sang tên</h1>
    <p class="page-subtitle">Theo dõi tiến độ rút hồ sơ gốc, nộp thuế, bấm biển và bàn giao giấy tờ cho các xe đã bán.</p>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="<?= url('transactions/transfer.php' . ($onlyPending ? '' : '?chuaxong=1')) ?>"><?= $onlyPending ? 'Xem tất cả (' . ($pendingCnt + $doneCnt) . ')' : 'Chỉ xem chưa xong (' . $pendingCnt . ')' ?></a>
    <a class="btn btn-outline-secondary" href="<?= url('transactions/index.php') ?>"><i class="bi bi-arrow-left me-1"></i>Bán hàng</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi k-amber"><span class="kpi-ic"><i class="bi bi-folder2-open"></i></span><span class="kpi-body"><span class="kpi-label d-block">Đang xử lý hồ sơ</span><span class="kpi-value"><?= (int)$pendingCnt ?><small>xe</small></span></span></div>
  <div class="kpi k-green"><span class="kpi-ic"><i class="bi bi-patch-check-fill"></i></span><span class="kpi-body"><span class="kpi-label d-block">Đã hoàn tất sang tên</span><span class="kpi-value"><?= (int)$doneCnt ?><small>xe</small></span></span></div>
</div>

<section class="panel">
  <h3 class="panel-title"><i class="bi bi-file-earmark-check text-primary"></i>Tiến độ hồ sơ theo phiếu bán (<?= count($rows) ?>)</h3>
  <?php if ($rows): ?>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th>Phiếu</th><th>Xe &amp; Khách</th><th>Trạng thái hiện tại</th><th>Hạn dự kiến</th><th>Cập nhật tiến độ</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): $overdue = $r['buoc_hientai'] !== 'HOAN_TAT' && !empty($r['han_dukien']) && $r['han_dukien'] < date('Y-m-d'); ?>
        <tr>
          <td class="text-nowrap"><span class="doc-code"><?= e(doc_code('PB', $r['maphieuban'])) ?></span><div class="small text-muted mt-1"><?= $r['ngayban'] ? e(date('d/m/Y', strtotime($r['ngayban']))) : '—' ?></div></td>
          <td>
            <a href="<?= url('cars/view.php?id=' . (int)$r['maxe']) ?>"><b><?= e($r['hangxe'] . ' ' . $r['dongxe']) ?></b></a> · <span class="small"><?= e($r['bienso']) ?></span>
            <div class="small text-muted"><a href="<?= url('customers/view.php?id=' . (int)$r['makhachhang']) ?>"><?= e($r['tenkhach']) ?></a> · <?= e($r['sodienthoai']) ?></div>
          </td>
          <td>
            <span class="status-badge <?= e($classes[$r['buoc_hientai']] ?? 'status-new') ?>"><?= e($steps[$r['buoc_hientai']] ?? $r['buoc_hientai']) ?></span>
            <?php if (!empty($r['nguoi_cn'])): ?><div class="small text-muted mt-1"><?= e($r['nguoi_cn']) ?> · <?= e(date('d/m H:i', strtotime($r['capnhat_luc']))) ?></div><?php endif; ?>
          </td>
          <td class="small text-nowrap <?= $overdue ? 'text-danger fw-bold' : '' ?>">
            <?= !empty($r['han_dukien']) ? e(date('d/m/Y', strtotime($r['han_dukien']))) : '—' ?>
            <?php if ($overdue): ?><div><i class="bi bi-exclamation-triangle-fill"></i> Quá hạn</div><?php endif; ?>
          </td>
          <td style="min-width:340px">
            <?php if (can('gd.ban')): ?>
            <form method="post" class="row g-1 align-items-center">
              <?= csrf_field() ?>
              <input type="hidden" name="maphieuban" value="<?= (int)$r['maphieuban'] ?>">
              <div class="col-md-5">
                <select class="form-select form-select-sm" name="buoc_hientai">
                  <?php foreach ($steps as $k => $lb): ?><option value="<?= e($k) ?>" <?= $r['buoc_hientai'] === $k ? 'selected' : '' ?>><?= e($lb) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-4"><input class="form-control form-control-sm" type="date" name="han_dukien" value="<?= e($r['han_dukien'] ?? '') ?>"></div>
              <div class="col-md-3 d-grid"><button class="btn btn-sm btn-outline-primary">Lưu</button></div>
              <div class="col-12"><input class="form-control form-control-sm" name="ghichu" maxlength="500" placeholder="Ghi chú (nơi rút hồ sơ, ngày hẹn bấm biển...)" value="<?= e($r['ghichu'] ?? '') ?>"></div>
            </form>
            <?php else: ?>
              <span class="small text-muted"><?= e($r['ghichu'] ?: '—') ?></span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-folder-check"></i></div>Không có hồ sơ nào cần theo dõi.</div>
  <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
