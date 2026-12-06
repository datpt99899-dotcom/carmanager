</main>
<footer class="app-footer">
  <div><b>Thủ Đô Car</b> <span class="sep">•</span> Uy tín • Chất lượng • Minh bạch</div>
  <div>© <?= date('Y') ?> Showroom Thủ Đô Car <span class="sep">•</span> Hotline <?= e(showroom_info()['phone']) ?></div>
</footer>
</div><!-- /.app-main -->
</div><!-- /.app-shell -->
<?php
$__p2 = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$__h2 = !preg_match('#/(cars|customers|transactions|spa|reports|purchases|finance|admin|auth|inventory)/#', $__p2);
$__a2 = fn(string $s) => strpos($__p2, '/' . $s . '/') !== false ? 'is-active' : '';
if (current_user()): ?>
<nav class="bottom-nav" aria-label="Điều hướng nhanh">
  <a class="<?= $__h2 ? 'is-active' : '' ?>" href="<?= url('index.php') ?>"><i class="bi bi-grid-1x2-fill"></i>Tổng quan</a>
  <?php if (can('xe.xem')): ?><a class="<?= $__a2('cars') ?>" href="<?= url('cars/index.php') ?>"><i class="bi bi-car-front-fill"></i>Kho xe</a><?php endif; ?>
  <?php if (can('gd.xem')): ?><a class="<?= $__a2('transactions') ?>" href="<?= url('transactions/index.php') ?>"><i class="bi bi-cart-check-fill"></i>Bán hàng</a><?php endif; ?>
  <?php if (can('kh.xem')): ?><a class="<?= $__a2('customers') ?>" href="<?= url('customers/index.php') ?>"><i class="bi bi-people-fill"></i>Khách</a><?php endif; ?>
  <button type="button" id="sbToggle2"><i class="bi bi-list"></i>Menu</button>
</nav>
<?php endif; ?>
<div class="toast-wrap" id="toastWrap"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= url('assets/ui.js') ?>?v=5"></script>
<script>
window.currencyFormat = n => new Intl.NumberFormat('vi-VN').format(Number(n||0));
(function(){
  var root = document.documentElement;
  function applyChartTheme(){
    if (!window.Chart) return;
    var dark = root.getAttribute('data-bs-theme') !== 'light';
    Chart.defaults.color = dark ? '#9db1d8' : '#51617f';
    Chart.defaults.borderColor = dark ? 'rgba(96,150,255,.16)' : 'rgba(30,70,160,.12)';
    Chart.defaults.font.family = "Inter, system-ui, sans-serif";
  }
  applyChartTheme();
  function syncThemeIcon(){
    var b = document.getElementById('themeToggle'); if(!b) return;
    var dark = root.getAttribute('data-bs-theme') !== 'light';
    b.innerHTML = dark ? '<i class="bi bi-moon-stars-fill"></i>' : '<i class="bi bi-sun-fill"></i>';
    document.querySelectorAll('[data-theme-set]').forEach(function(x){ x.classList.toggle('on', x.dataset.themeSet === (dark ? 'dark' : 'light')); });
  }
  window.setTdcTheme = function(t){
    root.setAttribute('data-bs-theme', t);
    try { localStorage.setItem('tdc-theme', t); } catch(e) {}
    syncThemeIcon();
    // biểu đồ đã vẽ sẽ lấy màu mới khi tải lại; tải lại nhẹ để đồng bộ
    if (window.Chart && document.querySelector('canvas')) location.reload();
  };
  syncThemeIcon();
  var tb = document.getElementById('themeToggle');
  if (tb) tb.addEventListener('click', function(){ setTdcTheme(root.getAttribute('data-bs-theme') === 'light' ? 'dark' : 'light'); });
  document.querySelectorAll('[data-theme-set]').forEach(function(x){ x.addEventListener('click', function(){ setTdcTheme(x.dataset.themeSet); }); });
  function sbToggle(){ document.body.classList.toggle('sb-open'); }
  ['sbToggle','sbToggle2'].forEach(function(id){ var el = document.getElementById(id); if (el) el.addEventListener('click', sbToggle); });
  var bd = document.getElementById('sbBackdrop'); if (bd) bd.addEventListener('click', sbToggle);
  document.querySelectorAll('.sidebar a.sb-link[href]:not([data-bs-toggle]), .sidebar .sb-sub a').forEach(function(a){ a.addEventListener('click', function(){ document.body.classList.remove('sb-open'); }); });
})();

