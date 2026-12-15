<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__.'/');
function add_action(...$a){} function absint($v){return abs((int)$v);} function get_post_type($id){return 'attachment';} function wp_attachment_is_image($id){return $id!==99;} function get_post_field($f,$id){return $id===8?20:10;} function wp_get_attachment_image_url($id,$size){return 'https://example.test/'.$id.'.png';}
require dirname(__DIR__).'/includes/design.php';
$n=0;function expect($ok){global $n;$n++;if(!$ok){fwrite(STDERR,"Failed design test $n\n");exit(1);}}
expect(srm_design_values(null)===array('theme'=>'classic','accent'=>'#176849','logo'=>0));
foreach(array('classic'=>'#176849','grid'=>'#6941c6','cafe'=>'#86542d','dark'=>'#e6b95d') as $theme=>$color){$v=srm_design_values(array('theme'=>$theme));expect($v['theme']===$theme);expect($v['accent']===$color);}
foreach(array('','invalid','<script>','classic evil',array()) as $theme){expect(srm_design_values(array('theme'=>$theme))['theme']==='classic');}
foreach(array('red','#abc','#123456; color:red','#12z456','#12345678',array(),"#123456\n") as $color){expect(srm_design_values(array('theme'=>'grid','accent'=>$color))['accent']==='#6941c6');}
expect(srm_design_values(array('accent'=>'#ABCDEF'))['accent']==='#abcdef');expect(srm_design_values(array('logo'=>array(4)))['logo']===0);
expect(srm_design_ink('#ffffff')==='#000000');expect(srm_design_ink('#000000')==='#ffffff');expect(srm_design_ink('#ff0000')==='#000000');expect(srm_design_ink('#176849')==='#ffffff');expect(srm_design_ink('bad')==='#ffffff');
expect(srm_design_logo(10,array('logo'=>7))==='https://example.test/7.png');expect(srm_design_logo(10,array('logo'=>8))==='');expect(srm_design_logo(10,array('logo'=>99))==='');expect(srm_design_logo(10,array('logo'=>0))==='');
echo "$n design assertions passed\n";
