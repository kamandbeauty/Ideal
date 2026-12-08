<?php
if (!defined('ABSPATH')) exit;
/** Bounded, read-only inspection of actual public HTML. Not Google validation. */
final class WP_MCP_SEO_Audit {
    const LIMIT=1048576;
    public static function definitions(){
        return array(array('wp_seo_output_audit','Inspect actual published page SEO tags, headings, image ALT and JSON-LD syntax/entities. Use by default after authorized content changes; not a Google indexing or Rich Results test.',array('type'=>'object','properties'=>array('id'=>array('type'=>'integer','minimum'=>1)),'required'=>array('id'),'additionalProperties'=>false),true),
            array('wp_seo_term_output_audit','Inspect actual public category/tag archive SEO and JSON-LD without changing it.',array('type'=>'object','properties'=>array('term_id'=>array('type'=>'integer','minimum'=>1),'taxonomy'=>array('type'=>'string','enum'=>array('category','post_tag','product_cat','product_tag'))),'required'=>array('term_id','taxonomy'),'additionalProperties'=>false),true));
    }
    public static function find($name){foreach(self::definitions() as $d)if($d[0]===$name)return $d;return null;}
    private static function shorten($s){return wp_check_invalid_utf8(substr(trim((string)$s),0,1000),true);}
    private static function types($v){
        $v=is_array($v)?$v:array($v);$out=array();
        foreach($v as $x)if(is_string($x)&&strlen($x)<=160)$out[]=self::shorten($x);
        return array_values(array_unique($out));
    }
    private static function scalar_field($v,$key){
        return isset($v[$key])&&is_scalar($v[$key])?self::shorten($v[$key]):null;
    }
    private static function walk($v,&$entities,&$count,$depth=0){
        if(!is_array($v)||$depth>32||++$count>10000)return;
        if(isset($v['@type'])&&count($entities)<200){
            $types=self::types($v['@type']);$missing=array();
            foreach($types as $t){
                $t=preg_replace('~^https?://schema\.org/~','',$t);
                $keys=array();
                if(in_array($t,array('Article','BlogPosting','NewsArticle'),true))$keys=array('headline','author','image','datePublished');
                if($t==='Product')$keys=array('name','image');
                if($t==='Offer')$keys=array('price','priceCurrency','availability');
                if($t==='BreadcrumbList')$keys=array('itemListElement');
                foreach($keys as $k)if(!isset($v[$k])||$v[$k]===''||$v[$k]===array())$missing[]=$k;
            }
            $entity=array('types'=>$types,'id'=>is_string($v['@id']??null)?self::shorten($v['@id']):null,'missing_review_fields'=>array_values(array_unique($missing)));
            $short_types=array_map(function($t){return preg_replace('~^https?://schema\.org/~','',$t);},$types);
            if(array_intersect($short_types,array('Product','ProductGroup'))){
                $entity['product']=array('sku'=>self::scalar_field($v,'sku'),'name'=>self::scalar_field($v,'name'),'productGroupID'=>self::scalar_field($v,'productGroupID'),'direct_offers'=>array());
                $offers=$v['offers']??array();
                if(is_array($offers)){
                    if(isset($offers['@type'])||isset($offers['price'])||isset($offers['@id']))$offers=array($offers);
                    foreach(array_slice($offers,0,20) as $o)if(is_array($o)){
                        $entity['product']['direct_offers'][]=array('types'=>self::types($o['@type']??array()),'price'=>self::scalar_field($o,'price'),'priceCurrency'=>self::scalar_field($o,'priceCurrency'),'availability'=>self::scalar_field($o,'availability'),'lowPrice'=>self::scalar_field($o,'lowPrice'),'highPrice'=>self::scalar_field($o,'highPrice'));
                    }
                }
            }
            $entities[]=$entity;
        }
        foreach($v as $k=>$child)if(is_array($child))self::walk($child,$entities,$count,$depth+1);
    }
    public static function inspect($html){
        if(!class_exists('DOMDocument'))throw new Exception('PHP DOM required.');
        $doc=new DOMDocument();$previous=libxml_use_internal_errors(true);
        try{$ok=$doc->loadHTML('<?xml encoding="UTF-8">'.($html?:'<html></html>'),LIBXML_NONET);}
        finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        if(!$ok)throw new Exception('HTML parse failed.');
        $titles=array();foreach($doc->getElementsByTagName('title') as $n)if(count($titles)<10)$titles[]=self::shorten($n->textContent);
        $meta=array();$allowed=array('description','robots','googlebot','og:title','og:description','og:image','og:url','og:type','twitter:card','twitter:title','twitter:description','twitter:image');
        foreach($doc->getElementsByTagName('meta') as $n){
            $key=strtolower($n->getAttribute('name')?:$n->getAttribute('property'));
            if(in_array($key,$allowed,true)&&count($meta[$key]??array())<10)$meta[$key][]=self::shorten($n->getAttribute('content'));
        }
        $canonical=array();foreach($doc->getElementsByTagName('link') as $n)if(in_array('canonical',preg_split('/\s+/',strtolower(trim($n->getAttribute('rel')))),true)&&count($canonical)<10)$canonical[]=self::shorten($n->getAttribute('href'));
        $headings=array();foreach(array('h1','h2','h3','h4') as $tag)$headings[$tag]=$doc->getElementsByTagName($tag)->length;
        $images=0;$missing_alt=0;$empty_alt=0;
        foreach($doc->getElementsByTagName('img') as $n){$images++;if(!$n->hasAttribute('alt'))$missing_alt++;elseif(trim($n->getAttribute('alt'))==='')$empty_alt++;}
        $scripts=0;$invalid=array();$entities=array();$visited=0;$bounded=false;
        foreach($doc->getElementsByTagName('script') as $n){
            if(strtolower(trim($n->getAttribute('type')))!=='application/ld+json')continue;
            $scripts++;if($scripts>50){$bounded=true;continue;}
            $raw=trim($n->textContent);$parsed=json_decode($raw,true,64);
            if(json_last_error()!==JSON_ERROR_NONE||!is_array($parsed)){$invalid[]=$scripts;continue;}
            self::walk($parsed,$entities,$visited);
        }
        if($visited>10000||count($entities)>=200)$bounded=true;
        $ids=array();$types=array();foreach($entities as $e){
            foreach($e['types'] as $type)$types[$type]=($types[$type]??0)+1;
            if($e['id']!==null&&$e['id']!=='')$ids[$e['id']]=($ids[$e['id']]??0)+1;
        }
        $issues=array();
        if(count($titles)!==1||trim($titles[0]??'')==='')$issues[]='missing_empty_or_multiple_title';
        if(count($meta['description']??array())!==1||trim($meta['description'][0]??'')==='')$issues[]='missing_empty_or_multiple_description';
        if(count($canonical)!==1||trim($canonical[0]??'')==='')$issues[]='review_missing_or_multiple_canonical';
        if($headings['h1']!==1)$issues[]='review_h1_structure';
        if($missing_alt)$issues[]='images_without_alt_attribute';
        if($invalid)$issues[]='invalid_json_ld';
        if(!$scripts)$issues[]='no_json_ld_detected';
        if($bounded)$issues[]='schema_inspection_limit_reached';
        return array('titles'=>$titles,'meta'=>$meta,'canonical'=>$canonical,'headings'=>$headings,'images'=>array('total'=>$images,'missing_alt_attribute'=>$missing_alt,'empty_alt_review_decorative'=>$empty_alt),'schema'=>array('script_count'=>$scripts,'invalid_script_numbers'=>$invalid,'entity_types'=>$types,'entities'=>$entities,'repeated_ids_for_review'=>array_keys(array_filter($ids,function($n){return $n>1;})),'bounded'=>$bounded),'issues'=>$issues,'scope'=>'HTML syntax and heuristic review only; repeated IDs may be legitimate graph references; missing fields are review hints, not Google eligibility verdicts.');
    }
    public static function dispatch($name,$a){
        if(!current_user_can('read'))throw new Exception('Permission denied.');
        if($name==='wp_seo_term_output_audit'){
            $tax=$a['taxonomy'];$obj=get_taxonomy($tax);$t=get_term((int)$a['term_id'],$tax);
            if(!in_array($tax,array('category','post_tag','product_cat','product_tag'),true)||!$obj||!$obj->public||!$t||is_wp_error($t)||!current_user_can($obj->cap->edit_terms)||!current_user_can('edit_term',$t->term_id))throw new Exception('Editable public category or tag required.');
            $url=get_term_link($t);if(is_wp_error($url))throw new Exception('Term archive URL unavailable.');
            return self::fetch($url,array('term_id'=>(int)$t->term_id,'taxonomy'=>$tax));
        }
        $p=get_post($a['id']);
        if(!$p||!current_user_can('edit_post',$p->ID)||!is_post_publicly_viewable($p)||$p->post_status!=='publish'||$p->post_password!=='')throw new Exception('An editable, public, published post is required; audit drafts after publication.');
        $result=self::fetch(get_permalink($p),array('id'=>(int)$p->ID));
        if($p->post_type==='product'&&function_exists('wc_get_product')&&($product=wc_get_product($p->ID))&&($result['inspection']??'')==='complete_static_html')$result['woocommerce_schema_review']=self::compare_product($product,$result['schema']['entities']);
        return $result;
    }
    /** Compare only unambiguous inline offers for a simple product with
     * an exact nonempty SKU. Never infer a variation or resolve arbitrary URLs.
     */
    public static function compare_product($p,$entities){
        $sku=(string)$p->get_sku();$type=$p->get_type();
        $facts=array('product_id'=>$p->get_id(),'type'=>$type,'sku'=>$sku,'currency'=>get_woocommerce_currency(),'catalog_price'=>(string)$p->get_price(),'stock_status'=>$p->get_stock_status());
        $review=array('facts'=>$facts,'matched_products'=>0,'compared_offers'=>0,'observations'=>array(),'scope'=>'Review hints only; storefront taxes, currency conversion, regional pricing, cache and variation-specific offers may legitimately differ.');
        $groups=0;$products=0;
        foreach($entities as $e){
            $types=array_map(function($t){return preg_replace('~^https?://schema\.org/~','',$t);},$e['types']);
            if(in_array('ProductGroup',$types,true))$groups++;
            if(!in_array('Product',$types,true))continue;
            $products++;
            if($sku===''||($e['product']['sku']??null)!==$sku)continue;
            $review['matched_products']++;
            if($type!=='simple')continue;
            foreach($e['product']['direct_offers']??array() as $o){
                $types=array_map(function($t){return preg_replace('~^https?://schema\.org/~','',$t);},$o['types']);
                if(!in_array('Offer',$types,true))continue;
                $review['compared_offers']++;
                $n=$review['compared_offers'];
                if($o['priceCurrency']!==null&&$o['priceCurrency']!==$facts['currency'])$review['observations'][]=array('offer'=>$n,'field'=>'currency','schema'=>$o['priceCurrency'],'store'=>$facts['currency'],'state'=>'review_difference');
                if($o['priceCurrency']===$facts['currency']&&is_numeric($o['price'])&&is_numeric($facts['catalog_price'])&&abs((float)$o['price']-(float)$facts['catalog_price'])>0.00001)$review['observations'][]=array('offer'=>$n,'field'=>'price','schema'=>$o['price'],'store'=>$facts['catalog_price'],'state'=>'review_difference');
                $avail=preg_replace('~^https?://schema\.org/~','',(string)$o['availability']);
                $expected=array('instock'=>'InStock','outofstock'=>'OutOfStock','onbackorder'=>'BackOrder')[$facts['stock_status']]??null;
                if($expected&&in_array($avail,array('InStock','OutOfStock','BackOrder'),true)&&$avail!==$expected)$review['observations'][]=array('offer'=>$n,'field'=>'availability','schema'=>$avail,'store'=>$expected,'state'=>'review_difference');
            }
        }
        $review['product_entities']=$products;$review['product_group_entities']=$groups;
        if(!$products&&!$groups)$review['state']='no_product_entity_detected';
        elseif($type!=='simple')$review['state']='manual_variant_graph_review';
        elseif($review['matched_products']!==1||!$review['compared_offers'])$review['state']='no_unambiguous_inline_offer_comparison';
        else $review['state']=$review['observations']?'review_differences':'no_difference_in_compared_fields';
        return $review;
    }
    private static function fetch($url,$identity){
        $u=wp_parse_url($url);$home=wp_parse_url(home_url('/'));
        if(!is_array($u)||!is_array($home)||($u['scheme']??'')!=='https'||strcasecmp($u['host']??'',$home['host']??'')!==0||($u['port']??443)!==($home['port']??443)||isset($u['user'])||isset($u['pass']))throw new Exception('Same-site HTTPS permalink required.');
        $r=wp_safe_remote_get($url,array('timeout'=>10,'redirection'=>0,'limit_response_size'=>self::LIMIT+1,'sslverify'=>true,'headers'=>array('Accept'=>'text/html')));
        if(is_wp_error($r))throw new Exception('Public HTML fetch failed.');
        $status=wp_remote_retrieve_response_code($r);$html=wp_remote_retrieve_body($r);$ctype=wp_remote_retrieve_header($r,'content-type');
        $base=array_merge($identity,array('url'=>$url,'http_status'=>$status,'bytes'=>strlen($html),'x_robots_tag'=>self::shorten(wp_remote_retrieve_header($r,'x-robots-tag')),'site_public_indexing'=>(bool)get_option('blog_public'),'possibly_truncated'=>strlen($html)>self::LIMIT,'google_index_verified'=>false,'browser_rendered'=>false));
        if($status!==200||stripos((string)$ctype,'text/html')===false||strlen($html)>self::LIMIT)return array_merge($base,array('inspection'=>'incomplete','note'=>'Response not complete HTTP 200 HTML; do not infer missing tags or schema.'));
        return array_merge($base,array('inspection'=>'complete_static_html'),self::inspect($html));
    }
}