window.showToast = function(type, message){
  const wrap = document.getElementById('toastWrap');
  if(!wrap || !message) return;
  const icon = type === 'success' ? 'bi-check2-circle' : (type === 'error' ? 'bi-x-circle' : 'bi-info-circle');
  const card = document.createElement('div');
  card.className = 'toast-card ' + (type || 'info');
  const ic = document.createElement('div'); ic.className = 'icon'; ic.innerHTML = '<i class="bi ' + icon + '"></i>';
  const body = document.createElement('div');
  const title = document.createElement('div'); title.className = 'fw-bold mb-1'; title.textContent = 'Thông báo';
  const text = document.createElement('div'); text.textContent = String(message); // textContent: chống XSS (thông báo có thể chứa biển số/tên do người dùng nhập)
  body.appendChild(title); body.appendChild(text); card.appendChild(ic); card.appendChild(body);
  wrap.appendChild(card);
  const life = type === 'error' ? 10000 : 3600; // lỗi cần đọc kỹ nên hiện lâu hơn
  setTimeout(()=>{card.style.opacity='0';card.style.transform='translateY(-6px)';}, life - 400);
  setTimeout(()=>card.remove(), life);
};
<?php if ($msg = flash_get('success')): ?>showToast('success', <?= json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);<?php endif; ?>
<?php if ($msg = flash_get('error')): ?>showToast('error', <?= json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);<?php endif; ?>
<?php if ($msg = flash_get('info')): ?>showToast('info', <?= json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);<?php endif; ?>

document.addEventListener('DOMContentLoaded', function(){
  const buy = document.querySelector('[name="giamua_vao"]');
  const spa = document.querySelector('[name="tongchiphi_spa"]');
  const cost = document.querySelector('[name="giavon"]');
  function recalc(){
    if(!buy || !spa || !cost) return;
    const p = window.tdcParseMoney || (x => parseFloat(x.value||0) || 0);
    cost.value = p(buy) + p(spa);
    if (window.tdcFormatMoneyInput) window.tdcFormatMoneyInput(cost);
  }
  if (buy && spa && cost) {
    buy.addEventListener('input', recalc); spa.addEventListener('input', recalc);
  }
  const imageInput = document.querySelector('[name="hinhanh"]');
  const imageFileInput = document.querySelector('[name="hinhanh_file"]');
  const preview = document.getElementById('imagePreview');
  if (preview && (imageInput || imageFileInput)) {
    const emptyPreview = () => {
      preview.innerHTML = `<div class="text-center"><div class="empty-icon mx-auto"><i class="bi bi-image"></i></div><div class="preview-note">Tải ảnh xe hoặc nhập đường dẫn ảnh</div></div>`;
    };
    const renderFromText = () => {
      const src = imageInput ? imageInput.value.trim() : '';
      if (src) {
        preview.textContent = ''; const im = document.createElement('img'); im.src = src; im.alt = 'preview'; im.className = 'thumb-lg';
    const nt = document.createElement('div'); nt.className = 'preview-note mt-2'; nt.textContent = 'Xem ảnh xe'; preview.append(im, nt);
      } else {
        emptyPreview();
      }
    };
    const renderFromFile = file => {
      if (!file) return renderFromText();
      const reader = new FileReader();
      reader.onload = e => {
        preview.innerHTML = `<img src="${e.target.result}" alt="preview" class="thumb-lg"><div class="preview-note mt-2">Ảnh sẽ được tải lên khi lưu xe</div>`;
      };
      reader.readAsDataURL(file);
    };
    if (imageInput) imageInput.addEventListener('input', () => {
      if (imageFileInput && imageFileInput.files && imageFileInput.files[0]) return;
      renderFromText();
    });
    if (imageFileInput) imageFileInput.addEventListener('change', () => {
      renderFromFile(imageFileInput.files && imageFileInput.files[0] ? imageFileInput.files[0] : null);
    });
    if (imageFileInput && imageFileInput.files && imageFileInput.files[0]) {
      renderFromFile(imageFileInput.files[0]);
    } else {
      renderFromText();
    }
  }
  document.querySelectorAll('[data-password-toggle]').forEach(btn=>{
    btn.addEventListener('click', function(){
      const target = document.getElementById(this.dataset.passwordToggle);
      if (!target) return;
      target.type = target.type === 'password' ? 'text' : 'password';
      this.innerHTML = target.type === 'password' ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
    });
  });
});
</script>
</body>
</html>
