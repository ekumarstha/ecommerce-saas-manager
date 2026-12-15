/* Shopeyai security popup: default forms show only their inputs;
   clicking Join / Send / Register opens this popup with the math
   question; a matching answer submits. Same popup shows the
   thank-you message after a valid newsletter subscribe. */
(function(){
'use strict';
var overlay=null,card=null,current=null;
function build(){
 if(overlay)return;
 overlay=document.createElement('div');overlay.className='esm-sec-overlay';overlay.hidden=true;
 overlay.innerHTML='<div class="esm-sec-card" role="dialog" aria-modal="true" aria-labelledby="esm-sec-title">'
 +'<button type="button" class="esm-sec-close" aria-label="Close">&times;</button>'
 +'<div class="esm-sec-icon" aria-hidden="true">&#128274;</div>'
 +'<h3 id="esm-sec-title" class="esm-sec-title">Security check</h3>'
 +'<p class="esm-sec-text"></p>'
 +'<label class="esm-sec-q"></label>'
 +'<input type="number" inputmode="numeric" class="esm-sec-input" autocomplete="off" aria-label="Security answer">'
 +'<p class="esm-sec-error" role="alert"></p>'
 +'<div class="esm-sec-actions"><button type="button" class="esm-sec-cancel">Cancel</button>'
 +'<button type="button" class="esm-sec-confirm">Verify &amp; Submit</button></div></div>';
 document.body.appendChild(overlay);card=overlay.firstChild;
 overlay.addEventListener('click',function(e){if(e.target===overlay)close();});
 card.querySelector('.esm-sec-close').addEventListener('click',close);
 card.querySelector('.esm-sec-cancel').addEventListener('click',close);
 card.querySelector('.esm-sec-confirm').addEventListener('click',confirm);
 card.querySelector('.esm-sec-input').addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();confirm();}});
 document.addEventListener('keydown',function(e){if(e.key==='Escape'&&overlay&&!overlay.hidden)close();});
}
function close(){if(overlay)overlay.hidden=true;current=null;}
function confirm(){
 if(!current)return;
 if(current.thankYou){close();return;}
 var v=card.querySelector('.esm-sec-input').value.trim();
 if(!v){card.querySelector('.esm-sec-error').textContent='Please answer the security question.';card.querySelector('.esm-sec-input').focus();return;}
 var cb=current.onConfirm;close();if(cb)cb(v);
}
/* ask(questionText, onConfirm, errorText) */
function ask(question,onConfirm,error){
 build();current={onConfirm:onConfirm};
 card.querySelector('.esm-sec-icon').innerHTML='&#128274;';
 card.querySelector('.esm-sec-title').textContent='Security check';
 card.querySelector('.esm-sec-text').textContent='Please answer to continue.';
 var q=card.querySelector('.esm-sec-q');q.textContent=question;q.hidden=false;
 var inp=card.querySelector('.esm-sec-input');inp.value='';inp.hidden=false;
 card.querySelector('.esm-sec-error').textContent=error||'';
 card.querySelector('.esm-sec-cancel').hidden=false;
 card.querySelector('.esm-sec-confirm').textContent='Verify & Submit';
 overlay.hidden=false;setTimeout(function(){inp.focus();},30);
}
/* thankYou(message) — same popup after valid subscribe/send. */
function thankYou(message){
 build();current={thankYou:true};
 card.querySelector('.esm-sec-icon').innerHTML='&#10003;';
 card.querySelector('.esm-sec-title').textContent='Thank you!';
 card.querySelector('.esm-sec-text').textContent=message||'Thank you for subscribing!';
 card.querySelector('.esm-sec-q').hidden=true;
 card.querySelector('.esm-sec-input').hidden=true;
 card.querySelector('.esm-sec-error').textContent='';
 card.querySelector('.esm-sec-cancel').hidden=true;
 card.querySelector('.esm-sec-confirm').textContent='Done';
 overlay.hidden=false;setTimeout(function(){card.querySelector('.esm-sec-confirm').focus();},30);
}
function errorPopup(message){
 build();current={thankYou:true};
 card.querySelector('.esm-sec-icon').innerHTML='&#9888;';
 card.querySelector('.esm-sec-title').textContent='Please check';
 card.querySelector('.esm-sec-text').textContent=message||'Please try again.';
 card.querySelector('.esm-sec-q').hidden=true;
 card.querySelector('.esm-sec-input').hidden=true;
 card.querySelector('.esm-sec-error').textContent='';
 card.querySelector('.esm-sec-cancel').hidden=true;
 card.querySelector('.esm-sec-confirm').textContent='OK';
 overlay.hidden=false;setTimeout(function(){card.querySelector('.esm-sec-confirm').focus();},30);
}
window.ESMSecurityPopup={ask:ask,thankYou:thankYou,error:errorPopup,close:close};
/* Preserve non-password inputs across a failed submit (all forms
   carrying the register math / newsletter / contact). Passwords,
   hidden, honeypot and math answers are never saved. */
