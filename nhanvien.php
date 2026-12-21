<?php require __DIR__ . '/bootstrap.php'; ?>
<!DOCTYPE html>
<html lang="vi">
<head>
<script>window.__TC_PRELOADED = <?php echo json_encode($preloaded, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'; ?>;</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hệ Thống Quản Trị Toàn Diện - Thủ Công Việt</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

    <style>
        :root {
            --primary: #2c3e50; --secondary: #d35400; --success: #27ae60;
            --danger: #e74c3c; --bg: #f4f7f6; --info: #2980b9; --text: #333;
            --white: #ffffff; --gray: #95a5a6;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Segoe UI', Roboto, sans-serif; background: var(--bg); display: flex; min-height: 100vh; color: var(--text); }

        /* SIDEBAR */
        .sidebar { width: 260px; background: var(--primary); color: white; position: fixed; height: 100%; z-index: 10; transition: 0.3s; box-shadow: 4px 0 10px rgba(0,0,0,0.1); }
        .sidebar-header { padding: 25px; text-align: center; background: #1a252f; border-bottom: 1px solid #34495e; }
        .sidebar-menu { list-style: none; padding: 0; margin: 0; }
        .sidebar-menu a {
            display: block; padding: 15px 25px; color: #bdc3c7;
            border-left: 4px solid transparent; cursor: pointer; text-decoration: none; transition: 0.2s;
        }
        .sidebar-menu a.active, .sidebar-menu a:hover {
            background: #34495e; color: white; border-left: 4px solid var(--secondary);
        }

        /* MAIN CONTENT */
        .content { margin-left: 260px; padding: 30px; width: calc(100% - 260px); transition: 0.3s; }
        .card { background: var(--white); padding: 25px; border-radius: 15px; display: none; box-shadow: 0 5px 15px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card.active { display: block; animation: fade .4s ease-out; }
        
        /* DASHBOARD STATS */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-item { background: var(--white); padding: 20px; border-radius: 12px; display: flex; align-items: center; gap: 15px; box-shadow: 0 4px 6px rgba(0,0,0,0.02); }
        .stat-icon { width: 50px; height: 50px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: white; }

        /* TABLE STYLES */
        table { width: 100%; border-collapse: collapse; margin-top: 20px; background: white; }
        th, td { padding: 15px; border-bottom: 1px solid #eee; text-align: left; }
        th { background: #f8f9fa; color: #666; font-weight: 600; text-transform: uppercase; font-size: 11px; letter-spacing: 0.5px; }
        .img-preview { width: 45px; height: 45px; border-radius: 8px; object-fit: cover; border: 1px solid #ddd; }
        .avatar { border-radius: 50%; }

        /* BADGES & BUTTONS */
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 10px; color: white; font-weight: bold; text-transform: uppercase; display: inline-block; }
        .bg-new { background: #f1c40f; } .bg-done { background: var(--success); } .bg-cancel { background: var(--danger); }
        .bg-called { background: var(--success); } .bg-waiting { background: var(--danger); }
        
        .phone-link { color: var(--info); text-decoration: none; font-weight: bold; display: inline-flex; align-items: center; gap: 5px; }
        .phone-link:hover { text-decoration: underline; }

        .btn { padding: 9px 16px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; font-size: 13px; }
        .btn-primary { background: var(--secondary); color: white; }
        .btn-danger { background: var(--danger); color: white; }
        .btn-info { background: var(--info); color: white; }
        .btn-outline { border: 1px solid #ddd; background: none; color: #666; }
        .btn-sm { padding: 5px 10px; font-size: 11px; }

        /* MODAL */
        .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); justify-content: center; align-items: center; z-index: 1000; backdrop-filter: blur(4px); }
        .modal-content { background: white; padding: 30px; width: 550px; border-radius: 15px; position: relative; max-height: 90vh; overflow-y: auto; }
        input, select, textarea { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 15px; outline: none; }
        label { font-size: 12px; font-weight: bold; color: #555; display: block; margin-bottom: 4px; }

        /* TOAST */
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 9999; }
        .toast { background: white; padding: 15px 25px; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); margin-bottom: 10px; display: flex; align-items: center; gap: 15px; border-left: 5px solid var(--secondary); animation: slideIn 0.3s ease-out; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fade { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        #invoice-print { display: none; padding: 40px; }
        @media print {
            body * { visibility: hidden; }
            #invoice-print, #invoice-print * { visibility: visible; }
            #invoice-print { display: block; position: absolute; left: 0; top: 0; width: 100%; }
        }
        .tc-support-section{padding:14px;overflow:hidden}
        @media(max-width:720px){.tc-support-section{padding:8px}.tc-support-section iframe{height:calc(100dvh - 125px)!important;min-height:530px!important}}

        /* Thông báo giao diện mới - không dùng hộp thoại trình duyệt/localhost */
        .toast-container { position:fixed; right:24px; top:22px; z-index:12000; display:flex; flex-direction:column; gap:12px; width:min(390px,calc(100vw - 32px)); pointer-events:none; }
        .toast { pointer-events:auto; position:relative; display:flex; align-items:flex-start; gap:13px; background:#fff; padding:17px 42px 17px 17px; border:1px solid #e8edf2; border-left:5px solid #20a663; border-radius:14px; box-shadow:0 12px 35px rgba(24,39,56,.17); animation:slideIn .25s ease-out; color:#263648; }
        .toast.error { border-left-color:#dc3545; }
        .toast.info { border-left-color:#2878c7; }
        .toast .toast-icon { width:32px; height:32px; flex-shrink:0; border-radius:50%; background:#e6f7ed; color:#1f9c5c; display:grid; place-items:center; font-size:17px; }
        .toast.error .toast-icon { background:#fff0f1; color:#ce3545; }
        .toast.info .toast-icon { background:#eaf4ff; color:#2878c7; }
        .toast .toast-text { min-width:0; flex:1; }
        .toast .toast-title { display:block; font-size:16px; font-weight:750; margin-bottom:3px; }
        .toast .toast-desc { font-size:14px; line-height:1.5; overflow-wrap:anywhere; color:#586373; }
        .toast .toast-close { position:absolute; right:10px; top:10px; border:0; background:transparent; color:#7e8996; padding:6px; border-radius:7px; cursor:pointer; }
        .toast .toast-close:hover { background:#f1f4f7; }
        .tc-confirm-overlay { position:fixed; inset:0; z-index:13000; display:none; align-items:center; justify-content:center; padding:20px; background:rgba(16,28,42,.56); backdrop-filter:blur(3px); }
        .tc-confirm-overlay.is-open { display:flex; }
        .tc-confirm-card { width:min(440px,100%); padding:27px; background:white; border-radius:19px; box-shadow:0 20px 60px #1525364d; }
        .tc-confirm-symbol { width:50px; height:50px; border-radius:15px; display:grid; place-items:center; margin-bottom:16px; background:#fff1e5; color:#d35400; font-size:23px; }
        .tc-confirm-card h3 { margin:0 0 8px; font-size:21px; color:#27374a; }
        .tc-confirm-card p { margin:0 0 22px; font-size:15px; line-height:1.6; color:#5f6a78; }
        .tc-confirm-actions { display:flex; justify-content:flex-end; gap:10px; }
        .tc-confirm-actions button { border:0; border-radius:10px; padding:12px 21px; font-size:15px; font-weight:700; cursor:pointer; }
        .tc-confirm-cancel { background:#eef1f5; color:#344256; }
        .tc-confirm-accept { background:#d64040; color:#fff; }
        .tc-confirm-actions button:focus-visible,.toast-close:focus-visible { outline:3px solid #5893df; outline-offset:2px; }
        @media(max-width:600px) { .toast-container {right:16px;top:12px;} .tc-confirm-card { padding:22px; } }
    </style>
    <script src="js/notifications.js"></script>
<script src="js/mysql-compat.js"></script>
<script>window.TC_INITIAL_ACCOUNT_UID = <?= json_encode((string)($_SESSION['uid'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="auth_session_sync.js?v=2" defer></script>
</head>
<body>

    <aside class="sidebar">
        <div class="sidebar-header">
            <h3 style="margin:0;">THỦ CÔNG VIỆT</h3>
            <small style="color: var(--gray);">Hệ Thống Nhân Viên</small>
        </div>
        <ul class="sidebar-menu">
            <li><a id="link-order" class="active" onclick="switchSection('order')"><i class="fas fa-shopping-cart"></i> Đơn hàng</a></li>
            <li><a id="link-sanpham" onclick="switchSection('sanpham')"><i class="fas fa-boxes"></i> Kho Sản phẩm</a></li>
            <li><a id="link-nghenhan" onclick="switchSection('nghenhan')"><i class="fas fa-user-tie"></i> Nghệ nhân</a></li>
            <li><a id="link-khachhang" onclick="switchSection('khachhang')"><i class="fas fa-gem"></i> Khách Đăng Ký</a></li>
            <li><a id="link-support" href="#support" onclick="switchSection('support');return false;"><i class="fas fa-comments"></i> 💬 Chat khách hàng / AI</a></li>
            <li style="margin-top: 20px;"><a href="#" onclick="logoutEmployee(event)"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a></li>
            <li style="margin-top: 20px;"><a href="index.php" target="_blank"><i class="fas fa-external-link-alt"></i> Xem Website</a></li>
            
        </ul>
    </aside>
    <main class="content">
        <div class="stats-grid">
            <div class="stat-item"><div class="stat-icon" style="background:var(--info)"><i class="fas fa-receipt"></i></div><div><small>Đơn hàng</small><div id="stat-orders" style="font-weight:bold;font-size:1.2rem">0</div></div></div>
            <div class="stat-item"><div class="stat-icon" style="background:var(--success)"><i class="fas fa-wallet"></i></div><div><small>Doanh thu</small><div id="stat-revenue" style="font-weight:bold;font-size:1.2rem">0đ</div></div></div>
            <div class="stat-item"><div class="stat-icon" style="background:var(--secondary)"><i class="fas fa-box"></i></div><div><small>Sản phẩm</small><div id="stat-products" style="font-weight:bold;font-size:1.2rem">0</div></div></div>
        </div>

        <section id="order" class="card active">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <h2><i class="fas fa-clipboard-list"></i> Quản lý Đơn hàng</h2>
                <button class="btn btn-outline btn-sm" onclick="location.reload()"><i class="fas fa-sync"></i> Làm mới</button>
            </div>
            <table>
                <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Sản phẩm</th><th>Tổng tiền</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
                <tbody id="oBody"></tbody>
            </table>
        </section>

        <section id="sanpham" class="card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <h2><i class="fas fa-tags"></i> Kho Sản Phẩm</h2>
                <button class="btn btn-primary" onclick="openProductModal()"><i class="fas fa-plus"></i> Thêm Sản Phẩm</button>
            </div>
            <table>
                <thead><tr><th>Ảnh</th><th>Tên sản phẩm</th><th>Thể loại</th><th>Giá bán</th><th>Kho</th><th>Thao tác</th></tr></thead>
                <tbody id="pBody"></tbody>
            </table>
        </section>

        <section id="nghenhan" class="card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <h2><i class="fas fa-user-circle"></i> Danh sách Nghệ nhân</h2>
                <button class="btn btn-primary" onclick="openArtisanModal()"><i class="fas fa-user-plus"></i> Thêm Nghệ nhân</button>
            </div>
            <table>
                <thead><tr><th>Ảnh</th><th>Họ tên</th><th>Làng nghề</th><th>Danh hiệu</th><th>Thao tác</th></tr></thead>
                <tbody id="aBody"></tbody>
            </table>
        </section>

        <section id="khachhang" class="card">
            <h2><i class="fas fa-gem"></i> Khách Hàng Đăng Ký Tư Vấn</h2>
            <table>
                <thead><tr><th>Họ tên</th><th>Số điện thoại</th><th>Trạng thái / Ngày</th><th>Thao tác</th></tr></thead>
                <tbody id="cBody"></tbody>
            </table>
        </section>
        <section id="support" class="card tc-support-section">
            <h2 style="margin:0 0 14px"><i class="fas fa-comments"></i> Hỗ trợ trực tuyến khách hàng</h2>
            <iframe id="staff-support-iframe" title="Hộp thư hỗ trợ trực tuyến" data-src="ho-tro-truc-tuyen.php?embed=1" loading="lazy" style="width:100%;height:calc(100dvh - 175px);min-height:580px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;display:block;"></iframe>
        </section>
    </main>

    <div id="pModal" class="modal"><div class="modal-content">
        <h3 id="pTitle">Sản phẩm</h3>
        <input type="hidden" id="pId">
        <label>Tên sản phẩm</label><input id="pName" placeholder="Tên sản phẩm...">
        <div style="display: flex; gap: 15px;">
            <div style="flex: 1;"><label>Thể loại</label>
                <select id="pCat">
                    <option value="Gốm sứ">Gốm sứ</option>
                    <option value="Mây tre đan">Mây tre đan</option>
                    <option value="Đồ gỗ">Đồ gỗ</option>
                    <option value="Lụa tơ tằm">Lụa tơ tằm</option>
                    <option value="Tranh dân gian">Tranh dân gian</option>
                </select>
            </div>
            <div style="flex: 1;"><label>Số lượng kho</label><input id="pStock" type="number" value="10"></div>
        </div>
        <div style="display: flex; gap: 15px;">
            <div style="flex: 1;"><label>Giá gốc (đ)</label><input id="pPrice" type="number"></div>
            <div style="flex: 1;"><label>Giảm (%)</label><input id="pSale" type="number" value="0"></div>
        </div>
        <label>Mô tả ngắn</label><textarea id="pDesc" rows="2"></textarea>
        <label>Hình ảnh</label><input type="file" accept="image/*" onchange="encodeImg(this)">
        <div style="text-align: right; margin-top: 10px;">
            <button class="btn btn-outline" onclick="closeAllModals()">Hủy bỏ</button>
            <button class="btn btn-primary" onclick="saveProduct()">Lưu sản phẩm</button>
        </div>
    </div></div>

    <div id="aModal" class="modal"><div class="modal-content">
        <h3 id="aTitle">Thông tin Nghệ nhân</h3>
        <input type="hidden" id="aId">
        <label>Họ tên nghệ nhân</label><input id="aName">
        <label>Làng nghề / Chuyên môn</label><input id="aVillage">
        <label>Danh hiệu</label><input id="aAward" placeholder="VD: Nghệ nhân Ưu tú">
        <label>Tiểu sử</label><textarea id="aText" rows="4"></textarea>
        <label>Ảnh chân dung</label><input type="file" onchange="encodeImg(this)">
        <div style="text-align: right; margin-top: 10px;">
            <button class="btn btn-outline" onclick="closeAllModals()">Hủy</button>
            <button class="btn btn-primary" onclick="saveArtisan()">Lưu thông tin</button>
        </div>
    </div></div>

    <div id="toast-container" class="toast-container" role="region" aria-label="Thông báo hệ thống" aria-live="polite"></div>
    <div id="tc-confirm" class="tc-confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="tc-confirm-title" aria-describedby="tc-confirm-message">
        <div class="tc-confirm-card">
            <div class="tc-confirm-symbol"><i class="fas fa-exclamation-triangle"></i></div>
            <h3 id="tc-confirm-title">Xác nhận thao tác</h3>
            <p id="tc-confirm-message">Bạn chắc chắn muốn thực hiện thao tác này?</p>
            <div class="tc-confirm-actions">
                <button class="tc-confirm-cancel" id="tc-confirm-no" type="button">Hủy</button>
                <button class="tc-confirm-accept" id="tc-confirm-yes" type="button">Đồng ý</button>
            </div>
        </div>
    </div>
    <audio id="notif-sound" src="https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3"></audio>

    <div id="invoice-print">
        <center>
            <h1>THỦ CÔNG VIỆT</h1>
            <p>Địa chỉ: Làng nghề truyền thống Việt Nam | Hotline: 0366.388.104</p>
            <hr>
            <h2>HÓA ĐƠN BÁN HÀNG</h2>
        </center>
        <div id="inv-content" style="margin: 30px 0; line-height: 2;"></div>
        <hr>
        <center><p>Cảm ơn quý khách đã ủng hộ tinh hoa Việt!</p></center>
    </div>

    <script>
        // Cấu hình Firebase - Thay thế URL nếu cần
        const firebaseConfig = {databaseURL: 'mysql://thucongviet'};
        firebase.initializeApp(firebaseConfig);
        const db = firebase.database();
        // Bảo vệ trang nhân viên bằng phiên PHP thật, không dựa vào sessionStorage.
        async function verifyEmployeeSession() {
            try {
                const response = await fetch('api.php?action=me', { credentials: 'same-origin', cache: 'no-store' });
                const result = await response.json();
                const user = result.user;
                if (!response.ok || !user) {
                    sessionStorage.setItem('redirectAfterLogin', 'nhanvien.php');
                    location.replace('login.php');
                    return;
                }
                if (!['nhanvien', 'quanly', 'admin'].includes(user.role)) {
                    showToast('Tài khoản không có quyền truy cập trang nhân viên.', 'fa-times-circle', 'error');
                    location.replace('index.php');
                    return;
                }
                // Không cache danh tính: dựa vào PHP Session đang hoạt động.
                localStorage.removeItem('user');
                localStorage.removeItem('userRole');
            } catch (error) {
                showToast('Không thể xác minh phiên đăng nhập. Vui lòng thử lại.', 'fa-times-circle', 'error');
                location.replace('login.php');
            }
        }
        window.logoutEmployee = async function(event) {
            if (event) event.preventDefault();
            try {
                await fetch('api.php?action=logout', { method: 'POST', credentials: 'same-origin' });
            } finally {
                localStorage.removeItem('user');
                localStorage.removeItem('userRole');
                sessionStorage.clear();
                location.replace('index.php');
            }
        };
        verifyEmployeeSession();

        let tempImg = "";

        // Chuyển đổi các Section
        function switchSection(id) {
            document.querySelectorAll('.card').forEach(c => c.classList.remove('active'));
            document.querySelectorAll('.sidebar-menu a').forEach(a => a.classList.remove('active'));
            document.getElementById(id).classList.add('active');
            const stats = document.querySelector('.stats-grid');
            if (stats) stats.style.display = id === 'support' ? 'none' : '';
            document.getElementById('link-' + id).classList.add('active');
            const supportFrame = document.getElementById('staff-support-iframe');
            if (id === 'support' && supportFrame && !supportFrame.src) supportFrame.src = supportFrame.dataset.src;
        }

        function closeAllModals() {
            document.querySelectorAll('.modal').forEach(m => m.style.display = 'none');
            tempImg = "";
        }

        function encodeImg(input) {
            const file = input.files[0];
            const reader = new FileReader();
            reader.onloadend = () => { tempImg = reader.result; };
            if (file) reader.readAsDataURL(file);
        }

        function showToast(message, icon = 'fa-check-circle', type = 'success') {
            const container = document.getElementById('toast-container');
            if (!container) return;
            const toast = document.createElement('div');
            toast.className = 'toast ' + (type === 'error' ? 'error' : type === 'info' ? 'info' : 'success');
            toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
            const emblem = document.createElement('span');
            emblem.className = 'toast-icon';
            const iconEl = document.createElement('i');
            iconEl.className = 'fas ' + (type === 'error' ? 'fa-times-circle' : type === 'info' ? 'fa-info-circle' : icon);
            emblem.appendChild(iconEl);
            const content = document.createElement('div');
            content.className = 'toast-text';
            const heading = document.createElement('strong');
            heading.className = 'toast-title';
            heading.textContent = 'Hệ thống';
            const desc = document.createElement('div');
            desc.className = 'toast-desc';
            desc.textContent = String(message);
            content.append(heading, desc);
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'toast-close';
            close.setAttribute('aria-label', 'Đóng thông báo');
            close.innerHTML = '<i class="fas fa-times"></i>';
            close.onclick = () => toast.remove();
            toast.append(emblem, content, close);
            container.prepend(toast);
            while (container.childElementCount > 4) container.lastElementChild.remove();
            setTimeout(() => toast.remove(), 4300);
        }

        // Hộp xác nhận tùy chỉnh; không xuất hiện chữ "localhost cho biết".
        function staffConfirm(message) {
            return new Promise(resolve => {
                const overlay = document.getElementById('tc-confirm');
                const yes = document.getElementById('tc-confirm-yes');
                const no = document.getElementById('tc-confirm-no');
                document.getElementById('tc-confirm-message').textContent = String(message);
                overlay.classList.add('is-open');
                const previouslyFocused = document.activeElement;
                const finish = ok => {
                    overlay.classList.remove('is-open');
                    yes.removeEventListener('click', approve);
                    no.removeEventListener('click', reject);
                    overlay.removeEventListener('click', backdrop);
                    document.removeEventListener('keydown', onKey);
                    if (previouslyFocused && typeof previouslyFocused.focus === 'function') previouslyFocused.focus();
                    resolve(ok);
                };
                const approve = () => finish(true);
                const reject = () => finish(false);
                const backdrop = event => { if (event.target === overlay) reject(); };
                const onKey = event => {
                    if (event.key === 'Escape') reject();
                    if (event.key === 'Tab') {
                        const focusables = [no, yes];
                        const index = focusables.indexOf(document.activeElement);
                        if (event.shiftKey && index === 0) { event.preventDefault(); yes.focus(); }
                        else if (!event.shiftKey && index === 1) { event.preventDefault(); no.focus(); }
                    }
                };
                yes.addEventListener('click', approve);
                no.addEventListener('click', reject);
                overlay.addEventListener('click', backdrop);
                document.addEventListener('keydown', onKey);
                no.focus();
            });
        }

        async function deleteStaffRecord(table, id, message) {
            const allowed = ['orders', 'products', 'artisans', 'khach_hang'];
            if (!allowed.includes(table) || !id) return;
            if (!await staffConfirm(message)) return;
            try {
                await db.ref(table + '/' + id).remove();
                showToast('Đã xóa dữ liệu thành công.');
            } catch (error) {
                console.error('[Xóa dữ liệu]', error);
                showToast('Không thể xóa dữ liệu. Vui lòng thử lại.', 'fa-times-circle', 'error');
            }
        }

        // PRODUCTS LOGIC
        function openProductModal(id = null, data = null) {
            document.getElementById('pId').value = id || "";
            document.getElementById('pName').value = data?.info1 || "";
            document.getElementById('pPrice').value = data?.info2 || "";
            document.getElementById('pSale').value = data?.sale || 0;
            document.getElementById('pStock').value = data?.info3 || 0;
            document.getElementById('pDesc').value = data?.desc || "";
            document.getElementById('pCat').value = data?.category || "Gốm sứ";
            tempImg = data?.img || "";
            document.getElementById('pTitle').innerText = id ? "Sửa sản phẩm" : "Thêm sản phẩm mới";
            document.getElementById('pModal').style.display = 'flex';
        }

        function saveProduct() {
            const id = document.getElementById('pId').value;
            const obj = {
                info1: document.getElementById('pName').value,
                info2: document.getElementById('pPrice').value,
                info3: document.getElementById('pStock').value,
                sale: document.getElementById('pSale').value,
                category: document.getElementById('pCat').value,
                desc: document.getElementById('pDesc').value,
                img: tempImg || "https://via.placeholder.com/150"
            };
            if (id) db.ref('products/' + id).update(obj);
            else db.ref('products').push(obj);
            closeAllModals();
            showToast("Lưu sản phẩm thành công", "fa-check");
        }

        // ARTISAN LOGIC
        function openArtisanModal(id = null, data = null) {
            document.getElementById('aId').value = id || "";
            document.getElementById('aName').value = data?.info1 || "";
            document.getElementById('aVillage').value = data?.info2 || "";
            document.getElementById('aAward').value = data?.award || "";
            document.getElementById('aText').value = data?.text || "";
            tempImg = data?.img || "";
            document.getElementById('aModal').style.display = 'flex';
        }

        function saveArtisan() {
            const id = document.getElementById('aId').value;
            const obj = {
                info1: document.getElementById('aName').value,
                info2: document.getElementById('aVillage').value,
                award: document.getElementById('aAward').value,
                text: document.getElementById('aText').value,
                img: tempImg || "https://via.placeholder.com/150"
            };
            if(id) db.ref('artisans/' + id).update(obj);
            else db.ref('artisans').push(obj);
            closeAllModals();
        }
            // Thêm hàm này để các nút Duyệt/Hủy bên trên chạy được
function updateStatus(id, newStatus) {
    db.ref('orders/' + id).update({ 
        status: newStatus 
    }).then(() => {
        showToast("Đã cập nhật trạng thái đơn hàng", "fa-check-circle");
    });
}
// Hàm in hóa đơn (Cũng phải ở ngoài)
function printInvoice(encodedData, key) {
    const data = JSON.parse(decodeURIComponent(encodedData));
    const price = parseInt(data.price || data.total || 0);
    const content = `
        <p><b>Mã đơn:</b> #${key.slice(-5).toUpperCase()}</p>
        <p><b>Khách hàng:</b> ${data.customer || data.name || 'Khách lẻ'}</p>
        <p><b>Sản phẩm:</b> ${data.product || 'N/A'}</p>
        <p><b>Thành tiền:</b> <b>${price.toLocaleString()}đ</b></p>
    `;
    document.getElementById('inv-content').innerHTML = content;
    window.print();
}

        function renderAll() {
    // 1. Render Orders (Đơn hàng)
    db.ref('orders').on('value', s => {
        let h = "", totalRev = 0, count = 0;
        s.forEach(c => {
            const d = c.val();
            const price = parseInt(d.price || d.total || 0);
            
            // CHỈ TÍNH DOANH THU CHO ĐƠN HOÀN THÀNH HOẶC ĐÃ THANH TOÁN
            if(['Hoàn thành', 'Đã thanh toán', 'Xong'].includes(d.status)) totalRev += price;
            count++;

            // Phân loại màu sắc Trạng thái
            let statusClass = 'bg-new'; // Mặc định: Mới/Chờ
            if(d.status === 'Hoàn thành' || d.status === 'Xong') statusClass = 'bg-done';
            if(d.status === 'Đã hủy') statusClass = 'bg-cancel';

            h += `<tr>
    <td>#${c.key.slice(-5).toUpperCase()}</td>
    <td><b>${d.customer || d.name || 'Khách lẻ'}</b><br><small>${d.phone || ''}</small></td>
    <td>${d.product || 'N/A'}</td>
    <td style="color:var(--secondary); font-weight:bold">${price.toLocaleString()}đ</td>
    <td><span class="badge ${d.status=='Mới'?'bg-new': (d.status=='Đã hủy'?'bg-cancel':'bg-done')}">${d.status || 'Mới'}</span></td>
    
    <td>
        <button class="btn btn-sm btn-info" onclick='printInvoice(${JSON.stringify(d)}, "${c.key}")'>
            <i class="fas fa-print"></i>
        </button>

        ${(d.status !== 'Hoàn thành' && d.status !== 'Đã hủy') ? `
            <button class="btn btn-sm btn-outline" style="color:green; border-color:green" onclick="updateStatus('${c.key}', 'Hoàn thành')">
                <i class="fas fa-check"></i>
            </button>
            <button class="btn btn-sm btn-outline" style="color:red; border-color:red" onclick="updateStatus('${c.key}', 'Đã hủy')">
                <i class="fas fa-times"></i>
            </button>
        ` : ''}

        <button class="btn btn-sm btn-danger" onclick="deleteStaffRecord('orders', '${c.key}', 'Bạn có chắc chắn muốn xóa đơn hàng này?')">
            <i class="fas fa-trash"></i>
        </button>
    </td>
</tr>`;
        });
        document.getElementById('oBody').innerHTML = h || "<tr><td colspan='6'>Chưa có đơn hàng nào</td></tr>";
        document.getElementById('stat-orders').innerText = count;
        document.getElementById('stat-revenue').innerText = totalRev.toLocaleString() + 'đ';
    });

      

// 2. Render Products (Sản phẩm)
db.ref('products').on('value', s => {
    let h = "", pCount = 0;
    s.forEach(c => {
        const d = c.val(); 
        pCount++;
        
        // Cảnh báo kho: Nếu số lượng < 5 sẽ hiện chữ đỏ
        const stock = parseInt(d.info3 || 0);
        const stockStyle = stock < 5 ? "color:var(--danger); font-weight:bold;" : "";
        const stockLabel = stock < 5 ? `<br><small style="color:var(--danger)">Sắp hết hàng!</small>` : "";

        h += `<tr>
            <td><img src="${d.img || 'https://via.placeholder.com/50'}" class="img-preview"></td>
            <td><b>${d.info1}</b><br><small style="color:var(--gray)">${c.key.slice(-6).toUpperCase()}</small></td>
            <td><span class="cat-tag" style="background:#f0f2f5; padding:4px 8px; border-radius:6px; font-size:11px; color:var(--primary)">${d.category || 'Chưa phân loại'}</span></td>
            <td>
                ${Number(d.info2).toLocaleString()}đ 
                ${d.sale > 0 ? `<small style="color:var(--danger); display:block">Giảm ${d.sale}%</small>` : ''}
            </td>
            <td style="${stockStyle}">${stock} ${stockLabel}</td>
            <td>
                <button class="btn btn-sm btn-outline" onclick='openProductModal("${c.key}", ${JSON.stringify(d).replace(/'/g, "&apos;")})'>
                    <i class="fas fa-edit"></i> Sửa
                </button>
                <button class="btn btn-sm btn-danger" onclick="deleteStaffRecord('products', '${c.key}', 'Bạn có chắc chắn muốn xóa sản phẩm này khỏi kho?')">
                    <i class="fas fa-trash"></i>
                </button>
            </td>
        </tr>`;
    });
    document.getElementById('pBody').innerHTML = h || "<tr><td colspan='6'>Kho hàng trống</td></tr>";
    document.getElementById('stat-products').innerText = pCount;
});

// 3. Render Artisans (Nghệ nhân)
db.ref('artisans').on('value', s => {
    let h = "";
    s.forEach(c => {
        const d = c.val();
        h += `<tr>
            <td><img src="${d.img || 'https://via.placeholder.com/50'}" class="img-preview avatar"></td>
            <td><b>${d.info1}</b></td>
            <td><i class="fas fa-map-marker-alt" style="color:var(--secondary)"></i> ${d.info2}</td>
            <td><span style="color:var(--info); font-size:12px"><i class="fas fa-medal"></i> ${d.award || 'Nghệ nhân'}</span></td>
            <td>
                <button class="btn btn-sm btn-outline" onclick='openArtisanModal("${c.key}", ${JSON.stringify(d).replace(/'/g, "&apos;")})'>
                    <i class="fas fa-user-edit"></i> Sửa
                </button>
                <button class="btn btn-sm btn-danger" onclick="deleteStaffRecord('artisans', '${c.key}', 'Bạn có chắc chắn muốn xóa thông tin nghệ nhân này?')">
                    <i class="fas fa-user-slash"></i>
                </button>
            </td>
        </tr>`;
    });
    document.getElementById('aBody').innerHTML = h || "<tr><td colspan='5'>Chưa có dữ liệu nghệ nhân</td></tr>";
});

            // D. RENDER KHÁCH ĐĂNG KÝ (Đồng bộ với Trang Chủ)
        db.ref('khach_hang').on('value', s => {
            let h = "";
            s.forEach(c => {
                const d = c.val();
                const status = d.trangThaiCall || 'Chưa gọi';
                const statusClass = status === 'Đã gọi' ? 'bg-called' : 'bg-waiting';
                const rawPhone = (d.soDienThoai || "").replace(/\s+/g, '');

                h += `<tr>
                    <td><b>${d.hoTen || "N/A"}</b></td>
                    <td>
                        <a href="tel:${rawPhone}" class="phone-link">
                            <i class="fas fa-phone-alt"></i> ${d.soDienThoai || "N/A"}
                        </a>
                    </td>
                    <td>
                        <span class="badge ${statusClass}">${status}</span><br>
                        <small style="color:#999; font-size:10px">${d.ngayDangKy || "-"}</small>
                    </td>
                    <td>
                        <button class="btn btn-sm ${status === 'Đã gọi' ? 'btn-outline' : 'btn-primary'}" 
                                onclick="updateCallStatus('${c.key}', '${status === 'Đã gọi' ? 'Chưa gọi' : 'Đã gọi'}')">
                            <i class="fas ${status === 'Đã gọi' ? 'fa-undo' : 'fa-check'}"></i> 
                            ${status === 'Đã gọi' ? 'Gọi lại' : 'Xong'}
                        </button>
                        <button class="btn btn-sm btn-danger" onclick="deleteStaffRecord('khach_hang', '${c.key}', 'Bạn có chắc chắn muốn xóa khách hàng này?')">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>`;
            });
            document.getElementById('cBody').innerHTML = h || "<tr><td colspan='4'>Chưa có dữ liệu</td></tr>";
        });
    }
// Hàm cập nhật trạng thái - Phải để ở ngoài để nút onclick có thể gọi được
window.updateCallStatus = function(id, newStatus) {
    db.ref('khach_hang/' + id).update({ 
        trangThaiCall: newStatus 
    })
    .then(() => {
        // Nếu có hàm showToast thì gọi, không thì dùng alert để kiểm tra
        if (typeof showToast === "function") {
            showToast("Đã cập nhật: " + newStatus, "fa-check-circle");
        } else {
            console.log("Đã cập nhật trạng thái thành công");
        }
    })
    .catch((error) => {
        console.error("Lỗi cập nhật:", error);
        showToast("Không thể cập nhật trạng thái!", "fa-times-circle", "error");
    });
};
        function updateCallStatus(id, newStatus) {
            db.ref('customerRegistrations/' + id).update({ callStatus: newStatus })
              .then(() => showToast("Đã cập nhật trạng thái", "fa-check-circle"));
        }

       function printInvoice(data, key) {
    // Logic lấy giá tiền giống với lúc render bảng
    const price = parseInt(data.price || data.total || 0);
    
    const content = `
        <p><b>Mã đơn:</b> #${key.slice(-5).toUpperCase()}</p>
        <p><b>Khách hàng:</b> ${data.customer || data.name || 'Khách lẻ'}</p>
        <p><b>Số điện thoại:</b> ${data.phone || 'N/A'}</p>
        <p><b>Sản phẩm:</b> ${data.product || 'N/A'}</p>
        <p><b>Thành tiền:</b> <span style="font-size: 20px; font-weight: bold;">${price.toLocaleString()}đ</span></p>
    `;
    document.getElementById('inv-content').innerHTML = content;
    window.print();
}

        // Realtime Notifications
        let isFirstLoad = true;
        db.ref('orders').limitToLast(1).on('child_added', s => {
            if(isFirstLoad) return;
            showToast(`Có đơn hàng mới từ ${s.val().customer || 'Khách lẻ'}`, 'fa-shopping-cart');
        });
        db.ref('customerRegistrations').limitToLast(1).on('child_added', s => {
            if(isFirstLoad) { isFirstLoad = false; return; }
            showToast(`Khách đăng ký mới: ${s.val().fullName || s.val().name}`, 'fa-user-plus');
        });

        document.addEventListener('DOMContentLoaded', renderAll);
    </script>
</body>
</html>