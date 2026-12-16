<?php
/** Local, browser-generated QR cards. No external API. */
if (!defined('ABSPATH')) { exit; }
function srm_qr_url($rid) { return add_query_arg('srm_qr', (int)$rid, home_url('/')); }
function srm_qr_page() {
    if (!isset($_GET['srm_qr']) || !is_string($_GET['srm_qr'])) { return; }
    $rid=absint($_GET['srm_qr']);
    nocache_headers();
    if (get_post_type($rid)!=='srm_restaurant'||get_post_status($rid)!=='publish'||(!current_user_can('manage_options')&&!srm_owns_restaurant(get_current_user_id(),$rid))) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    status_header(200); header('Content-Type: text/html; charset=UTF-8');
    $root=dirname(__DIR__).'/restaurant-menu.php';
    ?> <!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>کد منوی دیجیتال</title><style>
    *{box-sizing:border-box}body{font:16px system-ui,sans-serif;background:#f5f5f0;color:#222;margin:0;padding:24px}main{max-width:560px;margin:auto}form,.card{background:white;border:1px solid #ddd;border-radius:20px;padding:24px;margin:12px 0}label{display:block}input,button,a.download{font:inherit;padding:10px 14px;border:1px solid #aaa;border-radius:8px}button,a.download{background:#176849;color:white;cursor:pointer;text-decoration:none;display:inline-block}canvas{width:100%;max-width:320px;height:auto;image-rendering:pixelated}.card{text-align:center}.url{overflow-wrap:anywhere;display:block;font-size:12px}[hidden]{display:none!important}@media print{body{padding:0;background:#fff}.controls{display:none!important}.card{width:90mm;margin:0 auto;border:1px solid #444;color:#000;break-inside:avoid}canvas{width:55mm}a{color:#000;text-decoration:none}}
    </style></head><body><main><div class="controls"><p><a href="<?php echo esc_url(add_query_arg('restaurant',$rid,srm_dashboard_url())); ?>">بازگشت به پنل</a></p><h1>ساخت QR منو</h1><form id="srm-qr-form" data-menu-url="<?php echo esc_url(srm_public_url($rid)); ?>"><label>شماره یا نام میز (اختیاری) <input id="srm-qr-table" maxlength="20" autocomplete="off"></label><p><button>ساخت کد</button></p></form><p id="srm-qr-error" role="alert"></p><p id="srm-qr-status" role="status"></p><p><a hidden class="download" id="srm-qr-download" download="restaurant-menu-qr.png">دانلود PNG</a> <button id="srm-qr-print" disabled>چاپ کارت</button> <button id="srm-qr-copy" type="button" disabled>کپی لینک منو</button></p></div><article class="card"><h2><?php echo esc_html(get_the_title($rid)); ?></h2><p id="srm-qr-label">منوی دیجیتال</p><canvas id="srm-qr-canvas" hidden role="img" aria-label="کد QR منو"></canvas><p>برای مشاهده منو و سفارش، اسکن کنید</p><a class="url" id="srm-qr-url" href="<?php echo esc_url(srm_public_url($rid)); ?>"><?php echo esc_html(srm_public_url($rid)); ?></a><noscript>برای ساخت QR جاوااسکریپت مرورگر را فعال کنید.</noscript></article></main><script src="<?php echo esc_url(plugins_url('assets/qr-engine.js',$root)); ?>"></script><script src="<?php echo esc_url(add_query_arg('ver','0.13.2',plugins_url('assets/qr-page.js',$root))); ?>"></script></body></html><?php
    exit;
}
add_action('template_redirect','srm_qr_page',-1);
