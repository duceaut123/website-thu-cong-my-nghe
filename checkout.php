<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
function esc($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money($value): string { return number_format((float)$value, 0, ',', '.').'₫'; }
function db(): PDO {
    static $connection = null;
    if ($connection === null) {
        $connection = new PDO('mysql:host=127.0.0.1;dbname=thucongviet;charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5
        ]);
    }
    return $connection;
}
function checkoutItems(): array {
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart) || !$cart) return [];
    $ids = array_values(array_filter(array_keys($cart), fn($x) => is_string($x) && strlen($x) <= 191));
    if (!$ids) return [];
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $query = db()->prepare("SELECT firebase_id, info1, info2, sale, LEFT(img, 50) AS image_hint FROM products WHERE firebase_id IN ($placeholders)");
    $query->execute($ids);
    $items = [];
    foreach ($query->fetchAll() as $product) {
        $id = $product['firebase_id'];
        $qty = min(99, max(1, (int)($cart[$id] ?? 1)));
        $original = (float)preg_replace('/[^0-9]/', '', (string)($product['info2'] ?? '0'));
        $sale = max(0, min(100, (float)($product['sale'] ?? 0)));
        $price = max(0, (int)round($original * (1 - $sale/100)));
        $img = str_starts_with((string)$product['image_hint'], 'data:image/') ? 'index.php?product_image='.rawurlencode($id) : 'images/logo.png';
        $items[] = ['id'=>$id, 'name'=>(string)($product['info1'] ?: 'Sản phẩm thủ công'), 'price'=>$price,'quantity'=>$qty, 'img'=>$img];
    }
    return $items;
}
$_SESSION['csrf_checkout'] ??= bin2hex(random_bytes(24));
$csrf = $_SESSION['csrf_checkout'];
$message = '';
$cartItems = [];
$subtotal = $discount = $total = $discountPercent = 0;
$cartCount = 0;
$paymentMethod = 'cod';
$promoCode = (string)($_SESSION['checkout_promo'] ?? '');
$formData = ['fullname'=>'', 'phone'=>'', 'address'=>''];

