<?php
/** Bootstrap HTML rendered by PHP, session is authoritative. */
declare(strict_types=1);
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (session_status() !== PHP_SESSION_ACTIVE) {
 session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
 session_start();
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
// User data must never be shared across visitors.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Vary: Cookie');
$view = basename($_SERVER['SCRIPT_NAME'], '.php');
$roles = ['quanly' => ['quanly','admin'], 'thong-ke'=>['quanly','admin'], 'nhanvien'=>['nhanvien','quanly','admin']];
$user = null;
if (!empty($_SESSION['uid'])) {
 try {
  require_once __DIR__ . '/config/db.php';
  $st = tc_db()->prepare('SELECT firebase_id,uid,name,email,role FROM users WHERE uid = ? OR firebase_id = ? LIMIT 1');
  $st->execute([$_SESSION['uid'],$_SESSION['uid']]);
  $account=$st->fetch(PDO::FETCH_ASSOC);
  if ($account) {
   $user=['uid'=>((string)($account['uid'] ?: $account['firebase_id'])), 'name'=>(string)($account['name'] ?? ''), 'username'=>(string)($account['name'] ?? ''), 'email'=>(string)($account['email'] ?? ''), 'role'=>(string)($account['role'] ?: 'khachhang')];
   $_SESSION['role']=$user['role'];
  } else {unset($_SESSION['uid'],$_SESSION['role']);}
 } catch (Throwable $e) { error_log('User load failure: '.$e->getMessage()); }
}
if (isset($roles[$view]) && (!$user || !in_array($user['role'],$roles[$view],true))) {
 header('Location: '.($user?'index.php':'login.php'),true,302);exit;
}
if (in_array($view, ['checkout','tai-khoan'],true) && !$user) {
 header('Location: login.php',true,302); exit;
}
// Prepopulate the current authenticated identity: eliminates the initial /api.php?action=me request.
$preloaded = ['user'=>$user];
// Inject preloaded catalog data on product pages. A single SQL read replaces the initial AJAX request.
$preloadTables = match ($view) {
 'index' => ['products','promotions'],
 'san-pham','chi-tiet-san-pham' => ['products'],
 default => []
};
if ($preloadTables) {
 try {
  require_once __DIR__ . '/config/db.php';
  foreach ($preloadTables as $table) {
   $q=tc_db()->query('SELECT * FROM `'.$table.'` ORDER BY firebase_id ASC');
   $items=[];
   foreach ($q as $row) {
    $key=$row['firebase_id']; unset($row['firebase_id']);
    if ($table === 'products' && !empty($row['img']) && str_starts_with((string)$row['img'], 'data:image/')) {
     $row['img']='image.php?id='.rawurlencode($key);
    }
    if (isset($row['extra_json'])) { $extra=json_decode((string)$row['extra_json'],true);unset($row['extra_json']);if(is_array($extra))$row=array_merge($row,$extra); }
    foreach ($row as $col=>$val) {
     if (is_string($val) && ($val[0]??'')==='[' || is_string($val) && ($val[0]??'')==='{') {
      $decoded=json_decode($val,true);if(json_last_error()===JSON_ERROR_NONE)$row[$col]=$decoded;
     }
    }
    $items[$key]=$row;
   }
   $preloaded['data'][$table]=$items;
  }
 } catch (Throwable $e) { error_log('SSR data preload: '.$e->getMessage()); }
}
?>
