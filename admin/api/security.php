<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';
$admin = admin_require_owner();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $rows=$pdo->query("SELECT id,mobile,email,ip_address,user_agent,success,created_at FROM admin_login_attempts ORDER BY id DESC LIMIT 100")->fetchAll();
  $blocks=$pdo->query("SELECT id,ip_address,email,mobile,user_agent_hash,reason,created_at FROM admin_access_blocks ORDER BY id DESC LIMIT 100")->fetchAll();
  json_response(true,['attempts'=>$rows,'blocks'=>$blocks]);
}
$body=get_json_body(); $action=$body['action']??'';
if($action==='block'){
  $ip=trim((string)($body['ip_address']??'')); $email=trim((string)($body['email']??'')); $mobile=trim((string)($body['mobile']??'')); $ua=trim((string)($body['user_agent']??'')); $reason=trim((string)($body['reason']??'مسدود توسط مدیر'));
  if($ip==='' && $email==='' && $mobile==='' && $ua==='') json_response(false,null,'حداقل یک شناسه برای مسدودسازی لازم است.',422);
  $hash=$ua!==''?hash('sha256',$ua):null;
  $pdo->prepare('INSERT INTO admin_access_blocks(ip_address,email,mobile,user_agent_hash,reason,blocked_by_admin_id) VALUES(?,?,?,?,?,?)')->execute([$ip?:null,$email?:null,$mobile?:null,$hash,$reason,$admin['id']]);
  admin_log((int)$admin['id'],'مسدودسازی دسترسی پنل',$ip.' '.$email);
  json_response(true,null,'دسترسی مسدود شد.');
}
if($action==='unblock'){ $id=(int)($body['id']??0); $pdo->prepare('DELETE FROM admin_access_blocks WHERE id=?')->execute([$id]); json_response(true,null,'مسدودی حذف شد.'); }
json_response(false,null,'عملیات نامعتبر است.',422);
