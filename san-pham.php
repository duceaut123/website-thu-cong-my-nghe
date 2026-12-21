<?php
require __DIR__ . '/bootstrap.php';
// Giỏ hàng dùng chung PHP Session với index.php và checkout.php.
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION['csrf_catalog'] ??= bin2hex(random_bytes(24));
$csrfCatalog = $_SESSION['csrf_catalog'];
$catalogNotice = (string)($_SESSION['catalog_notice'] ?? '');
unset($_SESSION['catalog_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['catalog_action'])) {
    $ajax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    $respondCart = static function (int $status, string $text, int $count = 0) use ($ajax): void {
        if ($ajax) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok'=>$status < 400, 'message'=>$text, 'count'=>$count], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $_SESSION['catalog_notice'] = $text;
        header('Location: san-pham.php', true, 303);
        exit;
    };
    $action = (string)$_POST['catalog_action'];
    if (!hash_equals($csrfCatalog, (string)($_POST['csrf_catalog'] ?? ''))) {
        $respondCart(403, 'Phiên không hợp lệ. Hãy tải lại trang.');
    }
    if (!in_array($action, ['add_cart', 'buy_now'], true)) $respondCart(400, 'Thao tác không hợp lệ.');
    if (empty($_SESSION['uid'])) {
        if ($ajax) $respondCart(401, 'Vui lòng đăng nhập trước khi mua hàng.');
        $_SESSION['redirectAfterLogin'] = 'san-pham.php';
        header('Location: login.php', true, 303);
        exit;
    }
    try {
        require_once __DIR__ . '/config/db.php';
        $conn = tc_db();
        $checkUser = $conn->prepare('SELECT firebase_id FROM users WHERE firebase_id=? OR uid=? LIMIT 1');
        $checkUser->execute([(string)$_SESSION['uid'], (string)$_SESSION['uid']]);
        if (!$checkUser->fetchColumn()) {
            if ($ajax) $respondCart(401, 'Vui lòng đăng nhập lại.');
            header('Location: login.php', true, 303);
            exit;
        }
        $id = trim((string)($_POST['product_id'] ?? ''));
        $qty = max(1, min(99, (int)($_POST['quantity'] ?? 1)));
        if ($id === '' || strlen($id) > 191) $respondCart(422, 'Mã sản phẩm không hợp lệ.');
        $productCheck = $conn->prepare('SELECT firebase_id FROM products WHERE firebase_id=? LIMIT 1');
        $productCheck->execute([$id]);
        if (!$productCheck->fetchColumn()) $respondCart(404, 'Sản phẩm không tồn tại trong MySQL.');
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) $_SESSION['cart'] = [];
        $_SESSION['cart'][$id] = min(99, max(0, (int)($_SESSION['cart'][$id] ?? 0)) + $qty);
        $count = array_sum(array_map('intval', $_SESSION['cart']));
        if ($action === 'buy_now') {
            header('Location: checkout.php', true, 303);
            exit;
        }
        $respondCart(200, 'Đã thêm sản phẩm vào giỏ hàng!', $count);
    } catch (Throwable $e) {
        error_log('[san-pham cart] '.$e->getMessage());
        $respondCart(500, 'Không thể thêm sản phẩm. Vui lòng kiểm tra kết nối MySQL.');
    }
}
$catalogCartCount = array_sum(array_map('intval', (array)($_SESSION['cart'] ?? [])));
// Đọc danh mục trực tiếp từ MySQL; không phụ thuộc kết nối JS giả lập Firebase.
$catalogProducts = [];
$catalogError = '';
try {
    require_once __DIR__ . '/config/db.php';
    $pdoCatalog = tc_db();
    // Chỉ lấy dữ liệu hiển thị; ảnh Base64 được phục vụ riêng qua image.php.
    $stmtCatalog = $pdoCatalog->query('SELECT firebase_id, info1, info2, info3, info4, category, `desc`, sale, LEFT(img, 300) AS image_hint FROM products ORDER BY firebase_id DESC');
    foreach ($stmtCatalog as $product) {
        $id = (string)$product['firebase_id'];
        $hint = (string)($product['image_hint'] ?? '');
        if (str_starts_with($hint, 'data:image/')) {
            $img = 'index.php?product_image='.rawurlencode($id);
        } elseif (preg_match('~^(?:https?://|images/|uploads/)~i', $hint)) {
            $img = $hint;
        } else {
            $img = 'images/logo.png';
        }
        $catalogProducts[] = [
            'id'=>$id,
            'info1'=>(string)($product['info1'] ?? ''),
            'info2'=>(float)preg_replace('/[^0-9.]/', '', (string)($product['info2'] ?? '0')),
            'info3'=>(string)($product['info3'] ?? ''),
            'info4'=>(string)($product['info4'] ?? ''),
            'category'=>(string)($product['category'] ?? ''),
            'desc'=>(string)($product['desc'] ?? ''),
            'sale'=>(float)($product['sale'] ?? 0),
            'img'=>$img,
        ];
    }
} catch (Throwable $e) {
    error_log('[san-pham MySQL] '.$e->getMessage());
    $catalogError = 'Không tải được danh sách sản phẩm. Vui lòng kiểm tra kết nối MySQL và database thucongviet.';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thủ Công Việt - Tinh Hoa Nghệ Nhân</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@500;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />

    <script src="https://cdnjs.cloudflare.com/ajax/libs/openseadragon/4.1.0/openseadragon.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <style>
        :root { --primary: #d35400; --gold: #b8860b; --dark: #2c3e50; --bg: #fdfaf6; --white: #ffffff; }
        body { font-family: 'Quicksand', sans-serif; margin: 0; background: var(--bg); color: var(--dark); overflow-x: hidden; }

        /* --- NAVBAR --- */
        .navbar { background: #fff; height: 80px; display: flex; align-items: center; justify-content: space-between; padding: 0 5%; position: sticky; top: 0; z-index: 1000; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .logo { font-family: 'Playfair Display'; font-size: 22px; color: var(--primary); font-weight: bold; text-decoration: none; }
        .nav-links { display: flex; gap: 20px; align-items: center; }
        .nav-item { text-decoration: none; color: var(--dark); font-weight: 700; font-size: 14px; transition: 0.3s; }
        .nav-item:hover { color: var(--primary); }
        .cart-link { display:inline-flex; align-items:center; gap:8px; text-decoration:none; color:var(--primary); font-weight:800; padding:9px 13px; border:1px solid #f0d7c8; border-radius:10px; background:#fff8f2; }
        .cart-badge { display:inline-flex; min-width:20px; height:20px; align-items:center; justify-content:center; border-radius:20px; background:var(--primary); color:#fff; font-size:11px; padding:0 4px; box-sizing:border-box; }
        .product-actions {
            display: flex;
            align-items: stretch;
            gap: 8px;
            padding: 0 12px 15px;
        }
        .product-actions button,
        .modal-cart-actions button {
            flex: 1 1 0;
            min-width: 0;
            min-height: 44px;
            box-sizing: border-box;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            text-align: center;
            white-space: normal;
            overflow-wrap: anywhere;
            line-height: 1.3;
            border: 0;
            border-radius: 8px;
            padding: 9px 8px;
            cursor: pointer;
            font: 700 12px 'Quicksand', sans-serif;
        }
        .product-actions button i,
        .modal-cart-actions button i { flex: 0 0 auto; }
        .btn-add-cart { background:#fff2e8; color:var(--primary); border:1px solid #efc7ad !important; }
        .btn-buy-now { background:var(--primary); color:white; }
        .modal-cart-actions { display:flex; align-items:stretch; gap:10px; margin:16px 0; }
        .modal-cart-actions button { min-height:48px; font-size:14px; padding:12px 10px; }
        .collection-box { padding: 8px 12px; border-radius: 8px; border: 2px solid var(--primary); font-weight: 700; color: var(--primary); outline: none; cursor: pointer; background: white; }


        .product-actions form{display:flex;flex:1 1 0;min-width:0;margin:0}
        .product-actions form button{width:100%;min-width:0}
        .image-buy-form{display:block;margin:0;width:100%}
        .image-buy-button{display:block;width:100%;padding:0;border:0;background:white;cursor:pointer}
        .image-buy-button img{display:block;width:100%;height:250px;object-fit:contain}
        .product-name-button{display:block;border:0;background:transparent;width:100%;padding:0;min-height:40px;text-align:center;color:inherit;font:700 15px 'Quicksand',sans-serif;cursor:pointer}
        .product-name-button:hover{color:#d35400}

        /* --- GRID & CARD --- */
        .product-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 25px; padding: 30px 5%; min-height: 50vh; }
        .p-card { background: var(--white); border-radius: 15px; overflow: hidden; border: 1px solid #eee; cursor: pointer; transition: 0.3s; text-align: center; position: relative; display: flex; flex-direction: column; height: 100%; box-sizing: border-box; }
        .p-card > img { flex: 0 0 250px; }
        .p-card .product-details { flex: 1 0 auto; display: flex; flex-direction: column; }
        .p-card .product-details .p-price { margin-top: auto; padding-top: 10px; }
        .p-card .product-actions { margin-top: auto; width: 100%; box-sizing: border-box; }
        .p-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .p-card img { width: 100%; height: 250px; object-fit: cover; }
        .sale-tag { position: absolute; top: 10px; left: 10px; background: #e74c3c; color: white; padding: 4px 10px; border-radius: 5px; font-size: 12px; font-weight: bold; z-index: 5; }
        .p-price { color: var(--primary); font-weight: 800; font-size: 18px; margin: 10px 0; }

        /* --- MODAL CHI TIẾT --- */
        .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 2000; padding: 15px; overflow-y: auto; }
        .modal-content { background: #fff; max-width: 1100px; margin: auto; border-radius: 20px; display: grid; grid-template-columns: 1.2fr 1fr; overflow: hidden; position: relative; animation: slideUp 0.3s; }
        @keyframes slideUp { from { transform: translateY(50px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .modal-left { background: #1a1a1a; display: flex; flex-direction: column; position: relative; height: 680px; }
        #zoom-viewer { flex: 1; background: #000; }
        .zoom-hint { position: absolute; bottom: 10px; left: 10px; z-index: 5; color: white; background: rgba(0,0,0,0.5); padding: 5px 10px; border-radius: 5px; font-size: 11px; }
        .modal-right { padding: 30px; height: 680px; overflow-y: auto; }

        /* --- CHỨNG THƯ POPUP --- */
        #certPopup { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.9); z-index: 3000; align-items: center; justify-content: center; padding: 20px; }
        .cert-card { background: white; padding: 30px; border-radius: 15px; max-width: 500px; width: 100%; position: relative; border: 8px double var(--gold); text-align: center; }
        .cert-card h3 { color: var(--gold); font-family: 'Playfair Display'; font-size: 24px; margin-bottom: 15px; }
        .cert-qr { width: 160px; height: 160px; margin: 20px auto; border: 1px solid #eee; padding: 10px; }

        /* --- INPUTS & BUTTONS --- */
        .btn-cert { background: var(--gold); color: white; border: none; padding: 12px; border-radius: 8px; font-weight: bold; cursor: pointer; width: 100%; margin-bottom: 15px; display: flex; align-items: center; justify-content: center; gap: 8px; text-transform: uppercase; font-size: 13px; }
        .order-input { width: 100%; padding: 12px; margin-top: 10px; border-radius: 8px; border: 1px solid #ddd; box-sizing: border-box; outline: none; font-family: 'Quicksand'; }
        .pay-btn { flex: 1; padding: 12px; border: 1px solid #ddd; border-radius: 10px; cursor: pointer; text-align: center; font-weight: 700; }
        .pay-btn.active { border: 2px solid var(--primary); color: var(--primary); background: #fff5eb; }
        .btn-confirm { width: 100%; padding: 15px; background: var(--primary); color: white; border: none; border-radius: 10px; font-weight: bold; cursor: pointer; margin-top: 15px; font-size: 16px; }

        /* CSS Mới cho Chi tiết & Số lượng */
        .desc-container { margin: 15px 0; background: #fffaf5; padding: 12px; border-radius: 10px; border-left: 4px solid var(--gold); font-size: 14px; line-height: 1.6; color: #555; }
        .qty-selector { display: flex; align-items: center; gap: 15px; margin: 20px 0; }
        .qty-btn { width: 35px; height: 35px; border: 1px solid #ddd; background: white; border-radius: 5px; cursor: pointer; font-weight: bold; }
        .qty-btn:hover { background: #f0f0f0; }

        .promo-box { background: #fff5eb; padding: 12px; border-radius: 10px; border: 1px dashed var(--gold); margin: 15px 0; }
        .promo-row { display: flex; gap: 8px; margin-top: 5px; }


        @media (max-width: 480px) {
            .product-actions { gap: 6px; padding-left: 8px; padding-right: 8px; }
            .product-actions button { font-size: 11px; padding: 8px 5px; }
            .modal-cart-actions { gap: 8px; }
            .modal-cart-actions button { font-size: 12px; padding: 10px 6px; }
        }
        @media (max-width: 900px) { .modal-content { grid-template-columns: 1fr; } .modal-left, .modal-right { height: auto; } #zoom-viewer { height: 350px; } }
    </style>
    <script src="js/notifications.js"></script>

</head>
<body>

<nav class="navbar">
    <a href="index.php" class="logo"><i class="fas fa-crown"></i> THỦ CÔNG VIỆT</a>
    <div class="nav-links">
        <a href="index.php" class="nav-item">TRANG CHỦ</a>
        <select class="collection-box" id="categoryFilter" onchange="filterProducts()">
            <option value="all">💎 TẤT CẢ TÁC PHẨM</option>
        </select>
        <a href="kiem-tra-don-hang.php" class="nav-item">TRA CỨU ĐƠN</a>
        <a href="checkout.php" class="cart-link" aria-label="Mở giỏ hàng"><i class="fas fa-shopping-cart"></i> GIỎ HÀNG <span id="cartCount" class="cart-badge"><?= (int)$catalogCartCount ?></span></a>
    </div>
</nav>

<section id="catalogPanel" style="max-width:1400px;margin:24px auto 0;padding:0 5%;">
  <div style="background:#fff;border:1px solid #eee;border-radius:16px;padding:20px 24px;box-shadow:0 5px 20px #00000008">
    <h2 style="margin:0 0 8px;color:#a34927">Danh mục sản phẩm</h2>
    <p style="margin:0 0 15px;color:#68717a">Chọn nhóm sản phẩm hoặc danh mục con để xem các tác phẩm phù hợp.</p>
    <div id="subcategoryMenu" style="display:flex;gap:10px;flex-wrap:wrap"></div>
  </div>
</section>
<?php if ($catalogNotice): ?><div role="status" style="margin:16px 5% 0;padding:12px 15px;border-radius:9px;background:#fff4e8;color:#8a3c1f"><?=htmlspecialchars($catalogNotice, ENT_QUOTES, 'UTF-8')?></div><?php endif; ?>
<div id="catalogSummary" style="padding:15px 5% 0;color:#68717a"></div>
<div id="mainGrid" class="product-grid">
<?php foreach ($catalogProducts as $p): ?>
    <?php $price = (float)$p['info2'] * (1 - (float)$p['sale'] / 100); ?>
    <article class="p-card">
        <?php if ((float)$p['sale'] > 0): ?><div class="sale-tag">-<?=htmlspecialchars((string)$p['sale'], ENT_QUOTES, 'UTF-8')?>%</div><?php endif; ?>
        <form method="post" class="image-buy-form" title="Nhấn vào ảnh để mua ngay">
          <input type="hidden" name="csrf_catalog" value="<?=htmlspecialchars($csrfCatalog, ENT_QUOTES, 'UTF-8')?>">
          <input type="hidden" name="product_id" value="<?=htmlspecialchars($p['id'], ENT_QUOTES, 'UTF-8')?>">
          <input type="hidden" name="catalog_action" value="buy_now">
          <button type="submit" class="image-buy-button" aria-label="Mua ngay <?=htmlspecialchars($p['info1'], ENT_QUOTES, 'UTF-8')?>">
            <img src="<?=htmlspecialchars($p['img'], ENT_QUOTES, 'UTF-8')?>" alt="<?=htmlspecialchars($p['info1'], ENT_QUOTES, 'UTF-8')?>" loading="lazy" onerror="this.onerror=null;this.src='images/logo.png'">
          </button>
        </form>
        <div class="product-details" style="padding:15px 15px 8px;">
            <button type="button" class="product-name-button" onclick="openPById(<?=json_encode($p['id'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>)"><?=htmlspecialchars($p['info1'], ENT_QUOTES, 'UTF-8')?></button>
            <div style="font-size:12px;color:#7b6b61;margin-top:5px"><?=htmlspecialchars($p['category'], ENT_QUOTES, 'UTF-8')?></div>
            <div class="p-price"><?=number_format($price, 0, ',', '.') ?>₫</div>
        </div>
        <div class="product-actions">
            <form method="post" class="cart-post-form" data-cart-add="1">
              <input type="hidden" name="csrf_catalog" value="<?=htmlspecialchars($csrfCatalog, ENT_QUOTES, 'UTF-8')?>">
              <input type="hidden" name="product_id" value="<?=htmlspecialchars($p['id'], ENT_QUOTES, 'UTF-8')?>">
              <button type="submit" class="btn-add-cart" name="catalog_action" value="add_cart"><i class="fas fa-cart-plus"></i> Thêm giỏ</button>
            </form>
            <form method="post" class="cart-post-form">
              <input type="hidden" name="csrf_catalog" value="<?=htmlspecialchars($csrfCatalog, ENT_QUOTES, 'UTF-8')?>">
              <input type="hidden" name="product_id" value="<?=htmlspecialchars($p['id'], ENT_QUOTES, 'UTF-8')?>">
              <button type="submit" class="btn-buy-now" name="catalog_action" value="buy_now">Mua ngay</button>
            </form>
        </div>
    </article>
<?php endforeach; ?>
</div>

<div id="productModal" class="modal">
    <div class="modal-content">
        <span onclick="closeModal()" style="position:absolute; top:15px; right:20px; font-size:30px; cursor:pointer; z-index: 100; color: white; background: rgba(0,0,0,0.3); width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center;">×</span>

        <div class="modal-left">
            <div id="zoom-viewer"></div>
            <div class="zoom-hint"><i class="fas fa-search-plus"></i> Cuộn để soi chi tiết nghệ nhân</div>
            <div id="map" style="height:150px; margin: 15px; border-radius:10px; border: 2px solid white;"></div>
        </div>

        <div class="modal-right">


            <h2 id="detailTitle" style="margin:0; font-family:'Playfair Display'; color: var(--dark);"></h2>

            <div class="desc-container" id="productDesc">
                </div>

            <div class="qty-selector">
                <span style="font-weight: 700; font-size: 14px;">Số lượng:</span>
                <button class="qty-btn" onclick="updateQty(-1)">-</button>
                <span id="qtyDisplay" style="font-weight: 700; width: 20px; text-align: center;">1</span>
                <button class="qty-btn" onclick="updateQty(1)">+</button>
            </div>

            <div style="display:flex; gap:10px; margin:15px 0;">
                <div id="btnCOD" class="pay-btn active" onclick="setPay('COD')">Tiền mặt</div>
                <div id="btnQR" class="pay-btn" onclick="setPay('QR')">Quét mã QR</div>
            </div>

            <div id="qr-display" style="display:none; text-align:center; margin-bottom: 10px; background:#fffdf9; padding:15px; border:1px dashed var(--gold); border-radius:10px;">
                <p style="margin:0; font-weight:bold; color:#d35400;">CAKE BY VPBANK</p>
                <p style="margin:5px 0; font-size:16px; font-weight:bold;">Đới Sỹ Mạnh</p>
                <img id="qrImg" src="" style="width:140px; height:140px; border: 5px solid white; box-shadow: 0 4px 10px rgba(0,0,0,0.1);">
                <p style="font-size:11px; color:#555; margin-top:5px;">Nội dung: <span id="qrInfo" style="font-weight:bold;"></span></p>
            </div>

            <div style="background:#f8f9fa; padding:15px; border-radius:10px; border: 1px solid #eee;">
                <div style="display:flex; justify-content:space-between;"><span>Giá vật phẩm:</span><b id="pPrice"></b></div>
                <div style="display:flex; justify-content:space-between; margin:5px 0;"><span>Phí ship:</span><b>25.000₫</b></div>
                <div id="promoRowDisplay" style="display:none; justify-content:space-between; color: #27ae60; margin-bottom: 5px;">
                    <span>Ưu đãi (<span id="promoPercent">0</span>%):</span><b id="pDiscount">-0₫</b>
                </div>
                <div style="display:flex; justify-content:space-between; margin-top:8px; font-size:20px; color:var(--primary); border-top: 1px dashed #ccc; padding-top: 8px;">
                    <span>TỔNG CỘNG:</span><b id="pTotal"></b>
                </div>
            </div>

            <div class="promo-box">
                <label style="font-size: 12px; font-weight: 700; color: var(--gold);">MÃ ƯU ĐÃI</label>
                <div class="promo-row">
                    <input type="text" id="promoInput" class="order-input" style="margin:0;" placeholder="Nhập mã giảm giá...">
                    <button onclick="applyPromo()" style="background: var(--gold); color: white; border: none; padding: 0 15px; border-radius: 8px; cursor: pointer; font-weight: bold;">ÁP DỤNG</button>
                </div>
                <div id="promoStatus" style="font-size:12px; margin-top:5px; font-weight:700;"></div>
            </div>

            
            
            <p style="font-size:13px;color:#666">Thông tin người nhận và hình thức thanh toán sẽ nhập tại trang checkout.php.</p>

            <div class="modal-cart-actions">
                <button type="button" class="btn-add-cart" onclick="addCurrentToCart()"><i class="fas fa-cart-plus"></i> THÊM VÀO GIỎ</button>
                <button type="button" class="btn-buy-now" onclick="buyCurrentNow()"><i class="fas fa-bolt"></i> MUA NGAY</button>
            </div>
            <button class="btn-confirm" onclick="orderNow()">TIẾP TỤC THANH TOÁN</button>
        </div>
    </div>
</div>

<div id="certPopup">
    <div class="cert-card">
        <span onclick="closeCert()" style="position:absolute; top:10px; right:15px; cursor:pointer; font-size:24px;">×</span>
        <i class="fas fa-certificate" style="font-size: 40px; color: var(--gold); margin-bottom: 10px;"></i>
        <h3>CHỨNG THƯ NGHỆ NHÂN</h3>
        <p style="font-size: 14px; margin-bottom: 5px;">Tác phẩm: <strong id="certProdName"></strong></p>
        <p style="font-size: 13px; color: #666;">Mã định danh bảo mật: <span id="certId" style="color:var(--gold); font-weight: bold;"></span></p>
        <hr style="border: 0.5px solid #eee; margin: 15px 0;">
        <img id="certQrImg" class="cert-qr" src="">
        <p style="font-size: 12px; font-style: italic; color: #888;">Quét mã QR để truy xuất nguồn gốc tại xưởng nghệ nhân</p>
        <div style="margin-top:15px; font-family: 'Playfair Display'; color: var(--gold); font-weight: bold; letter-spacing: 1px;">TINH HOA THỦ CÔNG VIỆT</div>
    </div>
</div>

<script>
    const catalogCsrf = <?= json_encode($csrfCatalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;
    const catalogLoggedIn = <?= !empty($_SESSION['uid']) ? 'true' : 'false' ?>;
    // Toàn bộ mua hàng qua POST PHP Session, không phụ thuộc localStorage/Firebase Auth.
    function updateCartBadge(count) {
        document.querySelectorAll('#cartCount, .cart-count').forEach(el => el.textContent = String(count));
    }
    function postProduct(id, action, qty = 1) {
        const form = document.createElement('form');
        form.method = 'post'; form.action = 'san-pham.php';
        for (const [key,value] of Object.entries({csrf_catalog:catalogCsrf,product_id:id,catalog_action:action,quantity:String(qty)})) {
            const input=document.createElement('input');input.type='hidden';input.name=key;input.value=value;form.appendChild(input);
        }
        document.body.appendChild(form); form.submit();
    }
    async function addProductAjax(id, qty=1) {
        const body=new URLSearchParams({csrf_catalog:catalogCsrf,product_id:String(id),catalog_action:'add_cart',quantity:String(qty)});
        try {
            const response=await fetch('san-pham.php',{method:'POST',credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'},body});
            const result=await response.json();
            if (response.status === 401) {location.href='login.php';return;}
            if (!response.ok || !result.ok) throw new Error(result.message || 'Không thể thêm giỏ hàng.');
            updateCartBadge(result.count);
            showOrderMessage(result.message,'success');
        } catch(e){showOrderMessage(e.message||'Không thể thêm giỏ hàng.','error')}
    }
    document.addEventListener('submit', event => {
        const form=event.target.closest('form[data-cart-add]');
        if (!form) return;
        event.preventDefault();
        const id=form.querySelector('[name="product_id"]')?.value;
        if(id)addProductAjax(id);
    });
    document.querySelector('.cart-link')?.addEventListener('click',event=>{
        if(!catalogLoggedIn){event.preventDefault();location.href='login.php';}
    });

    let allProducts = [], map = null, currentP = null, dzViewer = null;
    let currentDiscount = 0, appliedPromo = "", currentQty = 1;

    // Sản phẩm được PHP đọc trực tiếp từ MySQL, không cần đợi bridge Firebase.
    const catalogData = <?= json_encode($catalogProducts, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]' ?>;
    const catalogError = <?= json_encode($catalogError, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    allProducts = catalogData;
    let activeSubcategory = 'all';
    const categoryDefinitions = {
      "Gốm sứ": ["Bình gốm","Ấm chén","Cốc và bát","Đồ trang trí gốm"],
      "Đồ gỗ": ["Tượng gỗ","Đồ gia dụng gỗ","Tranh gỗ","Đồ trang trí gỗ"],
      "Mây tre đan": ["Giỏ và khay","Đèn mây tre","Đồ gia dụng mây tre","Đồ trang trí mây tre"],
    };
    buildCategoryMenu();
    filterProducts();
    if (catalogError || !allProducts.length) {
        document.getElementById('mainGrid').innerHTML = '<div role="status" style="grid-column:1/-1;padding:30px;background:#fff;border-radius:12px;text-align:center;color:#934020">' + (catalogError || 'Hiện chưa có sản phẩm trong cơ sở dữ liệu.') + '</div>';
    }

    function formatVND(n){ return new Intl.NumberFormat('vi-VN').format(n)+"₫"; }

    function openPById(productId) {
        const product = allProducts.find(p => String(p.id) === String(productId));
        if (product) openP(product);
    }

    function openP(p) {
        currentP = p;
        currentDiscount = 0;
        appliedPromo = "";
        currentQty = 1; // Reset số lượng về 1

        document.getElementById('promoInput').value = "";
        document.getElementById('promoStatus').innerText = "";
        document.getElementById('promoRowDisplay').style.display = "none";
        document.getElementById('detailTitle').innerText = p.info1;
        document.getElementById('qtyDisplay').innerText = currentQty;

        // Hiển thị Chi tiết sản phẩm (Mô tả + Chất liệu)
        const desc=document.getElementById('productDesc');
        desc.textContent='Chất liệu: '+(p.category||'Chưa phân loại')+'\nMô tả: '+(p.desc||'Tác phẩm thủ công tinh xảo từ làng nghề Việt Nam.');

        updatePriceDisplay();
        document.getElementById('productModal').style.display = 'block';
        initDeepZoom(p.img);
        initMap([p.lat || 21.0123, p.lng || 105.9567]);
    }

    // Hàm cập nhật số lượng
    function updateQty(val) {
        currentQty += val;
        if(currentQty < 1) currentQty = 1;
        document.getElementById('qtyDisplay').innerText = currentQty;
        updatePriceDisplay();
    }

    // Xử lý Chứng thư
    function openCert() {
        alert("Dạ, hệ thống đang truy xuất chứng thư bảo mật cho tác phẩm này...");
        document.getElementById('certProdName').innerText = currentP.info1;
        document.getElementById('certId').innerText = "ID-" + currentP.id.slice(-8).toUpperCase();
        document.getElementById('certQrImg').src = `https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=VERIFY_PRODUCT_${currentP.id}`;
        document.getElementById('certPopup').style.display = 'flex';
    }

    function closeCert() { document.getElementById('certPopup').style.display = 'none'; }

    // Áp dụng mã ưu đãi
    function applyPromo() {
        const code=document.getElementById('promoInput').value.trim();
        const status=document.getElementById('promoStatus');
        status.style.color='#8a5b19';
        status.textContent=code?'Vui lòng nhập mã '+code.toUpperCase()+' tại bước thanh toán để được hệ thống kiểm tra.':'Nhập mã ở bước thanh toán.';
    }

    // Cập nhật giá & QR (Tính theo số lượng)
    function updatePriceDisplay() {
        const pricePerUnit = currentP.info2 - (currentP.info2 * (currentP.sale || 0) / 100);
        const subTotal = pricePerUnit * currentQty;
        const discountAmount = (subTotal * currentDiscount) / 100;
        const total = subTotal - discountAmount + 25000;
        const qrCodeText = "TCV" + currentP.id.slice(-5).toUpperCase();

        document.getElementById('pPrice').innerText = formatVND(subTotal);
        document.getElementById('pDiscount').innerText = "-" + formatVND(discountAmount);
        document.getElementById('pTotal').innerText = formatVND(total);
        document.getElementById('qrInfo').innerText = qrCodeText;

        // Cập nhật QR Image với số tiền mới
        document.getElementById('qrImg').src = `https://img.vietqr.io/image/CAKE-0386353789-compact.png?amount=${total}&addInfo=THANH TOAN ${qrCodeText}&accountName=TRAN VIET DUC`;
    }


    function addCurrentToCart(){if(currentP)addProductAjax(currentP.id,currentQty)}
    function buyCurrentNow(){if(currentP)postProduct(currentP.id,'buy_now',currentQty)}
    function orderNow(){buyCurrentNow()}

    // Hiển thị thông báo trên website, không dùng alert()
    function showOrderMessage(message, type = "error") {
        let box = document.getElementById('orderMessage');

        if (!box) {
            box = document.createElement('div');
            box.id = 'orderMessage';

            Object.assign(box.style, {
                position: 'fixed',
                top: '20px',
                left: '50%',
                transform: 'translateX(-50%)',
                width: 'min(90%, 450px)',
                padding: '15px 20px',
                borderRadius: '12px',
                boxShadow: '0 8px 25px rgba(0,0,0,0.15)',
                zIndex: '99999',
                fontFamily: 'Quicksand, sans-serif',
                fontWeight: '700',
                textAlign: 'center',
                boxSizing: 'border-box'
            });

            document.body.appendChild(box);
        }

        box.textContent = message;
        box.style.background = type === 'success' ? '#e8f8ef' : '#fff0ed';
        box.style.color = type === 'success' ? '#218838' : '#c0392b';
        box.style.border = type === 'success'
            ? '1px solid #b7e4c7'
            : '1px solid #f5c2bd';

        box.style.display = 'block';

        clearTimeout(box.hideTimer);
        box.hideTimer = setTimeout(() => {
            box.style.display = 'none';
        }, 3500);
    }


    function quickAddToCartById(id){addProductAjax(id,1)}
    function quickBuyNowById(id){postProduct(id,'buy_now',1)}
    function renderGrid(data) {
        const grid = document.getElementById('mainGrid');
        grid.replaceChildren();
        for (const p of data) {
            const card=document.createElement('article');card.className='p-card';
            if(Number(p.sale)>0){const badge=document.createElement('div');badge.className='sale-tag';badge.textContent='-'+p.sale+'%';card.append(badge)}
            const imageForm=document.createElement('form');imageForm.method='post';imageForm.action='san-pham.php';imageForm.className='image-buy-form';
            for(const [k,v] of Object.entries({csrf_catalog:catalogCsrf,product_id:String(p.id),catalog_action:'buy_now'})){
                const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;imageForm.append(i);
            }
            const imageButton=document.createElement('button');imageButton.type='submit';imageButton.className='image-buy-button';imageButton.title='Nhấn ảnh để mua ngay';imageButton.setAttribute('aria-label','Mua ngay '+(p.info1||'sản phẩm'));
            const img=document.createElement('img');img.src=p.img||'images/logo.png';img.alt=p.info1||'Ảnh sản phẩm';img.loading='lazy';img.onerror=()=>{img.onerror=null;img.src='images/logo.png'};imageButton.append(img);imageForm.append(imageButton);card.append(imageForm);
            const info=document.createElement('div');info.className='product-details';info.style.padding='15px 15px 8px';
            const name=document.createElement('button');name.type='button';name.className='product-name-button';name.textContent=p.info1||'Sản phẩm thủ công';name.onclick=()=>openP(p);info.append(name);
            const cat=document.createElement('div');cat.style.cssText='font-size:12px;color:#7b6b61;margin-top:5px';cat.textContent=(p.category||'Chưa phân loại')+' · '+getSubcategory(p);info.append(cat);
            const price=document.createElement('div');price.className='p-price';price.textContent=formatVND(Number(p.info2||0)*(1-Number(p.sale||0)/100));info.append(price);card.append(info);
            const actions=document.createElement('div');actions.className='product-actions';
            const addForm=document.createElement('form');addForm.className='cart-post-form';addForm.method='post';addForm.action='san-pham.php';addForm.dataset.cartAdd='1';
            for(const [k,v] of Object.entries({csrf_catalog:catalogCsrf,product_id:String(p.id)})){
                const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;addForm.append(i);
            }
            const add=document.createElement('button');add.type='submit';add.name='catalog_action';add.value='add_cart';add.className='btn-add-cart';add.textContent='🛒 Thêm giỏ';addForm.append(add);
            const buyForm=document.createElement('form');buyForm.className='cart-post-form';buyForm.method='post';buyForm.action='san-pham.php';
            for(const [k,v] of Object.entries({csrf_catalog:catalogCsrf,product_id:String(p.id)})){
                const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;buyForm.append(i);
            }
            const buy=document.createElement('button');buy.type='submit';buy.name='catalog_action';buy.value='buy_now';buy.className='btn-buy-now';buy.textContent='Mua ngay';buyForm.append(buy);
            actions.append(addForm,buyForm);card.append(actions);grid.append(card);
        }
    }

    function setPay(t) {
        document.getElementById('btnCOD').className = 'pay-btn '+(t==='COD'?'active':'');
        document.getElementById('btnQR').className = 'pay-btn '+(t==='QR'?'active':'');
        document.getElementById('qr-display').style.display = (t==='QR'?'block':'none');
    }

    function closeModal(){ document.getElementById('productModal').style.display = 'none'; }

    function getSubcategory(p) { if(p.subcategory||p.subCategory||p.sub_category||p.type||p.collection)return p.subcategory||p.subCategory||p.sub_category||p.type||p.collection; const n=String(p.info1||p.name||'').toLowerCase(); const rules=[['bình','Bình gốm'],['ấm','Ấm chén'],['cốc','Cốc và bát'],['bát','Cốc và bát'],['tượng','Tượng gỗ'],['khăn','Khăn lụa'],['lụa','Khăn lụa'],['thổ cẩm','Túi vải'],['đèn','Đèn mây tre'],['giỏ','Giỏ và khay'],['khay','Giỏ và khay'],['tranh','Tranh thêu'],['đồng','Đồ trang trí đồng'],['khảm','Tranh khảm trai']]; const hit=rules.find(r=>n.includes(r[0])); return hit?hit[1]:'Khác / chưa phân loại'; }
    function buildCategoryMenu() {
      const select = document.getElementById('categoryFilter');
      const current = select.value || 'all';
      const categories = [...new Set([...Object.keys(categoryDefinitions), ...allProducts.map(p => p.category).filter(Boolean)])];
      select.innerHTML = '<option value="all">💎 TẤT CẢ TÁC PHẨM</option>' + categories.map(c => `<option value="${String(c).replace(/"/g,'"')}">${c}</option>`).join('');
      if (categories.includes(current)) select.value = current;
      renderSubcategoryMenu();
    }
    function renderSubcategoryMenu() {
      const category = document.getElementById('categoryFilter').value;
      const relevant = category === 'all' ? allProducts : allProducts.filter(p => p.category === category);
      let subs = [...new Set(relevant.map(getSubcategory))].filter(Boolean);
      if (category !== 'all') subs = [...new Set([...(categoryDefinitions[category] || []), ...subs])];
      const items = [{value:'all', label:'Tất cả danh mục con'}, ...subs.map(x => ({value:x,label:x}))];
      document.getElementById('subcategoryMenu').innerHTML = items.map(x => `<button type="button" onclick='selectSubcategory(${JSON.stringify(x.value)})' style="border:1px solid ${activeSubcategory===x.value?'#a34927':'#e4d8cf'};background:${activeSubcategory===x.value?'#a34927':'#fff'};color:${activeSubcategory===x.value?'#fff':'#684b3e'};padding:9px 14px;border-radius:24px;cursor:pointer;font-weight:700">${x.label}</button>`).join('');
    }
    function selectSubcategory(value) { activeSubcategory = value; filterProducts(); }
    function filterProducts() {
      const category = document.getElementById('categoryFilter').value;
      const filteredCategory = category === 'all' ? allProducts : allProducts.filter(p => p.category === category);
      if (activeSubcategory !== 'all' && !filteredCategory.some(p => getSubcategory(p) === activeSubcategory)) activeSubcategory = 'all';
      renderSubcategoryMenu();
      const filtered = activeSubcategory === 'all' ? filteredCategory : filteredCategory.filter(p => getSubcategory(p) === activeSubcategory);
      document.getElementById('catalogSummary').textContent = `Hiển thị ${filtered.length} sản phẩm · ${category === 'all' ? 'Tất cả nhóm' : category}${activeSubcategory === 'all' ? '' : ' · ' + activeSubcategory}`;
      renderGrid(filtered);
    }

    function initMap(c) {
        setTimeout(() => {
            if(map) map.remove();
            map = L.map('map').setView(c, 14);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(map);
            L.marker(c).addTo(map);
        }, 300);
    }

    function initDeepZoom(url) {
        if (dzViewer) dzViewer.destroy();
        dzViewer = OpenSeadragon({
            id: "zoom-viewer", prefixUrl: "https://cdnjs.cloudflare.com/ajax/libs/openseadragon/4.1.0/images/",
            tileSources: { type: 'image', url: url },
            gestureSettingsMouse: { clickToZoom: true, scrollToZoom: true }
        });
    }
</script>
<?php require __DIR__ . '/chatbot_widget.php'; ?>
</body>
</html>