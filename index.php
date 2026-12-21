<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Vary: Cookie');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
function esc($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function db(): PDO {
    static $pdo;
    if (!isset($pdo)) {
        $pdo = new PDO('mysql:host=127.0.0.1;dbname=thucongviet;charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }
    return $pdo;
}
// Trả ảnh sản phẩm từ cùng index.php, không cần image.php hoặc API.
if (isset($_GET['product_image'])) {
    $imageId = trim((string)$_GET['product_image']);
    if ($imageId === '' || strlen($imageId) > 191) { http_response_code(400); exit; }
    try {
        $stmt = db()->prepare('SELECT img FROM products WHERE firebase_id = ? LIMIT 1');
        $stmt->execute([$imageId]);
        $storedImage = (string)($stmt->fetchColumn() ?: '');
        if (!preg_match('~^data:image/(jpeg|png|webp|gif);base64,(.*)$~s', $storedImage, $match)) {
            http_response_code(404); exit;
        }
        $imageBytes = base64_decode($match[2], true);
        if ($imageBytes === false) { http_response_code(404); exit; }
        header('Content-Type: image/'.$match[1]);
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        echo $imageBytes;
    } catch (Throwable $error) {
        error_log('[thucongviet image] '.$error->getMessage());
        http_response_code(500);
    }
    exit;
}
$_SESSION['csrf_index'] ??= bin2hex(random_bytes(24));
$csrf = $_SESSION['csrf_index'];
$message = '';
$user = null;
$products = [];
$dbError = '';
try {
    if (!empty($_SESSION['uid'])) {
        $query = db()->prepare('SELECT firebase_id,uid,name,email,role FROM users WHERE firebase_id=? OR uid=? LIMIT 1');
        $query->execute([$_SESSION['uid'], $_SESSION['uid']]);
        $user = $query->fetch() ?: null;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.');
        }
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'contact') {
            $name = trim((string)($_POST['name'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            if (mb_strlen($name) < 2 || !preg_match('/^[0-9+ .()-]{9,17}$/', $phone)) {
                throw new RuntimeException('Vui lòng nhập họ tên và số điện thoại hợp lệ.');
            }
            db()->prepare('INSERT INTO khach_hang(firebase_id,hoTen,soDienThoai,ngayDangKy,trangThaiCall) VALUES(?,?,?,?,?)')
                ->execute(['web_'.bin2hex(random_bytes(12)), $name, $phone, date('d/m/Y H:i'), 'Chưa gọi']);
            $_SESSION['index_notice'] = 'Đăng ký tư vấn thành công!';
            header('Location: index.php#contact-section', true, 303); exit;
        }
        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            header('Location: index.php', true, 303); exit;
        }
        if ($action === 'add_cart' || $action === 'buy_now') {
            if (!$user) {
                $_SESSION['index_notice'] = 'Bạn cần đăng nhập để mua sản phẩm.';
                header('Location: index.php#home-products', true, 303); exit;
            }
            $id = (string)($_POST['id'] ?? '');
            $check = db()->prepare('SELECT firebase_id FROM products WHERE firebase_id=? LIMIT 1');
            $check->execute([$id]);
            if (!$check->fetchColumn()) throw new RuntimeException('Sản phẩm không tồn tại.');
            $_SESSION['cart'][$id] = min(99, (int)($_SESSION['cart'][$id] ?? 0) + 1);
            $_SESSION['index_notice'] = 'Đã thêm sản phẩm vào giỏ hàng.';
            header('Location: '.($action === 'buy_now' ? 'checkout.php' : 'index.php#home-products'), true, 303); exit;
        }
    }
    // Chỉ lấy 8 sản phẩm, KHÔNG SELECT ảnh Base64 dung lượng lớn.
    $query = db()->query('SELECT firebase_id, info1, info2, category, sale, LEFT(img, 100) AS image_hint FROM products ORDER BY firebase_id DESC LIMIT 8');
    $products = $query->fetchAll();
} catch (Throwable $e) {
    error_log('[thucongviet index] '.$e->getMessage());
    if ($e instanceof RuntimeException) $message = $e->getMessage();
    else $dbError = 'Không đọc được dữ liệu MySQL. Kiểm tra XAMPP, database thucongviet và bảng products.';
}
$notice = $_SESSION['index_notice'] ?? '';
unset($_SESSION['index_notice']);
$cartCount = array_sum(array_map('intval', $_SESSION['cart'] ?? []));
?>

<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thủ Công Việt - Tinh Hoa Nghề Truyền Thống</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,700;1,700&display=swap"
          rel="stylesheet">

    <style>
        :root {
            --primary: #A34927;
            --secondary: #2c3e50;
            --accent: #d35400;
            --bg-light: #fdfaf7;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Quicksand', sans-serif;
            background: var(--bg-light);
            color: #333;
            overflow-x: hidden;
        }

        /* HEADER */
        .main-header {
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1000;
            width: 100%;
            padding: 15px 8%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            background: rgba(255,255,255,.96);
            box-shadow: 0 2px 15px rgba(0,0,0,.05);
            backdrop-filter: blur(10px);
        }

        .logo h1 {
            font-family: 'Playfair Display', serif;
            color: var(--primary);
            font-size: 28px;
        }

        .logo a,
        .main-nav a {
            text-decoration: none;
        }

        .main-nav ul {
            list-style: none;
            display: flex;
            align-items: center;
            gap: 22px;
        }

        .main-nav a {
            color: var(--secondary);
            font-size: 14px;
            font-weight: 700;
            white-space: nowrap;
            transition: .2s;
        }

        .main-nav a:hover {
            color: var(--primary);
        }

        .btn-auth {
            display: inline-block;
            padding: 9px 18px;
            border-radius: 25px;
            background: var(--primary);
            color: white !important;
        }

        .nav-cart {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .cart-count {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-width: 22px;
            height: 22px;
            padding: 0 6px;
            background: var(--primary);
            color: white;
            border-radius: 50px;
            font-size: 12px;
        }

        /* HERO */
        .hero-section {
            min-height: 100vh;
            padding: 130px 20px 70px;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            color: white;
            background:
                linear-gradient(rgba(0,0,0,.4), rgba(0,0,0,.4)),
                url('https://images.unsplash.com/photo-1590736962236-01bc797380f7?auto=format&fit=crop&w=1350&q=80')
                center/cover;
        }

        .hero-content h2 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(35px, 6vw, 60px);
            margin-bottom: 20px;
        }

        .hero-content p {
            margin-bottom: 28px;
            line-height: 1.8;
        }

        .btn-main {
            display: inline-block;
            padding: 15px 32px;
            border: none;
            border-radius: 50px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            font-family: inherit;
            font-weight: 700;
            cursor: pointer;
            transition: .25s;
        }

        .btn-main:hover {
            background: var(--secondary);
            transform: translateY(-2px);
        }

        /* FEATURES */
        .features {
            position: relative;
            z-index: 10;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            padding: 0 8%;
            margin-top: -60px;
        }

        .feature-card {
            padding: 30px;
            text-align: center;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,.05);
        }

        .feature-card i {
            display: block;
            margin-bottom: 15px;
            color: var(--primary);
            font-size: 40px;
        }

        .feature-card h3 {
            margin-bottom: 10px;
        }

        .feature-card p {
            line-height: 1.6;
        }

        /* SECTION TITLE */
        .section-header {
            margin-bottom: 40px;
            text-align: center;
        }

        .section-header h2 {
            margin-bottom: 12px;
            color: var(--secondary);
            font-family: 'Playfair Display', serif;
            font-size: clamp(30px, 4vw, 42px);
        }

        .section-header p {
            line-height: 1.7;
        }

        .section-header div {
            width: 80px;
            height: 3px;
            margin: 15px auto 0;
            background: var(--primary);
        }

        /* PRODUCTS */
        .home-products {
            padding: 90px 8%;
        }

        .home-product-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 24px;
            align-items: stretch;
        }

        .home-product-card {
            display: flex;
            flex-direction: column;
            min-width: 0;
            height: 100%;
            overflow: hidden;
            background: white;
            border: 1px solid #eee4dc;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(0,0,0,.06);
            transition: transform .25s, box-shadow .25s;
        }

        .home-product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 14px 30px rgba(0,0,0,.12);
        }

        .home-product-image-link {
            display: block;
            width: 100%;
            padding: 0;
            border: 0;
            background: white;
            cursor: pointer;
        }
        .home-product-image-link:focus-visible {
            outline: 3px solid var(--primary);
            outline-offset: -3px;
        }

        .home-product-card img {
            display: block;
            width: 100%;
            height: 220px;
            padding: 8px;
            object-fit: contain;
            background: white;
        }

        .home-product-info {
            display: flex;
            flex: 1;
            flex-direction: column;
            padding: 18px;
        }

        .home-product-info h3 {
            display: -webkit-box;
            height: 76px;
            overflow: hidden;
            margin-bottom: 10px;
            color: var(--secondary);
            font-size: 17px;
            line-height: 1.5;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow-wrap: anywhere;
        }

        .home-product-category {
            min-height: 20px;
            margin-bottom: 10px;
            color: #7b6b61;
            font-size: 13px;
        }

        .home-product-price {
            min-height: 29px;
            margin-bottom: 16px;
            color: var(--primary);
            font-size: 19px;
            font-weight: 800;
        }

        .home-product-actions {
            display: flex;
            flex-direction: column;
            gap: 9px;
            margin-top: auto;
        }

        .home-product-link,
        .home-add-cart {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            width: 100%;
            min-height: 42px;
            padding: 10px 12px;
            border: 1px solid var(--primary);
            border-radius: 24px;
            background: var(--primary);
            color: white;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .home-add-cart {
            background: white;
            color: var(--primary);
        }

        .home-product-link:hover,
        .home-add-cart:hover {
            border-color: var(--secondary);
            background: var(--secondary);
            color: white;
        }

        .home-product-message {
            grid-column: 1 / -1;
            padding: 28px;
            border-radius: 12px;
            background: white;
            color: #75675e;
            text-align: center;
        }

        .home-products-action {
            margin-top: 35px;
            text-align: center;
        }

        /* CONTACT */
        .section-padding {
            padding: 90px 8%;
        }

        .contact-container {
            display: grid;
            grid-template-columns: 1fr 1.2fr;
            background: white;
            border-radius: 25px;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0,0,0,.05);
        }

        .contact-info {
            padding: 45px;
            background: var(--secondary);
            color: white;
        }

        .contact-info h3,
        .contact-form h3 {
            margin-bottom: 25px;
            font-family: 'Playfair Display', serif;
            font-size: 30px;
        }

        .contact-info h3,
        .info-item i {
            color: #e4b08b;
        }

        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 25px;
            line-height: 1.7;
        }

        .info-item i {
            margin-top: 5px;
        }

        .contact-form {
            padding: 45px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: 700;
        }

        .form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-family: inherit;
        }

        .btn-submit {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 8px;
            background: var(--primary);
            color: white;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-submit:hover {
            background: var(--accent);
        }

        .btn-submit:disabled {
            background: #aaa;
            cursor: not-allowed;
        }

        /* NOTIFICATION */
        .toast-success {
            position: fixed;
            top: 25px;
            right: 25px;
            z-index: 3000;
            display: flex;
            align-items: center;
            gap: 10px;
            max-width: calc(100vw - 40px);
            padding: 15px 20px;
            border-radius: 12px;
            background: #27864a;
            color: white;
            box-shadow: 0 10px 25px rgba(0,0,0,.2);
            animation: toastSlideIn .3s ease-out;
        }

        @keyframes toastSlideIn {
            from { transform: translateX(110%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        /* Thông báo mua hàng - không dùng hộp thoại localhost */
        .tc-shop-toast { position:fixed;top:22px;right:22px;z-index:99999;display:flex;align-items:flex-start;gap:14px;width:min(405px,calc(100vw - 32px));padding:16px;background:#fff;color:#293849;border-radius:14px;border-left:5px solid #23a15c;box-shadow:0 14px 42px #0002;font:500 16px/1.5 'Quicksand',sans-serif;animation:toastSlideIn .25s ease-out; }
        .tc-shop-toast.is-error{border-left-color:#e67e22}
        .tc-shop-toast .tc-shop-toast-icon{display:grid;place-items:center;flex:0 0 28px;height:28px;border-radius:50%;background:#e7f8ee;color:#219653;font-size:17px;font-weight:800}
        .tc-shop-toast.is-error .tc-shop-toast-icon{background:#fff1e5;color:#cc6d11}
        .tc-shop-toast strong{display:block;margin-bottom:3px;font-size:16px}
        .tc-shop-toast div div{font-size:15px}
        .tc-shop-toast button{margin-left:auto;flex-shrink:0;border:0;background:transparent;color:#94a3b8;cursor:pointer;font-size:24px;line-height:1}
        /* MUSIC */
        .music-toggle {
            position: fixed;
            bottom: 25px;
            left: 25px;
            z-index: 2000;
            display: flex;
            justify-content: center;
            align-items: center;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #c0392b;
            color: white;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(0,0,0,.3);
        }

        .music-toggle.playing {
            background: #27864a;
        }

        /* CHATBOT */
        .chat-launcher {
            position: fixed;
            right: 25px;
            bottom: 25px;
            z-index: 2000;
            display: flex;
            justify-content: center;
            align-items: center;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--primary);
            color: white;
            font-size: 26px;
            cursor: pointer;
            box-shadow: 0 5px 20px rgba(0,0,0,.3);
            transition: .2s;
        }

        .chat-launcher:hover {
            transform: scale(1.08);
        }

        .chat-window {
            position: fixed;
            right: 25px;
            bottom: 100px;
            z-index: 2000;
            display: none;
            flex-direction: column;
            width: 330px;
            max-width: calc(100vw - 30px);
            overflow: hidden;
            border-radius: 15px;
            background: white;
            box-shadow: 0 10px 40px rgba(0,0,0,.2);
        }

        .chat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: var(--primary);
            color: white;
            font-weight: 700;
        }

        .chat-close {
            border: 0;
            background: transparent;
            color: white;
            font-size: 24px;
            cursor: pointer;
        }

        .chat-body {
            display: flex;
            flex-direction: column;
            gap: 10px;
            height: 320px;
            padding: 15px;
            overflow-y: auto;
            background: #fdfaf7;
        }

        .chat-footer {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            padding: 12px;
            border-top: 1px solid #eee;
        }

        .bot-msg,
        .user-msg {
            max-width: 85%;
            padding: 10px 14px;
            border-radius: 15px;
            font-size: 14px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .bot-msg {
            align-self: flex-start;
            border-bottom-left-radius: 2px;
            background: #ece0d1;
            color: #5d4037;
        }

        .user-msg {
            align-self: flex-end;
            border-bottom-right-radius: 2px;
            background: var(--primary);
            color: white;
        }

        .chat-opt {
            padding: 7px 11px;
            border: 1px solid var(--primary);
            border-radius: 20px;
            background: white;
            color: var(--primary);
            font-family: inherit;
            font-size: 12px;
            cursor: pointer;
        }

        .chat-opt:hover {
            background: var(--primary);
            color: white;
        }

        /* FOOTER */
        footer {
            padding: 35px 8%;
            background: var(--secondary);
            color: white;
            text-align: center;
        }

        @media (max-width: 1050px) {
            .main-header {
                padding-right: 4%;
                padding-left: 4%;
            }

            .main-nav ul {
                gap: 12px;
            }

            .main-nav a {
                font-size: 12px;
            }

            .home-product-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .contact-info,
            .contact-form {
                padding: 30px;
            }
        }

        @media (max-width: 760px) {
            .main-header {
                position: absolute;
                align-items: flex-start;
                flex-direction: column;
            }

            .main-nav {
                width: 100%;
                overflow-x: auto;
                padding: 4px 0;
            }

            .main-nav ul {
                width: max-content;
            }

            .features {
                grid-template-columns: 1fr;
                margin-top: 20px;
                padding: 0 5%;
            }

            .home-products,
            .section-padding {
                padding: 60px 5%;
            }

            .contact-container {
                grid-template-columns: 1fr;
            }

            .section-header h2 {
                font-size: 32px;
            }
        }

        @media (max-width: 480px) {
            .home-product-grid {
                grid-template-columns: 1fr;
            }

            .home-product-card img {
                height: 250px;
            }

            .home-product-info h3 {
                height: auto;
                min-height: 50px;
            }
        }

        /* Kich thuoc chu toan trang: 20px */
        html { font-size: 20px; }
        body { font-size: 20px; }
        body, body p, body li, body label, body input, body textarea,
        body select, body button, body a, body span, body small {
            font-size: 20px;
        }
        .main-nav a { font-size: 20px; }
        .cart-count { font-size: 16px; }
        .home-product-info h3 { font-size: 20px; }
        .home-product-category { font-size: 18px; }
        .home-product-price { font-size: 22px; }
        .home-product-link, .home-add-cart, .btn-auth, .btn-main, .btn-submit {
            font-size: 20px;
        }
        .bot-msg, .user-msg { font-size: 18px; }
        .chat-opt { font-size: 17px; }
        @media (max-width: 1050px) {
            .main-nav a { font-size: 18px; }
        }

        /* Nút đăng xuất hiển thị trực tiếp cạnh tên tài khoản */
        #userAuthSection { display:flex; align-items:center; gap:10px; }
        .header-logout-form { display:inline-flex; margin:0; }
        .header-logout-button { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:9px 15px; border:1px solid #a34927; border-radius:25px; background:#fff; color:#a34927; font:700 20px 'Quicksand',sans-serif; cursor:pointer; white-space:nowrap; transition:background .2s,color .2s; }
        .header-logout-button:hover, .header-logout-button:focus-visible { background:#a34927; color:#fff; }
        @media(max-width:760px) { #userAuthSection{gap:8px;} .header-logout-button{padding:9px 12px;} }
        .tc-shop-toast, .tc-shop-toast strong {font-size:16px!important}
        .tc-shop-toast div div {font-size:15px!important}
        .tc-shop-toast button{font-size:24px!important}
    </style>

<script>window.TC_INITIAL_ACCOUNT_UID = <?= json_encode((string)($_SESSION['uid'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="auth_session_sync.js?v=2" defer></script>
</head>

<body>
<header class="main-header">
    <div class="logo">
        <a href="index.php"><h1>Thủ Công Việt</h1></a>
    </div>

    <nav class="main-nav" aria-label="Điều hướng chính">
        <ul>
            <li><a href="index.php" style="color:var(--primary)">Trang Chủ</a></li>
            <a href="kiem-tra-don-hang.php" class="nav-item">Tra Cứu Đơn</a>
            <li><a href="san-pham.php">Sản Phẩm</a></li>
            <li><a href="gioi-thieu.php">Giới Thiệu Nghệ Nhân</a></li>
            <li><a href="#contact-section">Liên Hệ</a></li>
            <li>
                <a href="checkout.php" class="nav-cart">
                    <i class="fas fa-shopping-cart"></i>
                    <span>Giỏ hàng</span>
                    <span id="cartCount" class="cart-count"><?= (int)$cartCount ?></span>
                </a>
            </li>
            <li id="userAuthSection">
                <?php if ($user): ?>
                    <details class="account-menu" style="position:relative">
                        <summary class="btn-auth" style="cursor:pointer;list-style:none"><?= esc($user['name'] ?: $user['email']) ?></summary>
                        <div style="position:absolute;right:0;top:100%;min-width:210px;padding:15px;background:#fff;box-shadow:0 5px 22px #0002;border-radius:10px">
                            <a href="tai-khoan.php" style="display:block;padding:10px 0">Tài khoản</a>
                            <form method="post"><input type="hidden" name="csrf" value="<?= esc($csrf) ?>"><input type="hidden" name="action" value="logout"><button type="submit" class="btn-auth" style="border:0;cursor:pointer">Đăng xuất</button></form>
                        </div>
                    </details>
                    <form method="post" action="index.php" class="header-logout-form">
                        <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="header-logout-button"><i class="fas fa-sign-out-alt" aria-hidden="true"></i> Đăng xuất</button>
                    </form>
                <?php else: ?><a href="login.php" class="btn-auth">ĐĂNG NHẬP</a><?php endif; ?>
            </li>
        </ul>
    </nav>
</header>

<section class="hero-section">
    <div class="hero-content">
        <h2>Gìn Giữ Hồn Cốt Việt</h2>
        <p>Mỗi sản phẩm là một câu chuyện, mỗi đường nét là một tâm hồn</p>
        <a href="san-pham.php" class="btn-main">KHÁM PHÁ NGAY</a>
    </div>
</section>

<!-- Nhạc: đặt file của bạn tại audio/jingle-bells.mp3 -->
<div id="music-control" class="music-toggle" role="button"
     tabindex="0" aria-label="Bật hoặc tắt nhạc">
    <i class="fas fa-snowflake"></i>
    <audio id="bg-music" loop preload="none">
        <source src="audio/jingle-bells.mp3" type="audio/mpeg">
    </audio>
</div>

<section class="features">
    <div class="feature-card">
        <i class="fas fa-hand-holding-heart"></i>
        <h3>Thủ Công 100%</h3>
        <p>Chế tác bởi các nghệ nhân làng nghề</p>
    </div>
    <div class="feature-card">
        <i class="fas fa-certificate"></i>
        <h3>Chất Lượng Thật</h3>
        <p>Cam kết chất liệu tự nhiên</p>
    </div>
    <div class="feature-card">
        <i class="fas fa-shipping-fast"></i>
        <h3>Vận Chuyển An Toàn</h3>
        <p>Giao hàng tận tay toàn quốc</p>
    </div>
</section>

<section class="home-products" id="home-products">
    <div class="section-header">
        <h2>Sản Phẩm Nổi Bật</h2>
        <p>Khám phá những tác phẩm thủ công tinh hoa từ các làng nghề Việt Nam</p>
        <div></div>
    </div>

    <div id="homeProductGrid" class="home-product-grid" aria-live="polite">
        <?php if ($dbError): ?>
            <div class="home-product-message"><?= esc($dbError) ?></div>
        <?php elseif (!$products): ?>
            <div class="home-product-message">Chưa có sản phẩm trong database.</div>
        <?php else: foreach ($products as $p):
            $id = (string)$p['firebase_id'];
            $name = (string)($p['info1'] ?: 'Sản phẩm thủ công');
            $base = max(0, (float)($p['info2'] ?? 0));
            $sale = min(100, max(0, (float)($p['sale'] ?? 0)));
            $price = round($base * (1 - $sale / 100));
            $hint = (string)($p['image_hint'] ?? '');
            $src = str_starts_with($hint, 'data:image/') ? 'index.php?product_image='.rawurlencode($id) :
                (preg_match('~^(https?://|images/)~i', $hint) ? $hint : 'images/logo.png');
        ?>
            <article class="home-product-card">
                <form method="post" action="index.php">
                    <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
                    <input type="hidden" name="id" value="<?= esc($id) ?>">
                    <button type="submit" name="action" value="buy_now" class="home-product-image-link" aria-label="Mua ngay <?= esc($name) ?>">
                        <img src="<?= esc($src) ?>" alt="<?= esc($name) ?>" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='images/logo.png'">
                    </button>
                </form>
                <div class="home-product-info">
                    <h3 title="<?= esc($name) ?>"><?= esc($name) ?></h3>
                    <div class="home-product-category"><?= esc($p['category'] ?: 'Thủ công mỹ nghệ') ?></div>
                    <div class="home-product-price"><?= number_format($price, 0, ',', '.') ?>₫</div>
                    <div class="home-product-actions">
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
                            <input type="hidden" name="id" value="<?= esc($id) ?>">
                            <button type="submit" name="action" value="add_cart" class="home-add-cart"><i class="fas fa-cart-plus"></i> Thêm vào giỏ</button>
                        </form>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
                            <input type="hidden" name="id" value="<?= esc($id) ?>">
                            <button type="submit" name="action" value="buy_now" class="home-product-link home-buy-now"><i class="fas fa-bolt"></i> Mua ngay</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; endif; ?>
    </div>

    <div class="home-products-action">
        <a href="san-pham.php" class="btn-main">XEM TẤT CẢ SẢN PHẨM</a>
    </div>
</section>

<section id="contact-section" class="section-padding">
    <div class="section-header">
        <h2>Kết Nối Với Chúng Tôi</h2>
        <p>Đăng ký thành viên để nhận ưu đãi đặc biệt</p>
        <div></div>
    </div>

    <div class="contact-container">
        <div class="contact-info">
            <h3>Thông Tin Liên Hệ</h3>
            <div class="info-item">
                <i class="fas fa-map-marker-alt"></i>
                <div>
                    <p><strong>Địa chỉ:</strong></p>
                    <p>Làng Nghề Bát Tràng, Gia Lâm, Hà Nội</p>
                </div>
            </div>
            <div class="info-item">
                <i class="fas fa-phone-alt"></i>
                <div>
                    <p><strong>Hotline:</strong></p>
                    <p>0386353789</p>
                </div>
            </div>
        </div>

        <div class="contact-form">
            <h3>Đăng Ký Tư Vấn</h3>
            <form id="memberForm" method="post">
                <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
                <input type="hidden" name="action" value="contact">
                <div class="form-group">
                    <label for="custName">Họ và tên</label>
                    <input type="text" id="custName" name="name"
                           placeholder="Nhập tên của bạn" required>
                </div>
                <div class="form-group">
                    <label for="custPhone">Số điện thoại</label>
                    <input type="tel" id="custPhone" name="phone"
                           placeholder="Số điện thoại" required>
                </div>
                <button type="submit" class="btn-submit">GỬI THÔNG TIN</button>
            </form>
        </div>
    </div>
</section>


<footer>
    <p>&copy; 2025 Thủ Công Việt - Gìn giữ hồn cốt Việt.</p>
</footer>

<?php if ($message || $notice): ?><div class="tc-shop-toast <?= $message ? 'is-error' : 'is-success' ?>" role="status"><span class="tc-shop-toast-icon"><?= $message ? '!' : '✓' ?></span><div><strong>Hệ thống</strong><div><?= esc($message ?: $notice) ?></div></div><button type="button" onclick="this.closest('.tc-shop-toast').remove()" aria-label="Đóng thông báo">×</button></div><?php endif; ?>
<script>
const shopLoggedIn = <?= $user ? 'true' : 'false' ?>;
function showToast(message, type = 'error') {
    const old = document.querySelector('.tc-shop-toast');
    if(old) old.remove();
    const toast = document.createElement('div');
    toast.className = 'tc-shop-toast ' + (type === 'success' ? 'is-success' : 'is-error');
    toast.setAttribute('role', 'status');
    const icon = document.createElement('span'); icon.className = 'tc-shop-toast-icon'; icon.textContent = type === 'success' ? '✓' : '!';
    const content = document.createElement('div');
    const title = document.createElement('strong');title.textContent='Hệ thống';
    const description = document.createElement('div');description.textContent=String(message);
    content.append(title,description);
    const close = document.createElement('button');close.type='button';close.textContent='×';close.setAttribute('aria-label','Đóng thông báo');close.onclick=()=>toast.remove();
    toast.append(icon,content,close);document.body.appendChild(toast);
    setTimeout(()=>toast.remove(),4500);
}
document.addEventListener('submit', event => {
    if(shopLoggedIn) return;
    const form=event.target;
    if(!(form instanceof HTMLFormElement)) return;
    if(!form.querySelector('button[name="action"][value="buy_now"],button[name="action"][value="add_cart"]')) return;
    // submitter xác định hành động; chỉ chặn mua hàng, không chặn form khác.
    if(event.submitter && !['buy_now','add_cart'].includes(event.submitter.value)) return;
    event.preventDefault();
    showToast('Bạn cần đăng nhập để mua sản phẩm.');
}, true);
    /* NHẠC NỀN */

    const music = document.getElementById('bg-music');
    const musicButton = document.getElementById('music-control');
    let isPlaying = false;

    async function toggleMusic() {
        if (isPlaying) {
            music.pause();
            isPlaying = false;
            musicButton.classList.remove('playing');
            musicButton.innerHTML = '<i class="fas fa-snowflake"></i>';
            return;
        }

        try {
            await music.play();
            isPlaying = true;
            musicButton.classList.add('playing');
            musicButton.innerHTML = '<i class="fas fa-music"></i>';
        } catch (error) {
            showToast(
                'Không phát được nhạc. Kiểm tra file audio/jingle-bells.mp3.'
            );
        }
    }

    musicButton.addEventListener('click', toggleMusic);

    musicButton.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            toggleMusic();
        }
    });


</script>
<?php require __DIR__ . '/chatbot_widget.php'; ?>
</body>
</html>
