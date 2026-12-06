// Thủ Đô Car UI Enhancer: Ô nhập tiền tự tách dấu chấm + đọc số thành chữ tiếng Việt + Tooltip hướng dẫn gọn.
(function () {
  'use strict';

  var MONEY_NAMES = new Set([
    'giamua_vao', 'giaban_dukien', 'giavon', 'tongchiphi_spa',
    'gia_moi', 'giaban_chot', 'tiencoc_ban', 'tien_vay', 'sotien',
    'giamua_thucte', 'thanhtoan_ngay', 'giachao',
    'gia_dexuat_mua', 'gia_ban_kyvong', 'chiphi_sau_mua', 'chiphi_ban', 'chiphi_von_thue', 'loinhuan_muctieu',
    'tongchiphi_dukien', 'ngansach_tu', 'ngansach_den',
    'chiphi_thucte[]', 'hm_chiphi[]'
  ]);

  function parseRawDigits(val) {
    if (val === null || val === undefined) return '';
    var s = String(val).trim();
    if (s === '') return '';
    // Nếu là số thập phân từ DB kiểu "497000000.00" thì bỏ phần .00
    s = s.replace(/\.00$/, '');
    return s.replace(/[^\d]/g, '');
  }

  function formatDots(digits) {
    if (!digits) return '';
    digits = digits.replace(/^0+(?=\d)/, '');
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function readMoneyVN(digits) {
    if (!digits) return '';
    var n = Number(digits);
    if (!isFinite(n) || n <= 0) return '';
    var ty = Math.floor(n / 1000000000);
    var trieu = Math.floor((n % 1000000000) / 1000000);
    var nghin = Math.floor((n % 1000000) / 1000);
    var le = n % 1000;
    var parts = [];
    if (ty > 0) parts.push(ty + ' tỷ');
    if (trieu > 0) parts.push(trieu + ' triệu');
    if (nghin > 0 && ty === 0) parts.push(nghin + ' nghìn');
    if (parts.length === 0 && le > 0) parts.push(le + ' đồng');
    else if (parts.length > 0) parts.push('đồng');
    return '≈ ' + parts.join(' ');
  }

  window.tdcParseMoney = function (elOrVal) {
    var v = (elOrVal && typeof elOrVal === 'object') ? elOrVal.value : elOrVal;
    var d = parseRawDigits(v);
    return d ? Number(d) : 0;
  };

  window.tdcFormatMoneyInput = function (inp) {
    var d = parseRawDigits(inp.value);
    inp.value = d ? formatDots(d) : '';
    if (inp._moneyHint) inp._moneyHint.textContent = inp.readOnly ? '' : readMoneyVN(d);
  };

  function enhanceMoneyInput(inp) {
    if (inp.dataset.tdcMoneyBound === '1') return;
    inp.dataset.tdcMoneyBound = '1';

    if (inp.type === 'number') {
      try { inp.type = 'text'; } catch (e) {}
    }
    inp.setAttribute('inputmode', 'numeric');
    inp.setAttribute('autocomplete', 'off');
    if (inp.placeholder && /^VD:\s*\d{6,}$/i.test(inp.placeholder.trim())) {
      var pd = parseRawDigits(inp.placeholder);
      if (pd) inp.placeholder = 'VD: ' + formatDots(pd);
    }

    if (!inp.readOnly && !inp.classList.contains('form-control-sm')) {
      var hint = document.createElement('div');
      hint.className = 'money-hint';
      inp.insertAdjacentElement('afterend', hint);
      inp._moneyHint = hint;
    }

    window.tdcFormatMoneyInput(inp);

    inp.addEventListener('input', function () {
      var pos = inp.selectionStart || 0;
      var digitsBefore = parseRawDigits(inp.value.slice(0, pos)).length;
      var raw = parseRawDigits(inp.value);
      var formatted = formatDots(raw);
      inp.value = formatted;
      if (inp._moneyHint) inp._moneyHint.textContent = readMoneyVN(raw);

      // Giữ vị trí con trỏ tự nhiên sau khi chèn dấu chấm
      if (document.activeElement === inp) {
        var newPos = 0, seen = 0;
        while (newPos < formatted.length && seen < digitsBefore) {
          if (/\d/.test(formatted[newPos])) seen++;
          newPos++;
        }
        try { inp.setSelectionRange(newPos, newPos); } catch (e) {}
      }
    });
  }

  function scanMoneyInputs(root) {
    (root || document).querySelectorAll('input').forEach(function (inp) {
      if (inp.type === 'hidden' || inp.type === 'date' || inp.type === 'file' || inp.type === 'checkbox' || inp.type === 'radio') return;
      if (inp.hasAttribute('data-money') || MONEY_NAMES.has(inp.name) || inp.classList.contains('spa-cost')) {
        enhanceMoneyInput(inp);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    scanMoneyInputs(document);

    // Tự động kích hoạt cho các dòng thêm động (hạng mục spa, hạng mục kiểm định)
    var obs = new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
          if (n && n.nodeType === 1) scanMoneyInputs(n);
        });
      });
    });
    obs.observe(document.body, { childList: true, subtree: true });

    // Trước khi gửi form lên server: chuyển "950.000.000" về "950000000" để tương thích 100% với backend
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.querySelectorAll) return;
      form.querySelectorAll('input[data-tdc-money-bound="1"]').forEach(function (inp) {
        inp.value = parseRawDigits(inp.value);
      });
    }, true);

    // Nút thu gọn / mở rộng Sidebar bên trái (lưu vào localStorage)
    var sbMiniBtn = document.getElementById('sbMiniToggle');
    if (sbMiniBtn) {
      sbMiniBtn.addEventListener('click', function () {
        var on = document.documentElement.classList.toggle('sb-mini');
        try { localStorage.setItem('tdc-sb-mini', on ? '1' : '0'); } catch (e) {}
      });
    }

    // Kích hoạt Bootstrap Tooltip cho các icon hướng dẫn (?)
    if (window.bootstrap && bootstrap.Tooltip) {
      document.querySelectorAll('[data-bs-toggle="tooltip"], .help-tip[title]').forEach(function (el) {
        new bootstrap.Tooltip(el);
      });
    }
  });
})();
