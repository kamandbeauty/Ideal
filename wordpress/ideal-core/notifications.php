<?php
defined('ABSPATH') || exit;

/** A read receipt is private to the authenticated actor. */
function ideal_notice_actor($actor) {
    return is_int($actor)||ctype_digit((string)$actor)?'wp:'.$actor:(string)$actor;
}

function ideal_notice_debt($history,$invoice) {
    $paid=0;
    foreach ($history as $e) if (($e['type']??'')==='payment'&&($e['target']??'')===$invoice['id']) $paid+=$e['amount'];
    return max(0,$invoice['amount']-$paid);
}

function ideal_notice_view($building,$history,$actor,$manager) {
    $roles=$manager?[]:ideal_active_roles($building,$actor);
    $read=[];$items=[];$sources=array_column($history,null,'id');
    $identity=ideal_notice_actor($actor);
    foreach ($history as $e) {
        if (($e['type']??'')==='notice_read'&&$e['reader']===$identity) $read[$e['target']]=true;
    }
    foreach ($history as $e) {
        $type=$e['type']??'';$title=null;$target='';$page='home';
        $owns=static function($source)use($roles){return in_array($source['role']??'', $roles[$source['unit']??'']??[],true);};
        if (!$manager&&$type==='invoice'&&$owns($e)) {$title='صورتحساب جدید: '.$e['title'];$page='list';}
        if (!$manager&&$type==='payment'&&isset($sources[$e['target']])&&$owns($sources[$e['target']])) {$title='دریافت ثبت شد';$page='list';}
        if (in_array($type,['announcement','rule'],true)) {$title=$e['title'];$page='community';}
        if ($manager&&in_array($type,['repair','rental_request','space_book'],true)) {
            $title=['repair'=>'درخواست تعمیر جدید','rental_request'=>'درخواست اجاره جدید','space_book'=>'درخواست رزرو جدید'][$type];
            $page=['repair'=>'repairs','rental_request'=>'rentals','space_book'=>'spaces'][$type];
        }
        if (!$manager&&in_array($type,['done','rental_approve','rental_reject','space_approve','space_reject','space_cancel'],true)) {
            $s=$sources[$e['target']??'']??[];
            if (($s['actor']??null)===$actor&&($type==='done'?!empty($roles[$s['unit']??'']):$owns($s))) {
                $title=['done'=>'تعمیر انجام شد','rental_approve'=>'اجاره تأیید شد','rental_reject'=>'اجاره رد شد','space_approve'=>'رزرو تأیید شد','space_reject'=>'رزرو رد شد','space_cancel'=>'رزرو لغو شد'][$type];
                $page=$type==='done'?'repairs':(str_starts_with($type,'rental_')?'rentals':'spaces');
            }
        }
        if ($type==='message_send') {
            if ($manager&&$e['side']==='member'||!$manager&&$e['side']==='manager'&&$e['member']===$actor&&$owns($e)) {
                $title='پیام خصوصی جدید';$page='message_thread';$target=$e['thread'];
            }
        }
        if (!$manager&&$type==='debt_reminder'&&$owns($e)) {$title='یادآوری بدهی شارژ؛ مانده در زمان ارسال: '.number_format($e['amount']).' تومان';$page='list';}
        if ($title!==null) $items[]=['id'=>$e['id'],'title'=>$title,'at'=>$e['at'],'page'=>$page,'target'=>$target,'read'=>isset($read[$e['id']])];
    }
    return array_reverse($items);
}

function ideal_notice_entry($p,$building,$history,$actor,$manager) {
    $type=$p['type']??'';$target=$p['target']??'';
    $base=['id'=>$p['id'],'type'=>$type,'number'=>count($history)+1,'at'=>gmdate('c'),'actor'=>$actor,'target'=>$target];
    if ($type==='notice_read') {
        foreach (ideal_notice_view($building,$history,$actor,$manager) as $notice) {
            if ($notice['id']===$target&&!$notice['read']) return $base+['reader'=>ideal_notice_actor($actor)];
        }
        return ideal_fail('اعلان خوانده‌نشده در دسترس نیست.',403);
    }
    if ($type==='notice_preference') {
        if ($manager||!ideal_active_roles($building,$actor)||!is_bool($p['sms']??null)) return ideal_fail('تنظیم نامعتبر است.',403);
        return $base+['sms'=>$p['sms']];
    }
    if ($type!=='debt_reminder'||!$manager) return ideal_fail('دسترسی ندارید.',403);
    $invoice=null;
    foreach ($history as $e) if (($e['id']??'')===$target&&($e['type']??'')==='invoice') $invoice=$e;
    if (!$invoice) return ideal_fail('صورتحساب پیدا نشد.',404);
    $amount=ideal_notice_debt($history,$invoice);
    if (!$amount) return ideal_fail('صورتحساب تسویه شده است.',409);
    $day=(new DateTimeImmutable('now',new DateTimeZone('Asia/Tehran')))->format('Y-m-d');
    foreach ($history as $e) if (($e['type']??'')==='debt_reminder'&&$e['target']===$target&&$e['day']===$day) return ideal_fail('امروز برای این صورتحساب یادآوری ثبت شده است.',409);
    $entry=$base+['unit'=>$invoice['unit'],'role'=>$invoice['role'],'amount'=>$amount,'day'=>$day];
    if (($p['sms']??false)===true) {
        $recipients=[];
        foreach ($building['members']??[] as $member=>$units) {
            if (!str_starts_with($member,'app:')||!ideal_notice_sms_consent($history,$member)) continue;
            if (in_array($invoice['role'],ideal_active_roles($building,$member)[$invoice['unit']]??[],true)) $recipients[]=substr($member,4);
        }
        $entry['sms_outbox']=['status'=>'awaiting_provider','recipients'=>array_values(array_unique($recipients))];
    }
    return $entry;
}

function ideal_notice_sms_consent($history,$actor) {
    $enabled=false;
    foreach ($history as $e) if (($e['type']??'')==='notice_preference'&&$e['actor']===$actor) $enabled=$e['sms'];
    return $enabled;
}

/** Outbox is an operator-only preparation record, not a delivery receipt or a debit. */
function ideal_notice_outbox($history) {
    $items=[];
    foreach ($history as $e) if (($e['type']??'')==='debt_reminder'&&isset($e['sms_outbox'])) {
        $items[]=['id'=>$e['id'],'invoice'=>$e['target'],'at'=>$e['at'],'count'=>count($e['sms_outbox']['recipients']),'status'=>$e['sms_outbox']['status']];
    }
    return array_reverse($items);
}
