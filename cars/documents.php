<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('giayto.xem');

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM xe WHERE maxe = ?'); $st->execute([$id]); $car = $st->fetch();
if (!$car) { flash_set('error', 'Không tìm thấy xe.'); redirect('cars/index.php'); }
$rows = $pdo->prepare('SELECT g.*, a.hoten AS ten_nhap, b.hoten AS ten_xm FROM giayto_xe g LEFT JOIN nhanvien a ON a.manhanvien = g.nguoitao LEFT JOIN nhanvien b ON b.manhanvien = g.nguoixacminh WHERE g.maxe = ?');
$rows->execute([$id]);
$docs = []; foreach ($rows->fetchAll() as $r) $docs[$r['loai']] = $r;
$req = car_required_docs($pdo);
$blockers = car_ready_blockers($pdo, $id);
$locked = $car['trangthai'] === 'SOLD';
$editCode = (string)($_GET['loai'] ?? '');
$edit = $docs[$editCode] ?? ['loai' => isset(giayto_loai()[$editCode]) ? $editCode : '', 'so_tham_chieu' => '', 'ngaycap' => '', 'ngayhethan' => '', 'ghichu' => ''];
$xmL = giayto_xacminh_labels(); $xmC = giayto_xacminh_classes();
$title = 'Giấy tờ xe';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1 class="page-title">Giấy tờ xe</h1><p class="page-subtitle"><?= e(car_title($car)) ?> · <?= e($car['bienso']) ?> — thiếu giấy tờ bắt buộc thì không đưa lên bán được.</p></div>
  <a class="btn btn-outline-secondary" href="<?= url('cars/view.php?id=' . $id) ?>"><i class="bi bi-arrow-left"></i>Về chi tiết xe</a>
</div>

<?php if ($req): ?>
  <div class="alert <?= $blockers ? 'alert-warning' : 'alert-success' ?>">
    <?php if ($blockers): ?><b>Chưa đủ điều kiện lên bán:</b> <?= e(implode('; ', $blockers)) ?>.
    <?php else: ?><b>Giấy tờ bắt buộc đã đạt</b> — xe không bị chặn về giấy tờ.<?php endif; ?>
  </div>
