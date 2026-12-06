<?php
// Unit test độc lập (không cần DB) cho các hàm tài chính, định dạng tiền, phân trang và kiểm tra mật khẩu.
// Chạy: php tests/unit_finance.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/views_data.php';

$pass = 0;
$fail = 0;

function assertEq($actual, $expected, string $label): void {
    global $pass, $fail;
    if ($actual === $expected) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "[FAIL] $label\n  Expected: " . var_export($expected, true) . "\n  Actual  : " . var_export($actual, true) . "\n");
    }
}

function assertFloatEq(?float $actual, ?float $expected, string $label, float $eps = 0.001): void {
    global $pass, $fail;
    if (($actual === null && $expected === null) || ($actual !== null && $expected !== null && abs($actual - $expected) <= $eps)) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "[FAIL] $label\n  Expected: " . var_export($expected, true) . "\n  Actual  : " . var_export($actual, true) . "\n");
    }
}

// 1. money() — chuẩn hóa tỷ / triệu / nghìn
assertEq(money(0), '0', 'money(0)');
assertEq(money(500000), '500 nghìn', 'money(500k)');
assertEq(money(3500000), '3 triệu 500 nghìn', 'money(3.5M)');
assertEq(money(1290000000), '1 tỷ 290 triệu', 'money(1.29B)');
assertEq(money(2005500000), '2 tỷ 5 triệu 500 nghìn', 'money(2.0055B)');
assertEq(money(-45000000), '-45 triệu', 'money(-45M)');
assertEq(money(9), '9 đ', 'money(9 đ lẻ)');
assertEq(money(1250), '1.250 đ', 'money(1.250 đ không chẵn nghìn)');

// 2. money_compact() — hiển thị KPI rút gọn
assertEq(money_compact(0), '0', 'money_compact(0)');
assertEq(money_compact(1250000000), '1,25 tỷ', 'money_compact(1.25B)');
assertEq(money_compact(350000000), '350 tr', 'money_compact(350M)');
assertEq(money_compact(500000), '500 nghìn', 'money_compact(500k)');
assertEq(money_compact(-250000000), '-250 tr', 'money_compact(-250M)');

// 3. parse_money_input() — đọc số tiền từ form
assertFloatEq(parse_money_input('950.000.000'), 950000000.0, 'parse dotted 950M');
assertFloatEq(parse_money_input('3.500.000'), 3500000.0, 'parse dotted 3.5M');
assertFloatEq(parse_money_input('45000000'), 45000000.0, 'parse plain 45M');
assertEq(parse_money_input(''), null, 'parse empty => null');
assertEq(parse_money_input('abc'), null, 'parse invalid => null');

// 4. doc_code()
assertEq(doc_code('PB', 8), 'PB-008', 'doc_code PB-008');
assertEq(doc_code('XE', 1234), 'XE-1234', 'doc_code XE-1234');
assertEq(doc_code('PN', 0), '', 'doc_code(0) empty');

// 5. password_errors()
assertEq(count(password_errors('111111', 'sales')) > 0, true, 'pw too short rejected');
assertEq(count(password_errors('1234567890', 'sales')) > 0, true, 'pw common rejected');
assertEq(count(password_errors('nhanviensales', 'nhanviensales')) > 0, true, 'pw equals username rejected');
assertEq(password_errors('ThuDoCar@2026!', 'sales'), [], 'strong pw accepted');

// 6. paginate_info()
$_GET = ['page' => '0'];
$p0 = paginate_info(0, 20);
assertEq($p0['page'], 1, 'paginate empty page=1');
assertEq($p0['pages'], 1, 'paginate empty pages=1');
assertEq($p0['from'], 0, 'paginate empty from=0');

$_GET = ['page' => '99'];
$pMax = paginate_info(55, 20);
assertEq($pMax['page'], 3, 'paginate clamp max page=3');
assertEq($pMax['offset'], 40, 'paginate page 3 offset=40');
assertEq($pMax['from'], 41, 'paginate page 3 from=41');
assertEq($pMax['to'], 55, 'paginate page 3 to=55');

// 7. purchase_calc_margins() — công thức dự toán thu mua
$m1 = purchase_calc_margins([
    'gia_dexuat_mua'   => 1000000000,
    'gia_ban_kyvong'   => 1200000000,
    'chiphi_sau_mua'   => 20000000,
    'chiphi_ban'       => 15000000,
    'chiphi_von_thue'  => 10000000,
    'loinhuan_muctieu' => 100000000,
]);
assertFloatEq($m1['max_buy'], 1055000000.0, 'max_buy = 1.055B');
assertFloatEq($m1['gross'], 180000000.0, 'gross = 180M');
assertFloatEq($m1['net'], 155000000.0, 'net = 155M');
assertFloatEq($m1['roi'], 180000000.0 / 1020000000.0 * 100.0, 'roi ~ 17.647%');

$mZero = purchase_calc_margins(['gia_dexuat_mua' => 0, 'gia_ban_kyvong' => 0, 'chiphi_sau_mua' => 0]);
assertEq($mZero['roi'], null, 'roi null when denominator is 0');

// 8. sale_calc_profit() — lợi nhuận thực tế đơn bán
assertFloatEq(sale_calc_profit(1290000000.0, 1140000000.0, 11500000.0), 138500000.0, 'sale profit normal');
assertFloatEq(sale_calc_profit(500000000.0, 510000000.0, 5000000.0), -15000000.0, 'sale profit loss');

echo "UNIT_FINANCE: PASS=$pass, FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
