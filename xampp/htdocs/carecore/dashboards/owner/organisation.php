<?php $pageTitle='Organisation';$activeMenu='organisation';
// Shared by Owner (full) and Principal (operational fields only, statutory read-only).
require_once dirname(__DIR__,4).'/carecore/core/bootstrap.php';
if(empty($_SESSION['user_id'])||!in_array((int)$_SESSION['user_role'],[1,2],true)){header('Location: /carecore/login');exit;}
$isOwner=(int)$_SESSION['user_role']===1;
require_once __DIR__.'/../../includes/parent_schema.php';ensureParentSchema($pdo);
require_once __DIR__.'/../../includes/'.($isOwner?'dashboard_header.php':'principal_header.php');
foreach(['pbo_number','vat_number'] as $col){
 $s=$pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='organisation_profile' AND COLUMN_NAME=?");$s->execute([$col]);
 if(!(int)$s->fetchColumn())$pdo->exec("ALTER TABLE organisation_profile ADD COLUMN $col VARCHAR(100) NULL");
}
$profile=$pdo->query("SELECT * FROM organisation_profile LIMIT 1")->fetch();$loc=$pdo->query("SELECT * FROM organisation_locations WHERE is_main=1 LIMIT 1")->fetch();$msg=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 // Server-side enforcement: Principal submissions can never alter statutory identity, even if crafted.
 if(!$isOwner){$_POST['organisation_name']=$profile['organisation_name'];$_POST['trading_name']=$profile['trading_name'];
  $_POST['registration_number']=$profile['registration_number'];$_POST['npo_number']=$profile['npo_number'];
  $_POST['pbo_number']=$profile['pbo_number']??null;$_POST['vat_number']=$profile['vat_number']??null;
  $_POST['mission']=$profile['mission'];$_POST['vision']=$profile['vision'];}
 $name=trim($_POST['organisation_name']??'');
 $before=['profile'=>$profile,'location'=>$loc];
 if($name){$pdo->prepare("UPDATE organisation_profile SET organisation_name=?,trading_name=?,registration_number=?,npo_number=?,pbo_number=?,vat_number=?,description=?,mission=?,vision=? WHERE id=?")->execute([$name,$_POST['trading_name']?:null,$_POST['registration_number']?:null,trim($_POST['npo_number']??'')?:null,trim($_POST['pbo_number']??'')?:null,trim($_POST['vat_number']??'')?:null,$_POST['description']?:null,$_POST['mission']?:null,$_POST['vision']?:null,$profile['id']]);
 $pdo->prepare("UPDATE organisation_locations SET name=?,address=?,suburb=?,city=?,province=?,postal_code=?,phone=? WHERE id=?")->execute([$_POST['location_name']?:'Main Centre',$_POST['address']?:null,$_POST['suburb']?:null,$_POST['city']?:null,$_POST['province']?:null,$_POST['postal_code']?:null,$_POST['phone']?:null,$loc['id']]);
 $pdo->prepare("DELETE FROM organisation_contacts WHERE location_id=? AND contact_type IN('phone','whatsapp','email')")->execute([$loc['id']]);
 $ins=$pdo->prepare("INSERT INTO organisation_contacts(location_id,contact_type,label,value,is_public,sort_order)VALUES(?,?,?,?,1,?)");
 foreach([['phone','Phone',$_POST['phone']??'',1],['whatsapp','WhatsApp',$_POST['whatsapp']??'',2],['email','Email',$_POST['email']??'',3]] as $c)if(trim($c[2]))$ins->execute([$loc['id'],$c[0],$c[1],trim($c[2]),$c[3]]);
 $pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,setting_group,updated_by)VALUES('centre_name',?,'general',?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)")->execute([$name,$_SESSION['user_id']]);
 $pdo->prepare("INSERT INTO website_settings(setting_key,setting_value,updated_by)VALUES('site_title',?,?)ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)")->execute([$name,$_SESSION['user_id']]);
 $changes=[];
 foreach(['organisation_name','trading_name','registration_number','npo_number','pbo_number','vat_number','description','mission','vision'] as $f){
  $new=$_POST[$f]??null;if((string)($before['profile'][$f]??'')!==(string)($new??''))$changes[]=$f.': '.($before['profile'][$f]?:'(blank)').' -> '.($new?:'(blank)');}
 foreach(['address','suburb','city','province','postal_code','phone'] as $f){
  $new=$_POST[$f]??null;if((string)($before['location'][$f]??'')!==(string)($new??''))$changes[]=$f.': '.($before['location'][$f]?:'(blank)').' -> '.($new?:'(blank)');}
 audit($pdo,'organisation_updated','organisation_profile',(int)$profile['id'],$changes?implode('; ',$changes):'No field changes');
 if(!$isOwner&&$changes){
  foreach($pdo->query("SELECT id FROM users WHERE user_role=1 AND is_active=1 AND deleted_at IS NULL") as $o)
   notifyUser($pdo,(int)$o['id'],'Organisation details updated by Principal',displayName($_SESSION['name'],$_SESSION['surname']??null).' changed: '.implode('; ',$changes),'/carecore/owner/organisation');
 }
 $msg='Saved.'.(!$isOwner&&$changes?' Owner has been notified of the changes.':'');
 $profile=$pdo->query("SELECT * FROM organisation_profile LIMIT 1")->fetch();$loc=$pdo->query("SELECT * FROM organisation_locations WHERE is_main=1 LIMIT 1")->fetch();}}
