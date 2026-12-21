<?php
declare(strict_types=1);
if(session_status()!==PHP_SESSION_ACTIVE){session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off']);session_start();}
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
function out(array $data,int $status=200):never{http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
$action=(string)($_REQUEST['action']??'');
// 'widget' là hộp chat trên trang khách hàng; 'support' là hộp thư nhân viên.
// Không dùng role đăng nhập để quyết định ai đang gửi tin trong widget.
$widget=(string)($_REQUEST['surface']??'')==='widget';
if($_SERVER['REQUEST_METHOD']!=='POST' && $action!=='poll' && $action!=='list')out(['error'=>'Phương thức không hợp lệ'],405);
if($_SERVER['REQUEST_METHOD']==='POST' && (empty($_SESSION['tc_live_csrf']) || !hash_equals((string)$_SESSION['tc_live_csrf'],(string)($_POST['csrf']??''))))out(['error'=>'Phiên hết hạn, vui lòng tải lại trang'],403);
$_SESSION['tc_live_visitor']??=bin2hex(random_bytes(32));
$visitorToken=(string)$_SESSION['tc_live_visitor'];
$uid=(string)($_SESSION['uid']??'');
$sessionId=(string)($_SESSION['tc_live_conversation']??'');
try{
 require_once __DIR__.'/chatbot_config.php';
 $db=new PDO('mysql:host='.TC_CHAT_DB_HOST.';dbname='.TC_CHAT_DB_NAME.';charset=utf8mb4',TC_CHAT_DB_USER,TC_CHAT_DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $identity=null;
 if($uid!==''){$st=$db->prepare('SELECT firebase_id,uid,name,email,role FROM users WHERE uid=? OR firebase_id=? LIMIT 1');$st->execute([$uid,$uid]);$identity=$st->fetch();}
 $isStaff=$identity&&in_array($identity['role'],['quanly','nhanvien'],true);
 $actorUid=$identity?(string)($identity['uid']?:$identity['firebase_id']):'';
 // Tên hiển thị lấy từ họ tên; nếu chưa khai báo, dùng phần tên của email.
 $rawName=$identity?trim((string)($identity['name']??'')):'';
  if(in_array(mb_strtolower($rawName,'UTF-8'),['chưa cập nhật','chưa cập nhật tên','nhân viên','quản lý','nhanvien','quanly'],true))$rawName='';
 $mailName=$identity?strstr((string)($identity['email']??''),'@',true):false;
 $displayName=$rawName!==''?$rawName:(($mailName!==false&&$mailName!=='')?$mailName:'Chưa cập nhật tên');
 $actorName=$isStaff?'Nhân viên':'Khách hàng';
 $convId=(string)($_REQUEST['id']??$sessionId);
 if(!preg_match('/^[a-f0-9]{32}$/',$convId))$convId='';
 $getConv=function(string $id)use($db):?array{if($id==='')return null;$s=$db->prepare('SELECT * FROM tc_chat_conversations WHERE id=? LIMIT 1');$s->execute([$id]);return $s->fetch()?:null;};
 $conv=$getConv($convId);
 // Tài khoản đăng nhập CHỈ được xem hội thoại của chính tài khoản đó.
 // Khách chưa đăng nhập CHỈ được xem hội thoại vô danh của đúng session.
 // Không dùng visitor_token để vượt qua ranh giới giữa hai tài khoản đăng nhập.
 $allowed=function(?array $c)use($isStaff,$widget,$visitorToken,$actorUid):bool{
    if(!$c)return false;
    if($isStaff && !$widget)return true;
    $owner=(string)($c['customer_uid']??'');
    if($actorUid!=='') return $owner!=='' && hash_equals($owner,$actorUid);
    return $owner==='' && hash_equals((string)$c['visitor_token'],$visitorToken);
 };
 if($action==='list'){
   if(!$isStaff || $widget)out(['error'=>'Chỉ nhân viên và quản lý được xem hộp thư'],403);
   $s=$db->query("SELECT c.id,c.customer_name,c.mode,c.status,c.assigned_uid,c.last_message_at, (SELECT body FROM tc_chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS preview, (SELECT COUNT(*) FROM tc_chat_messages x WHERE x.conversation_id=c.id) AS total FROM tc_chat_conversations c ORDER BY (c.status='open') DESC,c.last_message_at DESC LIMIT 150");
   out(['conversations'=>$s->fetchAll(),'current_uid'=>$actorUid]);
 }
 if($action==='start'){
   if(!$widget)out(['error'=>'Hãy mở hộp chat khách hàng để bắt đầu hội thoại'],403);
   if($conv && $allowed($conv) && $conv['status']==='open'){$_SESSION['tc_live_conversation']=$conv['id'];out(['id'=>$conv['id'],'mode'=>$conv['mode'],'status'=>$conv['status']]);}
   $id=bin2hex(random_bytes(16));$s=$db->prepare("INSERT INTO tc_chat_conversations(id,visitor_token,customer_uid,customer_name) VALUES(?,?,?,?)");$s->execute([$id,$visitorToken,$actorUid?:null,'Khách hàng']);
   $_SESSION['tc_live_conversation']=$id;
   out(['id'=>$id,'mode'=>'ai','status'=>'open']);
 }
 if(!$allowed($conv))out(['error'=>'Không có quyền truy cập hội thoại'],403);
 if($action==='poll'){
   $after=max(0,(int)($_GET['after']??0));
   // Chỉ xuất 3 nhãn cố định. Không gửi tên/email/UID của nhân viên, quản lý hoặc khách hàng.
   $s=$db->prepare('SELECT id,sender,body,created_at FROM tc_chat_messages WHERE conversation_id=? AND id>? ORDER BY id ASC LIMIT 100');
   $s->execute([$conv['id'],$after]);
   $rows=$s->fetchAll();
   foreach($rows as &$row){
     $row['sender_name']=match($row['sender']){'staff'=>'Nhân viên','customer'=>'Khách hàng','ai'=>'Trợ lý AI',default=>'Hệ thống'};
   }
   unset($row);
   out(['id'=>$conv['id'],'mode'=>$conv['mode'],'status'=>$conv['status'],'assigned_uid'=>$conv['assigned_uid'],'viewer_uid'=>$actorUid,'messages'=>$rows]);
 }
 if($action==='send'){
   if($conv['status']!=='open')out(['error'=>'Hội thoại đã đóng. Vui lòng mở lại'],409);
   $body=trim((string)($_POST['message']??''));if($body===''||mb_strlen($body)>1200)out(['error'=>'Tin nhắn phải từ 1 đến 1200 ký tự'],422);
   $last=(int)($_SESSION['tc_live_last_send']??0);if(($widget || !$isStaff) && time()-$last<2)out(['error'=>'Vui lòng gửi chậm lại'],429);
   $_SESSION['tc_live_last_send']=time();
   if($isStaff && !$widget){
      if($conv['mode']!=='human'){
         $db->prepare("UPDATE tc_chat_conversations SET mode='human',assigned_uid=?,updated_at=NOW() WHERE id=? AND status='open'")->execute([$actorUid,$conv['id']]);
      }
      $s=$db->prepare("INSERT INTO tc_chat_messages(conversation_id,sender,sender_uid,sender_name,body) VALUES(?,'staff',?,?,?)");$s->execute([$conv['id'],$actorUid,$actorName,$body]);
   }else{
      $s=$db->prepare("INSERT INTO tc_chat_messages(conversation_id,sender,sender_uid,sender_name,body) VALUES(?,'customer',?,?,?)");$s->execute([$conv['id'],$actorUid?:null,$actorName,$body]);
   }
   $db->prepare('UPDATE tc_chat_conversations SET last_message_at=NOW() WHERE id=?')->execute([$conv['id']]);
   $aiNeeded=($widget || !$isStaff) && $conv['mode']==='ai';
   // Release PHP session lock while Gemini generates a response; polling stays responsive.
   session_write_close();
   if($aiNeeded){
      $s=$db->prepare("SELECT sender,body FROM tc_chat_messages WHERE conversation_id=? AND sender IN ('customer','ai','staff') ORDER BY id DESC LIMIT 12");$s->execute([$conv['id']]);$history=array_reverse($s->fetchAll());
      // Remove the just-sent message to avoid duplicate prompt in Gemini request.
      array_pop($history);
      require_once __DIR__.'/live_chat_ai.php';
      $reply=tc_live_ai($body,$history);
      // Reject AI reply when staff has taken over while Gemini was working.
      $db->beginTransaction();
      $lock=$db->prepare('SELECT mode,status FROM tc_chat_conversations WHERE id=? FOR UPDATE');$lock->execute([$conv['id']]);$state=$lock->fetch();
      if($state && $state['mode']==='ai' && $state['status']==='open'){
         $s=$db->prepare("INSERT INTO tc_chat_messages(conversation_id,sender,sender_name,body) VALUES(?,'ai','Trợ lý AI',?)");$s->execute([$conv['id'],$reply]);
         $db->prepare('UPDATE tc_chat_conversations SET last_message_at=NOW() WHERE id=?')->execute([$conv['id']]);
      }
      $db->commit();
   }
   out(['ok'=>true]);
 }
 if($widget && !in_array($action,['request_human','back_ai'],true))out(['error'=>'Thao tác không có trong hộp chat khách hàng'],403);
 if(!$widget && (!$isStaff || in_array($action,['request_human','back_ai'],true)))out(['error'=>'Thao tác chỉ dành cho hộp thư hỗ trợ'],403);
 if($action==='request_human'){$mode='human';$assign=null;$status='open';}
 elseif($action==='back_ai'){$mode='ai';$assign=null;$status='open';}
 elseif($action==='claim'){$mode='human';$assign=$actorUid;$status='open';}
 elseif($action==='mode_ai'){$mode='ai';$assign=null;$status='open';}
 elseif($action==='mode_human'){$mode='human';$assign=$actorUid;$status='open';}
 elseif($action==='close'){$mode=$conv['mode'];$assign=$conv['assigned_uid'];$status='closed';}
 elseif($action==='reopen'){$mode=$conv['mode'];$assign=$conv['assigned_uid'];$status='open';}
 else out(['error'=>'Thao tác không hợp lệ'],400);
 $db->beginTransaction();
 $s=$db->prepare('UPDATE tc_chat_conversations SET mode=?,assigned_uid=?,status=?,updated_at=NOW() WHERE id=?');$s->execute([$mode,$assign,$status,$conv['id']]);
 $descs=['request_human'=>'Khách yêu cầu nhân viên hỗ trợ.','back_ai'=>'Khách đã chuyển lại cho AI.','claim'=>'Nhân viên đã nhận cuộc hội thoại.','mode_ai'=>'Đã bàn giao cuộc hội thoại cho AI.','mode_human'=>'Đã chuyển sang hỗ trợ trực tiếp.','close'=>'Cuộc hội thoại đã kết thúc.','reopen'=>'Đã mở lại cuộc hội thoại.'];
 $s=$db->prepare("INSERT INTO tc_chat_messages(conversation_id,sender,sender_name,body) VALUES(?,'system','Hệ thống',?)");$s->execute([$conv['id'],$descs[$action]]);
 $db->commit();
 out(['ok'=>true,'mode'=>$mode,'status'=>$status]);
}catch(PDOException $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Live chat MySQL: '.$e->getMessage());out(['error'=>'Không truy cập được dữ liệu hội thoại. Hãy nhập live_chat_setup.sql vào MySQL trước.'],500);}
catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Live chat: '.$e->getMessage());out(['error'=>'Chat đang gặp lỗi. Vui lòng thử lại.'],500);}
