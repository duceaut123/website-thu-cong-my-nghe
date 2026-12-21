<?php
/** Serve image blobs independently from JSON so browsers can lazy-load and cache them. */
declare(strict_types=1);
require_once __DIR__.'/config/db.php';
$id=trim((string)($_GET['id']??''));
if ($id==='' || strlen($id)>191) {http_response_code(400);exit;}
try {
 $stmt=tc_db()->prepare('SELECT img FROM products WHERE firebase_id=? LIMIT 1');
 $stmt->execute([$id]);$src=(string)($stmt->fetchColumn()?:'');
 if (!preg_match('~^data:image/(jpeg|png|webp|gif);base64,(.*)$~s',$src,$m)) {http_response_code(404);exit;}
 $bytes=base64_decode($m[2],true);
 if ($bytes===false) {http_response_code(404);exit;}
 header('Content-Type: image/'.($m[1]==='jpeg'?'jpeg':$m[1]));
 header('Cache-Control: public, max-age=3600');
 header('X-Content-Type-Options: nosniff');
 echo $bytes;
} catch(Throwable $e) {error_log('Image load: '.$e->getMessage());http_response_code(500);}
