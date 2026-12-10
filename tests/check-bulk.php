<?php
define('ABSPATH',__DIR__);
function wp_parse_url($u){return parse_url($u);}
require __DIR__.'/../wordpress/serial-lite/includes/admin-tools.php';
$cases=[
 ['https://old.example.com/a.mp4?token=abc#t','https://new.example.com/a.mp4?token=abc#t'],
 ['https://OLD.EXAMPLE.COM:443/a.m3u8','https://new.example.com:443/a.m3u8'],
 ['https://old.example.com.evil.example/a.mp4','https://old.example.com.evil.example/a.mp4'],
 ['https://another.example.com/old.example.com','https://another.example.com/old.example.com'],
 ['https://user@old.example.com/a.mp4','https://user@old.example.com/a.mp4'],
 ['http://old.example.com/a.mp4','http://old.example.com/a.mp4'],
];
foreach($cases as [$url,$expected])if(Serial_Lite_Admin_Tools::host_replace($url,'old.example.com','new.example.com')!==$expected){fwrite(STDERR,"Host replacement assertion failed\n");exit(1);}
foreach(['old.example.com','sub.new-example.com'] as $host)if(!Serial_Lite_Admin_Tools::valid_host($host))exit(1);
foreach(['localhost','127.0.0.1','https://example.com','example.com/path','-bad.example.com'] as $host)if(Serial_Lite_Admin_Tools::valid_host($host))exit(1);
echo "13 bulk host tests passed\n";
