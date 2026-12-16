<?php
// Salvataggio dell'editor di Cat Adventure sul sito. La password si imposta in config.php: $PASS = 'la-tua-password';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$dir=__DIR__;$PASS='';if(is_file($dir.'/config.php'))include $dir.'/config.php';
$a=isset($_GET['a'])?$_GET['a']:'';
if($a==='ping'){echo json_encode(['ok'=>true,'enabled'=>$PASS!=='']);exit;}
function fail($c,$m){http_response_code($c);echo json_encode(['ok'=>false,'error'=>$m]);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')fail(405,'metodo');
if($PASS===''||!isset($_SERVER['HTTP_X_PASS'])||!hash_equals($PASS,$_SERVER['HTTP_X_PASS']))fail(401,'password');
$file=$dir.'/gfxdata.json';
if(!is_dir($dir.'/assets'))@mkdir($dir.'/assets',0755,true);
$lock=fopen($dir.'/.lock','c');flock($lock,LOCK_EX);
$j=is_file($file)?json_decode(file_get_contents($file)):null;
if(!is_object($j))$j=new stdClass();
if(!isset($j->docs)||!is_object($j->docs))$j->docs=new stdClass();
if(!isset($j->assets)||!is_object($j->assets))$j->assets=new stdClass();
function save($file,$j){$t=$file.'.tmp';file_put_contents($t,json_encode($j,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));rename($t,$file);}
$body=file_get_contents('php://input');
if($a==='upload'){
  $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif','application/json'=>'json'];
  $t=isset($_SERVER['HTTP_X_TYPE'])?$_SERVER['HTTP_X_TYPE']:'';
  if(!isset($types[$t]))fail(415,'tipo');
  if(strlen($body)<1||strlen($body)>40*1024*1024)fail(413,'dimensione');
  $id=bin2hex(random_bytes(16));$name=$id.'.'.$types[$t];
  file_put_contents($dir.'/assets/'.$name,$body);
  $j->assets->{$id}=$name;save($file,$j);echo json_encode(['ok'=>true,'id'=>$id,'file'=>$name]);exit;
}
$in=json_decode($body);
if(!is_object($in))fail(400,'dati');
if($a==='set'||$a==='delete'){
  $k=isset($in->key)?$in->key:'';if(!preg_match('/^[A-Za-z0-9._-]{1,120}$/',$k))fail(400,'chiave');
  if($a==='set'){if(!isset($in->doc)||!is_object($in->doc))fail(400,'doc');$j->docs->{$k}=$in->doc;}else{unset($j->docs->{$k});}
  save($file,$j);echo json_encode(['ok'=>true]);exit;
}
if($a==='delasset'){
  $id=isset($in->id)?$in->id:'';if(!preg_match('/^[0-9a-f]{32}$/',$id))fail(400,'id');
  if(isset($j->assets->{$id})){@unlink($dir.'/assets/'.basename($j->assets->{$id}));unset($j->assets->{$id});save($file,$j);}
  echo json_encode(['ok'=>true]);exit;
}
fail(400,'azione');