try {
    if (empty($_SESSION['uid'])) {
        header('Location: login.php', true, 303); exit;
    }
    $checkUser = db()->prepare('SELECT firebase_id FROM users WHERE firebase_id=? OR uid=? LIMIT 1');
    $checkUser->execute([$_SESSION['uid'], $_SESSION['uid']]);
    $userId = (string)($checkUser->fetchColumn() ?: '');
    if ($userId === '') { header('Location: login.php', true, 303); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.');
        }
        $action = (string)($_POST['action'] ?? '');
        $id = (string)($_POST['product_id'] ?? '');
        if (in_array($action, ['increase','decrease','remove'], true) && isset($_SESSION['cart'][$id])) {
            if ($action === 'remove') unset($_SESSION['cart'][$id]);
            elseif ($action === 'increase') $_SESSION['cart'][$id] = min(99, (int)$_SESSION['cart'][$id] + 1);
            else {
                $next = (int)$_SESSION['cart'][$id] - 1;
                if ($next < 1) unset($_SESSION['cart'][$id]);
                else $_SESSION['cart'][$id] = $next;
            }
            header('Location: checkout.php', true, 303); exit;
        }
        $formData = [
            'fullname'=>trim((string)($_POST['fullname'] ?? '')),
            'phone'=>trim((string)($_POST['phone'] ?? '')),
            'address'=>trim((string)($_POST['address'] ?? ''))
        ];
        $paymentMethod = ($_POST['payment_method'] ?? '') === 'qr' ? 'qr' : 'cod';
        if ($action === 'apply_promo') {
            $code = strtoupper(trim((string)($_POST['promo_code'] ?? '')));
            if ($code === '') $_SESSION['checkout_promo'] = '';
            elseif (in_array($code, ['WELCOME10','TCV10','TCV15'],true)) $_SESSION['checkout_promo'] = $code;
            else { $_SESSION['checkout_promo'] = ''; $message = 'Mã ưu đãi không hợp lệ.'; }
        }
    }
    $promoCode = (string)($_SESSION['checkout_promo'] ?? '');
    $discountPercent = ['WELCOME10'=>10,'TCV10'=>10,'TCV15'=>15][$promoCode] ?? 0;
    $cartItems = checkoutItems();
    foreach ($cartItems as $item) {
        $subtotal += $item['price'] * $item['quantity'];
        $cartCount += $item['quantity'];
    }
    $discount = (int)round($subtotal * $discountPercent/100);
    $total = $cartItems ? max(0, $subtotal + 25000 - $discount) : 0;

    if (($_POST['action'] ?? '') === 'place_order') {
        if (!$cartItems) throw new RuntimeException('Giỏ hàng trống. Vui lòng chọn sản phẩm.');
        if (mb_strlen($formData['fullname']) < 2) throw new RuntimeException('Vui lòng nhập họ tên người nhận.');
        if (!preg_match('/^[0-9+\s().-]{9,15}$/', $formData['phone'])) throw new RuntimeException('Số điện thoại không hợp lệ.');
        if (mb_strlen($formData['address']) < 5) throw new RuntimeException('Vui lòng nhập đầy đủ địa chỉ nhận hàng.');
        $orderId = 'TCV-'.date('ymdHis').'-'.strtoupper(bin2hex(random_bytes(2)));
        $orderItems = array_map(fn($p)=>['id'=>$p['id'],'name'=>$p['name'],'price'=>$p['price'],'quantity'=>$p['quantity'],'qty'=>$p['quantity']],$cartItems);
        $json = json_encode($orderItems, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO orders (firebase_id,id,orderId,maDonHang,date,customer,customerName,phone,address,userId,items,subtotal,shippingFee,discount,discountPercent,total,totalAmount,paymentMethod,isPaid,status,createdAt) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$orderId,$orderId,$orderId,$orderId,date('c'),$formData['fullname'],$formData['fullname'],$formData['phone'],$formData['address'],$userId,$json,$subtotal,25000,$discount,$discountPercent,$total,$total,$paymentMethod === 'cod' ? 'Thanh toán khi nhận hàng (COD)' : 'Chuyển khoản ngân hàng (VietQR)',0,'Chờ xử lý',time()*1000]);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        unset($_SESSION['cart'],$_SESSION['checkout_promo']);
        header('Location: kiem-tra-don-hang.php?orderId='.rawurlencode($orderId), true, 303); exit;
    }
} catch (RuntimeException $e) {
    $message = $e->getMessage();
} catch (Throwable $e) {
    error_log('[thucongviet checkout] '.$e->getMessage());
    $message = 'Không truy vấn được dữ liệu. Vui lòng kiểm tra MySQL và thử lại.';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<script src="js/notifications.js?v=3"></script>

<script>window.__TC_PRELOADED = <?php echo json_encode($preloaded ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'; ?>;</script>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Thanh toán | Thủ Công Việt</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">

<style>
:root {
    --primary: #d35400;
    --gold: #b8860b;
    --dark: #2c3e50;
    --bg: #fdfaf6;
}

* { box-sizing: border-box; }

body {
    visibility: visible;
    margin: 0;
    background: var(--bg);
    color: var(--dark);
    font-family: 'Quicksand', sans-serif;
}

.navbar {
    height: 76px;
    background: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 5%;
    box-shadow: 0 2px 10px #0000000d;
    position: sticky;
    top: 0;
    z-index: 5;
}

.logo {
    font: 700 22px 'Playfair Display';
    color: var(--primary);
    text-decoration: none;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 22px;
}

.nav-links a {
    color: var(--dark);
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
}

.cart-badge {
    background: var(--primary);
    color: #fff;
    border-radius: 20px;
    padding: 2px 7px;
    font-size: 11px;
}

.page {
    max-width: 1200px;
    margin: 28px auto;
    padding: 0 18px;
}

.crumb {
    font-size: 13px;
    color: #777;
    margin-bottom: 18px;
}

.crumb a {
    color: var(--primary);
    text-decoration: none;
}

.checkout-shell {
    background: #fff;
    max-width: 1100px;
    margin: 0 auto;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 18px 55px #00000016;
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    min-height: 620px;
}

.left-panel {
    background: #1a1a1a;
    display: flex;
    flex-direction: column;
    min-height: 620px;
    color: white;
}

.visual {
    flex: 1;
    min-height: 390px;
    background: #000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 25px;
}

#mainProductImage {
    width: 100%;
    height: 390px;
    object-fit: contain;
    background: #fff;
    display: none;
}

.visual-empty {
    color: #ddd;
    text-align: center;
    max-width: 300px;
    line-height: 1.8;
}

.visual-empty i {
    font-size: 58px;
    color: var(--gold);
    display: block;
    margin-bottom: 12px;
}

.map-panel {
    height: 145px;
    margin: 12px 15px 15px;
    border: 2px solid white;
    border-radius: 10px;
    background: #ddd;
    color: #555;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    font-size: 12px;
    padding: 12px;
}

.right-panel {
    padding: 25px 28px;
    max-height: 850px;
    overflow: auto;
}

.eyebrow {
    font-size: 12px;
    font-weight: 700;
    color: var(--gold);
    letter-spacing: 1px;
    margin: 0 0 8px;
}

h1 {
    font: 700 25px 'Playfair Display';
    margin: 0 0 14px;
    color: var(--dark);
    line-height: 1.35;
}

.info-box {
    background: #fffaf5;
    padding: 12px;
    border-radius: 10px;
    border-left: 4px solid var(--gold);
    font-size: 13px;
    line-height: 1.7;
    color: #555;
    margin-bottom: 14px;
}

.section-label {
    font-size: 13px;
    font-weight: 700;
}

.items {
    border: 1px solid #eee;
    border-radius: 10px;
    overflow: hidden;
    margin: 12px 0 15px;
}

.cart-item {
    display: flex;
    gap: 12px;
    padding: 12px;
    border-bottom: 1px dashed #ddd;
    align-items: center;
}

.cart-item:last-child { border-bottom: 0; }

.item-thumb {
    width: 64px;
    height: 64px;
    border-radius: 8px;
    background: #f5f1eb;
    object-fit: contain;
    flex-shrink: 0;
}

.item-info { flex: 1; min-width: 0; }

.item-name {
    font-size: 13px;
    font-weight: 700;
    line-height: 1.45;
}

.item-meta {
    font-size: 12px;
    color: #777;
    margin-top: 5px;
}

.item-total {
    font-size: 13px;
    font-weight: 700;
    color: var(--primary);
    white-space: nowrap;
}

.qty-control {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 8px;
    flex-wrap: wrap;
}

.qty-btn {
    width: 27px;
    height: 27px;
    border: 1px solid #e3d5c9;
    border-radius: 7px;
    background: #fff8f1;
    color: var(--primary);
    font-size: 17px;
    font-weight: 700;
    cursor: pointer;
    line-height: 1;
}

.qty-btn:hover {
    background: #fff0e2;
    border-color: var(--primary);
}

.qty-value {
    min-width: 22px;
    text-align: center;
    font-size: 13px;
    font-weight: 700;
}

.remove-item-btn {
    border: 0;
    background: transparent;
    color: #b33;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

.pay-options {
    display: flex;
    gap: 10px;
    margin: 12px 0;
}

.pay-btn {
    flex: 1;
    padding: 11px 8px;
    border: 1px solid #ddd;
    border-radius: 10px;
    background: #fff;
    cursor: pointer;
    font: 700 13px 'Quicksand';
    color: var(--dark);
}

.pay-btn.active {
    border: 2px solid var(--primary);
    color: var(--primary);
    background: #fff5eb;
}

#qr-display {
    display: none;
    text-align: center;
    margin-bottom: 10px;
    background: #fffdf9;
    padding: 15px;
    border: 1px dashed var(--gold);
    border-radius: 10px;
}

#qrImg {
    width: 140px;
    height: 140px;
    object-fit: contain;
    border: 5px solid white;
    box-shadow: 0 4px 10px #0000001a;
}

