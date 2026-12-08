<?php
define('ABSPATH', __DIR__);
class WP_Error { public function __construct(...$args) {} }
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_text_field($v){return trim((string)$v);}
require dirname(__DIR__).'/includes/class-wff-api.php';
$m=new ReflectionMethod('WFF_API','yen_conversion');
$m->setAccessible(true);
function check($v,$msg){if(!$v)throw new Exception($msg);}
$x=$m->invoke(null,'5000','0.215','');
check($x['amount']==='1075.00' && $x['currency']==='JPY','JPY conversion');
check($m->invoke(null,'100','0.215','')['amount']==='22.00','Half up TWD');
foreach([['0','0.215'],['10.5','0.2'],['100','0'],['100','-1'],['100','abc'],['100','0.123456789']] as $v)
 check(is_wp_error($m->invoke(null,$v[0],$v[1],'')),'Invalid input must fail');
echo "JPY conversion / validation: OK\n";

$bot=new ReflectionMethod('WFF_API','bot_cash_sell');$bot->setAccessible(true);
$head=array_fill(0,21,'');$head[0]='幣別';$head[2]='現金';$head[12]='現金';
$row=array_fill(0,21,'');$row[0]='JPY';$row[2]='0.196';$row[12]='0.2088';$row[13]='0.2078';
$csv=implode(',',$head)."\n".implode(',',$row);
check($bot->invoke(null,$csv)==='0.20880000','BOT cash sell, not buy or spot');
$row[12]='-';check($bot->invoke(null,implode(',',$head)."\n".implode(',',$row))===false,'Invalid cash sell rejected');
