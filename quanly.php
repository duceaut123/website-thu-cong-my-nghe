<?php
require __DIR__ . '/bootstrap.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$accountUser = $_SESSION['user'] ?? $_SESSION['auth_user'] ?? $_SESSION['account'] ?? [];
$accountRole = (string)($_SESSION['role'] ?? (is_array($accountUser) ? ($accountUser['role'] ?? '') : ''));
$accountUid = (string)($_SESSION['uid'] ?? $_SESSION['user_id'] ?? (is_array($accountUser) ? ($accountUser['uid'] ?? $accountUser['firebase_id'] ?? '') : ''));
$isAccountAdmin = $accountRole === 'quanly' && $accountUid !== '';
// Những thao tác quản lý tài khoản được gửi về chính quanly.php, không dùng API cũ.
if (isset($_GET['account_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!$isAccountAdmin) { http_response_code(403); echo json_encode(['error'=>'Bạn cần đăng nhập với quyền quản lý.']); exit; }
    try {
        $action = (string)$_GET['account_action'];
        if ($action !== 'list' && $_SERVER['REQUEST_METHOD'] !== 'POST') throw new RuntimeException('Phương thức không hợp lệ.');
        if ($action !== 'list' && !hash_equals((string)($_SESSION['account_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403); throw new RuntimeException('Phiên thao tác không hợp lệ, vui lòng tải lại trang.');
        }
        $pdoAccounts = new PDO('mysql:host=127.0.0.1;dbname=thucongviet;charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false
        ]);
        // Xác định tài khoản hiện tại từ chính MySQL, không tin vào id do trình duyệt gửi.
        $currentStmt = $pdoAccounts->prepare('SELECT firebase_id, uid, role FROM users WHERE firebase_id = ? OR uid = ? LIMIT 1');
        $currentStmt->execute([$accountUid, $accountUid]);
        $currentAccount = $currentStmt->fetch();
        if (!$currentAccount || $currentAccount['role'] !== 'quanly') {
            http_response_code(403);
            throw new RuntimeException('Không xác minh được tài khoản quản lý đang đăng nhập.');
        }
        $currentId = (string)$currentAccount['firebase_id'];
        if ($action === 'list') {
            $rows=$pdoAccounts->query('SELECT firebase_id, uid, name, email, role, createdAt FROM users ORDER BY createdAt DESC')->fetchAll();
            foreach ($rows as &$row) $row['is_current'] = hash_equals($currentId, (string)$row['firebase_id']);
            unset($row);
            echo json_encode(['ok'=>true,'users'=>$rows], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        $id=trim((string)($_POST['id'] ?? ''));
        $name=trim((string)($_POST['name'] ?? ''));
        $email=trim((string)($_POST['email'] ?? ''));
        $role=trim((string)($_POST['role'] ?? 'khachhang'));
        $password=(string)($_POST['password'] ?? '');
        if ($action === 'create' || $action === 'update') {
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role,['khachhang','nhanvien','quanly'],true)) {
                throw new RuntimeException('Tên, email hoặc phân quyền không hợp lệ.');
            }
            if (($action === 'create' || $password !== '') && strlen($password) < 8) {
                throw new RuntimeException('Mật khẩu mới phải có ít nhất 8 ký tự.');
            }
            $emailCheck=$pdoAccounts->prepare('SELECT firebase_id FROM users WHERE email = ? AND firebase_id <> ? LIMIT 1');
            $emailCheck->execute([$email,$action==='create' ? '' : $id]);
            if ($emailCheck->fetch()) throw new RuntimeException('Email này đã được sử dụng.');
        }
        $now=gmdate('Y-m-d\TH:i:s\Z');
        if ($action === 'create') {
            $newId=bin2hex(random_bytes(16));
            $stmt=$pdoAccounts->prepare('INSERT INTO users (firebase_id,uid,name,email,password,role,createdAt,updatedAt) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->execute([$newId,$newId,$name,$email,password_hash($password,PASSWORD_DEFAULT),$role,$now,$now]);
        } elseif ($action === 'update') {
            if ($id==='') throw new RuntimeException('Thiếu mã tài khoản.');
            if ($id === $currentId) { http_response_code(403); throw new RuntimeException('Không cho phép sửa tài khoản quản lý đang đăng nhập.'); }
            $stmt=$pdoAccounts->prepare('UPDATE users SET name=?,email=?,role=?,updatedAt=?'.($password!==''?',password=?':'').' WHERE firebase_id=?');
            $values=[$name,$email,$role,$now];
            if ($password !== '') $values[]=password_hash($password,PASSWORD_DEFAULT);
            $values[]=$id;
            $stmt->execute($values);
        } elseif ($action === 'delete') {
            if ($id==='') throw new RuntimeException('Thiếu mã tài khoản.');
            if ($id === $currentId) { http_response_code(403); throw new RuntimeException('Không cho phép xóa tài khoản quản lý đang đăng nhập.'); }
            $stmt=$pdoAccounts->prepare('DELETE FROM users WHERE firebase_id=?');
            $stmt->execute([$id]);
        } else throw new RuntimeException('Thao tác không hợp lệ.');
        echo json_encode(['ok'=>true],JSON_UNESCAPED_UNICODE); exit;
    } catch (Throwable $e) {
        http_response_code(http_response_code()===403?403:400);
        error_log('Account management: '.$e->getMessage());
        echo json_encode(['error'=>$e instanceof PDOException?'Có lỗi cơ sở dữ liệu, hãy kiểm tra cấu hình MySQL.':$e->getMessage()],JSON_UNESCAPED_UNICODE); exit;
    }
}
if (!isset($_SESSION['account_csrf'])) $_SESSION['account_csrf']=bin2hex(random_bytes(24));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<script>window.__TC_PRELOADED = <?php echo json_encode($preloaded ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'; ?>;</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hệ Thống Quản Trị Cloud | Thủ Công Việt</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        :root { 
            --primary: #A34927; 
            --secondary: #2c3e50; 
            --bg: #f4f7f6; 
            --white: #ffffff; 
            --success: #27ae60; 
            --danger: #e74c3c; 
            --info: #3498db; 
            --warning: #f1c40f; 
            --text: #333; 
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: var(--bg); display: flex; min-height: 100vh; color: var(--text); overflow-x: hidden; }
        
        /* --- Login UI --- */
        #login-overlay { position: fixed; inset: 0; background: var(--secondary); z-index: 9999; display: flex; align-items: center; justify-content: center; }
        .login-card { background: white; padding: 40px; border-radius: 15px; width: 380px; text-align: center; box-shadow: 0 15px 35px rgba(0,0,0,0.3); }
        .login-card input { width: 100%; padding: 12px; margin: 10px 0; border: 1px solid #ddd; border-radius: 8px; outline: none; transition: 0.3s; }
        .login-card input:focus { border-color: var(--primary); box-shadow: 0 0 5px rgba(163, 73, 39, 0.2); }
        .btn-login { background: var(--primary); color: white; border: none; width: 100%; padding: 14px; border-radius: 8px; cursor: pointer; font-weight: bold; font-size: 16px; margin-top: 10px; transition: 0.3s; }
        .btn-login:hover { background: #8e3e21; transform: translateY(-2px); }

        /* --- Sidebar UI --- */
        .sidebar { width: 260px; background: var(--secondary); color: white; position: fixed; height: 100vh; z-index: 10; display: flex; flex-direction: column; box-shadow: 4px 0 10px rgba(0,0,0,0.1); }
        .sidebar-header { padding: 30px 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .menu-scroll { flex: 1; overflow-y: auto; padding-top: 15px; }
        .menu-item { padding: 14px 25px; cursor: pointer; display: flex; align-items: center; gap: 15px; transition: 0.3s; color: #bdc3c7; font-size: 14px; border-left: 4px solid transparent; }
        .menu-item i { width: 20px; text-align: center; font-size: 16px; }
        .menu-item:hover, .menu-item.active { background: rgba(255,255,255,0.05); color: white; border-left-color: var(--primary); }
        
        /* --- Main Content UI --- */
        .main-content { margin-left: 260px; flex: 1; padding: 30px; width: calc(100% - 260px); transition: 0.3s; }
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 25px; }
        
        /* --- Stats Grid --- */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { padding: 20px; border-radius: 12px; color: white; position: relative; overflow: hidden; }
        .stat-card h4 { font-size: 13px; opacity: 0.8; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card p { font-size: 26px; font-weight: 700; margin-top: 10px; }
        .stat-card i { position: absolute; right: -10px; bottom: -10px; font-size: 60px; opacity: 0.15; transform: rotate(-15deg); }
        .bg-staff { background: #2980b9 !important; color: white; } /* Màu xanh cho nhân viên */
        .bg-customer { background: #95a5a6 !important; color: white; } /* Màu xám cho khách hàng */
        /* --- Tables & UI Components --- */
        .table-responsive { overflow-x: auto; border-radius: 8px; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        th, td { padding: 15px; text-align: left; border-bottom: 1px solid #edf2f7; }
        th { background: #f8fafc; font-weight: 600; color: #718096; text-transform: uppercase; font-size: 11px; letter-spacing: 0.5px; }
        tr:hover { background-color: #fcfcfc; }
        
        .status-pill { padding: 5px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; color: white; display: inline-block; }
        .btn-check { background: var(--success); color: white; border: none; padding: 7px 14px; border-radius: 6px; cursor: pointer; font-size: 11px; font-weight: 600; transition: 0.2s; }
        .btn-check:hover { background: #219150; }
        .btn-delete { color: var(--danger); cursor: pointer; padding: 8px; transition: 0.2s; border-radius: 50%; }
        .btn-delete:hover { background: rgba(231, 76, 60, 0.1); }

        .admin-form { background: #fff; padding: 20px; border-radius: 12px; margin-bottom: 25px; border: 1px solid #e2e8f0; display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .admin-form input, .admin-form select { padding: 11px 15px; border: 1px solid #cbd5e0; border-radius: 8px; flex: 1; min-width: 180px; font-size: 14px; }
        
        .artisan-img { width: 45px; height: 45px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .achievement-tag { background: #ebf8ff; color: #2b6cb0; padding: 5px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; border: 1px solid #bee3f8; }
        
        #admin-panel { display: none; width: 100%; }

        @media (max-width: 1024px) {
            .sidebar { width: 70px; }
            .sidebar-header h3, .sidebar-header small, .menu-item span { display: none; }
            .main-content { margin-left: 70px; width: calc(100% - 70px); padding: 15px; }
            .menu-item { padding: 15px; justify-content: center; }
        }
        /* Style cho thông báo Toast */
.toast-container {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
}

.toast {
    background: white;
    padding: 15px 25px;
    border-radius: 10px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 15px;
    border-left: 5px solid #27ae60; /* Màu xanh lá cho thành công */
    animation: slideIn 0.3s ease-out;
    transition: opacity 0.5s;
}

@keyframes slideIn {
    from { transform: translateX(100%); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

        /* Giao diện quản lý tài khoản */
        .account-workspace{display:grid;gap:22px;max-width:1280px;margin:auto}
        .account-panel{background:#fff;border:1px solid #e5eaf0;border-radius:16px;overflow:hidden;box-shadow:0 4px 16px rgba(25,42,65,.035)}
        .account-panel-heading{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:20px 24px;border-bottom:1px solid #edf0f4}
        .account-panel-heading h3{font-size:18px;color:#23374d;font-weight:700;margin:0 0 5px}
        .account-panel-heading p{font-size:13px;color:#718096;margin:0}
        .account-form-body{padding:24px}
        .account-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px 24px}
        .account-field{display:flex;flex-direction:column;gap:8px;min-width:0;font-weight:600;font-size:13px;color:#334155}
        .account-field input,.account-field select{width:100%;min-width:0;height:44px;border:1px solid #d9e1ea;border-radius:9px;padding:0 13px;font:inherit;font-weight:400;color:#1e293b;background:#fff;outline:0;transition:border .15s,box-shadow .15s}
        .account-field input:focus,.account-field select:focus,#accountSearch:focus{border-color:#a34927;box-shadow:0 0 0 3px rgba(163,73,39,.12)}
        .account-password-wrap{display:flex;align-items:center;gap:8px}
        .account-password-wrap input{flex:1}
        .account-eye{display:inline-flex;align-items:center;justify-content:center;flex:0 0 44px;height:44px;border:1px solid #d9e1ea;border-radius:9px;background:#f8fafc;color:#50647b;cursor:pointer}
        .account-hint{font-size:12px;line-height:1.5;color:#7b8796;margin-top:4px;font-weight:400}
        .account-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:24px;padding-top:20px;border-top:1px solid #eef1f5}
        .account-action-btn{height:42px;border:0;border-radius:9px;padding:0 19px;font-size:13px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:8px}
        .account-action-primary{background:#a34927;color:#fff}.account-action-primary:hover{background:#883b20}
        .account-action-secondary{background:#f0f3f7;color:#475569}.account-action-secondary:hover{background:#e2e8f0}
        .account-toolbar{display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:18px 24px}
        .account-search-wrap{position:relative;flex:1;max-width:470px;min-width:210px}
        .account-search-wrap i{position:absolute;left:15px;top:50%;transform:translateY(-50%);color:#8a97a6}
        #accountSearch{height:44px;width:100%;padding:0 14px 0 42px;border:1px solid #d9e1ea;border-radius:9px;outline:0;font-size:13px}
        .account-count{font-size:13px;color:#65758b;background:#f3f6f9;padding:9px 13px;border-radius:30px}
        .account-table-wrapper{padding:0 24px 22px;overflow-x:auto}
        .account-table{width:100%;min-width:660px;border-collapse:collapse}
        .account-table th{background:#f7f9fb;color:#66758b;font-size:11px;letter-spacing:.04em;padding:14px 16px}
        .account-table td{padding:14px 16px;border-bottom:1px solid #eef1f5;font-size:13px}
        .account-table tbody tr:hover{background:#fbfcfd}
        .account-user{display:flex;align-items:center;gap:11px}
        .account-avatar{width:38px;height:38px;flex:0 0 38px;display:grid;place-items:center;background:#f4e6df;color:#a34927;border-radius:11px;font-weight:800}
        .account-user-name{font-weight:700;color:#273b4f}
        .account-email{color:#526278;overflow-wrap:anywhere}
        .account-role{display:inline-block;padding:6px 10px;border-radius:20px;background:#f0f4fa;color:#45617a;font-weight:700;font-size:11px;white-space:nowrap}
        .account-role[data-role="admin"],.account-role[data-role="quanly"]{background:#fcebdc;color:#985024}
        .account-role[data-role="nhanvien"]{background:#e7f2ff;color:#2464a1}
        .account-row-actions{display:flex;gap:7px;justify-content:flex-end}
        .account-icon-btn{height:33px;padding:0 12px;border:1px solid #e1e6ec;background:#fff;border-radius:7px;color:#35506b;font-weight:700;cursor:pointer;white-space:nowrap}
        .account-icon-btn:hover{background:#f3f6f9}.account-icon-btn.delete{color:#bf3838;border-color:#f2d9d9}.account-icon-btn.delete:hover{background:#fef0f0}
        @media(max-width:760px){.account-fields{grid-template-columns:1fr}.account-panel-heading,.account-form-body,.account-toolbar{padding:17px}.account-table-wrapper{padding:0 12px 16px}.account-actions .account-action-btn{flex:1}.account-panel-heading h3{font-size:16px}}

        /* Cỡ chữ quản trị 18px theo yêu cầu, bao gồm nội dung bảng, biểu mẫu, nhãn. */
        #admin-panel { font-size:18px; }
        #admin-panel .sidebar{width:280px}
        #admin-panel .main-content{margin-left:280px;width:calc(100% - 280px);padding:28px}
        #admin-panel .menu-item{font-size:18px;padding:17px 22px;line-height:1.35}
        #admin-panel .menu-item i{font-size:18px;min-width:30px}
        #admin-panel .sidebar-header h3,#admin-panel .sidebar-header small{font-size:18px!important}
        #admin-panel :is(h1,h2,h3,h4,p,span,small,b,strong,label,a,input,select,textarea,button,th,td,code,div){font-size:18px!important}
        #admin-panel :is(input,select,textarea,button){line-height:1.4}
        #admin-panel :is(input,select,textarea){min-height:46px;padding:12px 16px}
        #admin-panel .account-workspace{max-width:none;gap:24px}
        #admin-panel .account-panel-heading h3,#admin-panel .account-panel-heading p,
        #admin-panel .account-field,#admin-panel .account-field input,#admin-panel .account-field select,
        #admin-panel .account-hint,#admin-panel .account-action-btn,#admin-panel #accountSearch,
        #admin-panel .account-count,#admin-panel .account-table th,#admin-panel .account-table td,
        #admin-panel .account-role,#admin-panel .account-icon-btn{font-size:18px!important}
        #admin-panel .account-fields{gap:26px}
        #admin-panel .account-field input,#admin-panel .account-field select,#admin-panel #accountSearch{height:48px}
        #admin-panel .account-eye{height:48px;flex-basis:50px}
        #admin-panel .account-action-btn{height:auto;min-height:48px;padding:10px 22px}
        #admin-panel .account-icon-btn{height:auto;min-height:44px;padding:8px 16px}
        #admin-panel .account-avatar{width:44px;height:44px;flex-basis:44px}
        #admin-panel .account-table{min-width:980px}
        #admin-panel .account-table th,#admin-panel .account-table td{padding:20px 16px;line-height:1.35}
        #admin-panel .account-role{white-space:normal}
        #admin-panel .account-search-wrap{max-width:660px}
        #admin-panel #accountSearch{padding-left:56px}
        #admin-panel .account-row-actions{flex-wrap:wrap;justify-content:flex-end}
        #admin-panel .account-current-label{display:inline-flex;align-items:center;gap:10px;padding:10px 14px;border-radius:9px;background:#ecfdf5;color:#166534;font-size:18px}
        #admin-panel .stat-card h4,#admin-panel .stat-card p{font-size:18px!important}
        #admin-panel .stat-card{min-height:120px}
        @media(max-width:1200px){
          #admin-panel .sidebar{width:95px}
          #admin-panel .sidebar-header h3,#admin-panel .sidebar-header small,#admin-panel .menu-item span{display:none}
          #admin-panel .main-content{margin-left:95px;width:calc(100% - 95px)}
          #admin-panel .menu-item{justify-content:center;padding:20px 10px}
          #admin-panel .account-fields{grid-template-columns:1fr}
        }
        @media(max-width:650px){#admin-panel .main-content{padding:12px}#admin-panel .account-panel-heading,#admin-panel .account-form-body,#admin-panel .account-toolbar{padding:14px}}

/* Thông báo chuyên nghiệp dành riêng cho trang quản lý */
#tc-manager-notices{position:fixed;top:22px;right:22px;z-index:30000;display:flex;flex-direction:column;gap:12px;max-width:min(440px,calc(100vw - 28px));pointer-events:none}
.tc-manager-toast{pointer-events:auto;display:flex;align-items:flex-start;gap:13px;background:#fff;color:#263849;border-radius:14px;border:1px solid #e5e9ef;border-left:5px solid #27ae60;padding:16px 15px;box-shadow:0 14px 40px rgba(15,23,42,.16);font:500 15px/1.55 'Segoe UI',Arial,sans-serif;animation:tcManagerEnter .2s ease-out}
.tc-manager-toast.error{border-left-color:#e74c3c}.tc-manager-toast.warning{border-left-color:#e7a01c}
.tc-manager-toast .tc-manager-icon{display:grid;place-items:center;flex:none;width:32px;height:32px;border-radius:50%;background:#e8f8ef;color:#16894c;font-size:17px}
.tc-manager-toast.error .tc-manager-icon{background:#fff0ef;color:#d83d36}.tc-manager-toast.warning .tc-manager-icon{background:#fff7e6;color:#a6670b}
.tc-manager-toast .tc-manager-copy{flex:1;min-width:0;overflow-wrap:anywhere}.tc-manager-toast .tc-manager-copy strong{display:block;font-weight:750;font-size:16px!important}.tc-manager-toast .tc-manager-copy span{display:block;font-size:15px!important;color:#516071}
.tc-manager-toast .tc-manager-dismiss{flex:none;border:0;background:transparent;color:#8993a3;cursor:pointer;font-size:20px!important;line-height:1;padding:2px 5px}
#tc-manager-confirm-overlay{position:fixed;inset:0;z-index:31000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(18,29,43,.55);backdrop-filter:blur(3px)}
#tc-manager-confirm-overlay.open{display:flex}
.tc-manager-dialog{width:min(100%,440px);background:#fff;border-radius:18px;padding:25px;box-shadow:0 20px 70px #101c3140;color:#263849;font:500 16px/1.6 'Segoe UI',Arial,sans-serif}
.tc-manager-dialog-heading{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.tc-manager-dialog-heading .tc-manager-dialog-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:13px;background:#fff0eb;color:#b44724;font-size:20px}
.tc-manager-dialog h3{margin:0;font-size:20px!important;font-weight:750}.tc-manager-dialog p{margin:0 0 22px;white-space:pre-wrap;overflow-wrap:anywhere;font-size:16px!important;color:#59677a}
.tc-manager-dialog-actions{display:flex;justify-content:flex-end;gap:12px;flex-wrap:wrap}
.tc-manager-dialog-actions button{min-width:104px;min-height:44px;padding:10px 18px;border-radius:10px;font:700 16px 'Segoe UI',Arial,sans-serif;cursor:pointer;border:1px solid #dce3eb}
#tc-manager-cancel{color:#344054;background:#fff}#tc-manager-ok{background:#a34927;color:#fff;border-color:#a34927}
@keyframes tcManagerEnter{from{transform:translateY(-8px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:540px){#tc-manager-notices{right:14px;top:14px;left:14px;max-width:none}.tc-manager-dialog{padding:20px}}

    </style>
    <script src="js/notifications.js"></script>
<script src="js/mysql-compat.js"></script>
<script>window.TC_INITIAL_ACCOUNT_UID = <?= json_encode((string)($_SESSION['uid'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="auth_session_sync.js?v=2" defer></script>
</head>
<body>

    <div id="login-overlay">
        <div class="login-card">
            <i class="fas fa-shield-alt fa-4x" style="color: var(--primary); margin-bottom: 20px;"></i>
            <h2 style="color: var(--secondary); letter-spacing: 1px;">QUẢN TRỊ VIÊN</h2>
            <p style="font-size: 13px; color: #a0aec0; margin-bottom: 25px;">Hệ thống quản trị viên Thủ Công Việt </p>
            <input type="text" id="user" placeholder="Tên đăng nhập">
            <input type="password" id="pass" placeholder="Mật khẩu">
            <button class="btn-login" onclick="handleLogin()">XÁC THỰC HỆ THỐNG</button>
            <p style="margin-top: 25px;"><a href="index.php" style="color: var(--info); font-size: 13px; text-decoration: none; font-weight: 600;"><i class="fas fa-arrow-left"></i> Quay lại trang chủ</a></p>
        </div>
    </div>

    <div id="admin-panel">
        <aside class="sidebar">
            <div class="sidebar-header">
                <h3 style="letter-spacing: 1px; font-size: 18px;">THỦ CÔNG VIỆT</h3>
                <small style="color: #94a3b8; font-size: 11px;">Hệ quản trị 2025</small>
            </div>
            <div class="menu-scroll">
    <div class="menu-item active" onclick="switchTab('dashboard', this)"><i class="fas fa-chart-line"></i> <span>Tổng quan</span></div>
    <div class="menu-item" onclick="switchTab('orders', this)"><i class="fas fa-shopping-cart"></i> <span>Đơn hàng</span></div>
    <div class="menu-item" onclick="switchTab('inventory', this)"><i class="fas fa-boxes"></i> <span>Kho hàng</span></div>
    <div class="menu-item" onclick="switchTab('customers', this)"><i class="fas fa-user-friends"></i> <span>Khách hàng</span></div>
    <div class="menu-item" onclick="switchTab('artisans', this)"><i class="fas fa-palette"></i> <span>Nghệ nhân</span></div>
    <div class="menu-item" onclick="switchTab('suppliers', this)"><i class="fas fa-truck-loading"></i> <span>Nhà cung cấp</span></div>
    <div class="menu-item" onclick="switchTab('promotions', this)"><i class="fas fa-tags"></i> <span>Khuyến mãi</span></div>
    <div class="menu-item" onclick="switchTab('staff', this)"><i class="fas fa-user-shield"></i> <span>Quản lý tài khoản</span></div>
    <div class="menu-item" onclick="switchTab('support',this)"><i class="fas fa-comments"></i><span>Chat khách hàng / AI</span></div>
     <div class="menu-item" onclick="switchTab('reports', this)"
     style="margin-top:10px; color:#bdc3c7; cursor:pointer;">
    <i class="fas fa-chart-pie"></i>
    <span>Báo cáo thống kê</span>
    </div>
    <a href="index.php" target="_blank" class="menu-item" style="text-decoration: none; margin-top: 10px; color: #bdc3c7;">
        <i class="fas fa-external-link-alt"></i> <span>Xem Website</span>
    </a>
    

    <div class="menu-item" onclick="logout()" style="color: var(--danger); margin-top: 20px; border-top: 1px solid rgba(255,255,255,0.05);">
        <i class="fas fa-sign-out-alt"></i> <span>Đăng xuất</span>
    </div>
</div>
        </aside>

        <main class="main-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
                <h2 id="tab-title" style="color: var(--secondary); font-weight: 700;">Dashboard</h2>
                <div style="background: white; padding: 8px 15px; border-radius: 8px; font-size: 13px; font-weight: 600; box-shadow: 0 2px 5px rgba(0,0,0,0.05);">
                    <i class="far fa-calendar-alt"></i> <span id="current-date"></span>
                </div>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card" style="background: linear-gradient(135deg, #3498db, #2980b9)">
                    <h4>Đơn hàng</h4><p id="stat-orders">0</p><i class="fas fa-shopping-bag"></i>
                </div>
                <div class="stat-card" style="background: linear-gradient(135deg, #27ae60, #1e8449)">
                    <h4>Doanh thu</h4><p id="stat-revenue">0₫</p><i class="fas fa-dollar-sign"></i>
                </div>
                <div class="stat-card" style="background: linear-gradient(135deg, #e74c3c, #c0392b)">
                    <h4>Tồn kho thấp</h4><p id="stat-lowstock">0</p><i class="fas fa-exclamation-triangle"></i>
                </div>
                <div class="stat-card" style="background: linear-gradient(135deg, #2c3e50, #1a252f)">
                    <h4>Nhân sự</h4><p id="stat-staff">0</p><i class="fas fa-users"></i>
                </div>
            </div>

            <div class="card">
                <div id="main-display" class="table-responsive">
                    </div>
            </div>
        </main>
    </div>

<script>

// Toast + xác nhận không dùng TCManagerUI.notify()/confirm() mặc định của trình duyệt.
const TCManagerUI = (() => {
  function notify(message, type='success') {
    let root=document.getElementById('tc-manager-notices');
    if(!root){root=document.createElement('div');root.id='tc-manager-notices';document.body.appendChild(root)}
    const toast=document.createElement('div');toast.className='tc-manager-toast '+(type==='error'?'error':type==='warning'?'warning':'success');
    const icon=document.createElement('div');icon.className='tc-manager-icon';
    const i=document.createElement('i');i.className='fas '+(type==='error'?'fa-exclamation-circle':type==='warning'?'fa-exclamation-triangle':'fa-check-circle');icon.appendChild(i);
    const copy=document.createElement('div');copy.className='tc-manager-copy';
    const title=document.createElement('strong');title.textContent='Hệ thống';
    const detail=document.createElement('span');detail.textContent=String(message ?? '');copy.append(title,detail);
    const close=document.createElement('button');close.type='button';close.className='tc-manager-dismiss';close.setAttribute('aria-label','Đóng thông báo');close.textContent='×';close.onclick=()=>toast.remove();
    toast.append(icon,copy,close);toast.setAttribute('role',type==='error'?'alert':'status');root.appendChild(toast);
    setTimeout(()=>toast.remove(),4500);
  }
  function confirm(message) {
    return new Promise(resolve=>{
      let layer=document.getElementById('tc-manager-confirm-overlay');
      if(!layer){layer=document.createElement('div');layer.id='tc-manager-confirm-overlay';layer.innerHTML=`<div class="tc-manager-dialog" role="dialog" aria-modal="true" aria-labelledby="tc-manager-dialog-title"><div class="tc-manager-dialog-heading"><span class="tc-manager-dialog-icon"><i class="fas fa-question-circle"></i></span><h3 id="tc-manager-dialog-title">Xác nhận thao tác</h3></div><p id="tc-manager-dialog-message"></p><div class="tc-manager-dialog-actions"><button type="button" id="tc-manager-cancel">Hủy</button><button type="button" id="tc-manager-ok">Đồng ý</button></div></div>`;document.body.appendChild(layer)}
      const msg=layer.querySelector('#tc-manager-dialog-message'),yes=layer.querySelector('#tc-manager-ok'),no=layer.querySelector('#tc-manager-cancel');
      msg.textContent=String(message ?? 'Bạn có chắc chắn muốn thực hiện thao tác này?');
      layer.classList.add('open');const oldFocus=document.activeElement;
      function done(ok){layer.classList.remove('open');yes.removeEventListener('click',onYes);no.removeEventListener('click',onNo);layer.removeEventListener('click',onBackdrop);document.removeEventListener('keydown',onKey);if(oldFocus && typeof oldFocus.focus==='function')oldFocus.focus();resolve(ok)}
      const onYes=()=>done(true),onNo=()=>done(false),onBackdrop=e=>{if(e.target===layer)done(false)},onKey=e=>{if(e.key==='Escape')done(false)};
      yes.addEventListener('click',onYes);no.addEventListener('click',onNo);layer.addEventListener('click',onBackdrop);document.addEventListener('keydown',onKey);no.focus();
    });
  }
  return {notify,confirm};
})();

const firebaseConfig = {databaseURL: 'mysql://thucongviet'};

// Khởi tạo app chính (Dùng cho Admin và định danh chung)
firebase.initializeApp(firebaseConfig);
const db = firebase.database();
const auth = firebase.auth(); // Auth chính cho đăng nhập

// Khởi tạo app phụ để tạo nhân viên (Tránh xung đột session Admin)
const secondaryApp = firebase.initializeApp(firebaseConfig, "Secondary");
const secondaryAuth = secondaryApp.auth();

let barChartInstance = null;
document.getElementById('current-date').innerText = new Date().toLocaleDateString('vi-VN');

/**
 * --- XỬ LÝ ĐĂNG NHẬP (QUẢN LÝ & NHÂN VIÊN) ---
 */
async function handleLogin() {
    // Tài khoản quản trị đăng nhập tập trung tại login.html.
    window.location.href = "login.php";
}

function initApp() {
    document.getElementById('login-overlay').style.display = 'none';
    document.getElementById('admin-panel').style.display = 'flex';
    renderDashboard();
    syncGlobalStats();
}


function syncGlobalStats() {
    // Theo dõi tồn kho
    db.ref('products').on('value', snap => {
        let low = 0;
        snap.forEach(c => { if(parseInt(c.val().info3) < 10) low++; });
        document.getElementById('stat-lowstock').innerText = low;
    });

    // Theo dõi Đơn hàng & Doanh thu (SỬA TẠI ĐÂY)
    db.ref('orders').on('value', snap => {
        let activeOrdersCount = 0; // Tổng đơn đang xử lý (không tính đơn hủy)
        let totalRevenue = 0;     // Doanh thu thực tế

        snap.forEach(c => {
            const o = c.val();
            // 1. Chỉ tính doanh thu nếu trạng thái là Hoàn thành hoặc Xong
            if(o.status === 'Hoàn thành' || o.status === 'Xong') {
                totalRevenue += Number(o.total || o.price || 0);
                activeOrdersCount++; 
            } 
            // 2. Nếu muốn đếm tổng đơn bao gồm cả đơn mới (chờ duyệt) nhưng TRỪ đơn hủy
            else if (o.status !== 'Đã hủy' && o.status !== 'Hủy') {
                activeOrdersCount++;
            }
        });

        document.getElementById('stat-orders').innerText = activeOrdersCount;
        document.getElementById('stat-revenue').innerText = totalRevenue.toLocaleString() + "₫";
    });

    // Theo dõi nhân sự
    db.ref('users').on('value', snap => {
        let staffCount = 0;
        snap.forEach(c => { if(c.val().role === 'nhanvien') staffCount++; });
        document.getElementById('stat-staff').innerText = staffCount;
    });
}
/**
 * --- ĐIỀU HƯỚNG TABS ---
 */
function switchTab(tab, el) {
    document.querySelectorAll('.menu-item').forEach(m => m.classList.remove('active'));
    el.classList.add('active');
    
   const tabs = {
    'dashboard': renderDashboard,
    'orders': renderOrders,
    'customers': renderCustomers,
    'suppliers': renderSuppliers,
    'staff': renderStaff,
    'artisans': renderArtisans,
    'inventory': renderInventory,
    'promotions': renderPromotions,
    'support': renderSupport,
    'reports': renderReports
};
    const stats = document.querySelector('#admin-panel .stats-grid');
    if (stats) stats.style.display = tab === 'support' ? 'none' : '';
    const containerCard = document.querySelector('#main-display')?.closest('.card');
    if (containerCard) containerCard.style.padding = tab === 'support' ? '12px' : '';
    if(tabs[tab]) tabs[tab]();
}

/**
 * --- CÁC MODULE CHỨC NĂNG ---
 */

// 1. Dashboard
function renderDashboard() {
    document.getElementById('tab-title').innerText = "Tổng quan hệ thống";
    document.getElementById('main-display').innerHTML = `
        <div style="height: 350px; margin-bottom: 30px;"><canvas id="revenueChart"></canvas></div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
            <div class="card" style="border: 1px solid #edf2f7; box-shadow: none; margin-bottom: 0;">
                <h4 style="margin-bottom: 15px;"><i class="fas fa-star" style="color:var(--warning)"></i> Khuyến mãi đang chạy</h4>
                <div id="mini-promo" style="font-size: 13px; line-height: 2.5;">Đang tải...</div>
            </div>
            <div class="card" style="border: 1px solid #edf2f7; box-shadow: none; margin-bottom: 0;">
                <h4 style="margin-bottom: 15px;"><i class="fas fa-bell" style="color:var(--info)"></i> Đơn hàng mới nhất</h4>
                <div id="mini-orders" style="font-size: 13px; line-height: 2.5;">Đang tải...</div>
            </div>
        </div>`;

    const ctx = document.getElementById('revenueChart').getContext('2d');
    if(barChartInstance) barChartInstance.destroy();
    barChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'],
            datasets: [{ 
                label: 'Doanh thu thực tế (VNĐ)', 
                data: [1200000, 1900000, 1500000, 2500000, 2200000, 3500000, 4800000], 
                borderColor: '#A34927', 
                backgroundColor: 'rgba(163, 73, 39, 0.1)',
                fill: true, tension: 0.4, borderWidth: 3
            }]
        },
        options: { responsive: true, maintainAspectRatio: false }
    });

    db.ref('promotions').limitToLast(5).on('value', snap => {
        let html = "";
        snap.forEach(c => { html += `<div>• Mã <b>${c.val().code}</b>: Giảm ${c.val().val}%</div>`; });
        document.getElementById('mini-promo').innerHTML = html || "Không có dữ liệu.";
    });

    db.ref('orders').limitToLast(5).on('value', snap => {
        let html = "";
        snap.forEach(c => { html += `<div>• ${c.val().customer || 'Khách lẻ'} - <span style="color:var(--primary)">${Number(c.val().total || 0).toLocaleString()}₫</span></div>`; });
        document.getElementById('mini-orders').innerHTML = html || "Không có dữ liệu.";
    });
}

// 2. Nghệ nhân
function renderArtisans() {
    document.getElementById('tab-title').innerText = "Danh sách Nghệ nhân";
    document.getElementById('main-display').innerHTML = `
        <div class="admin-form">
            <input id="arName" placeholder="Tên nghệ nhân">
            <input id="arVill" placeholder="Làng nghề">
            <input id="arAchievement" placeholder="Danh hiệu">
            <input id="arImg" placeholder="Link ảnh">
            <button class="btn-check" onclick="addArtisan()">THÊM</button>
        </div>
        <div id="artisan-table-div"></div>`;
    
    db.ref('artisans').on('value', snap => {
        let h = "<table><tr><th>Ảnh</th><th>Họ Tên</th><th>Làng Nghề</th><th>Danh hiệu</th><th style='text-align:right'>Xóa</th></tr>";
        snap.forEach(c => {
            const a = c.val();
            h += `<tr>
                <td><img src="${a.img || 'https://via.placeholder.com/100'}" class="artisan-img"></td>
                <td><b>${a.info1}</b></td><td>${a.info2}</td>
                <td><span class="achievement-tag">${a.arAchievement || 'Nghệ nhân'}</span></td>
                <td style='text-align:right'><i class="fas fa-trash-alt btn-delete" onclick="deleteItem('artisans/${c.key}')"></i></td>
            </tr>`;
        });
        document.getElementById('artisan-table-div').innerHTML = h + "</table>";
    });
}
function addArtisan() {
    const n = document.getElementById('arName').value, v = document.getElementById('arVill').value, 
          a = document.getElementById('arAchievement').value, i = document.getElementById('arImg').value;
    if(n) db.ref('artisans').push({ info1: n, info2: v, arAchievement: a, img: i }).then(() => TCManagerUI.notify("Đã thêm!"));
}

// 3. Kho hàng
function renderInventory() {
    document.getElementById('tab-title').innerText = "Quản lý Tồn kho";
    document.getElementById('main-display').innerHTML = `
        <div class="admin-form">
            <input id="pName" placeholder="Sản phẩm">
            <input type="number" id="pPrice" placeholder="Giá">
            <input type="number" id="pStock" placeholder="Số lượng">
            <button class="btn-check" onclick="addInventory()">NHẬP KHO</button>
        </div>
        <div id="p-table-div"></div>`;
    db.ref('products').on('value', snap => {
        let h = "<table><tr><th>Sản phẩm</th><th>Đơn giá</th><th>Số lượng</th><th>Trạng thái</th><th style='text-align:right'>Xóa</th></tr>";
        snap.forEach(c => {
            const p = c.val();
            const low = parseInt(p.info3) < 10;
            h += `<tr><td><b>${p.info1}</b></td><td>${Number(p.info2).toLocaleString()}₫</td><td>${p.info3}</td>
            <td><span class="status-pill" style="background:${low?'var(--danger)':'var(--success)'}">${low?'Sắp hết':'Sẵn có'}</span></td>
            <td style='text-align:right'><i class="fas fa-trash-alt btn-delete" onclick="deleteItem('products/${c.key}')"></i></td></tr>`;
        });
        document.getElementById('p-table-div').innerHTML = h + "</table>";
    });
}
function addInventory() {
    const n = document.getElementById('pName').value, p = document.getElementById('pPrice').value, s = document.getElementById('pStock').value;
    if(n) db.ref('products').push({info1: n, info2: p, info3: s}).then(()=>TCManagerUI.notify("Đã cập nhật!"));
}

/// 4. Đơn hàng - Cập nhật chức năng Duyệt và Hủy
function renderOrders() {
    const title = document.getElementById('tab-title');
    const main = document.getElementById('main-display');
    title.innerText = "Quản lý đơn hàng";
    main.innerHTML = `
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px;">
            <input id="orderSearch" type="search" placeholder="Tìm mã đơn, tên khách, số điện thoại..."
                style="flex:1;min-width:220px;padding:11px 14px;border:1px solid #cbd5e0;border-radius:8px;">
            <select id="orderStatusFilter" style="padding:11px 14px;border:1px solid #cbd5e0;border-radius:8px;">
                <option value="">Tất cả trạng thái</option>
                <option value="Chờ xử lý">Chờ xử lý</option>
                <option value="Đang xử lý">Đang xử lý</option>
                <option value="Hoàn thành">Hoàn thành</option>
                <option value="Đã hủy">Đã hủy</option>
            </select>
            <button class="btn-check" onclick="renderOrders()">Tải lại</button>
        </div>
        <div id="orders-table-wrap" class="table-responsive">Đang tải đơn hàng...</div>`;

    const wrap = document.getElementById('orders-table-wrap');
    let cachedOrders = [];

    const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'
    }[ch]));

    const renderTable = () => {
        if (!document.getElementById('orders-table-wrap')) return;
        const query = (document.getElementById('orderSearch')?.value || '').trim().toLowerCase();
        const statusFilter = document.getElementById('orderStatusFilter')?.value || '';
        const filtered = cachedOrders.filter(({id, order}) => {
            const customer = order.customer || order.customerName || order.fullname || '';
            const haystack = `${id} ${customer} ${order.phone || ''}`.toLowerCase();
            const status = order.status || 'Chờ xử lý';
            return haystack.includes(query) && (!statusFilter || status === statusFilter);
        });

        if (!filtered.length) {
            wrap.innerHTML = `<div style="padding:28px;text-align:center;color:#718096;">
                ${cachedOrders.length ? 'Không tìm thấy đơn hàng phù hợp.' : 'Chưa có đơn hàng nào.'}
            </div>`;
            return;
        }

        let html = `<table><thead><tr>
            <th>Mã đơn</th><th>Ngày đặt</th><th>Khách hàng</th><th>Điện thoại</th>
            <th>Sản phẩm</th><th>Tổng thanh toán</th><th>Trạng thái</th><th>Thao tác</th>
            </tr></thead><tbody>`;

        filtered.forEach(({id, order:o}) => {
            const status = o.status || 'Chờ xử lý';
            const normalized = status.toLowerCase();
            const isDone = ['hoàn thành','xong','completed','complete'].includes(normalized);
            const isCancel = ['đã hủy','hủy','đã huỷ','huỷ','cancelled','canceled'].includes(normalized);
            const color = isDone ? 'var(--success)' : (isCancel ? 'var(--danger)' : 'var(--warning)');
            const customer = o.customer || o.customerName || o.fullname || 'Chưa có tên';
            const total = Number(o.total ?? o.totalAmount ?? o.price ?? 0);
            const dateValue = o.date || o.createdAt || o.orderDate || '';
            const date = dateValue ? new Date(dateValue) : null;
            const dateText = date && !Number.isNaN(date.getTime()) ? date.toLocaleString('vi-VN') : '—';
            const items = Array.isArray(o.items) ? o.items : [];
            const itemText = items.length
                ? items.map(item => `${item.name || item.productName || 'Sản phẩm'} × ${Number(item.quantity ?? item.qty ?? 1)}`).join(', ')
                : (o.productName || o.product || '—');
            const safeId = esc(id);
            const shortId = esc(String(o.orderId || id).slice(-8).toUpperCase());

            html += `<tr>
                <td><b>#${shortId}</b></td>
                <td>${esc(dateText)}</td>
                <td><b>${esc(customer)}</b><div style="font-size:12px;color:#718096;">${esc(o.address || '')}</div></td>
                <td>${esc(o.phone || '—')}</td>
                <td style="white-space:normal;min-width:180px;max-width:280px;">${esc(itemText)}</td>
                <td style="color:var(--primary);font-weight:700;white-space:nowrap;">${total.toLocaleString('vi-VN')}₫</td>
                <td><span class="status-pill" style="background:${color}">${esc(status)}</span></td>
                <td style="min-width:180px;">
                    ${(!isDone && !isCancel) ? `
                        <button class="btn-check" onclick="updateStatus('${safeId}','Đang xử lý')">Xử lý</button>
                        <button class="btn-check" style="margin:4px;background:var(--success);" onclick="updateStatus('${safeId}','Hoàn thành')">Hoàn thành</button>
                        <button class="btn-check" style="background:var(--danger);margin:4px;" onclick="updateStatus('${safeId}','Đã hủy')">Hủy</button>
                    ` : `<b style="color:${color}">${isCancel ? 'ĐÃ HỦY' : 'ĐÃ HOÀN THÀNH'}</b>`}
                    <button class="btn-delete" title="Xóa đơn hàng" onclick="deleteOrder('${safeId}')"><i class="fas fa-trash-alt"></i></button>
                </td>
            </tr>`;
        });
        wrap.innerHTML = html + '</tbody></table>';
    };

    document.getElementById('orderSearch').addEventListener('input', renderTable);
    document.getElementById('orderStatusFilter').addEventListener('change', renderTable);

    // Dùng once() để tránh đăng ký nhiều listener khi chuyển tab qua lại.
    db.ref('orders').once('value')
        .then(snap => {
            cachedOrders = [];
            snap.forEach(child => cachedOrders.push({id: child.key, order: child.val() || {}}));
            // Hiển thị đơn mới nhất trước.
            cachedOrders.reverse();
            renderTable();
        })
        .catch(err => {
            wrap.innerHTML = `<div style="padding:20px;color:var(--danger);">
                Không tải được đơn hàng: ${esc(err.message)}.
                Hãy kiểm tra kết nối Firebase và quyền đọc dữ liệu.
            </div>`;
        });
}

window.updateStatus = function(id, newStatus) {
    if (!['Chờ xử lý', 'Đang xử lý', 'Hoàn thành', 'Đã hủy'].includes(newStatus)) {
        TCManagerUI.notify('Trạng thái đơn hàng không hợp lệ.', 'error');
        return;
    }
    db.ref('orders/' + id).update({ status: newStatus, updatedAt: new Date().toISOString() })
        .then(() => {
            showToast('Đã cập nhật trạng thái đơn hàng!');
            // Làm mới danh sách nếu đang ở màn hình quản lý đơn hàng.
            if (document.getElementById('orders-table-wrap')) renderOrders();
        })
        .catch(err => TCManagerUI.notify('Không thể cập nhật đơn hàng: ' + err.message, 'error'));
};

window.deleteOrder = async function(id) {
    if (!(await TCManagerUI.confirm('Bạn có chắc chắn muốn xóa vĩnh viễn đơn hàng này?'))) return;
    db.ref('orders/' + id).remove()
        .then(() => {
            showToast('Đã xóa đơn hàng.');
            if (document.getElementById('orders-table-wrap')) renderOrders();
        })
        .catch(err => TCManagerUI.notify('Không thể xóa đơn hàng: ' + err.message, 'error'));
};

// 5. Quản lý tài khoản: dữ liệu MySQL trực tiếp qua PHP cùng trang
const accountCsrf = <?php echo json_encode($_SESSION['account_csrf']); ?>;
const accountAllowed = <?php echo $isAccountAdmin ? 'true' : 'false'; ?>;
let accountCache = [];
const escAccount = value => String(value ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function accountRequest(action, data = null) {
    const options = {credentials:'same-origin',cache:'no-store'};
    if (data) { options.method='POST'; options.body=new URLSearchParams({...data,csrf:accountCsrf}); }
    const response=await fetch('quanly.php?account_action='+encodeURIComponent(action),options);
    const result=await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || 'Không thực hiện được thao tác.');
    return result;
}
function renderStaff() {
    document.getElementById('tab-title').innerText = 'Quản lý tài khoản';
    document.getElementById('main-display').innerHTML = `
      <div class="account-workspace">
        <section class="account-panel">
          <div class="account-panel-heading"><div><h3><i class="fas fa-user-plus" style="color:#a34927;margin-right:8px"></i><span id="accountFormTitle">Thêm tài khoản mới</span></h3><p>Nhập thông tin và chọn quyền truy cập của tài khoản.</p></div></div>
          <div class="account-form-body">
            <input type="hidden" id="accountId">
            <div class="account-fields">
              <label class="account-field">Họ và tên <input id="accountName" placeholder="Nhập họ và tên" autocomplete="off"></label>
              <label class="account-field">Email <input id="accountEmail" type="email" placeholder="vidu@gmail.com" autocomplete="off"></label>
              <label class="account-field">Phân quyền<select id="accountRole"><option value="khachhang">Khách hàng</option><option value="nhanvien">Nhân viên</option><option value="quanly">Quản lý</option></select></label>
              <label class="account-field">Mật khẩu mới
                <span class="account-password-wrap"><input id="accountPassword" type="password" placeholder="Nhập mật khẩu (từ 8 ký tự)" autocomplete="new-password"><button type="button" id="showAccountPassword" class="account-eye" title="Hiện hoặc ẩn mật khẩu đang nhập" aria-label="Hiện mật khẩu đang nhập"><i class="fas fa-eye"></i></button></span>
                <span class="account-hint">Khi sửa tài khoản, để trống nếu không thay đổi mật khẩu.</span>
              </label>
            </div>
            <div class="account-actions"><button type="button" class="account-action-btn account-action-primary" id="saveAccountButton" onclick="saveAccount()"><i class="fas fa-plus"></i> THÊM TÀI KHOẢN</button><button type="button" class="account-action-btn account-action-secondary" onclick="resetAccountForm()"><i class="fas fa-undo"></i> LÀM MỚI</button></div>
            <p class="account-hint" style="margin-top:14px"><i class="fas fa-lock"></i> Mật khẩu lưu trong cơ sở dữ liệu được băm một chiều. Chỉ có thể xem mật khẩu đang nhập hoặc đặt lại mật khẩu, không xem được mật khẩu cũ.</p>
          </div>
        </section>
        <section class="account-panel">
          <div class="account-panel-heading"><div><h3><i class="fas fa-users" style="color:#a34927;margin-right:8px"></i> Danh sách tài khoản</h3><p>Tra cứu, chỉnh sửa và quản lý quyền truy cập.</p></div></div>
          <div class="account-toolbar"><div class="account-search-wrap"><i class="fas fa-search"></i><input id="accountSearch" type="search" placeholder="Tìm tên, email hoặc vai trò..."></div><span class="account-count" id="accountCount">0 tài khoản</span></div>
          <div class="account-table-wrapper"><div id="staff-table-div" class="table-responsive">Đang tải tài khoản...</div></div>
        </section>
      </div>`;
    document.getElementById('showAccountPassword').addEventListener('click',e=>{const input=document.getElementById('accountPassword');const visible=input.type==='password';input.type=visible?'text':'password';e.currentTarget.innerHTML=visible?'<i class="fas fa-eye-slash"></i>':'<i class="fas fa-eye"></i>';e.currentTarget.setAttribute('aria-label',visible?'Ẩn mật khẩu đang nhập':'Hiện mật khẩu đang nhập');});
    document.getElementById('accountSearch').addEventListener('input',drawAccountTable);
    loadAccounts();
}
function resetAccountForm(){
    for (const id of ['accountId','accountName','accountEmail','accountPassword']) document.getElementById(id).value='';
    document.getElementById('accountRole').value='khachhang';
    document.getElementById('saveAccountButton').innerHTML='<i class="fas fa-plus"></i> THÊM TÀI KHOẢN';
    document.getElementById('accountFormTitle').textContent='Thêm tài khoản mới';
}
function drawAccountTable(){
    const element=document.getElementById('staff-table-div'); if(!element)return;
    const term=(document.getElementById('accountSearch')?.value||'').toLowerCase();
    const list=accountCache.filter(a=>[a.name,a.email,a.role].join(' ').toLowerCase().includes(term));
    const countEl=document.getElementById('accountCount');
    if(countEl)countEl.textContent=`${list.length} / ${accountCache.length} tài khoản`;
    const roles={khachhang:'Khách hàng',nhanvien:'Nhân viên',quanly:'Quản lý',admin:'Quản lý'};
    element.innerHTML=`<table class="account-table"><thead><tr><th>HỌ VÀ TÊN</th><th>EMAIL</th><th>PHÂN QUYỀN</th><th style="text-align:right">THAO TÁC</th></tr></thead><tbody>`+
      (list.map(a=>`<tr><td><div class="account-user"><span class="account-avatar"><i class="fas fa-user"></i></span><span class="account-user-name">${escAccount(a.name||'Chưa cập nhật')}</span></div></td><td class="account-email">${escAccount(a.email||'')}</td><td><span class="account-role" data-role="${escAccount(a.role)}">${escAccount(roles[a.role]||a.role||'Chưa phân quyền')}</span></td><td><div class="account-row-actions">${a.is_current ? '<span class="account-current-label"><i class="fas fa-lock"></i> Tài khoản hiện tại</span>' : `<button type="button" class="account-icon-btn" data-edit="${escAccount(a.firebase_id)}"><i class="fas fa-pen"></i> Sửa</button><button type="button" class="account-icon-btn delete" data-delete="${escAccount(a.firebase_id)}"><i class="fas fa-trash"></i> Xóa</button>`}</div></td></tr>`).join('')||'<tr><td colspan="4" style="text-align:center;padding:32px;color:#718096">Không tìm thấy tài khoản phù hợp.</td></tr>')+'</tbody></table>';
    element.querySelectorAll('[data-edit]').forEach(b=>b.addEventListener('click',()=>editAccount(b.dataset.edit)));
    element.querySelectorAll('[data-delete]').forEach(b=>b.addEventListener('click',()=>deleteAccount(b.dataset.delete)));
}
async function loadAccounts(){
    try{ accountCache=(await accountRequest('list')).users; drawAccountTable(); }
    catch(e){ const el=document.getElementById('staff-table-div');if(el) el.textContent='Lỗi: '+e.message; }
}
function editAccount(id){
    const a=accountCache.find(x=>x.firebase_id===id);if(!a)return;
    if(a.is_current){TCManagerUI.notify('Không cho phép sửa tài khoản quản lý đang đăng nhập.', 'error');return;}
    document.getElementById('accountId').value=a.firebase_id;
    document.getElementById('accountName').value=a.name||'';
    document.getElementById('accountEmail').value=a.email||'';
    document.getElementById('accountRole').value=(a.role==='admin'?'quanly':a.role)||'khachhang';
    document.getElementById('accountPassword').value='';
    document.getElementById('saveAccountButton').innerHTML='<i class="fas fa-save"></i> LƯU THAY ĐỔI';
    document.getElementById('accountFormTitle').textContent='Chỉnh sửa tài khoản';
    document.getElementById('accountName').focus();
    document.getElementById('accountName').scrollIntoView({behavior:'smooth',block:'center'});
}
async function saveAccount(){
    const id=document.getElementById('accountId').value;
    const data={id,name:document.getElementById('accountName').value.trim(),email:document.getElementById('accountEmail').value.trim(),role:document.getElementById('accountRole').value,password:document.getElementById('accountPassword').value};
    if(id && accountCache.some(a=>a.firebase_id===id && a.is_current)){TCManagerUI.notify('Không cho phép sửa tài khoản quản lý đang đăng nhập.', 'error');return;}
    if(!data.name||!data.email){TCManagerUI.notify('Nhập họ tên và email.', 'error');return;}
    if(!id&&data.password.length<8){TCManagerUI.notify('Mật khẩu phải ít nhất 8 ký tự.', 'error');return;}
    try{await accountRequest(id?'update':'create',data);resetAccountForm();await loadAccounts();showToast('Đã lưu tài khoản.');}
    catch(e){TCManagerUI.notify('Không thể lưu tài khoản: '+e.message, 'error');}
}
async function deleteAccount(id){
    const a=accountCache.find(x=>x.firebase_id===id);
    if(a?.is_current){TCManagerUI.notify('Không cho phép xóa tài khoản quản lý đang đăng nhập.', 'error');return;}
    if(!(await TCManagerUI.confirm('Xóa tài khoản '+(a?.email||id)+'? Thao tác này không thể hoàn tác.')))return;
    try{await accountRequest('delete',{id});await loadAccounts();showToast('Đã xóa tài khoản.');}
    catch(e){TCManagerUI.notify('Không thể xóa tài khoản: '+e.message, 'error');}
}

// 6. Khách hàng - Giao diện nâng cao
function renderCustomers() {
    document.getElementById('tab-title').innerText = "Danh sách Khách hàng Đăng ký";
    
    // Khởi tạo khung bảng trước để tránh bị vỡ giao diện khi load
    let tableHeader = `
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Khách hàng</th>
                        <th>Liên hệ</th>
                        <th>Trạng thái & Thời gian</th>
                        <th style="text-align:right">Thao tác</th>
                    </tr>
                </thead>
                <tbody id="customer-list-body">
                    <tr><td colspan="4" style="text-align:center">Đang tải dữ liệu...</td></tr>
                </tbody>
            </table>
        </div>`;
    
    document.getElementById('main-display').innerHTML = tableHeader;

    // Lắng nghe dữ liệu từ Firebase
    db.ref('khach_hang').on('value', s => {
        let h = "";
        s.forEach(c => {
            const d = c.val();
            const status = d.trangThaiCall || 'Chưa gọi';
            const statusClass = status === 'Đã gọi' ? 'bg-done' : 'bg-new'; // Dùng class có sẵn của bạn
            const rawPhone = (d.soDienThoai || "").replace(/\s+/g, '');
            
            // Tạo avatar chữ cái đầu (VD: Nguyễn Văn A -> N)
            const firstLetter = d.hoTen ? d.hoTen.charAt(0).toUpperCase() : '?';

            h += `
                <tr>
                    <td>
                        <div style="display:flex; align-items:center; gap:12px;">
                            <div style="width:35px; height:35px; border-radius:50%; background:var(--primary); color:white; display:flex; align-items:center; justify-content:center; font-weight:bold; font-size:14px;">
                                ${firstLetter}
                            </div>
                            <div>
                                <div style="font-weight:700; color:var(--primary);">${d.hoTen || "N/A"}</div>
                                <small style="color:#777;">Khách hàng mới</small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <a href="tel:${rawPhone}" class="phone-link" style="color:var(--info); text-decoration:none; font-weight:600;">
                            <i class="fas fa-phone-alt" style="margin-right:5px; font-size:12px;"></i>${d.soDienThoai || "N/A"}
                        </a>
                    </td>
                    <td>
                        <span class="badge ${statusClass}" style="margin-bottom:4px;">${status}</span><br>
                        <small style="color:#aaa;"><i class="far fa-clock"></i> ${d.ngayDangKy || "-"}</small>
                    </td>
                    <td style="text-align:right;">
                        <div style="display:flex; justify-content:flex-end; gap:8px;">
                            <button class="btn btn-sm ${status === 'Đã gọi' ? 'btn-outline' : 'btn-primary'}" 
                                    title="${status === 'Đã gọi' ? 'Đánh dấu chưa gọi' : 'Xác nhận đã gọi'}"
                                    onclick="updateCallStatus('${c.key}', '${status === 'Đã gọi' ? 'Chưa gọi' : 'Đã gọi'}')">
                                <i class="fas ${status === 'Đã gọi' ? 'fa-undo' : 'fa-check'}"></i> 
                                ${status === 'Đã gọi' ? '' : 'Xong'}
                            </button>
                            <button class="btn btn-sm btn-danger" title="Xóa khách hàng"
                                    onclick="deleteCustomerRegistration('${c.key}')">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </td>
                </tr>`;
        });
        
        const body = document.getElementById('customer-list-body');
        if (body) {
            body.innerHTML = h || "<tr><td colspan='4' style='text-align:center;'>Chưa có khách hàng đăng ký nào.</td></tr>";
        }
    });
}
window.showToast = function(message, icon = 'fa-check-circle') {
    TCManagerUI.notify(message, icon.includes('exclamation') || icon.includes('times') ? 'error' : 'success');
};

// B. Hàm cập nhật trạng thái và gọi thông báo
window.updateCallStatus = function(id, newStatus) {
    db.ref('khach_hang/' + id).update({ 
        trangThaiCall: newStatus 
    })
    .then(() => {
        // Gọi thông báo khi Firebase cập nhật xong
        const msg = newStatus === 'Đã gọi' ? "Đã xác nhận tư vấn xong!" : "Đã chuyển về trạng thái chờ.";
        showToast(msg);
    })
    .catch((error) => {
        console.error("Lỗi:", error);
        TCManagerUI.notify("Có lỗi xảy ra, vui lòng thử lại.", 'error');
    });
};
// 7. Nhà cung cấp
function renderSuppliers() {
    document.getElementById('tab-title').innerText = "Đối tác Cung cấp";
    document.getElementById('main-display').innerHTML = `
        <div class="admin-form">
            <input id="sN" placeholder="Tên đối tác">
            <input id="sP" placeholder="SĐT liên hệ">
            <button class="btn-check" onclick="addSup()">LƯU ĐỐI TÁC</button>
        </div><div id="s-table-div"></div>`;
    db.ref('suppliers').on('value', snap => {
        let h = "<table><tr><th>Tên đối tác</th><th>Số điện thoại</th><th style='text-align:right'>Xóa</th></tr>";
        snap.forEach(c => { 
            h += `<tr><td><b>${c.val().name}</b></td><td>${c.val().phone}</td><td style='text-align:right'><i class="fas fa-trash-alt btn-delete" onclick="deleteItem('suppliers/${c.key}')"></i></td></tr>`; 
        });
        document.getElementById('s-table-div').innerHTML = h + "</table>";
    });
}
function addSup() {
    const n = document.getElementById('sN').value, p = document.getElementById('sP').value;
    if(n) db.ref('suppliers').push({name: n, phone: p}).then(()=>TCManagerUI.notify("Đã lưu!"));
}

// 8. Khuyến mãi
function renderPromotions() {
    document.getElementById('tab-title').innerText = "Chiến dịch Khuyến mãi";
    document.getElementById('main-display').innerHTML = `
        <div class="admin-form">
            <input id="pmC" placeholder="Mã KM (VD: TET2025)">
            <input type="number" id="pmV" placeholder="% Giảm">
            <button class="btn-check" onclick="addPm()">TẠO MÃ</button>
        </div>
        <div id="pm-table-div"></div>`;
    db.ref('promotions').on('value', snap => {
        let h = "<table><tr><th>Mã Code</th><th>Chiết khấu (%)</th><th style='text-align:right'>Xóa</th></tr>";
        snap.forEach(c => { 
            h += `<tr><td><b style="color:var(--primary)">${c.val().code}</b></td><td>${c.val().val}%</td>
            <td style='text-align:right'><i class="fas fa-trash-alt btn-delete" onclick="deleteItem('promotions/${c.key}')"></i></td></tr>`; 
        });
        document.getElementById('pm-table-div').innerHTML = h + "</table>";
    });
}
function addPm() {
    const c = document.getElementById('pmC').value.toUpperCase().trim(), v = document.getElementById('pmV').value;
    if(c && v) db.ref('promotions').push({code: c, val: v}).then(()=>TCManagerUI.notify("Đã tạo!"));
}


function updateStatus(k, s) { db.ref('orders/' + k).update({status: s}); }

async function deleteItem(path) {
    if (!(await TCManagerUI.confirm('Bạn có chắc chắn muốn xóa dữ liệu này?'))) return;
    try { await db.ref(path).remove(); TCManagerUI.notify('Đã xóa dữ liệu thành công.'); }
    catch (error) { TCManagerUI.notify('Không thể xóa dữ liệu: ' + error.message, 'error'); }
}
async function deleteCustomerRegistration(id) {
    if (!(await TCManagerUI.confirm('Bạn có chắc muốn xóa khách hàng này?'))) return;
    try { await db.ref('khach_hang/' + id).remove(); TCManagerUI.notify('Đã xóa khách hàng.'); }
    catch (error) { TCManagerUI.notify('Không thể xóa khách hàng: ' + error.message, 'error'); }
}

async function logout() {
    try { await auth.signOut(); }
    catch (error) { console.error("Lỗi đăng xuất:", error); }
    finally {
        localStorage.removeItem("user");
        localStorage.removeItem("userRole");
        sessionStorage.clear();
        window.location.replace("index.php");
    }
}

window.onload = () => {
    if (!accountAllowed) { window.location.replace('login.php'); return; }
    initApp();
};
function renderSupport() {
    document.getElementById('tab-title').textContent = 'Hỗ trợ trực tuyến khách hàng';
    const main = document.getElementById('main-display');
    // Chỉ khởi tạo khung chat khi cần; không mở tab mới.
    main.innerHTML = `<iframe title="Hộp thư hỗ trợ trực tuyến" src="ho-tro-truc-tuyen.php?embed=1" style="display:block;width:100%;height:calc(100dvh - 155px);min-height:580px;border:1px solid #e2e8f0;border-radius:12px;background:#fff"></iframe>`;
}
function renderReports() {
    const main = document.getElementById('main-display');

    main.innerHTML = `
        <div style="
            width:100%;
            min-height:calc(100vh - 120px);
            background:#fff;
            border-radius:12px;
            overflow:hidden;
        ">
            <iframe
                src="thong-ke.php"
                title="Báo cáo thống kê sản phẩm"
                style="
                    display:block;
                    width:100%;
                    height:calc(100vh - 120px);
                    min-height:800px;
                    border:0;
                    background:#fff;
                ">
            </iframe>
        </div>
    `;
}
</script>
<?php require __DIR__ . '/chatbot_widget.php'; ?>
</body>
</html>