$contacts=[];$s=$pdo->prepare("SELECT contact_type,value FROM organisation_contacts WHERE location_id=?");$s->execute([$loc['id']]);foreach($s as $r)$contacts[$r['contact_type']]=$r['value'];
function fld($label,$name,$val,$type='text',$readonly=false){echo '<div class="col-md-6"><label class="form-label">'.$label.($readonly?' <span class="text-muted small">(Owner only)</span>':'').'</label><input type="'.$type.'" name="'.$name.'" class="form-control" value="'.e($val??'').'"'.($readonly?' readonly disabled':'').'></div>';}
?>
<?php if(!$isOwner):?><div class="alert alert-info">You can update contact details, location and the public description. Centre name, statutory numbers, mission and vision are <strong>Owner only</strong> and shown read-only. Changes are audited and the Owner is notified.</div><?php endif;?>
<?php if($msg):?><div class="alert alert-success"><?=$msg?></div><?php endif;?>
<form method="post"><div class="card p-4 mb-4"><h2 class="h5 fw-bold">Centre details</h2><div class="row g-3">
<?php fld('Centre name *','organisation_name',$profile['organisation_name'],'text',!$isOwner);fld('Trading name','trading_name',$profile['trading_name'],'text',!$isOwner);fld('Registration number','registration_number',$profile['registration_number'],'text',!$isOwner);fld('NPO number','npo_number',$profile['npo_number'],'text',!$isOwner);fld('PBO number','pbo_number',$profile['pbo_number']??null,'text',!$isOwner);fld('VAT number','vat_number',$profile['vat_number']??null,'text',!$isOwner);?>
<div class="col-12"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3"><?=e($profile['description'])?></textarea></div>
<div class="col-md-6"><label class="form-label">Mission<?=$isOwner?'':' <span class="text-muted small">(Owner only)</span>'?></label><textarea name="mission" class="form-control" rows="3" <?=$isOwner?'':'readonly disabled'?>><?=e($profile['mission'])?></textarea></div>
<div class="col-md-6"><label class="form-label">Vision<?=$isOwner?'':' <span class="text-muted small">(Owner only)</span>'?></label><textarea name="vision" class="form-control" rows="3" <?=$isOwner?'':'readonly disabled'?>><?=e($profile['vision'])?></textarea></div></div></div>
<div class="card p-4 mb-4"><h2 class="h5 fw-bold">Main location and public contacts</h2><div class="row g-3">
<?php fld('Location name','location_name',$loc['name']);fld('Street address','address',$loc['address']);fld('Suburb','suburb',$loc['suburb']);fld('City','city',$loc['city']);fld('Province','province',$loc['province']);fld('Postal code','postal_code',$loc['postal_code']);fld('Phone','phone',$contacts['phone']??$loc['phone']);fld('WhatsApp','whatsapp',$contacts['whatsapp']??'');fld('Email','email',$contacts['email']??'','email');?>
</div></div><button class="btn btn-primary px-4 py-2">Save Organisation</button></form>
<?php require_once __DIR__.'/../../includes/'.($isOwner?'dashboard_footer.php':'principal_footer.php');