.price-box {
    background: #f8f9fa;
    padding: 14px;
    border-radius: 10px;
    border: 1px solid #eee;
    font-size: 13px;
}

.price-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin: 6px 0;
}

.total-row {
    display: flex;
    justify-content: space-between;
    border-top: 1px dashed #ccc;
    padding-top: 10px;
    margin-top: 9px;
    color: var(--primary);
    font-size: 19px;
    font-weight: 700;
}

.promo-box {
    background: #fff5eb;
    padding: 12px;
    border-radius: 10px;
    border: 1px dashed var(--gold);
    margin: 13px 0;
}

.promo-label {
    font-size: 11px;
    font-weight: 700;
    color: var(--gold);
}

.promo-row {
    display: flex;
    gap: 8px;
    margin-top: 6px;
}

input, textarea {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font: 500 13px 'Quicksand';
    outline: none;
    margin-top: 9px;
}

input:focus, textarea:focus { border-color: var(--gold); }

.small-btn {
    background: var(--gold);
    color: #fff;
    border: 0;
    border-radius: 8px;
    padding: 0 15px;
    font-weight: 700;
    cursor: pointer;
}

#promoStatus {
    font-size: 12px;
    margin-top: 5px;
    font-weight: 700;
}

.btn-confirm {
    width: 100%;
    padding: 15px;
    background: var(--primary);
    color: #fff;
    border: 0;
    border-radius: 10px;
    font: 700 15px 'Quicksand';
    cursor: pointer;
    margin-top: 13px;
}