function saveInputs(form){
 try{
  var data={};
  form.querySelectorAll('input,textarea,select').forEach(function(el){
   if(!el.name||el.type==='password'||el.type==='hidden'||el.type==='submit'||el.type==='button'||el.type==='file')return;
   if(/math|website|honeypot|nonce|token/i.test(el.name))return;
   if((el.type==='checkbox'||el.type==='radio')){data[el.name+'|'+el.value]=el.checked;}
   else data[el.name]=el.value;
  });
  sessionStorage.setItem('esmForm:'+location.pathname+':'+(form.id||form.className),JSON.stringify(data));
 }catch(e){}
}
function restoreInputs(form){
 try{
  var raw=sessionStorage.getItem('esmForm:'+location.pathname+':'+(form.id||form.className));
  if(!raw)return false;var data=JSON.parse(raw);var any=false;
  form.querySelectorAll('input,textarea,select').forEach(function(el){
   if(!el.name||el.type==='password'||el.type==='hidden')return;
   if((el.type==='checkbox'||el.type==='radio')){var k=el.name+'|'+el.value;if(k in data){el.checked=!!data[k];any=true;}}
   else if(el.name in data&&data[el.name]!==''&&!el.value){el.value=data[el.name];any=true;}
  });
  return any;
 }catch(e){return false;}
}
window.ESMFormPreserve={save:saveInputs,restore:restoreInputs,
 clear:function(form){try{sessionStorage.removeItem('esmForm:'+location.pathname+':'+(form.id||form.className));}catch(e){}}};
document.addEventListener('submit',function(e){
 var form=e.target;if(form&&form.querySelector&&form.querySelector('.esm-register-math'))saveInputs(form);
},true);
/* After a failed register: inputs restored; a security error shows
   once, in the popup with a fresh question (inline copy removed). */
document.addEventListener('DOMContentLoaded',function(){
 document.querySelectorAll('form').forEach(function(form){
  if(!form.querySelector||!form.querySelector('.esm-register-math'))return;
  restoreInputs(form);
  var notices=document.querySelectorAll('.woocommerce-error li,.woocommerce-NoticeGroup li,#login_error,.error,.mu_register .error');
  var sec=null;
  notices.forEach(function(n){if(/security answer/i.test(n.textContent))sec=n;});
  if(!sec)return;
  var msg=sec.textContent.trim();
  if(sec.parentNode&&sec.parentNode.children.length<=1&&sec.parentNode.parentNode)sec.parentNode.remove();else sec.remove();
  var math=form.querySelector('.esm-register-math');
  var label=math.querySelector('label');
  var input=math.querySelector('input[name="esm_math_answer"]');
  if(!input)return;
  fetch(location.origin+'/wp-json/saas/v1/newsletter/challenge?_='+Date.now(),{cache:'no-store',credentials:'same-origin'})
   .then(function(r){return r.ok?r.json():null;})
   .then(function(ch){
    if(ch&&ch.question&&ch.token){
     if(label)label.textContent='Security question: '+ch.question+' = ?';
     var t=form.querySelector('input[name="esm_math_token"]');if(t)t.value=ch.token;
    }
   }).catch(function(){}).then(function(){
    ask(label?label.textContent.replace(/\*/g,'').trim():'Security question:',function(v){
     input.value=v;form.dataset.esmSecOk='1';saveInputs(form);
     if(form.requestSubmit)form.requestSubmit();else form.submit();
    },msg);
   });
 });
});
/* Register forms (all templates): math hidden by default; clicking
   Register opens the popup; matching answer submits. Checkout only
   when "create an account" is ticked. */
document.addEventListener('submit',function(e){
 var form=e.target;if(!form||!form.querySelector)return;
 var math=form.querySelector('.esm-register-math');
 /* SaaS customer-register block (live stores): no math fields in
    the block markup — inject hidden ones, popup, then merge the
    answer into the block's REST register call. */
 if(!math&&form.closest&&form.closest('.saas-customer-register')&&!form.dataset.esmSecOk){
  e.preventDefault();e.stopPropagation();saveInputs(form);
  fetch(location.origin+'/wp-json/saas/v1/newsletter/challenge?_='+Date.now(),{cache:'no-store',credentials:'same-origin'})
   .then(function(r){return r.ok?r.json():null;})
   .then(function(ch){
    if(!ch||!ch.question||!ch.token){errorPopup('Security check is not available right now. Please try again.');return;}
    ask('Security question: '+ch.question+' = ?',function(v){
     form.dataset.esmSecOk='1';saveInputs(form);
     if(window.SaaS&&window.SaaS.auth&&window.SaaS.auth.register){
      var original=window.SaaS.auth.register;
      window.SaaS.auth.register=function(data){
       window.SaaS.auth.register=original;
       data=data||{};data.math_token=ch.token;data.math_answer=v;
       var result=original(data);
       if(result&&result.fail)result.fail(function(){delete form.dataset.esmSecOk;});
       return result;
      };
     }
     if(form.requestSubmit)form.requestSubmit();else form.submit();
    });
   }).catch(function(){errorPopup('Security check is not available right now. Please try again.');});
  return;
 }
 if(!math||form.dataset.esmSecOk)return;
 var create=form.querySelector('input[name="createaccount"]');
 if(create&&!create.checked)return;
 var label=math.querySelector('label');
 var input=math.querySelector('input[name="esm_math_answer"]');
 if(!input)return;
 e.preventDefault();saveInputs(form);
 var askNow=function(){
  ask(label?label.textContent.replace(/\*/g,'').trim():'Security question:',function(v){
   input.value=v;form.dataset.esmSecOk='1';saveInputs(form);
   if(form.requestSubmit)form.requestSubmit();else form.submit();
  });
 };
 fetch(location.origin+'/wp-json/saas/v1/newsletter/challenge?_='+Date.now(),{cache:'no-store',credentials:'same-origin'})
  .then(function(r){return r.ok?r.json():null;})
  .then(function(ch){
   if(ch&&ch.question&&ch.token){
    if(label)label.textContent='Security question: '+ch.question+' = ?';
    var t=form.querySelector('input[name="esm_math_token"]');if(t)t.value=ch.token;
    input.value='';
   }
  }).catch(function(){}).then(askNow);
},true);
})();
