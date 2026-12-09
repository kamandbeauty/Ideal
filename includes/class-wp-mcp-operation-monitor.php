<?php
if (!defined('ABSPATH')) exit;
/** Bounded operational inventory and acknowledgement, never a retry engine. */
final class WP_MCP_Operation_Monitor {
    private static function sources(){
        return array(
            'operation'=>array('wp_mcp_operation_',32,'wp-mcp-operation-review','proposal_id'),
            'commerce'=>array('wp_mcp_commerce_',32,'wp-mcp-commerce','proposal_id'),
            'batch'=>array('wp_mcp_job_',32,'',''),
            'receipt'=>array('wp_mcp_receipt_',64,'',''),
            'approval'=>array('wp_mcp_approval_',32,'wp-mcp-approvals','approval_id')
        );
    }
    private static function source($type){
        $all=self::sources();if(!is_string($type)||!isset($all[$type]))throw new Exception('Unknown monitor category.');
        return $all[$type];
    }
    private static function cap(){if(!current_user_can('manage_options'))throw new Exception('Administrator permission required.');}
    private static function id_ok($id,$length){return is_string($id)&&strlen($id)===$length&&preg_match('/^[a-f0-9]+$/D',$id);}
    private static function row($type,$id,$record){
        if(!is_array($record)||!is_int($record['uid']??null)||$record['uid']<1||!is_string($record['state']??null))return null;
        $state=$record['state'];
        $kind=$record['kind']??$record['tool']??$record['type']??'unknown';
        if(!is_string($kind)||!preg_match('/^[a-zA-Z0-9_]{1,128}$/D',$kind))$kind='unknown';
        if(!preg_match('/^[a-z_]{1,32}$/D',$state))$state='unknown';
        $created=(int)($record['created']??max(0,(int)($record['expires']??0)-1800));
        if($state==='pending'&&isset($record['expires'])&&(int)$record['expires']<time())$state='expired';
        $owner=$record['uid']===get_current_user_id();
        $s=self::source($type);
        $url=$owner&&$s[2]?add_query_arg(array('page'=>$s[2],$s[3]=>$id),admin_url('options-general.php')):'';
        return array('id'=>$id,'uid'=>$record['uid'],'kind'=>$kind,'state'=>$state,'created'=>$created,'owner'=>$owner,'url'=>$url,
            'reconcile'=>$owner&&$state==='needs_review'&&in_array($type,array('batch','receipt','commerce'),true)&&($type!=='commerce'||current_user_can('manage_woocommerce')),
            'inflight'=>isset($record['inflight']),'preflight_failed'=>($record['failure_stage']??null)==='stock_preflight'||(!empty($record['result']['write_not_started'])&&($record['result']['failure_stage']??null)==='preflight'),'processed'=>$type==='batch'?(int)($record['next']??0):null,'total'=>$type==='batch'&&is_array($record['items']??null)?count($record['items']):null);
    }
    private static function scan($type,$before,$filter){
        self::cap();$s=self::source($type);
        if(!is_int($before)||$before<0||!in_array($filter,array('all','attention','terminal'),true))throw new Exception('Invalid monitor filter.');
        global $wpdb;
        $where=$wpdb->prepare("option_name LIKE %s",$wpdb->esc_like($s[0]).'%');
        if($before)$where.=$wpdb->prepare(" AND option_id<%d",$before);
        // Select only names and sizes first: never fetch a large unbounded batch payload.
        $rows=$wpdb->get_results("SELECT option_id,option_name,OCTET_LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE $where ORDER BY option_id DESC LIMIT 101",ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error!=='')throw new Exception('Operation inventory unavailable.');
        $more=count($rows)>100;if($more)array_pop($rows);
        $next=$more?(int)end($rows)['option_id']:0;$out=array();$skipped=0;
        foreach($rows as $r){
            $id=substr($r['option_name'],strlen($s[0]));
            if(!self::id_ok($id,$s[1]))continue;
            // Bound total decoded payload to roughly 6.4 MiB per scanned page.
            // Oversized records require trusted host inspection.
            if((int)$r['bytes']>65536){$skipped++;continue;}
            $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s AND OCTET_LENGTH(option_value)<=65536",$r['option_name']));
            if($wpdb->last_error!=='')throw new Exception('Operation inventory unavailable.');
            if(!is_string($raw)){$skipped++;continue;}
            $record=@unserialize($raw,array('allowed_classes'=>false));
            $item=self::row($type,$id,$record);unset($record,$raw);
            if(!$item){$skipped++;continue;}
            $attention=in_array($item['state'],array('needs_review','executing','failed','revoked','security_stopped','unknown'),true)||$item['inflight'];
            if($filter==='attention'&&!$attention||$filter==='terminal'&&($attention||in_array($item['state'],array('queued','running','pending'),true)))continue;
            $out[]=$item;
        }
        return array('rows'=>$out,'next'=>$next,'skipped'=>$skipped,'scanned'=>count($rows));
    }
    private static function acknowledge($type,$id,$confirm){
        self::cap();$s=self::source($type);
        if($confirm!==true||!self::id_ok($id,$s[1])||!in_array($type,array('batch','receipt','commerce'),true))throw new Exception('Invalid reconciliation.');
        if($type==='commerce'&&!current_user_can('manage_woocommerce'))throw new Exception('Commerce permission required.');
        $key=$s[0].$id;$lock=$type==='receipt'?null:$key.'_lock';
        if($lock&&!WP_MCP_Lock::acquire($lock))throw new Exception('Operation locked; use host inspection.');
        try{
            $r=WP_MCP_Lock::fresh_option($key);
            if(!is_array($r)||($r['uid']??null)!==get_current_user_id()||($r['state']??null)!=='needs_review')throw new Exception('Only the owner may archive a reviewed uncertain operation.');
            $next=$r;$next['state']='reconciled';$next['reconciled_at']=time();
            if($type==='batch'){
                if(isset($next['inflight']))$next['reconciled_item']=$next['inflight'];
                unset($next['inflight']);
            }
            WP_MCP_Lock::transition($key,$r,$next);
            // Terminal state prevents any cron replay even if event removal fails.
            if($type==='batch')wp_clear_scheduled_hook('wp_mcp_batch_tick',array($id));
            WP_MCP_Admin_Tools::log('monitor_reconcile_'.$type,true);
        }finally{if($lock)WP_MCP_Lock::release($lock);}
    }
    public static function boot(){
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_wp_mcp_monitor_reconcile',array(__CLASS__,'handle'));
    }
    public static function menu(){add_options_page('MCP Operations','MCP وضعیت عملیات','manage_options','wp-mcp-operation-monitor',array(__CLASS__,'page'));}
    private static function query($key,$default=''){return isset($_GET[$key])&&is_string($_GET[$key])?wp_unslash($_GET[$key]):$default;}
    public static function page(){
        if(!current_user_can('manage_options'))return;
        nocache_headers();$type=self::query('category','batch');if(!isset(self::sources()[$type]))$type='batch';
        $filter=self::query('filter','attention');if(!in_array($filter,array('all','attention','terminal'),true))$filter='attention';
        $before=absint(self::query('before','0'));
        echo '<div class="wrap" dir="rtl"><h1>وضعیت و بررسی عملیات MCP</h1><p>فهرست فقط اطلاعات وضعیت را نشان می‌دهد. درخواست در حال اجرا یا قفل باقی‌مانده از توقف ناگهانی را از این صفحه آزاد نکنید. برای بررسی آن با مدیر هاست هماهنگ کنید. بایگانی به معنی موفقیت، بازگردانی یا اجرای مجدد نیست.</p>';
        echo '<form method="get" action="'.esc_url(admin_url('options-general.php')).'"><input type="hidden" name="page" value="wp-mcp-operation-monitor"><select name="category">';
        foreach(array('batch'=>'صف گروهی','operation'=>'پیشنهاد عملیات','commerce'=>'فروشگاه','receipt'=>'رسید درخواست','approval'=>'تأیید قدیمی') as $k=>$label)echo '<option value="'.esc_attr($k).'" '.selected($type,$k,false).'>'.esc_html($label).'</option>';
        echo '</select><select name="filter">';
        foreach(array('attention'=>'نیازمند توجه','all'=>'همه','terminal'=>'پایان‌یافته') as $k=>$label)echo '<option value="'.esc_attr($k).'" '.selected($filter,$k,false).'>'.esc_html($label).'</option>';
        echo '</select> <button class="button">نمایش</button></form>';
        try{$page=self::scan($type,$before,$filter);}catch(Throwable $e){echo '<p>فهرست در دسترس نیست.</p></div>';return;}
        echo '<p>اسکن محدود این صفحه: '.esc_html($page['scanned']).' رکورد؛ ردشده به دلیل اندازه یا داده نامعتبر: '.esc_html($page['skipped']).'. برای نتایج قدیمی‌تر صفحه بعد را ببینید.</p>';
        echo '<table class="widefat striped"><thead><tr><th>شناسه</th><th>مالک</th><th>عملیات</th><th>وضعیت</th><th>پیشرفت</th><th>بررسی</th></tr></thead><tbody>';
        foreach($page['rows'] as $r){
            echo '<tr><td dir="ltr" style="overflow-wrap:anywhere;max-width:180px">'.esc_html($r['id']).'</td><td>'.esc_html($r['uid']).'</td><td dir="ltr">'.esc_html($r['kind']).'</td><td>'.esc_html($r['state']).($r['inflight']?' — اثر نامطمئن':($r['preflight_failed']?' — تغییر آغاز نشد':'')).'</td><td>'.esc_html($r['total']===null?'—':$r['processed'].'/'.$r['total']).'</td><td>';
            if($r['url'])echo '<p><a href="'.esc_url($r['url']).'">جزئیات پیشنهاد من</a></p>';
            if($r['reconcile']){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="wp_mcp_monitor_reconcile"><input type="hidden" name="category" value="'.esc_attr($type).'"><input type="hidden" name="id" value="'.esc_attr($r['id']).'">';
                wp_nonce_field('wp_mcp_monitor_'.$type.'_'.$r['id']);WP_MCP_Step_Up::field();
                echo '<label><input type="checkbox" name="checked" value="yes" required> نتیجه واقعی را بررسی کردم؛ هیچ اثر جدیدی نمی‌خواهم.</label><p><button class="button">بایگانی پس از بررسی</button></p></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if(!$page['rows'])echo '<p>در این صفحه مورد مطابق فیلتر نیست.</p>';
        if($page['next'])echo '<p><a class="button" href="'.esc_url(add_query_arg(array('page'=>'wp-mcp-operation-monitor','category'=>$type,'filter'=>$filter,'before'=>$page['next']),admin_url('options-general.php'))).'">صفحه قدیمی‌تر</a></p>';
        echo '<p>بایگانی مالی، قفل بازپرداخت را حذف نمی‌کند. برای قفل باقی‌مانده باید نتیجه تراکنش در درگاه و سفارش بررسی و از مسیر امن میزبان استفاده شود.</p></div>';
    }
    public static function handle(){
        if(!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Permission denied.','',array('response'=>403));
        $type=$_POST['category']??null;$id=$_POST['id']??null;
        try{$s=self::source($type);if(!self::id_ok($id,$s[1]))throw new Exception('Invalid ID.');}catch(Throwable $e){wp_die('Invalid request.','',array('response'=>400));}
        check_admin_referer('wp_mcp_monitor_'.$type.'_'.$id);WP_MCP_Step_Up::require_code();
        try{self::acknowledge($type,$id,($_POST['checked']??'')==='yes');}
        catch(Throwable $e){wp_die('Could not archive. Inspect state and contact host owner if locked.','',array('response'=>409));}
        wp_safe_redirect(add_query_arg(array('page'=>'wp-mcp-operation-monitor','category'=>$type),admin_url('options-general.php')));exit;
    }
}
