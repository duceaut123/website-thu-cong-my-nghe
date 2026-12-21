<?php
// Thủ Công Việt - local MySQL API (XAMPP / MariaDB)
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Vary: Cookie');
header('X-Content-Type-Options: nosniff');
// Cookie phiên chỉ được gửi qua HTTP(S), không đọc được từ JavaScript.
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();
function reply($data,int $status=200):never { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
require_once __DIR__ . '/config/db.php';
function db():PDO {try{return tc_db();}catch(Throwable $e){reply(['error'=>'Không kết nối được MySQL. Kiểm tra XAMPP và database thucongviet.'],500);}}
function input():array {$x=json_decode(file_get_contents('php://input')?:'{}',true);return is_array($x)?$x:[];}
function uid():?string{return $_SESSION['uid']??null;}
function role():string{return $_SESSION['role']??'guest';}
function manager():bool{return in_array(role(),['quanly','admin'],true);}
function staff():bool{return manager()||role()==='nhanvien';}
function user_public(array $u):array {
 $name=(string)($u['name']??'');
 return [
  'uid'=>(string)(($u['uid']??'') ?: $u['firebase_id']),
  'email'=>(string)($u['email']??''),
  'role'=>(string)(($u['role']??'') ?: 'khachhang'),
  'name'=>$name,
  'username'=>$name
 ];
}
function by_email(string $email):?array{$s=db()->prepare('SELECT * FROM `users` WHERE LOWER(email)=LOWER(?) LIMIT 1');$s->execute([$email]);return $s->fetch()?:null;}
function user_by_uid(string $uid):?array{$s=db()->prepare('SELECT * FROM `users` WHERE uid=? OR firebase_id=? LIMIT 1');$s->execute([$uid,$uid]);return $s->fetch()?:null;}
// Đồng bộ phân quyền với CSDL ở MỌI request; không tin vai trò cũ trong session.
if (!empty($_SESSION['uid'])) {
 $currentAccount=user_by_uid((string)$_SESSION['uid']);
 if ($currentAccount) $_SESSION['role']=(string)($currentAccount['role']?:'khachhang');
 else unset($_SESSION['uid'],$_SESSION['role']);
}
$action=$_GET['action']??'data';$method=$_SERVER['REQUEST_METHOD'];
if($action==='me') { $u=uid()?user_by_uid(uid()):null; reply(['user'=>$u?user_public($u):null]); }
if($action==='login'){
 if($method!=='POST')reply(['error'=>'Method not allowed'],405);
 $d=input();$email=strtolower(trim((string)($d['email']??'')));$u=by_email($email);$pw=(string)($d['password']??'');
 if($pw==='' || !$u || !isset($u['password']) || $u['password']==='' || !(password_verify($pw,$u['password']) || hash_equals((string)$u['password'],$pw))) reply(['error'=>'Sai email hoặc mật khẩu. Tài khoản Firebase Auth chưa có mật khẩu trong MySQL cần đặt lại.'],401);
 if(!password_get_info($u['password'])['algo']) { $s=db()->prepare('UPDATE users SET password=? WHERE firebase_id=?');$s->execute([password_hash($pw,PASSWORD_DEFAULT),$u['firebase_id']]); }
 // Chặn rò rỉ hội thoại / dữ liệu tạm từ tài khoản vừa sử dụng trên cùng trình duyệt.
 foreach(array_keys($_SESSION) as $sessionKey) {
  if(str_starts_with((string)$sessionKey,'tc_live_') || str_starts_with((string)$sessionKey,'tc_chat_') || in_array($sessionKey,['cart','csrf_index','index_notice'],true)) unset($_SESSION[$sessionKey]);
 }
 session_regenerate_id(true);
 $_SESSION['uid']=$u['uid']?:$u['firebase_id'];$_SESSION['role']=$u['role']?:'khachhang';
 reply(['user'=>user_public($u)]);
}
if($action==='create_staff'){
 if(!manager())reply(['error'=>'Yêu cầu quyền quản lý'],403);
 $d=input();$email=strtolower(trim((string)($d['email']??'')));$pass=(string)($d['password']??'');$name=trim((string)($d['name']??''));
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<6||by_email($email))reply(['error'=>'Email đã tồn tại hoặc thông tin không hợp lệ'],400);
 $id='mysql_'.bin2hex(random_bytes(12));$s=db()->prepare('INSERT INTO users(firebase_id,uid,email,name,password,role,createdAt) VALUES(?,?,?,?,?,?,?)');$s->execute([$id,$id,$email,$name,password_hash($pass,PASSWORD_DEFAULT),'nhanvien',date('c')]);reply(['user'=>['uid'=>$id,'email'=>$email,'role'=>'nhanvien','name'=>$name]]);
}
if($action==='logout'){
 if($method!=='POST')reply(['error'=>'Method not allowed'],405);
 $_SESSION=[];
 if(ini_get('session.use_cookies')){
  $params=session_get_cookie_params();
  setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);
 }
 session_destroy();
 reply(['ok'=>true]);
}
if($action==='register'){
 if($method!=='POST')reply(['error'=>'Method not allowed'],405);
 $d=input();$email=strtolower(trim((string)($d['email']??'')));$pw=(string)($d['password']??'');$name=trim((string)($d['name']??''));
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pw)<6||$name==='')reply(['error'=>'Email, tên hoặc mật khẩu không hợp lệ'],400);
 if(by_email($email))reply(['error'=>'Email đã tồn tại'],409);
 $id='mysql_'.bin2hex(random_bytes(12));$s=db()->prepare('INSERT INTO users(firebase_id,uid,email,name,password,role,createdAt) VALUES(?,?,?,?,?,?,?)');$s->execute([$id,$id,$email,$name,password_hash($pw,PASSWORD_DEFAULT),'khachhang',date('c')]);
 reply(['user'=>['uid'=>$id,'email'=>$email,'role'=>'khachhang','name'=>$name]]);
}
if($action!=='data')reply(['error'=>'Unknown action'],404);
$tables=['artisans','customerregistrations','khach_hang','orders','products','promotions','suppliers','users','carts'];
$path=trim((string)($_GET['path']??''),'/');$parts=$path===''?[]:explode('/',$path);$table=strtolower($parts[0]??'');
if(!in_array($table,$tables,true)||count($parts)>4)reply(['error'=>'Path không hợp lệ'],400);
if($table==='customerregistrations')$table='customerRegistrations';
$key=$parts[1]??null;$fieldpath=array_slice($parts,2);
// Access control: public catalog; staff/admin for management; own customer record.
if($method==='GET'){
 if(in_array($table,['users','orders','customerRegistrations','khach_hang','carts'],true)&&!uid()){
   // Guest order lookup is handled separately; don't expose all accounts/orders.
   reply(['error'=>'Vui lòng đăng nhập để xem dữ liệu này'],403);
 }
 if($table==='users'&&!staff()&&(!$key||($key!==uid() && (user_by_uid(uid())['firebase_id']??'')!==$key)))reply(['error'=>'Không có quyền'],403);
 if(in_array($table,['orders','customerRegistrations','khach_hang'],true)&&!staff()&&!$key)reply(['error'=>'Không có quyền xem danh sách'],403);
}else{
 if(!in_array($method,['POST','PUT','PATCH','DELETE'],true))reply(['error'=>'Method not allowed'],405);
 if($table==='users'&&!manager()&&(!uid()||($key!==uid() && $key!==(user_by_uid(uid())['firebase_id']??''))))reply(['error'=>'Không có quyền sửa tài khoản'],403);
 if(in_array($table,['artisans','products','promotions','suppliers','customerRegistrations','khach_hang'],true)&&!staff() && !(in_array($table,['customerRegistrations','khach_hang'],true)&&$method==='POST'))reply(['error'=>'Yêu cầu quyền nhân viên'],403);
 if($table==='orders'&&$method==='DELETE'&&!staff())reply(['error'=>'Không có quyền xóa đơn hàng'],403);
 if($table==='orders'&&in_array($method,['PUT','PATCH'],true)&&!staff())reply(['error'=>'Không có quyền cập nhật đơn'],403);
 if($table==='carts'&&(!uid()||!$key||$key!==uid()))reply(['error'=>'Không có quyền'],403);
}
if($table==='carts'){
 // A lightweight cart table keyed by authenticated UID and product ID.
 $s=db()->prepare('SELECT product_id,payload FROM carts WHERE user_id=?');$s->execute([$key??uid()??'']);$all=[];foreach($s as $row){$all[$row['product_id']]=json_decode($row['payload'],true);}
 if($method==='GET')reply(['data'=>isset($parts[2])?($all[$parts[2]]??null):$all]);
 $d=input();$pid=$parts[2]??null;
 if(!$pid)reply(['error'=>'Missing product id'],400);
 if($method==='DELETE'){$s=db()->prepare('DELETE FROM carts WHERE user_id=? AND product_id=?');$s->execute([$key,$pid]);}
 else {$s=db()->prepare('INSERT INTO carts(user_id,product_id,payload) VALUES(?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)');$s->execute([$key,$pid,json_encode($d['data']??[],JSON_UNESCAPED_UNICODE)]);}
 reply(['ok'=>true]);
}
function cols(string $t):array {static $cache=[];if(!isset($cache[$t])){$s=db()->query('SHOW COLUMNS FROM `'.$t.'`');$cache[$t]=array_column($s->fetchAll(),'Field');}return $cache[$t];}
function decode_row(array $r):array{$extra=[];if(isset($r['extra_json'])){$extra=json_decode((string)$r['extra_json'],true)?:[];unset($r['extra_json']);}unset($r['firebase_id']);foreach($r as $k=>$v){if(is_string($v)&&strlen($v)>1&&($v[0]==='{'||$v[0]==='[')){$j=json_decode($v,true);if(json_last_error()===JSON_ERROR_NONE)$r[$k]=$j;}}unset($r['password']);return array_merge($r,$extra);}
function compact_product_img(array $row, string $id):array {
 if (isset($row['img']) && is_string($row['img']) && str_starts_with($row['img'], 'data:image/'))
  $row['img']='image.php?id='.rawurlencode($id);
 return $row;
}
function record(string $table,string $key):?array{$s=db()->prepare('SELECT * FROM `'.$table.'` WHERE firebase_id=? LIMIT 1');$s->execute([$key]);return $s->fetch()?:null;}
if($method==='GET'){
 if($key){$r=record($table,$key);if(!$r&&$table==='users')$r=user_by_uid($key);$val=$r?decode_row($r):null;if($val && $table==='products')$val=compact_product_img($val,$key);foreach($fieldpath as $f){$val=is_array($val)?($val[$f]??null):null;}reply(['data'=>$val]);}
 $s=db()->query('SELECT * FROM `'.$table.'` ORDER BY firebase_id ASC');$out=[];foreach($s as $r){if($table==='users'&&!staff()&&$r['uid']!==uid()&&$r['firebase_id']!==uid())continue;$out[$r['firebase_id']]=$table==='products'?compact_product_img(decode_row($r),$r['firebase_id']):decode_row($r);}reply(['data'=>$out]);
}
if($method==='DELETE'){
 if(!$key)reply(['error'=>'Missing ID'],400);
 $s=db()->prepare('DELETE FROM `'.$table.'` WHERE firebase_id=?');$s->execute([$key]);reply(['ok'=>true]);
}
$d=input();$payload=$d['data']??[];if(!is_array($payload))reply(['error'=>'Data must be an object'],400);
if($table==='users'){
 unset($payload['role'],$payload['password'],$payload['uid']);
 if(manager()){$payload=$d['data']??[];unset($payload['password']);}
}
if(!$key)$key='mysql_'.bin2hex(random_bytes(12));
if($fieldpath){$r=record($table,$key);$base=$r?decode_row($r):[];$cursor=&$base;foreach($fieldpath as $segment){if(!isset($cursor[$segment])||!is_array($cursor[$segment]))$cursor[$segment]=[];$cursor=&$cursor[$segment];}$cursor=$payload;$payload=$base;unset($cursor);}
$existing=record($table,$key);
if(!$existing && $table==='users'){$existing=user_by_uid($key);if($existing)$key=$existing['firebase_id'];}
if($method==='PATCH'&&$existing)$payload=array_merge(decode_row($existing),$payload);
$allowed=cols($table);$insert=['firebase_id'=>$key];$extra=[];
foreach($payload as $k=>$v){if($k==='firebase_id'||$k==='password')continue;if(in_array($k,$allowed,true)&&$k!=='extra_json')$insert[$k]=is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):$v;else $extra[$k]=$v;}
if(in_array('extra_json',$allowed,true)){
 if($existing){$extra=array_merge(json_decode((string)($existing['extra_json']??''),true)?:[],$extra);}
 $insert['extra_json']=json_encode($extra,JSON_UNESCAPED_UNICODE);
}
$fields=array_keys($insert);$sql='INSERT INTO `'.$table.'` ('.implode(',',array_map(fn($x)=>'`'.$x.'`',$fields)).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).') ON DUPLICATE KEY UPDATE '.implode(',',array_map(fn($x)=>'`'.$x.'`=VALUES(`'.$x.'`) ',array_filter($fields,fn($x)=>$x!=='firebase_id')));
try{$s=db()->prepare($sql);$s->execute(array_values($insert));reply(['ok'=>true,'key'=>$key]);}catch(Throwable $e){reply(['error'=>'Lỗi ghi dữ liệu: kiểm tra giá trị và kiểu dữ liệu.'],500);}
