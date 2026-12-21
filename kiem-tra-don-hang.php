<?php
// Chỉ cho phép xem trang tra cứu đơn khi đã đăng nhập bằng PHP Session.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['uid'])) {
    http_response_code(200);
    header('Cache-Control: no-store, private');
    ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập để xem đơn hàng | Thủ Công Việt</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; font-family: 'Segoe UI', Arial, sans-serif; color: #333; background: #fcf9f5; }
        .login-required { width: min(100%, 480px); padding: 42px 30px; text-align: center; background: white; border-radius: 18px; box-shadow: 0 10px 35px rgba(0,0,0,.08); }
        .login-required h1 { color: #a34927; font-size: 25px; margin: 0 0 16px; }
        .login-required p { line-height: 1.65; color: #666; margin: 0 0 25px; }
        .login-required a { display: inline-block; padding: 13px 28px; color: white; background: #a34927; border-radius: 25px; font-weight: 600; text-decoration: none; }
        .login-required a:hover { background: #803717; }
        .login-required .home { display: block; margin-top: 20px; color: #777; background: none; padding: 0; font-size: 14px; }
    </style>
<script>window.TC_INITIAL_ACCOUNT_UID = <?= json_encode((string)($_SESSION['uid'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="auth_session_sync.js?v=2" defer></script>

<style>
/* Toan trang: co chu dong bo 18px */
html { font-size: 18px !important; }
body > :not(#tcai-launch):not(#tcai-panel) {
    font-size: 18px;
}
</style>

</head>
<body>
<main class="login-required">
    <h1>Vui lòng đăng nhập để xem đơn hàng</h1>
    <p>Bạn cần đăng nhập tài khoản để xem và theo dõi các đơn hàng của mình.</p>
    <a href="login.php">Đăng nhập</a>
    <a class="home" href="index.php">Quay về trang chủ</a>
</main>
<?php require __DIR__ . '/chatbot_widget.php'; ?>
</body>
</html>
<?php
    exit;
}
require __DIR__ . '/bootstrap.php';
// Kết quả đơn hàng được lấy trực tiếp từ MySQL, kể cả khi tài khoản chưa có đơn.
$_SESSION['tc_order_csrf'] ??= bin2hex(random_bytes(24));
$orderCsrf = $_SESSION['tc_order_csrf'];
function tcOrderConnection(): PDO {
    static $connection = null;
    if ($connection === null) {
        $connection = new PDO('mysql:host=127.0.0.1;dbname=thucongviet;charset=utf8mb4','root','',[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::ATTR_TIMEOUT=>5
        ]);
    }
    return $connection;
}
function tcOrderViewer(PDO $pdo): array {
    $uid = (string)($_SESSION['uid'] ?? '');
    $stmt = $pdo->prepare('SELECT firebase_id, uid, role FROM users WHERE firebase_id=? OR uid=? LIMIT 1');
    $stmt->execute([$uid, $uid]);
    $viewer = $stmt->fetch();
    if (!$viewer) throw new RuntimeException('Phiên đăng nhập không còn hợp lệ. Vui lòng đăng nhập lại.');
    return $viewer;
}
function tcOrdersForViewer(PDO $pdo, array $viewer): array {
    $staff = in_array((string)$viewer['role'], ['quanly','nhanvien'], true);
    if ($staff) {
        $stmt = $pdo->query('SELECT * FROM orders ORDER BY createdAt DESC');
    } else {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE userId=? OR userId=? ORDER BY createdAt DESC');
        $stmt->execute([(string)$viewer['firebase_id'], (string)($viewer['uid'] ?? '')]);
    }
    $rows = $stmt->fetchAll();
    foreach ($rows as &$order) {
        $order['id'] = (string)($order['firebase_id'] ?? $order['id'] ?? $order['orderId'] ?? '');
        if (!empty($order['items']) && is_string($order['items'])) {
            $items = json_decode($order['items'], true);
            $order['items'] = is_array($items) ? $items : [];
        }
    }
    unset($order);
    return $rows;
}
if (isset($_GET['tc_orders_api'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    try {
        $pdo = tcOrderConnection();
        $viewer = tcOrderViewer($pdo);
        if ($_GET['tc_orders_api'] === 'cancel') {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array((string)$viewer['role'], ['quanly','nhanvien'], true)) {
                http_response_code(403); throw new RuntimeException('Không có quyền hủy đơn hàng.');
            }
            if (!hash_equals($orderCsrf,(string)($_POST['csrf'] ?? ''))) {
                http_response_code(403); throw new RuntimeException('Phiên thao tác không hợp lệ.');
            }
            $id = trim((string)($_POST['id'] ?? ''));
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($id === '' || mb_strlen($reason) < 2) throw new RuntimeException('Vui lòng nhập lý do hủy đơn hợp lệ.');
            $stmt = $pdo->prepare("UPDATE orders SET status='Đã hủy', reason=? WHERE firebase_id=? AND status NOT IN ('Hoàn thành','Đã thanh toán','Đã hủy')");
            $stmt->execute([$reason, $id]);
            if (!$stmt->rowCount()) throw new RuntimeException('Đơn không tồn tại hoặc không thể hủy.');
            echo json_encode(['ok'=>true], JSON_UNESCAPED_UNICODE); exit;
        }
        echo json_encode(['ok'=>true,'orders'=>tcOrdersForViewer($pdo,$viewer)], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit;
    } catch (Throwable $e) {
        error_log('[theo doi don hang] '.$e->getMessage());
        http_response_code(http_response_code() >= 400 ? http_response_code() : 500);
        echo json_encode(['ok'=>false,'error'=>$e instanceof PDOException?'Không đọc được dữ liệu MySQL. Vui lòng kiểm tra kết nối.':$e->getMessage()], JSON_UNESCAPED_UNICODE); exit;
    }
}
$orderInitialError = '';
$orderInitialList = [];
try {
    $orderInitialList = tcOrdersForViewer(tcOrderConnection(), tcOrderViewer(tcOrderConnection()));
} catch (Throwable $e) {
    error_log('[theo doi don hang] '.$e->getMessage());
    $orderInitialError = $e instanceof PDOException ? 'Không đọc được dữ liệu MySQL. Vui lòng kiểm tra kết nối.' : $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<script>window.__TC_PRELOADED = <?php echo json_encode($preloaded, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'; ?>;</script>
    <meta charset="UTF-8">
    <title>Theo dõi đơn hàng - Thủ Công Việt</title>
    <style>
        :root { --primary: #d35400; --success: #27ae60; --danger: #e74c3c; --dark: #333; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background-color: #fcf9f5; padding: 20px; color: var(--dark); }
        .header-title { text-align: center; color: var(--primary); font-size: 26px; font-weight: bold; margin-bottom: 25px; text-transform: uppercase; }
        
        /* Thống kê */
        .stats-container { display: flex; justify-content: center; gap: 20px; margin-bottom: 30px; }
        .stat-box { background: white; padding: 15px 40px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); text-align: center; min-width: 150px; }
        .stat-box h3 { margin: 0; font-size: 13px; color: #777; font-weight: normal; }
        .stat-box p { margin: 5px 0 0; font-size: 22px; font-weight: bold; }

        /* Bảng dữ liệu */
        .main-card { background: white; border-radius: 15px; padding: 25px; box-shadow: 0 5px 20px rgba(0,0,0,0.08); max-width: 1150px; margin: 0 auto; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 15px; border-bottom: 2px solid #f9f9f9; color: #888; font-size: 12px; text-transform: uppercase; }
        td { padding: 20px 15px; border-bottom: 1px solid #f9f9f9; vertical-align: top; }

        .order-id { background: #eaeded; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 13px; color: #555; }
        .customer-name { color: var(--primary); font-weight: bold; font-size: 15px; }
        .product-price { font-weight: bold; font-size: 18px; margin-bottom: 5px; display: block; color: var(--primary); }
        .product-desc { font-size: 12px; color: #777; line-height: 1.4; }

        /* Badge Trạng thái */
        .badge { padding: 6px 15px; border-radius: 20px; font-size: 11px; font-weight: bold; display: inline-block; margin-bottom: 8px; }
        .waiting { background: #fef5d9; color: #b7950b; }
        .completed { background: #e8f8f5; color: #1e8449; }
        .cancelled { background: #fdedec; color: #a93226; }

        /* Nút bấm */
        .btn-group { display: flex; flex-direction: column; gap: 8px; }
        button { border: none; padding: 9px; border-radius: 6px; font-weight: bold; cursor: pointer; transition: 0.2s; width: 130px; font-size: 12px; }
        .btn-approve { background: var(--primary); color: white; }
        .btn-cancel { background: white; color: #a93226; border: 1px solid #a93226; }
        .cancel-reason { display: block; font-size: 11px; color: var(--danger); margin-top: 5px; font-style: italic; border-left: 2px solid var(--danger); padding-left: 5px; }

        /* Hộp thoại nhập lý do hủy đơn tùy chỉnh, không hiển thị địa chỉ localhost */
        .custom-modal-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,.42); display: none; align-items: center; justify-content: center; z-index: 9999; padding: 18px; }
        .custom-modal-backdrop.show { display: flex; }
        .custom-modal { width: 100%; max-width: 460px; background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 15px 45px rgba(0,0,0,.22); }
        .custom-modal h2 { margin: 0 0 10px; color: var(--primary); font-size: 20px; }
        .custom-modal p { margin: 0 0 14px; color: #666; font-size: 14px; }
        .custom-modal textarea { width: 100%; box-sizing: border-box; min-height: 105px; resize: vertical; border: 1px solid #ddd; border-radius: 8px; padding: 11px; font: inherit; outline-color: var(--primary); }
        .custom-modal .modal-error { color: #c0392b; font-size: 12px; min-height: 18px; margin-top: 6px; }
        .custom-modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px; }
        .custom-modal-actions button { width: auto; min-width: 95px; padding: 10px 14px; }
        .modal-cancel { background: #f2f2f2; color: #444; }
        .modal-submit { background: var(--primary); color: #fff; }
        .stats-container{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;max-width:1150px;margin:0 auto 28px}
        .stat-box{padding:18px 14px;min-width:0}
        .main-card{overflow-x:auto}
        table{min-width:840px}
        @media(max-width:760px){.stats-container{grid-template-columns:repeat(2,minmax(0,1fr))}.stat-box{padding:15px 9px}}
    </style>
    <script src="js/notifications.js"></script>

<style>
/* Toan trang: co chu dong bo 18px */
html { font-size: 18px !important; }
body > :not(#tcai-launch):not(#tcai-panel) {
    font-size: 18px;
}
</style>

</head>
<body>

    <div class="header-title">⚒ Theo dõi đơn hàng - Thủ Công Việt</div>

    <div class="stats-container">
        <div class="stat-box"><h3>Tổng đơn hàng</h3><p id="total-count">0</p></div>
        <div class="stat-box"><h3>Đang chờ</h3><p id="pending-count" style="color: #d35400;">0</p></div>
        <div class="stat-box"><h3>Hoàn thành</h3><p id="done-count" style="color: #27ae60;">0</p></div>
        <div class="stat-box"><h3>Đã hủy</h3><p id="cancelled-count" style="color:#e74c3c;">0</p></div>
    </div>

    <div class="main-card">
        <table>
            <thead>
                <tr>
                    <th>Mã đơn & Ngày</th>
                    <th>Khách hàng</th>
                    <th>Sản phẩm & Giá trị</th>
                    <th>Trạng thái & Thao tác</th>
                </tr>
            </thead>
            <tbody id="order-body">
                <tr><td colspan="4" style="text-align: center; padding: 30px;">Đang tải dữ liệu từ MySQL...</td></tr>
            </tbody>
        </table>
    </div>

    <div class="custom-modal-backdrop" id="cancel-reason-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-modal-title">
        <div class="custom-modal">
            <h2 id="cancel-modal-title">Hủy đơn hàng</h2>
            <p>Vui lòng nhập lý do hủy đơn. Đây là thông tin bắt buộc.</p>
            <textarea id="cancel-reason-input" placeholder="Nhập lý do hủy đơn..."></textarea>
            <div class="modal-error" id="cancel-reason-error"></div>
            <div class="custom-modal-actions">
                <button type="button" class="modal-cancel" id="cancel-reason-close">Quay lại</button>
                <button type="button" class="modal-submit" id="cancel-reason-submit">Xác nhận hủy</button>
            </div>
        </div>
    </div>

    <script>
        const tcInitialOrders = <?= json_encode($orderInitialList, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '[]' ?>;
        const tcInitialError = <?= json_encode($orderInitialError, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const tcOrderCsrf = <?= json_encode($orderCsrf) ?>;
        // Hộp thoại tùy chỉnh thay cho prompt() để không hiện địa chỉ localhost.
        function askCancelReason() {
            return new Promise(resolve => {
                const modal = document.getElementById('cancel-reason-modal');
                const input = document.getElementById('cancel-reason-input');
                const error = document.getElementById('cancel-reason-error');
                const submit = document.getElementById('cancel-reason-submit');
                const close = document.getElementById('cancel-reason-close');
                const finish = value => {
                    modal.classList.remove('show');
                    submit.removeEventListener('click', onSubmit);
                    close.removeEventListener('click', onClose);
                    modal.removeEventListener('click', onBackdrop);
                    document.removeEventListener('keydown', onKeydown);
                    resolve(value);
                };
                const onSubmit = () => {
                    const value = input.value.trim();
                    if (!value) { error.textContent = 'Bạn phải nhập lý do mới có thể hủy đơn.'; input.focus(); return; }
                    finish(value);
                };
                const onClose = () => finish(null);
                const onBackdrop = event => { if (event.target === modal) finish(null); };
                const onKeydown = event => { if (event.key === 'Escape') finish(null); };
                input.value = '';
                error.textContent = '';
                modal.classList.add('show');
                submit.addEventListener('click', onSubmit);
                close.addEventListener('click', onClose);
                modal.addEventListener('click', onBackdrop);
                document.addEventListener('keydown', onKeydown);
                setTimeout(() => input.focus(), 0);
            });
        }

        const user = <?= json_encode($user ?? null, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?: 'null' ?>;
        const isStaff = ['quanly', 'nhanvien'].includes(user?.role || '');
        const tbody = document.getElementById('order-body');
        function normalizeText(value) {
            return String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g,'')
                .replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().trim();
        }
        function escapeHTML(value) {
            return String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
        }
        function isDoneStatus(o) { return ['da thanh toan','hoan thanh','xong'].includes(normalizeText(o.status)); }
        function isCancelledStatus(o) { return normalizeText(o.status).includes('huy'); }
        function parseOrderTime(o) {
            for (const value of [o.createdAt, o.created_at, o.orderDate, o.date, o.time]) {
                if (value === null || value === undefined || value === '') continue;
                if (/^\d{10,13}$/.test(String(value))) {
                    const n = Number(value); return n < 1e11 ? n * 1000 : n;
                }
                const str = String(value).trim();
                const vi = str.match(/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})(?:[,\s]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?/);
                if (vi) return Date.UTC(+vi[3],+vi[2]-1,+vi[1],+(vi[4]||0)-7,+(vi[5]||0),+(vi[6]||0));
                const date = Date.parse(str); if (Number.isFinite(date)) return date;
            }
            return 0;
        }
        function updateStatsDisplay(t,p,d,c) {
            document.getElementById('total-count').textContent=t;
            document.getElementById('pending-count').textContent=p;
            document.getElementById('done-count').textContent=d;
            document.getElementById('cancelled-count').textContent=c;
        }
        function renderOrders(orders, error='') {
            tbody.replaceChildren();
            if (error) {
                tbody.innerHTML=`<tr><td colspan="4" style="text-align:center;padding:30px;color:#b33">${escapeHTML(error)}</td></tr>`;
                updateStatsDisplay(0,0,0,0);return;
            }
            if (!Array.isArray(orders) || orders.length===0) {
                tbody.innerHTML='<tr><td colspan="4" style="text-align:center;padding:36px 20px;color:#65758b">Bạn chưa có đơn hàng nào. <a href="san-pham.php" style="color:#d35400">Xem sản phẩm</a></td></tr>';
                updateStatsDisplay(0,0,0,0);return;
            }
            const sorted=[...orders].sort((a,b)=>parseOrderTime(b)-parseOrderTime(a));
            updateStatsDisplay(sorted.length,sorted.filter(o=>!isDoneStatus(o)&&!isCancelledStatus(o)).length,sorted.filter(isDoneStatus).length,sorted.filter(isCancelledStatus).length);
            sorted.forEach(o=>{
                const id=String(o.id || o.firebase_id || o.orderId || '');
                const done=isDoneStatus(o), canceled=isCancelledStatus(o);
                const status=done ? '<span class="badge completed">HOÀN THÀNH</span>' : canceled
                    ? `<span class="badge cancelled">ĐÃ HỦY</span><span class="cancel-reason">Lý do: ${escapeHTML(o.reason || o.cancelReason || 'Chưa có')}</span>`
                    : `<span class="badge waiting">${escapeHTML(o.status || 'CHỜ XỬ LÝ')}</span>`;
                const items=Array.isArray(o.items) ? o.items : [];
                const product=items.length ? items.map(i=>`${i.name||i.productName||'Sản phẩm'} (x${Number(i.quantity??i.qty??1)})`).join(', ') : (o.product || 'Tác phẩm mỹ nghệ');
                const rawAmount=o.total ?? o.totalAmount ?? o.price ?? 0;
                const amount=Number(String(rawAmount).replace(/[^0-9.]/g,''))||0;
                const tr=document.createElement('tr');
                tr.innerHTML=`<td><span class="order-id">#${escapeHTML(o.orderId || o.maDonHang || id)}</span><br><small>🕒 ${escapeHTML(o.date || o.orderDate || '')}</small></td>
                <td><span class="customer-name">${escapeHTML(o.customer || o.customerName || 'Khách hàng')}</span><br><small>📍 ${escapeHTML(o.address || 'Giao tận nơi')}</small></td>
                <td><span class="product-price">${amount.toLocaleString('vi-VN')}₫</span><div class="product-desc">${escapeHTML(product)}</div></td>
                <td>${status}${isStaff&&!done&&!canceled ? '<div class="btn-group"><button type="button" class="btn-cancel">HỦY ĐƠN</button></div>' : ''}</td>`;
                const cancelButton=tr.querySelector('.btn-cancel');
                if(cancelButton)cancelButton.addEventListener('click',()=>handleCancel(id));
                tbody.appendChild(tr);
            });
        }
        async function refreshOrders() {
            try {
                const response=await fetch('kiem-tra-don-hang.php?tc_orders_api=list',{credentials:'same-origin',cache:'no-store'});
                const result=await response.json();
                if (!response.ok || !result.ok) throw new Error(result.error || 'Không tải được đơn hàng.');
                renderOrders(result.orders || []);
            } catch(e) { renderOrders([], 'Không thể tải đơn hàng: '+e.message); }
        }
        async function handleCancel(id) {
            if (!isStaff) return;
            const reason=await askCancelReason();
            if(reason===null)return;
            try {
                const params=new URLSearchParams({csrf:tcOrderCsrf,id,reason});
                const response=await fetch('kiem-tra-don-hang.php?tc_orders_api=cancel',{method:'POST',body:params,credentials:'same-origin',cache:'no-store'});
                const result=await response.json();
                if(!response.ok || !result.ok)throw new Error(result.error||'Không thể hủy đơn.');
                await refreshOrders();
            } catch(e) { renderOrders([], 'Không thể hủy đơn: '+e.message); }
        }
        // Dữ liệu hiển thị ngay từ PHP: không phụ thuộc listener realtime trả về bản ghi.
        renderOrders(tcInitialOrders, tcInitialError);
        // Cập nhật thay đổi từ trang nhân viên/quản lý sau mỗi 15 giây.
        setInterval(refreshOrders,15000);
    </script>
<?php require __DIR__ . '/chatbot_widget.php'; ?>
</body>
</html>