<?php else: ?>
  <div class="alert alert-info">Hiện chính sách không yêu cầu giấy tờ bắt buộc (có thể đổi ở menu Chính sách).</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-xl-4">
    <?php if (can('giayto.sua') && !$locked): ?>
    <section class="panel">
      <h3 class="panel-title"><i class="bi bi-file-earmark-plus text-primary"></i>Nhập / cập nhật giấy tờ</h3>
      <form method="post" action="<?= url('cars/doc_action.php') ?>" class="row g-3"><?= csrf_field() ?>
        <input type="hidden" name="action" value="save"><input type="hidden" name="maxe" value="<?= $id ?>">
        <div class="col-12"><label class="form-label">Loại giấy tờ</label>
          <select class="form-select" name="loai" required><option value="">Chọn loại…</option>
            <?php foreach (giayto_loai() as $c => $lb): ?><option value="<?= e($c) ?>" <?= $edit['loai'] === $c ? 'selected' : '' ?>><?= e($lb) ?><?= in_array($c, $req, true) ? ' (bắt buộc)' : '' ?></option><?php endforeach; ?>
          </select></div>
        <div class="col-12"><label class="form-label">Số giấy tờ</label>
          <input class="form-control" name="so_tham_chieu" maxlength="60" autocomplete="off" placeholder="<?= $edit['so_tham_chieu'] ? 'Đang lưu: ' . e($edit['so_tham_chieu']) . ' (để trống = giữ nguyên)' : 'Nhập số giấy tờ' ?>">
          <div class="form-text">Hệ thống chỉ lưu 4 ký tự cuối, phần còn lại được che.</div></div>
        <div class="col-6"><label class="form-label">Ngày cấp</label><input class="form-control" type="date" name="ngaycap" value="<?= e($edit['ngaycap'] ?? '') ?>"></div>
        <div class="col-6"><label class="form-label">Ngày hết hạn</label><input class="form-control" type="date" name="ngayhethan" value="<?= e($edit['ngayhethan'] ?? '') ?>"></div>
        <div class="col-12"><label class="form-label">Ghi chú</label><input class="form-control" name="ghichu" maxlength="255" value="<?= e($edit['ghichu'] ?? '') ?>"></div>
        <div class="col-12 d-grid"><button class="btn btn-primary"><i class="bi bi-floppy"></i>Lưu giấy tờ</button></div>
        <div class="col-12 small text-muted">Sửa số/ngày của giấy tờ đã xác minh sẽ yêu cầu xác minh lại.</div>
      </form>
    </section>
    <?php elseif ($locked): ?>
      <div class="alert alert-secondary">Xe đã bán nên hồ sơ giấy tờ bị khóa.</div>
    <?php endif; ?>
  </div>
  <div class="col-xl-8">
    <section class="panel">
      <h3 class="panel-title"><i class="bi bi-folder-check text-primary"></i>Hồ sơ giấy tờ</h3>
      <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Loại</th><th>Số</th><th>Hiệu lực</th><th>Xác minh</th><th class="text-end">Thao tác</th></tr></thead><tbody>
        <?php foreach (giayto_loai() as $c => $lb): $d = $docs[$c] ?? null; $isReq = in_array($c, $req, true); ?>
          <tr>
            <td><b><?= e($lb) ?></b><?= $isReq ? ' <span class="badge text-bg-danger">Bắt buộc</span>' : '' ?></td>
            <?php if ($d): $exp = $d['ngayhethan'] !== null && $d['ngayhethan'] < date('Y-m-d'); ?>
              <td><code><?= e($d['so_tham_chieu'] ?: '—') ?></code></td>
              <td class="small"><?= $d['ngaycap'] ? e(date('d/m/Y', strtotime($d['ngaycap']))) : '—' ?> → <span class="<?= $exp ? 'text-danger fw-bold' : '' ?>"><?= $d['ngayhethan'] ? e(date('d/m/Y', strtotime($d['ngayhethan']))) . ($exp ? ' (hết hạn)' : '') : 'không thời hạn' ?></span></td>
              <td><span class="status-badge <?= e($xmC[$d['trangthai_xacminh']] ?? 'status-new') ?>"><?= e($xmL[$d['trangthai_xacminh']] ?? $d['trangthai_xacminh']) ?></span>
                <div class="small text-muted mt-1">Nhập: <?= e($d['ten_nhap'] ?: '—') ?><?= $d['ten_xm'] ? ' · XM: ' . e($d['ten_xm']) : '' ?></div></td>
              <td class="text-end text-nowrap">
                <?php if (!$locked): ?>
                  <?php if (can('giayto.sua')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('cars/documents.php?id=' . $id . '&loai=' . $c) ?>" title="Sửa"><i class="bi bi-pencil"></i></a><?php endif; ?>
                  <?php if (can('giayto.xacminh')): ?>
                    <form method="post" action="<?= url('cars/doc_action.php') ?>" class="d-inline"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $id ?>"><input type="hidden" name="loai" value="<?= e($c) ?>">
                      <button name="action" value="verify" class="btn btn-sm btn-outline-success" title="Xác minh đạt"><i class="bi bi-check2-circle"></i></button>
                      <button name="action" value="invalid" class="btn btn-sm btn-outline-warning" title="Không hợp lệ"><i class="bi bi-x-circle"></i></button></form>
                  <?php endif; ?>
                  <?php if (can('giayto.sua')): ?>
                    <form method="post" action="<?= url('cars/doc_action.php') ?>" class="d-inline" onsubmit="return confirm('Xóa giấy tờ này khỏi hồ sơ xe?')"><?= csrf_field() ?><input type="hidden" name="maxe" value="<?= $id ?>"><input type="hidden" name="loai" value="<?= e($c) ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-outline-danger" title="Xóa"><i class="bi bi-trash3"></i></button></form>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            <?php else: ?>
              <td colspan="3" class="text-muted"><?= $isReq ? '<span class="text-danger">Chưa nhập — đang chặn lên bán</span>' : 'Chưa nhập' ?></td>
              <td class="text-end"><?php if (can('giayto.sua') && !$locked): ?><a class="btn btn-sm btn-outline-primary" href="<?= url('cars/documents.php?id=' . $id . '&loai=' . $c) ?>">Nhập</a><?php endif; ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </section>
  </div>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
