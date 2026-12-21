<?php
require __DIR__ . '/bootstrap.php';
$artisanPreloaded = $preloaded ?? [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tinh Hoa Nghệ Nhân | Thủ Công Việt</title>
    <script>window.__TC_PRELOADED = <?= json_encode($artisanPreloaded, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}' ?>;</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary:#a34927; --secondary:#2c3e50; --bg:#fdfaf7; }
        *, *::before, *::after { box-sizing:border-box; }
        html { scroll-behavior:smooth; }
        body { margin:0; font-family:'Quicksand',sans-serif; background:var(--bg); color:#283849; line-height:1.7; }
        body.modal-open { overflow:hidden; }
        button, a { -webkit-tap-highlight-color:transparent; }
        button { font:inherit; }
        .site-header { background:#fff; box-shadow:0 2px 12px #0000000c; padding:16px max(22px, calc((100vw - 1200px)/2)); display:flex; align-items:center; justify-content:space-between; gap:18px; position:sticky; top:0; z-index:100; }
        .brand { color:var(--primary); text-decoration:none; font:700 26px 'Playfair Display',serif; white-space:nowrap; }
        .site-nav { display:flex; align-items:center; gap:22px; flex-wrap:wrap; }
        .site-nav a { color:var(--secondary); font-size:15px; font-weight:700; text-decoration:none; }
        .site-nav a:hover, .site-nav a:focus-visible { color:var(--primary); }
        .container { width:min(1200px, calc(100% - 40px)); margin:auto; padding:48px 0 85px; }
        .history-box { background:#fff; border-left:5px solid var(--primary); border-radius:16px; padding:28px 34px; box-shadow:0 6px 22px #00000008; margin-bottom:58px; }
        .history-box h2 { margin:0 0 9px; font-size:25px; }
        .history-box p { margin:0; font-size:16px; }
        .section-title { font:700 clamp(29px,4vw,42px) 'Playfair Display',serif; text-align:center; color:var(--secondary); margin:0 0 38px; }
        .artisan-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:24px; }
        .artisan-card { width:100%; border:1px solid #eee7e0; background:#fff; border-radius:16px; box-shadow:0 9px 24px #0000000a; cursor:pointer; overflow:hidden; text-align:left; padding:0; color:inherit; display:flex; flex-direction:column; transition:transform .2s,box-shadow .2s; }
        .artisan-card:hover { transform:translateY(-5px); box-shadow:0 16px 30px #a3492724; }
        .artisan-card:focus-visible, .modal-close:focus-visible { outline:3px solid #c47e57; outline-offset:3px; }
        .artisan-card img { display:block; width:100%; height:315px; object-fit:cover; background:#f2e9e0; }
        .artisan-info { text-align:center; padding:18px 16px 22px; flex:1; }
        .artisan-info h3 { margin:0 0 7px; font-size:18px; line-height:1.5; }
        .artisan-info p { margin:0; color:#797f87; font-size:14px; overflow-wrap:anywhere; }
        .empty { grid-column:1/-1; text-align:center; background:#fff; padding:30px; border-radius:14px; color:#6e7781; }
        /* Cửa sổ chi tiết: ảnh và nội dung cân đối, nút X nổi trên cả hai phần. */
        .artisan-modal { display:none; position:fixed; inset:0; z-index:2000; background:#000b; padding:24px; align-items:center; justify-content:center; }
        .artisan-modal.is-open { display:flex; }
        .modal-content { position:relative; display:grid; grid-template-columns:44% 56%; width:min(900px,100%); max-height:calc(100dvh - 48px); min-height:0; background:#fff; overflow:hidden; border-radius:20px; box-shadow:0 22px 70px #0005; }
        .modal-img { display:block; height:100%; min-height:420px; width:100%; object-fit:cover; background:#eee5dc; }
        .modal-body { min-width:0; overflow-y:auto; max-height:calc(100dvh - 48px); padding:48px 38px 34px; overscroll-behavior:contain; }
        .modal-body h2 { font-size:24px; line-height:1.35; margin:0 44px 13px 0; }
        .modal-village { color:#a34927; font-weight:700; margin:0 0 22px; font-size:15px; }
        .modal-text { white-space:pre-line; overflow-wrap:anywhere; font-size:15px; line-height:1.85; }
        .achievement { margin-top:24px; background:#fff6f1; padding:14px 17px; border-radius:10px; border:1px dashed var(--primary); color:var(--primary); font-weight:700; overflow-wrap:anywhere; }
        .achievement:empty { display:none; }
        .modal-close { position:absolute; z-index:10; top:12px; right:12px; display:grid; place-items:center; width:42px; height:42px; border:0; border-radius:50%; background:#fff; color:#344151; box-shadow:0 2px 12px #0002; font-size:28px; line-height:1; font-weight:600; cursor:pointer; }
        .modal-close:hover { color:#fff; background:var(--primary); }
        @media(max-width:1050px) { .artisan-grid { grid-template-columns:repeat(3,minmax(0,1fr)); } }
        @media(max-width:760px) {
            .site-header { padding:14px 18px; flex-wrap:wrap; }
            .site-nav { gap:14px; }
            .container { width:min(100% - 28px, 620px); padding-top:25px; }
            .history-box { padding:20px; margin-bottom:38px; }
            .artisan-grid { grid-template-columns:repeat(2,minmax(0,1fr)); gap:15px; }
            .artisan-card img { height:240px; }
            .modal-content { display:flex; flex-direction:column; max-width:540px; }
            .modal-img { width:100%; height:240px; min-height:0; flex-shrink:0; }
            .modal-body { width:100%; max-height:none; padding:25px 22px; }
        }
        @media(max-width:480px) {
            .brand { font-size:23px; }
            .site-nav a { font-size:13px; }
            .artisan-grid { grid-template-columns:1fr; }
            .artisan-card img { height:320px; }
            .artisan-modal { padding:10px; }
            .modal-content { max-height:calc(100dvh - 20px); }
            .modal-img { height:195px; }
            .modal-body { padding:20px; }
            .modal-body h2 { font-size:21px; }
        }
        @media(prefers-reduced-motion:reduce) { *,*::before,*::after { scroll-behavior:auto!important; transition:none!important; } }
    
        /* Dong bo toan bo co chu tren trang ve gioi thieu: 18px */
        html, body, body * {
            font-size: 18px !important;
        }
        .section-title { font-size: 30px !important; }
</style>
    <script src="js/mysql-compat.js"></script>
</head>
<body>
    <header class="site-header">
        <a href="index.php" class="brand">Thủ Công Việt</a>
        <nav class="site-nav" aria-label="Điều hướng trang giới thiệu">
            <a href="index.php">Trang Chủ</a>
            
        </nav>
    </header>

    <main class="container">
        <section class="history-box">
            <h2>Gìn Giữ Hồn Cốt Việt</h2>
            <p>Kết nối bạn với những câu chuyện về đất sét, sợi tơ và tâm hồn của những người giữ lửa nghề truyền thống.</p>
        </section>
        <h2 class="section-title">Bậc Thầy Chế Tác Thủ Công</h2>
        <div id="artisan-list" class="artisan-grid" aria-live="polite">
            <div class="empty">Đang tải danh sách nghệ nhân...</div>
        </div>
    </main>

    <div id="artisanModal" class="artisan-modal" aria-hidden="true">
        <section class="modal-content" role="dialog" aria-modal="true" aria-labelledby="m-name" tabindex="-1">
            <button id="modalClose" type="button" class="modal-close" aria-label="Đóng cửa sổ chi tiết">×</button>
            <img id="m-img" class="modal-img" alt="Ảnh nghệ nhân">
            <div class="modal-body">
                <h2 id="m-name"></h2>
                <p id="m-village" class="modal-village"></p>
                <div id="m-text" class="modal-text"></div>
                <div id="m-award" class="achievement"></div>
            </div>
        </section>
    </div>

    <script>
    (() => {
        'use strict';
        const grid = document.getElementById('artisan-list');
        const modal = document.getElementById('artisanModal');
        const closeButton = document.getElementById('modalClose');
        const modalContent = modal.querySelector('.modal-content');
        let artisans = [];
        let lastFocus = null;

        function escapeUrl(value) {
            const url = String(value || '').trim();
            if (/^(?:data:image\/(?:jpeg|png|webp|gif);base64,|https?:\/\/|images\/|uploads\/)/i.test(url)) return url;
            return 'images/logo.png';
        }
        function closeModal() {
            if (!modal.classList.contains('is-open')) return;
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('modal-open');
            if (lastFocus && lastFocus.isConnected) lastFocus.focus();
        }
        function openModal(artisan) {
            lastFocus = document.activeElement;
            document.getElementById('m-name').textContent = artisan.info1 || 'Nghệ nhân';
            document.getElementById('m-village').textContent = artisan.info2 || '';
            document.getElementById('m-img').src = escapeUrl(artisan.img);
            document.getElementById('m-img').alt = 'Ảnh ' + (artisan.info1 || 'nghệ nhân');
            document.getElementById('m-text').textContent = artisan.text || 'Chưa có thông tin chi tiết về nghệ nhân.';
            document.getElementById('m-award').textContent = artisan.award || '';
            modal.querySelector('.modal-body').scrollTop = 0;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('modal-open');
            closeButton.focus();
        }
        closeButton.addEventListener('click', closeModal);
        modal.addEventListener('click', (event) => { if (event.target === modal) closeModal(); });
        document.addEventListener('keydown', (event) => {
            if (!modal.classList.contains('is-open')) return;
            if (event.key === 'Escape') closeModal();
            if (event.key === 'Tab') {
                // Giữ phím Tab ở nút đóng vì đây là điều khiển duy nhất trong hộp thoại.
                event.preventDefault();
                closeButton.focus();
            }
        });

        function renderArtisans() {
            grid.replaceChildren();
            if (!artisans.length) {
                const empty = document.createElement('div');
                empty.className = 'empty';
                empty.textContent = 'Chưa có dữ liệu nghệ nhân.';
                grid.appendChild(empty);
                return;
            }
            for (const artisan of artisans) {
                const card = document.createElement('button');
                card.type = 'button';
                card.className = 'artisan-card';
                card.setAttribute('aria-label', 'Xem thông tin nghệ nhân ' + (artisan.info1 || ''));
                const img = document.createElement('img');
                img.src = escapeUrl(artisan.img);
                img.alt = artisan.info1 || 'Ảnh nghệ nhân';
                img.loading = 'lazy';
                img.addEventListener('error', () => { if (!img.src.endsWith('/images/logo.png')) img.src = 'images/logo.png'; }, {once:true});
                const info = document.createElement('div');
                info.className = 'artisan-info';
                const name = document.createElement('h3');
                name.textContent = artisan.info1 || 'Nghệ nhân';
                const village = document.createElement('p');
                village.textContent = artisan.info2 || '';
                info.append(name, village);
                card.append(img, info);
                card.addEventListener('click', () => openModal(artisan));
                grid.appendChild(card);
            }
        }
        function loadArtisans() {
            if (typeof firebase === 'undefined' || !firebase.database) {
                grid.innerHTML = '<div class="empty">Không thể tải dữ liệu nghệ nhân. Hãy kiểm tra js/mysql-compat.js.</div>';
                return;
            }
            try {
                if (!firebase.apps.length) firebase.initializeApp({databaseURL:'mysql://thucongviet'});
                firebase.database().ref('artisans').on('value', (snapshot) => {
                    artisans = [];
                    snapshot.forEach((child) => {
                        const item = child.val();
                        if (item && typeof item === 'object') artisans.push({id:child.key, ...item});
                    });
                    renderArtisans();
                }, () => {
                    grid.innerHTML = '<div class="empty">Không thể tải danh sách nghệ nhân từ MySQL.</div>';
                });
            } catch (error) {
                console.error('Artisan list:', error);
                grid.innerHTML = '<div class="empty">Không thể tải danh sách nghệ nhân. Vui lòng thử lại.</div>';
            }
        }
        document.getElementById('m-img').addEventListener('error', (event) => {
            const img = event.currentTarget;
            if (!img.src.endsWith('/images/logo.png')) img.src = 'images/logo.png';
        });
        loadArtisans();
    })();
    </script>
    <?php require __DIR__ . '/chatbot_widget.php'; ?>
</body>
</html>
