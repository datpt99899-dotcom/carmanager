<?php
// Quản lý danh mục Hãng xe & Dòng xe chuẩn cho showroom.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/showroom_plus.php';
require_perm('danhmuc.sua');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'add_brand') {
            $ten = trim((string)($_POST['ten'] ?? ''));
            if (mb_strlen($ten) < 2 || mb_strlen($ten) > 60) throw new RuntimeException('Tên hãng xe phải từ 2–60 ký tự.');
            $pdo->prepare('INSERT INTO hang_xe (ten, dang_dung) VALUES (?, 1)')->execute([$ten]);
            audit_log($pdo, 'THEM_HANG_XE', 'hang_xe', (int)$pdo->lastInsertId(), ['ten' => $ten]);
            flash_set('success', 'Đã thêm hãng xe "' . $ten . '".');
        } elseif ($action === 'toggle_brand') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE hang_xe SET dang_dung = IF(dang_dung = 1, 0, 1) WHERE id = ?')->execute([$id]);
            flash_set('success', 'Đã cập nhật trạng thái hãng xe.');
        } elseif ($action === 'add_model') {
            $hangId = (int)($_POST['hang_id'] ?? 0);
            $ten = trim((string)($_POST['ten'] ?? ''));
            if ($hangId <= 0) throw new RuntimeException('Vui lòng chọn hãng xe.');
            if (mb_strlen($ten) < 1 || mb_strlen($ten) > 80) throw new RuntimeException('Tên dòng xe phải từ 1–80 ký tự.');
            $pdo->prepare('INSERT INTO dong_xe (hang_id, ten, dang_dung) VALUES (?, ?, 1)')->execute([$hangId, $ten]);
            audit_log($pdo, 'THEM_DONG_XE', 'dong_xe', (int)$pdo->lastInsertId(), ['hang_id' => $hangId, 'ten' => $ten]);
            flash_set('success', 'Đã thêm dòng xe "' . $ten . '".');
        } elseif ($action === 'toggle_model') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE dong_xe SET dang_dung = IF(dang_dung = 1, 0, 1) WHERE id = ?')->execute([$id]);
            flash_set('success', 'Đã cập nhật trạng thái dòng xe.');
        } else {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
    } catch (PDOException $e) {
        flash_set('error', $e->getCode() === '23000' ? 'Tên hãng hoặc dòng xe này đã tồn tại.' : 'Không lưu được danh mục.');
    } catch (RuntimeException $e) {
        flash_set('error', $e->getMessage());
    }
    redirect('admin/catalog.php');
}

$brands = catalog_brands($pdo, false);
$models = catalog_models($pdo, false);
$modelsByBrand = [];
foreach ($models as $m) $modelsByBrand[(int)$m['hang_id']][] = $m;

$title = 'Danh mục hãng & dòng xe';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">Danh mục hãng &amp; dòng xe</h1>
    <p class="page-subtitle">Chuẩn hóa tên hãng và dòng xe để gợi ý khi nhập xe, lọc kho và thống kê chính xác.</p>
  </div>
  <a class="btn btn-outline-secondary" href="<?= url('admin/caidat.php') ?>"><i class="bi bi-arrow-left me-1"></i>Cài đặt</a>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-5">
    <section class="panel h-100">
      <h3 class="panel-title"><i class="bi bi-plus-circle text-primary"></i>Thêm hãng xe</h3>
      <form method="post" class="row g-2">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_brand">
        <div class="col-8"><input class="form-control" name="ten" placeholder="VD: Subaru, Volvo..." maxlength="60" required></div>
        <div class="col-4 d-grid"><button class="btn btn-primary">Thêm hãng</button></div>
      </form>
    </section>
  </div>
  <div class="col-lg-7">
    <section class="panel h-100">
      <h3 class="panel-title"><i class="bi bi-plus-circle text-primary"></i>Thêm dòng xe</h3>
      <form method="post" class="row g-2">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_model">
        <div class="col-md-5">
          <select class="form-select" name="hang_id" required>
            <option value="">-- Chọn hãng --</option>
            <?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['ten']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><input class="form-control" name="ten" placeholder="VD: Forester, XC60..." maxlength="80" required></div>
        <div class="col-md-3 d-grid"><button class="btn btn-primary">Thêm dòng</button></div>
      </form>
    </section>
  </div>
</div>

<section class="panel">
  <h3 class="panel-title"><i class="bi bi-list-ul text-primary"></i>Danh sách hiện có (<?= count($brands) ?> hãng · <?= count($models) ?> dòng)</h3>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead><tr><th style="width:200px">Hãng xe</th><th>Các dòng xe</th><th class="text-end" style="width:140px">Trạng thái</th></tr></thead>
      <tbody>
        <?php foreach ($brands as $b): $bid = (int)$b['id']; $ms = $modelsByBrand[$bid] ?? []; ?>
        <tr>
          <td><b><?= e($b['ten']) ?></b></td>
          <td>
            <div class="d-flex flex-wrap gap-1">
              <?php if (!$ms): ?><span class="text-muted small">Chưa có dòng xe</span><?php endif; ?>
              <?php foreach ($ms as $m): ?>
                <form method="post" style="display:inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_model">
                  <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                  <button class="badge border-0 <?= (int)$m['dang_dung'] ? 'bg-primary-subtle text-primary-emphasis' : 'bg-secondary-subtle text-muted text-decoration-line-through' ?>" title="Bấm để bật/tắt"><?= e($m['ten']) ?></button>
                </form>
              <?php endforeach; ?>
            </div>
          </td>
          <td class="text-end">
            <form method="post" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_brand">
              <input type="hidden" name="id" value="<?= $bid ?>">
              <button class="btn btn-sm <?= (int)$b['dang_dung'] ? 'btn-outline-success' : 'btn-outline-secondary' ?>"><?= (int)$b['dang_dung'] ? 'Đang dùng' : 'Đã ẩn' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
