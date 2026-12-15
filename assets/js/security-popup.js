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
window.ESMSecurityPopup={ask:ask,thankYou:thankYou,close:close};
/* Register forms (all templates): math hidden by default; clicking
   Register opens the popup; matching answer submits. Checkout only
   when "create an account" is ticked. */
document.addEventListener('submit',function(e){
 var form=e.target;if(!form||!form.querySelector)return;
 var math=form.querySelector('.esm-register-math');
 if(!math||form.dataset.esmSecOk)return;
 var create=form.querySelector('input[name="createaccount"]');
 if(create&&!create.checked)return;
 var label=math.querySelector('label');
 var input=math.querySelector('input[name="esm_math_answer"]');
 if(!input)return;
 e.preventDefault();
 ask(label?label.textContent.replace(/\*/g,'').trim():'Security question:',function(v){
  input.value=v;form.dataset.esmSecOk='1';
  if(form.requestSubmit)form.requestSubmit();else form.submit();
 });
},true);
})();
