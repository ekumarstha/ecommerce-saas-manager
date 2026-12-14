(function($){'use strict';$(function(){
 var $b=$('#esm-customize-builder');if(!$b.length)return;
 var fee=parseFloat($b.data('fee'))||0,base=parseFloat($b.data('base'))||0,vars=$b.data('variations')||[];
 function money(n){return '$'+n.toFixed(2);}
 function sync(){
  var attrs={},color='',size='';
  $('form.variations_form select[name^="attribute_"]').each(function(){var n=$(this).attr('name'),v=$(this).val()||'';attrs[n]=v;var label=($(this).closest('tr').find('label').text()||n).toLowerCase();if(label.indexOf('color')>-1||n.indexOf('color')>-1)color=$(this).find('option:selected').text();if(label.indexOf('size')>-1||n.indexOf('size')>-1)size=$(this).find('option:selected').text();});
  $b.find('.esm-selected-color').val(color);$b.find('.esm-selected-size').val(size);
  var $wrap=$b.find('.esm-attrs').empty();Object.keys(attrs).forEach(function(n){$('<input type="hidden">').attr('name',n).val(attrs[n]).appendTo($wrap);});
  var match=null;vars.forEach(function(v){var ok=true;Object.keys(v.attrs||{}).forEach(function(k){if(attrs[k]!==v.attrs[k])ok=false;});if(ok)match=v;});
  $b.find('.esm-variation-id').val(match?match.id:0);
  var unit=(match?parseFloat(match.price):base)+fee,qty=Math.max(1,parseInt($b.find('.esm-qty').val(),10)||1);
  $b.find('.esm-unit').text(money(unit)+' each incl. '+money(fee)+' customization');
  $b.find('.esm-total').text(money(unit*qty));
  if(match&&match.image)$b.find('.esm-preview-img').attr('src',match.image).attr('data-front',match.image);
 }
 function preview(){
  var c=$b.find('.esm-input-color').val(),f=$b.find('.esm-input-font').val();
  $b.find('.esm-preview-overlay').css('color',c).attr('data-font',f);
  $b.find('.esm-preview-text').text($b.find('.esm-input-text').val());
  $b.find('.esm-preview-name').text($b.find('.esm-input-name').val());
  $b.find('.esm-preview-number').text($b.find('.esm-input-number').val());
 }
 $(document).on('change','form.variations_form select[name^="attribute_"]',sync);
 $b.on('input change','.esm-qty,.esm-input-text,.esm-input-name,.esm-input-number,.esm-input-color,.esm-input-font',function(){sync();preview();});
 $b.on('click','.esm-side-btn',function(){var side=$(this).data('side');$b.find('.esm-side-btn').removeClass('active');$(this).addClass('active');var $img=$b.find('.esm-preview-img');$img.attr('src',side==='back'?$img.data('back'):$img.data('front'));$b.find('select[name="esm_customize[placement]"]').val(side);});
 $b.on('change','.esm-input-logo',function(){var file=this.files&&this.files[0];if(!file)return;var r=new FileReader();r.onload=function(e){$b.find('.esm-preview-logo').attr('src',e.target.result).removeClass('d-none');};r.readAsDataURL(file);});
 $b.find('.esm-customize-form').on('submit',function(e){sync();if(vars.length&&!$b.find('.esm-variation-id').val()){e.preventDefault();alert('Please select color and size first.');}});
 setTimeout(sync,300);preview();
});})(jQuery);
