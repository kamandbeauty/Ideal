<?php
defined('ABSPATH') || exit;

function ideal_finance_categories() {
    return ['utilities','maintenance','cleaning','staff','insurance','supplies','other'];
}

function ideal_finance_entry($p,$history,$actor) {
    $type=$p['type']??'';
    $base=['id'=>$p['id'],'type'=>$type,'number'=>count($history)+1,'actor'=>$actor,'at'=>gmdate('c')];
    $category=$p['category']??'other';
    if (!in_array($category,ideal_finance_categories(),true)) return ideal_fail('دسته مالی نامعتبر است.');
    if ($type==='budget_save') {
        $period=$p['period']??'';$amount=$p['amount']??null;
        if (!is_string($period)||!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D',$period)||!ideal_check_date($period.'-01')||!is_int($amount)||$amount<0||$amount>1000000000000) return ideal_fail('ماه یا مبلغ بودجه نامعتبر است.');
        return $base+['period'=>$period,'category'=>$category,'amount'=>$amount];
    }
    if (!in_array($type,['purchase_doc','sale_doc'],true)) return ideal_fail('نوع سند نامعتبر است.');
    $title=sanitize_text_field($p['title']??'');$party=sanitize_text_field($p['party']??'');$reference=sanitize_text_field($p['reference']??'');$on=$p['on']??'';
    $fund=$p['fund']??null;$funds=ideal_fund_state($history);
    if (is_wp_error($funds)) return $funds;
    if ($title===''||$party===''||$reference===''||!ideal_check_date($on)||!is_string($fund)||!isset($funds[$fund])) return ideal_fail('عنوان، طرف حساب، شماره سند، تاریخ و صندوق معتبر لازم است.');
    foreach ($history as $e) if (($e['type']??'')===$type&&($e['reference']??'')===$reference) return ideal_fail('شماره سند تکراری است.',409);
    $lines=$p['lines']??null;
    if (!is_array($lines)||!$lines||count($lines)>100) return ideal_fail('حداقل یک و حداکثر ۱۰۰ قلم لازم است.');
    $items=[];$total=0;
    foreach ($lines as $line) {
        if (!is_array($line)) return ideal_fail('قلم نامعتبر است.');
        $name=sanitize_text_field($line['title']??'');$qty=$line['qty']??null;$price=$line['price']??null;
        if ($name===''||!is_int($qty)||$qty<1||$qty>1000000||!is_int($price)||$price<1||$price>1000000000000) return ideal_fail('عنوان، تعداد یا قیمت قلم نامعتبر است.');
        $subtotal=$qty*$price;
        if (!is_int($subtotal)||$subtotal>1000000000000-$total) return ideal_fail('جمع سند خارج از محدوده است.');
        $total+=$subtotal;$items[]=['title'=>$name,'qty'=>$qty,'price'=>$price,'amount'=>$subtotal];
    }
    return $base+['title'=>$title,'party'=>$party,'reference'=>$reference,'on'=>$on,'fund'=>$fund,'category'=>$category,'amount'=>$total,'lines'=>$items];
}

/** Latest budget revision per month/category, actual cash flows only. */
function ideal_finance_report($history,$period) {
    $budget=[];$expenses=[];$income=0;
    foreach ($history as $e) {
        $type=$e['type']??'';
        if ($type==='budget_save') {
            if (str_starts_with($e['period'],$period)) $budget[$e['period']][$e['category']]=$e['amount'];
            continue;
        }
        $date=$e['on']??substr($e['at']??'',0,10);
        if (!str_starts_with($date,$period)) continue;
        if (in_array($type,['expense','purchase_doc'],true)) {
            $category=$e['category']??'other';
            $expenses[$category]=($expenses[$category]??0)+$e['amount'];
        }
        if (in_array($type,['payment','sale_doc','advance_deposit'],true)) $income+=$e['amount'];
        if ($type==='financial_reverse'&&isset($e['cash_delta'])) {
            if ($e['cash_delta']<0) $income+=$e['cash_delta'];
            else {$category=$e['category']??'other';$expenses[$category]=($expenses[$category]??0)-$e['cash_delta'];}
        }
    }
    $rows=[];
    foreach (ideal_finance_categories() as $c) {
        $planned=0;foreach ($budget as $month) $planned+=$month[$c]??0;
        $actual=$expenses[$c]??0;
        $rows[]=['category'=>$c,'budget'=>$planned,'actual'=>$actual,'remaining'=>$planned-$actual];
    }
    $out=array_sum(array_column($rows,'actual'));
    return ['rows'=>$rows,'income'=>$income,'expense'=>$out,'net'=>$income-$out];
}
