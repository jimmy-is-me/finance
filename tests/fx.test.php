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
