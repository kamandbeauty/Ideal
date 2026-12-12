<?php
defined('ABSPATH') || exit;

function ideal_community_entry($request,$actor) {
    $raw=$request['body']??null;
    $title=sanitize_text_field($request['title']??'');
    if (!is_string($raw) || strlen($raw)>12000 || $title==='') return ideal_fail('عنوان و متن معتبر وارد کنید.');
    $body=sanitize_textarea_field($raw);
    if ($body==='') return ideal_fail('متن را وارد کنید.');
    return [
        'id'=>$request['id'],'type'=>$request['type'],'title'=>$title,'body'=>$body,
        'at'=>gmdate('c'),'actor'=>$actor
    ];
}

add_action('admin_menu',static function(){
    add_submenu_page('ideal-core','کاربران ساختمان‌ها','کاربران و نقش‌ها','manage_options','ideal-directory','ideal_directory_page');
},20);

function ideal_directory_page() {
    global $wpdb;
    if (!current_user_can('manage_options')) return;
    [$buildings]=ideal_tables();
    $rows=$wpdb->get_results("SELECT id,snapshot FROM $buildings ORDER BY id");
    ?>
    <div class="wrap" dir="rtl"><h1>کاربران و نقش‌های ساختمان</h1>
    <p>دعوت در انتظار پس از پذیرش به دسترسی فعال تبدیل می‌شود.</p>
    <?php foreach ($rows as $row) {
        $building=json_decode($row->snapshot,true);
        if (!is_array($building)) continue;
        $numbers=array_column($building['units']??[],'number','id');
        echo '<h2>'.esc_html(($building['name']??'').' · '.substr($row->id,0,8)).'</h2>';
        $manager=ideal_phone($building['app_manager']??null);
        echo '<p>'.esc_html($manager?'مدیر · '.$manager:'مدیر اپ تعیین نشده').'</p>';
        echo '<table class="widefat striped"><thead><tr><th>موبایل</th><th>واحد</th><th>نقش</th><th>وضعیت</th></tr></thead><tbody>';
        foreach ($building['members']??[] as $member=>$units) {
            if (!str_starts_with($member,'app:')) continue;
            $phone=ideal_phone(substr($member,4));
            if (!$phone) continue;
            foreach ($units as $unit=>$roles) {
                foreach ($roles as $role) {
                    if (!in_array($role,['owner','resident'],true)) continue;
                    $pending=$building['invites'][$member][$unit][$role]??null;
                    $status=$pending?(($pending['expires']??0)>time()?'در انتظار پذیرش':'دعوت منقضی شده'):'فعال';
                    echo '<tr>';
                    foreach ([$phone,$numbers[$unit]??'—',$role==='owner'?'مالک':'ساکن / مستأجر',$status] as $value) {
                        echo '<td>'.esc_html((string)$value).'</td>';
                    }
                    echo '</tr>';
                }
            }
        }
        echo '</tbody></table>';
    } ?>
    </div>
    <?php
}

function ideal_bulk_units($building,$floor,$rows) {
    if (!is_string($floor) || !in_array($floor,array_column($building['floors']??[],'id'),true)
        || !is_array($rows) || !$rows || count($rows)>100) return ideal_fail('طبقه و حداکثر ۱۰۰ واحد وارد کنید.');
    $units=$building['units'];
    $numbers=[];
    foreach ($units as $unit) if (($unit['floor']??'')===$floor) $numbers[ltrim((string)$unit['number'],'0')]=true;
    foreach ($rows as $row) {
        $number=$row['number']??null;
        $area=$row['area']??null;
        if (!is_string($number) || !preg_match('/^[0-9]{1,12}$/D',$number) || !is_int($area) || $area<1 || $area>1000000) {
            return ideal_fail('شماره واحد و متراژ مثبت لازم است.');
        }
        $number=ltrim($number,'0');
        if ($number==='' || isset($numbers[$number])) return ideal_fail('شماره واحد در طبقه تکراری یا نامعتبر است.',409);
        $numbers[$number]=true;
        $units[]=['id'=>wp_generate_uuid4(),'number'=>$number,'area'=>$area,'floor'=>$floor,'people'=>[]];
    }
    return $units;
}