.btn-confirm:hover { background: #a84300; }

.btn-confirm:disabled {
    opacity: .55;
    cursor: not-allowed;
}

.empty {
    padding: 22px;
    text-align: center;
    color: #777;
    font-size: 13px;
}

.back-link {
    display: block;
    text-align: center;
    margin-top: 12px;
    color: var(--primary);
    font-weight: 700;
    text-decoration: none;
    font-size: 13px;
}

/* Thông báo lỗi ngay trên trang, không hiển thị thông tin kỹ thuật/IP */
#formMessage {
    display: none;
    margin-top: 12px;
    padding: 11px 13px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

#formMessage.error {
    color: #a93226;
    background: #fff0ee;
    border: 1px solid #f2c1bb;
}

#formMessage.success {
    color: #176b3a;
    background: #eaf7ef;
    border: 1px solid #b9e4c8;
}

@media(max-width:850px) {
    .checkout-shell { grid-template-columns: 1fr; }
    .left-panel { min-height: auto; }
    .visual { min-height: 230px; }
    .visual #mainProductImage { height: 230px; }
    .map-panel { height: 90px; }
    .right-panel { max-height: none; padding: 22px 18px; }
    .nav-links { gap: 10px; }
    .nav-links a:not(.cart-link) { display: none; }
}

/* Font đồng nhất 20px cho toàn bộ nội dung trang thanh toán. */
html { font-size: 20px; }
body { font-size: 20px; line-height: 1.5; }
.navbar, .page { font-size: 20px; }
.navbar :not(i):not(svg):not(path),
.page :not(i):not(svg):not(path) {
    font-size: 20px !important;
}
/* Cân đối bố cục với văn bản 20px. */
.navbar { height: auto; min-height: 86px; gap: 18px; flex-wrap: wrap; padding: 16px 5%; }
.nav-links { gap: 16px; flex-wrap: wrap; }
.nav-links a { line-height: 1.4; }
.cart-badge { min-width: 30px; min-height: 30px; text-align: center; }
.page { max-width: 1450px; }
.checkout-shell { max-width: 1370px; grid-template-columns: minmax(0, 1fr) minmax(500px, 1.05fr); }
.right-panel { max-height: none; overflow: visible; padding: 28px; min-width: 0; }
.left-panel { min-width: 0; }
.cart-item { gap: 14px; flex-wrap: wrap; }
.item-info { flex: 1 1 220px; }
.item-total { margin-left: auto; }
.item-thumb { width: 80px; height: 80px; }
.qty-control { gap: 10px; }
.qty-btn { width: 42px; height: 42px; }
.qty-value { min-width: 28px; }
.remove-item-btn { padding: 8px 10px; }
.pay-btn { min-height: 60px; padding: 12px; }
.promo-row { align-items: stretch; }
.promo-row input { min-width: 0; flex: 1; }
.small-btn { min-height: 54px; padding: 8px 16px; }
input:not([type=hidden]):not([type=checkbox]), textarea { min-height: 54px; padding: 12px 14px; }
textarea { min-height: 110px; }
.btn-confirm { min-height: 60px; }
.price-row, .total-row { align-items: baseline; flex-wrap: wrap; }
#formMessage { line-height: 1.6; }
@media (max-width: 1050px) {
    .checkout-shell { grid-template-columns: 1fr; }
    .left-panel { min-height: auto; }
    .right-panel { padding: 24px; }
}
@media (max-width: 600px) {
    .navbar { padding: 14px 4%; }
    .page { padding: 0 10px; }
    .right-panel { padding: 18px 14px; }
    .pay-options { flex-wrap: wrap; }
    .pay-btn { flex: 1 1 180px; }
    .promo-row { flex-wrap: wrap; }
    .small-btn { padding: 12px 18px; }
}

