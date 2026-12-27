<?php
namespace EcommerceSaasManager\Modules\Blocks;
if (!defined('ABSPATH')) exit;
class ReviewCardsBlock {
 const BLOCK_NAME='shopeyai/review-cards';
 public function register(){add_action('init',array($this,'register_block'));}
 public function register_block(){
  if(!function_exists('register_block_type'))return;
  $base=defined('ECOMMERCE_SAAS_MANAGER_PLUGIN_URL')?ECOMMERCE_SAAS_MANAGER_PLUGIN_URL:'';
  $ver=defined('ECOMMERCE_SAAS_MANAGER_VERSION')?ECOMMERCE_SAAS_MANAGER_VERSION:'1.20.276';
  wp_register_script('esm-review-cards-editor',$base.'assets/js/review-cards-block.js',array('wp-blocks','wp-element','wp-components','wp-block-editor'),$ver,true);
  register_block_type(self::BLOCK_NAME,array('api_version'=>3,'title'=>'Shopeyai Review Cards','category'=>'shopeyai','icon'=>'star-filled','editor_script'=>'esm-review-cards-editor','render_callback'=>array($this,'render'),'attributes'=>array('heading'=>array('type'=>'string','default'=>'What Our Readers Say'),'items'=>array('type'=>'array','default'=>array()))));
 }
 public function render($attrs){
  $heading=isset($attrs['heading'])?sanitize_text_field($attrs['heading']):'What Our Readers Say';
  $items=isset($attrs['items'])&&is_array($attrs['items'])?$attrs['items']:array();
  if(!$items)$items=array(array('quote'=>'Great books and clear teaching.','name'=>'Reader','role'=>'Customer'));
  $out='<section style="background:#FFF8EE;padding:48px 20px;text-align:center"><h2 style="color:#6E1F2E;font-size:42px;margin:0 0 28px">'.esc_html($heading).'</h2><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:22px;max-width:1200px;margin:auto">';
  foreach($items as $i){
   $q=sanitize_text_field($i['quote']??'');$n=sanitize_text_field($i['name']??'Reader');$r=sanitize_text_field($i['role']??'');
   $ini='';foreach(explode(' ',$n) as $w){if($w)$ini.=strtoupper($w[0]);if(strlen($ini)>=2)break;}
   $out.='<article style="background:#fff;border:1px solid #C9A227;border-radius:20px;padding:28px;box-shadow:0 14px 34px rgba(110,31,46,.12);text-align:left"><div style="color:#E69A00;font-size:24px;text-align:center">★★★★★</div><p style="font-style:italic;font-size:18px;line-height:1.5">“'.esc_html($q).'”</p><div style="display:flex;align-items:center;gap:12px"><span style="width:56px;height:56px;flex:0 0 56px;border-radius:50%;background:#6E1F2E;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700">'.esc_html($ini).'</span><span><strong style="color:#6E1F2E;font-size:20px">'.esc_html($n).'</strong><br><small>'.esc_html($r).'</small></span></div></article>';
  }
  return $out.'</div></section>';
 }
}
