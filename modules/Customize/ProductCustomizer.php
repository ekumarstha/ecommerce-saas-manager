<?php
namespace EcommerceSaasManager\Modules\Customize;
if(!defined('ABSPATH')){exit;}
final class ProductCustomizer{
 public function register(){
  add_action('init',array($this,'maybe_mark_samples'),24);
  add_shortcode('esm_customize_builder',array($this,'shortcode'));
  add_action('wp_enqueue_scripts',array($this,'enqueue'));
  add_action('woocommerce_after_add_to_cart_form',array($this,'render_current'));
  add_action('woocommerce_product_options_general_product_data',array($this,'admin_fields'));
  add_action('woocommerce_process_product_meta',array($this,'save_admin'));
  add_filter('woocommerce_add_to_cart_validation',array($this,'validate'),10,3);
  add_filter('woocommerce_add_cart_item_data',array($this,'cart_data'),10,3);
  add_action('woocommerce_before_calculate_totals',array($this,'apply_fee'));
  add_filter('woocommerce_get_item_data',array($this,'item_data'),10,2);
  add_action('woocommerce_checkout_create_order_line_item',array($this,'order_meta'),10,4);
 }
 public function maybe_mark_samples(){
  try{
   if(is_main_site()||get_option('esm_customize_samples_v1'))return;
   update_option('esm_customize_samples_v1',1);
   $ids=get_posts(array('post_type'=>'product','post_status'=>'publish','posts_per_page'=>200,'fields'=>'ids','meta_query'=>array(array('key'=>'_saas_sample_product','value'=>'yes'))));
   foreach((array)$ids as $id){$pr=function_exists('wc_get_product')?wc_get_product($id):null;if($pr&&$pr->is_type('variable')){update_post_meta($id,'_esm_customizable','yes');if(''===get_post_meta($id,'_esm_customize_fee',true))update_post_meta($id,'_esm_customize_fee','5');}}
  }catch(\Throwable $e){}
 }
 private function enabled($product){return $product&&'yes'===get_post_meta($product->get_id(),'_esm_customizable',true);}
 private function fee($product){return max(0,(float)get_post_meta($product->get_id(),'_esm_customize_fee',true));}
 public function enqueue(){
  if(!function_exists('is_product')||!is_product())return;
  wp_enqueue_script('esm-customize-builder',ECOMMERCE_SAAS_MANAGER_PLUGIN_URL.'assets/js/customize-builder.js',array('jquery'),ECOMMERCE_SAAS_MANAGER_VERSION,true);
 }
 public function admin_fields(){
  echo '<div class="options_group">';
  woocommerce_wp_checkbox(array('id'=>'_esm_customizable','label'=>__('Enable Customize builder','ecommerce-saas-manager'),'description'=>__('Show color/size, text, name, number and logo builder on product page.','ecommerce-saas-manager')));
  woocommerce_wp_text_input(array('id'=>'_esm_customize_fee','label'=>__('Customization fee','ecommerce-saas-manager'),'type'=>'number','custom_attributes'=>array('step'=>'0.01','min'=>'0')));
  echo '</div>';
 }
 public function save_admin($id){
  update_post_meta($id,'_esm_customizable',isset($_POST['_esm_customizable'])?'yes':'no');
  update_post_meta($id,'_esm_customize_fee',isset($_POST['_esm_customize_fee'])?max(0,(float)$_POST['_esm_customize_fee']):0);
 }
 public function shortcode($atts){
  $id=isset($atts['product_id'])?absint($atts['product_id']):get_the_ID();
  $product=function_exists('wc_get_product')?wc_get_product($id):null;
  if(!$this->enabled($product))return '';
  ob_start();$this->render($product);return ob_get_clean();
 }
 public function render_current(){global $product;if($this->enabled($product))$this->render($product);}
 private function render($product){
  $img=wp_get_attachment_image_url($product->get_image_id(),'large');
  if(!$img&&function_exists('wc_placeholder_img_src'))$img=wc_placeholder_img_src('large');
  $gallery=$product->get_gallery_image_ids();$back=$gallery?wp_get_attachment_image_url($gallery[0],'large'):$img;
  $variations=array();
  if($product->is_type('variable')){foreach($product->get_available_variations() as $v){$variations[] = array('id'=>$v['variation_id'],'price'=>(float)$v['display_price'],'attrs'=>$v['attributes'],'image'=>isset($v['image']['src'])?$v['image']['src']:'');}}
  $fee=$this->fee($product);$base=(float)$product->get_price();
  ?>
  <section class="esm-customize card shadow-sm mt-4" id="esm-customize-builder" data-fee="<?php echo esc_attr($fee);?>" data-base="<?php echo esc_attr($base);?>" data-variations="<?php echo esc_attr(wp_json_encode($variations));?>">
   <div class="card-body p-3 p-md-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h4 mb-0"><?php esc_html_e('Customize','ecommerce-saas-manager');?></h2><span class="badge text-bg-success"><?php echo esc_html(sprintf(__('+%s customization','ecommerce-saas-manager'),wp_strip_all_tags(wc_price($fee))));?></span></div>
    <form class="esm-customize-form" method="post" enctype="multipart/form-data">
     <?php wp_nonce_field('esm_customize_add','esm_customize_nonce');?>
     <input type="hidden" name="add-to-cart" value="<?php echo esc_attr($product->get_id());?>"><input type="hidden" name="product_id" value="<?php echo esc_attr($product->get_id());?>"><input type="hidden" name="variation_id" class="esm-variation-id" value="0"><span class="esm-attrs"></span>
     <div class="row g-4">
      <div class="col-12 col-lg-6">
       <ul class="nav nav-pills mb-3" role="tablist"><li class="nav-item"><button type="button" class="nav-link active esm-side-btn" data-side="front"><?php esc_html_e('Front','ecommerce-saas-manager');?></button></li><li class="nav-item"><button type="button" class="nav-link esm-side-btn" data-side="back"><?php esc_html_e('Back','ecommerce-saas-manager');?></button></li></ul>
       <div class="esm-preview position-relative rounded overflow-hidden bg-light">
        <img class="esm-preview-img img-fluid w-100" src="<?php echo esc_url($img);?>" data-front="<?php echo esc_url($img);?>" data-back="<?php echo esc_url($back);?>" alt="<?php echo esc_attr($product->get_name());?>">
        <div class="esm-preview-overlay text-center"><img class="esm-preview-logo d-none" alt=""><div class="esm-preview-text"></div><div class="esm-preview-name"></div><div class="esm-preview-number"></div></div>
       </div>
       <p class="small text-muted mt-2 mb-0"><?php esc_html_e('Preview is approximate. Final print placement may vary slightly.','ecommerce-saas-manager');?></p>
      </div>
      <div class="col-12 col-lg-6">
       <div class="row g-3">
        <div class="col-6"><label class="form-label"><?php esc_html_e('Color','ecommerce-saas-manager');?></label><input class="form-control esm-selected-color" readonly placeholder="<?php esc_attr_e('Select above','ecommerce-saas-manager');?>"></div>
        <div class="col-6"><label class="form-label"><?php esc_html_e('Size','ecommerce-saas-manager');?></label><input class="form-control esm-selected-size" readonly placeholder="<?php esc_attr_e('Select above','ecommerce-saas-manager');?>"></div>
        <div class="col-12"><label class="form-label"><?php esc_html_e('Placement','ecommerce-saas-manager');?></label><select class="form-select" name="esm_customize[placement]"><option value="front"><?php esc_html_e('Front','ecommerce-saas-manager');?></option><option value="back"><?php esc_html_e('Back','ecommerce-saas-manager');?></option><option value="front_back"><?php esc_html_e('Front + Back','ecommerce-saas-manager');?></option></select></div>
        <div class="col-12"><label class="form-label"><?php esc_html_e('Custom text','ecommerce-saas-manager');?></label><input class="form-control esm-input-text" maxlength="40" name="esm_customize[text]" placeholder="<?php esc_attr_e('Team name or slogan','ecommerce-saas-manager');?>"></div>
        <div class="col-7"><label class="form-label"><?php esc_html_e('Name','ecommerce-saas-manager');?></label><input class="form-control esm-input-name" maxlength="24" name="esm_customize[name]"></div>
        <div class="col-5"><label class="form-label"><?php esc_html_e('Number','ecommerce-saas-manager');?></label><input class="form-control esm-input-number" maxlength="4" inputmode="numeric" name="esm_customize[number]"></div>
        <div class="col-6"><label class="form-label"><?php esc_html_e('Print color','ecommerce-saas-manager');?></label><input type="color" class="form-control form-control-color w-100 esm-input-color" name="esm_customize[print_color]" value="#ffffff"></div>
        <div class="col-6"><label class="form-label"><?php esc_html_e('Font style','ecommerce-saas-manager');?></label><select class="form-select esm-input-font" name="esm_customize[font]"><option value="block"><?php esc_html_e('Block','ecommerce-saas-manager');?></option><option value="script"><?php esc_html_e('Script','ecommerce-saas-manager');?></option><option value="varsity"><?php esc_html_e('Varsity','ecommerce-saas-manager');?></option></select></div>
        <div class="col-12"><label class="form-label"><?php esc_html_e('Logo upload','ecommerce-saas-manager');?></label><input type="file" class="form-control esm-input-logo" name="esm_customize_logo" accept="image/png,image/jpeg,image/webp,image/gif"><div class="form-text"><?php esc_html_e('PNG, JPG, WebP or GIF, max 5 MB. Transparent PNG works best.','ecommerce-saas-manager');?></div></div>
        <div class="col-5"><label class="form-label"><?php esc_html_e('Quantity','ecommerce-saas-manager');?></label><input type="number" class="form-control esm-qty" name="quantity" value="1" min="1" step="1"></div>
        <div class="col-7"><label class="form-label"><?php esc_html_e('Total','ecommerce-saas-manager');?></label><div class="form-control bg-light fw-bold esm-total"></div><div class="form-text esm-unit"></div></div>
        <div class="col-12 d-grid"><button type="submit" class="btn btn-success btn-lg"><?php esc_html_e('Add Customized to Cart','ecommerce-saas-manager');?></button></div>
       </div>
      </div>
     </div>
    </form>
   </div>
  </section>
  <?php
 }
 private function clean(){
  if(empty($_POST['esm_customize'])||!is_array($_POST['esm_customize']))return null;
  if(empty($_POST['esm_customize_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['esm_customize_nonce'])),'esm_customize_add'))return null;
  $in=wp_unslash($_POST['esm_customize']);$out=array();
  foreach(array('placement','text','name','number','font') as $k)$out[$k]=isset($in[$k])?sanitize_text_field($in[$k]):'';
  $out['print_color']=isset($in['print_color'])?sanitize_hex_color($in['print_color']):'#ffffff';
  if(!in_array($out['placement'],array('front','back','front_back'),true))$out['placement']='front';
  if(!in_array($out['font'],array('block','script','varsity'),true))$out['font']='block';
  return $out;
 }
 public function validate($passed,$product_id,$qty){
  if(empty($_POST['esm_customize']))return $passed;
  if(!$this->clean()){wc_add_notice(__('Customization session expired. Please try again.','ecommerce-saas-manager'),'error');return false;}
  if(!empty($_FILES['esm_customize_logo']['name'])){
   $f=$_FILES['esm_customize_logo'];
   if(!empty($f['error'])||$f['size']>5*1024*1024){wc_add_notice(__('Logo must be an image under 5 MB.','ecommerce-saas-manager'),'error');return false;}
   $check=wp_check_filetype_and_ext($f['tmp_name'],$f['name'],array('png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','gif'=>'image/gif'));
   if(empty($check['ext'])){wc_add_notice(__('Logo file type is not allowed.','ecommerce-saas-manager'),'error');return false;}
  }
  return $passed;
 }
 public function cart_data($data,$product_id,$variation_id){
  $custom=$this->clean();if(!$custom)return $data;
  $product=wc_get_product($product_id);$custom['fee']=$product?$this->fee($product):0;
  if(!empty($_FILES['esm_customize_logo']['tmp_name'])){
   $f=$_FILES['esm_customize_logo'];$bits=file_get_contents($f['tmp_name']);
   $name='custom-logo-'.wp_generate_password(8,false).'-'.sanitize_file_name($f['name']);
   $up=wp_upload_bits($name,null,$bits);
   if(empty($up['error'])){$custom['logo_url']=$up['url'];$custom['logo_name']=sanitize_file_name($f['name']);}
  }
  $data['esm_customize']=$custom;$data['unique_key']=md5(wp_json_encode($custom).microtime(true));
  return $data;
 }
 public function apply_fee($cart){
  if(is_admin()&&!defined('DOING_AJAX'))return;
  foreach($cart->get_cart() as $item){
   if(empty($item['esm_customize']['fee'])||empty($item['data']))continue;
   if(!isset($item['esm_base_price']))$item['esm_base_price']=(float)$item['data']->get_price();
   $item['data']->set_price($item['esm_base_price']+(float)$item['esm_customize']['fee']);
  }
 }
 public function item_data($data,$item){
  if(empty($item['esm_customize']))return $data;$c=$item['esm_customize'];
  $labels=array('placement'=>'Placement','text'=>'Custom text','name'=>'Name','number'=>'Number','print_color'=>'Print color','font'=>'Font','logo_name'=>'Logo');
  foreach($labels as $k=>$label)if(!empty($c[$k]))$data[]=array('key'=>__($label,'ecommerce-saas-manager'),'value'=>esc_html($c[$k]));
  if(!empty($c['fee']))$data[]=array('key'=>__('Customization fee','ecommerce-saas-manager'),'value'=>wp_strip_all_tags(wc_price($c['fee'])));
  return $data;
 }
 public function order_meta($item,$key,$values,$order){
  if(empty($values['esm_customize']))return;$c=$values['esm_customize'];
  foreach(array('placement','text','name','number','print_color','font','logo_name','logo_url','fee') as $k)if(isset($c[$k])&&''!==$c[$k])$item->add_meta_data('_esm_customize_'.$k,$c[$k],true);
  $summary=array_filter(array($c['placement']??'', $c['text']??'', trim(($c['name']??'').' '.($c['number']??''))));
  if($summary)$item->add_meta_data(__('Customization','ecommerce-saas-manager'),implode(' | ',$summary),true);
 }
}