</style>

<script>window.TC_INITIAL_ACCOUNT_UID = <?= json_encode((string)($_SESSION['uid'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="auth_session_sync.js?v=2" defer></script>
</head>

<body>
<nav class="navbar">
    <a href="index.php" class="logo">
        <i class="fas fa-crown"></i> THỦ CÔNG VIỆT
    </a>

    <div class="nav-links">
        <a href="index.php">TRANG CHỦ</a>
        <a href="san-pham.php">SẢN PHẨM</a>
        <a href="kiem-tra-don-hang.php">TRA CỨU ĐƠN</a>
        <a class="cart-link" href="checkout.php" aria-label="Giỏ hàng">
            <i class="fas fa-shopping-cart"></i>
            <span class="cart-badge cart-count" id="cartCount"><?= (int)$cartCount ?></span>
        </a>
    </div>
</nav>

<main class="page">
    <div class="crumb">
        <a href="index.php">Trang chủ</a> / Thanh toán
    </div>

    <section class="checkout-shell">
        <div class="left-panel">
            <div class="visual">
                <img id="mainProductImage" alt="Ảnh sản phẩm" <?php if ($cartItems): ?>src="<?= esc($cartItems[0]['img']) ?>" style="display:block"<?php endif; ?>>
                <div class="visual-empty" id="visualEmpty" <?php if ($cartItems): ?>style="display:none"<?php endif; ?>>
                    <i class="fas fa-gem"></i>
                    <strong>THỦ CÔNG VIỆT</strong><br>
                    Ảnh tác phẩm trong giỏ hàng sẽ hiển thị tại đây.
                </div>
            </div>

            <div class="map-panel">
                <div>
                    <i class="fas fa-map-marker-alt"
                       style="font-size:25px;color:#b8860b"></i><br>
                    Thông tin giao hàng<br>
                    <span>Vui lòng nhập địa chỉ nhận hàng ở khung bên phải.</span>
                </div>
            </div>
        </div>

        <div class="right-panel">
            <p class="eyebrow">
                <i class="fas fa-shopping-bag"></i> HOÀN TẤT ĐƠN HÀNG
            </p>

            <h1>Thông tin thanh toán</h1>

            <div class="info-box">
                <b>Đặt hàng an toàn</b><br>
                Kiểm tra sản phẩm, số lượng và tổng tiền trước khi xác nhận đơn hàng.
            </div>

            <div class="section-label">Sản phẩm trong giỏ hàng</div>
            <div id="cartItems" class="items">
                <?php if (!$cartItems): ?>
                <div class="empty">Giỏ hàng đang trống. <a href="san-pham.php">Chọn sản phẩm</a></div>
                <?php else: foreach ($cartItems as $item): ?>
                <div class="cart-item">
                  <img class="item-thumb" src="<?= esc($item['img']) ?>" alt="<?= esc($item['name']) ?>" loading="lazy" onerror="this.src='images/logo.png'">
                  <div class="item-info">
                    <div class="item-name"><?= esc($item['name']) ?></div>
                    <div class="item-meta"><?= money($item['price']) ?> × <?= $item['quantity'] ?></div>
                    <form method="post" class="qty-control">
                      <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
                      <input type="hidden" name="product_id" value="<?= esc($item['id']) ?>">
                      <button type="submit" class="qty-btn" name="action" value="decrease" aria-label="Giảm số lượng">−</button>
                      <span class="qty-value"><?= $item['quantity'] ?></span>
                      <button type="submit" class="qty-btn" name="action" value="increase" aria-label="Tăng số lượng">+</button>
                      <button type="submit" class="remove-item-btn" name="action" value="remove">Xóa</button>
                    </form>
                  </div>
                  <span class="item-total"><?= money($item['price'] * $item['quantity']) ?></span>
                </div>
                <?php endforeach; endif; ?>
            </div>

            <form id="checkoutForm" method="post">
            <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
            <input type="hidden" name="payment_method" id="paymentMethod" value="<?= esc($paymentMethod) ?>">
            <div class="pay-options">
                <button type="button" class="pay-btn active" id="btnCOD">
                    <i class="fas fa-money-bill-wave"></i> Tiền mặt
                </button>
                <button type="button" class="pay-btn" id="btnQR">
                    <i class="fas fa-qrcode"></i> Quét mã QR
                </button>
            </div>

            <div id="qr-display">
                <p style="margin:0;font-weight:bold;color:#d35400;">CAKE BY VPBANK</p>
                <p style="margin:5px 0;font-size:16px;font-weight:bold;">Đới Sỹ Mạnh</p>
                <img id="qrImg" src="" alt="Mã QR thanh toán">
                <p style="font-size:11px;color:#555;margin-top:5px;">
                    Nội dung: <span id="qrInfo" style="font-weight:bold;"></span>
                </p>
            </div>

            <div class="price-box">
                <div class="price-row">
                    <span>Giá vật phẩm:</span><b id="subtotal"><?= money($subtotal) ?></b>
                </div>
                <div class="price-row">
                    <span>Phí ship:</span><b id="shipping"><?= money($cartItems ? 25000 : 0) ?></b>
                </div>
                <div class="price-row" id="discountRow" style="color:#219653;<?= $discountPercent ? '' : 'display:none;' ?>">
                    <span>Ưu đãi:</span><b id="discountAmount">-<?= money($discount) ?></b>
                </div>
                <div class="total-row">
                    <span>TỔNG CỘNG:</span><span id="total"><?= money($total) ?></span>
                </div>
            </div>

            <div class="promo-box">
                <div class="promo-label">MÃ ƯU ĐÃI</div>
                <div class="promo-row">
                    <input id="promoInput" name="promo_code" value="<?= esc($promoCode) ?>" type="text"
                           placeholder="Nhập mã giảm giá..." style="margin:0">
                    <button class="small-btn" type="submit" form="checkoutForm" name="action" value="apply_promo">ÁP DỤNG</button>
                </div>
                <div id="promoStatus"><?= $discountPercent ? "Đã áp dụng mã giảm giá (".(int)$discountPercent."%)." : "" ?></div>
            </div>

            <input id="fullname" name="fullname" value="<?= esc($formData['fullname']) ?>" type="text" autocomplete="name"
                   placeholder="Họ tên người nhận...">
            <input id="phone" name="phone" value="<?= esc($formData['phone']) ?>" type="tel" autocomplete="tel"
                   placeholder="Số điện thoại...">
            <textarea id="address" name="address" rows="2" autocomplete="street-address" minlength="5" required
                      placeholder="Địa chỉ giao hàng chính xác..."><?= esc($formData['address']) ?></textarea>
            <label style="display:flex;align-items:center;gap:8px;font-size:12px;margin-top:10px;color:#555">
                <input id="saveCustomerInfo" name="save_customer_info" value="1" type="checkbox" checked
                       style="width:auto;margin:0">
                Lưu thông tin giao hàng cho lần mua sau
            </label>

            <?php if ($message): ?><div id="formMessage" class="error" style="display:block" role="alert"><?= esc($message) ?></div><?php endif; ?>

            <button class="btn-confirm" id="confirmOrder" type="submit" name="action" value="place_order" <?= !$cartItems ? 'disabled' : '' ?>>
                XÁC NHẬN ĐẶT HÀNG
            </button>

            </form>
            <a class="back-link" href="index.php">
                <i class="fas fa-arrow-left"></i> Tiếp tục mua sắm
            </a>
        </div>
    </section>
</main>


<script>
const btnCOD = document.getElementById('btnCOD');
const btnQR = document.getElementById('btnQR');
function payment(method) {
  document.getElementById('paymentMethod').value = method;
  btnCOD.classList.toggle('active', method === 'cod');
  btnQR.classList.toggle('active', method === 'qr');
  document.getElementById('qr-display').style.display = method === 'qr' ? 'block' : 'none';
  if (method === 'qr') {
    const amount = <?= (int)$total ?>;
    const content = 'THANH TOAN ThuCongViet';
    document.getElementById('qrImg').src = 'https://img.vietqr.io/image/CAKE-0386353789-compact2.png?amount='+amount+'&addInfo='+encodeURIComponent(content)+'&accountName=DOI%20SY%20MANH';
    document.getElementById('qrInfo').textContent = content;
  }
}
btnCOD.addEventListener('click', () => payment('cod'));
btnQR.addEventListener('click', () => payment('qr'));
payment(<?= json_encode($paymentMethod) ?>);
</script>
<?php require __DIR__ . '/chatbot_widget.php'; ?>
</body>
</html>
