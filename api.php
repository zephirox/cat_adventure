<?php
// Salvataggio dell'editor di Cat Adventure sul sito. La password si imposta in config.php: $PASS = 'la-tua-password';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$dir=__DIR__;$PASS='';if(is_file($dir.'/config.php'))include $dir.'/config.php';
$a=isset($_GET['a'])?$_GET['a']:'';
function heal($dir){$f=$dir.'/gfxdata.json';if(!is_file($f))return 0;$j=json_decode(file_get_contents($f));if(!is_object($j)||!isset($j->assets)||!is_object($j->assets))return 0;if(!is_dir($dir.'/assets'))@mkdir($dir.'/assets',0755,true);$n=0;
  /* i file elencati in gfxdata.json che sono finiti nella cartella principale tornano in assets */
  foreach($j->assets as $id=>$name){$name=basename($name);if(!preg_match('/^[0-9a-f]{32}\.(png|jpg|webp|gif|json)$/',$name))continue;if(!is_file($dir.'/assets/'.$name)&&is_file($dir.'/'.$name)&&@rename($dir.'/'.$name,$dir.'/assets/'.$name))$n++;}return $n;}
if($a==='ping'){echo json_encode(['ok'=>true,'enabled'=>$PASS!=='','moved'=>heal($dir)]);exit;}
function fail($c,$m){http_response_code($c);echo json_encode(['ok'=>false,'error'=>$m]);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')fail(405,'metodo');
if($PASS===''||!isset($_SERVER['HTTP_X_PASS'])||!hash_equals($PASS,$_SERVER['HTTP_X_PASS']))fail(401,'password');
$file=$dir.'/gfxdata.json';$bk=$dir.'/backup';
if(!is_dir($dir.'/assets'))@mkdir($dir.'/assets',0755,true);
if(!is_dir($bk)){@mkdir($bk,0755,true);@file_put_contents($bk.'/.htaccess',"Require all denied\nDeny from all\n");}
function logw($m){global $bk;$f=$bk.'/log.txt';if(is_file($f)&&filesize($f)>200000)@rename($f,$f.'.old');@file_put_contents($f,date('Y-m-d H:i:s').' '.$m."\n",FILE_APPEND);}
$lock=fopen($dir.'/.lock','c');flock($lock,LOCK_EX);
$moved0=heal($dir);
/* se il file esiste ma non si legge bene, NON si sovrascrive mai: prima si prova l'ultima copia di sicurezza */
$j=null;
if(is_file($file)&&filesize($file)>2){
  $j=json_decode(file_get_contents($file));
  if(!is_object($j)||!isset($j->docs)){
    logw('ERRORE: gfxdata.json illeggibile ('.json_last_error_msg().'), provo la copia di sicurezza');
    $copies=glob($bk.'/gfxdata-*.json');rsort($copies);$j=null;
    foreach($copies as $c){$t=json_decode(file_get_contents($c));if(is_object($t)&&isset($t->docs)){$j=$t;logw('ripristinato da '.basename($c));break;}}
    if($j===null)fail(500,'gfxdata.json illeggibile e nessuna copia valida: non scrivo nulla per non perdere i dati');
  }
}
if(!is_object($j))$j=new stdClass();
if(!isset($j->docs)||!is_object($j->docs))$j->docs=new stdClass();
if(!isset($j->assets)||!is_object($j->assets))$j->assets=new stdClass();
$before=count(get_object_vars($j->docs));
function save($file,$j){global $bk,$before;
  $s=json_encode($j,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PARTIAL_OUTPUT_ON_ERROR);
  if($s===false||strlen($s)<10)fail(500,'codifica non riuscita: non scrivo nulla');
  /* copia di sicurezza (una al minuto al massimo, ne tengo 60) prima di cambiare il file */
  if(is_file($file)&&filesize($file)>2){$last=glob($bk.'/gfxdata-*.json');rsort($last);
    if(!$last||filemtime($last[0])<time()-60){copy($file,$bk.'/gfxdata-'.date('Ymd-His').'.json');$last=glob($bk.'/gfxdata-*.json');rsort($last);foreach(array_slice($last,60) as $o)@unlink($o);}}
  $t=$file.'.tmp';if(file_put_contents($t,$s,LOCK_EX)===false)fail(500,'scrittura non riuscita');
  if(!is_object(json_decode(file_get_contents($t))))fail(500,'verifica non riuscita: non scrivo nulla');
  rename($t,$file);}
$body=file_get_contents('php://input');
if($a==='upload'){
  $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif','application/json'=>'json'];
  $t=isset($_SERVER['HTTP_X_TYPE'])?$_SERVER['HTTP_X_TYPE']:'';
  if(!isset($types[$t]))fail(415,'tipo');
  if(strlen($body)<1||strlen($body)>40*1024*1024)fail(413,'dimensione');
  $id=bin2hex(random_bytes(16));$name=$id.'.'.$types[$t];
  if(file_put_contents($dir.'/assets/'.$name,$body)===false)fail(500,'scrittura non riuscita');
  clearstatcache();if(!is_file($dir.'/assets/'.$name)||filesize($dir.'/assets/'.$name)!==strlen($body)){@unlink($dir.'/assets/'.$name);fail(500,'il file non e\' stato salvato per intero: riprova');}
  $j->assets->{$id}=$name;save($file,$j);logw('upload '.$name.' ('.strlen($body).' byte)');echo json_encode(['ok'=>true,'id'=>$id,'file'=>$name]);exit;
}
if($a==='check'){$moved=$moved0;$missing=[];foreach($j->assets as $id=>$n){if(!is_file($dir.'/assets/'.basename($n)))$missing[]=(string)$id;}
  $refs=[];foreach($j->docs as $k=>$d){if(!is_object($d))continue;foreach(['img','src'] as $f)if(isset($d->$f)&&is_string($d->$f)&&$d->$f!=='')$refs[$d->$f][]=$k;}
  $bad=[];foreach($refs as $id=>$ks){if(!isset($j->assets->{(string)$id})||in_array((string)$id,$missing,true))$bad=array_merge($bad,$ks);}
  $orph=0;foreach(glob($dir.'/assets/*')?:[] as $q){$id=preg_replace('/\..*$/','',basename($q));if(!isset($j->assets->$id))$orph++;}
  logw('controllo: '.count(get_object_vars($j->assets)).' file, mancanti '.count($missing).', spostati '.$moved);
  echo json_encode(['ok'=>true,'assets'=>count(get_object_vars($j->assets)),'docs'=>$before,'moved'=>$moved,'missing'=>count($missing),'broken'=>array_values(array_unique($bad)),'orphans'=>$orph]);exit;}
$in=json_decode($body);
if(!is_object($in))fail(400,'dati');
if($a==='set'||$a==='delete'){
  $k=isset($in->key)?$in->key:'';if(!preg_match('/^[A-Za-z0-9._-]{1,120}$/',$k))fail(400,'chiave');
  if($a==='set'){if(!isset($in->doc)||!is_object($in->doc))fail(400,'doc');$j->docs->{$k}=$in->doc;}else{unset($j->docs->{$k});}
  save($file,$j);logw($a.' '.$k.' (documenti: '.$before.' -> '.count(get_object_vars($j->docs)).')');echo json_encode(['ok'=>true]);exit;
}
if($a==='delasset'){
  $id=isset($in->id)?$in->id:'';if(!preg_match('/^[0-9a-f]{32}$/',$id))fail(400,'id');
  if(isset($j->assets->{$id})){@unlink($dir.'/assets/'.basename($j->assets->{$id}));unset($j->assets->{$id});save($file,$j);logw('delasset '.$id);}
  echo json_encode(['ok'=>true]);exit;
}
fail(400,'azione');
