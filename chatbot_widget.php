<?php
// Chatbot + tư vấn viên dùng chung MySQL; include ở trang khách hàng.
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
$_SESSION['tc_live_csrf']??=bin2hex(random_bytes(24));
$tcLiveToken=$_SESSION['tc_live_csrf'];
?>
<style>
#tcai-launch{position:fixed;right:22px;bottom:22px;z-index:2147483000;border:none;border-radius:50%;height:62px;width:62px;background:#a34927;color:white;font-size:26px;box-shadow:0 8px 28px #0003;cursor:pointer}
#tcai-panel{position:fixed;right:20px;bottom:98px;z-index:2147483000;width:min(410px,calc(100vw - 28px));height:min(580px,calc(100dvh - 112px));background:#fff;color:#293341;display:none;flex-direction:column;border-radius:17px;overflow:hidden;box-shadow:0 14px 48px #0004;font-family:Arial,sans-serif}
#tcai-panel.open{display:flex}#tcai-header{background:#a34927;color:white;display:flex;align-items:center;justify-content:space-between;padding:15px;gap:8px}
#tcai-close{border:0;background:transparent;color:white;font-size:27px;cursor:pointer}
#tcai-mode{font-size:12px;opacity:.95;margin-top:4px}
#tcai-messages{background:#fbf8f5;padding:14px;display:flex;flex:1;flex-direction:column;gap:10px;overflow-y:auto}
.tcai-bubble{max-width:91%;border-radius:13px;padding:10px 13px;white-space:pre-wrap;overflow-wrap:anywhere;font-size:14px;line-height:1.5}.tcai-bot{background:white;border:1px solid #eee;align-self:flex-start}.tcai-user{background:#a34927;color:white;align-self:flex-end}.tcai-system{font-size:12px;color:#765e4c;text-align:center;align-self:center;background:#efe6dd;border-radius:20px;padding:6px 10px}
.tcai-who{font-size:11px;font-weight:700;display:block;margin-bottom:4px;opacity:.8}
#tcai-choices{display:flex;gap:7px;padding:10px;flex-wrap:wrap;border-bottom:1px solid #eee}#tcai-choices button{padding:8px 10px;border:1px solid #d9bcab;color:#8a3c1f;border-radius:20px;background:#fff;font-size:12px;cursor:pointer}
#tcai-form{display:flex;gap:8px;padding:12px;border-top:1px solid #eee}#tcai-input{flex:1;min-width:0;padding:11px;border:1px solid #ddd;border-radius:10px;font-size:14px}#tcai-send{border:0;background:#a34927;color:#fff;padding:0 16px;border-radius:10px;cursor:pointer}#tcai-send:disabled{opacity:.6}
</style>
<button id="tcai-launch" type="button" aria-label="Mở cửa sổ chat" aria-expanded="false">💬</button>
<section id="tcai-panel" role="region" aria-label="Trò chuyện Thủ Công Việt">
 <header id="tcai-header"><div><strong>💬 Hỗ trợ Thủ Công Việt</strong><div id="tcai-mode">🤖 Đang kết nối AI...</div></div><button id="tcai-close" type="button" aria-label="Đóng chat">×</button></header>
 <div id="tcai-messages" role="log" aria-live="polite"><div class="tcai-bubble tcai-bot">Xin chào! Bạn cần hỗ trợ gì về sản phẩm thủ công mỹ nghệ?</div></div>
 <div id="tcai-choices"><button type="button" data-q="Tư vấn sản phẩm gốm sứ">Gốm sứ</button><button type="button" data-q="Nay ngày bao nhiêu?">Ngày hôm nay</button></div>
 <form id="tcai-form"><input id="tcai-input" maxlength="1200" placeholder="Nhập tin nhắn..." aria-label="Nhập tin nhắn" required><button id="tcai-send" type="submit">Gửi</button></form>
</section>
<script>
(()=>{'use strict';
const csrf=<?=json_encode($tcLiveToken)?>;const pageUid=<?=json_encode((string)($_SESSION['uid']??''))?>;const $=id=>document.getElementById(id);
const panel=$('tcai-panel'),launch=$('tcai-launch'),messages=$('tcai-messages'),input=$('tcai-input'),send=$('tcai-send');
let id='',last=0,mode='ai',busy=false,timer=null,assigned='';
function showError(text){$('tcai-mode').textContent='⚠️ '+text;}
function bubble(text,who,name=''){const div=document.createElement('div');div.className='tcai-bubble '+(who==='customer'?'tcai-user':who==='system'?'tcai-system':'tcai-bot');if(who!=='system'){const label=document.createElement('span');label.className='tcai-who';label.textContent=who==='staff'?'Nhân viên':who==='customer'?'Khách hàng':'Trợ lý AI';div.appendChild(label)}div.appendChild(document.createTextNode(text));messages.appendChild(div);messages.scrollTop=messages.scrollHeight;}
async function api(action,data={}){const post=new URLSearchParams({surface:'widget',action,csrf,...data});const r=await fetch('live_chat_api.php',{method:'POST',credentials:'same-origin',body:post});const v=await r.json();if(!r.ok){if(r.status===403){location.reload();throw Error('Đang đồng bộ phiên đăng nhập');}throw Error(v.error||'Không thể kết nối');}return v;}
async function start(){if(id)return;let v=await api('start');id=v.id;mode=v.mode;assigned='';setMode();await poll();}
function setMode(){const human=mode==='human';
 $('tcai-mode').textContent=human?(assigned?'👩‍💼 Đang được nhân viên hỗ trợ':'⏳ Đang chờ nhân viên nhận chat'):'🤖 Gemini AI đang hỗ trợ';
}

async function poll(){if(!id||!panel.classList.contains('open'))return;try{const r=await fetch('live_chat_api.php?surface=widget&action=poll&id='+encodeURIComponent(id)+'&after='+last,{credentials:'same-origin',cache:'no-store'});const v=await r.json();if(!r.ok){if(r.status===403){location.reload();return;}throw Error(v.error||'Không tải được tin nhắn');}if(String(v.viewer_uid||'')!==pageUid){location.reload();return;}mode=v.mode;assigned=v.assigned_uid||'';setMode();for(const m of v.messages){last=Math.max(last,Number(m.id));bubble(m.body,m.sender);}input.disabled=v.status==='closed';send.disabled=v.status==='closed';if(v.status==='closed')$('tcai-mode').textContent='Hội thoại đã kết thúc. Đóng và mở lại chat để bắt đầu mới.';}catch(e){if(/quyền truy cập|Phiên hết hạn|đăng nhập/i.test(e.message)){id='';last=0;messages.replaceChildren();$('tcai-mode').textContent='Phiên đăng nhập đã thay đổi. Vui lòng tải lại trang.';input.disabled=true;send.disabled=true;}else showError(e.message);}}
async function sendText(text){text=text.trim();if(!text||busy)return;busy=true;send.disabled=true;input.value='';try{await start();await api('send',{id,message:text});await poll();}catch(e){if(e.message!=='Đang đồng bộ phiên đăng nhập')showError(e.message);input.value=text}finally{busy=false;if(!input.disabled)send.disabled=false;input.focus()}}
async function toggle(open){panel.classList.toggle('open',open);launch.setAttribute('aria-expanded',String(open));if(open){try{await start();await poll()}catch(e){showError(e.message);}if(!timer)timer=setInterval(poll,3500);input.focus();}else if(timer){clearInterval(timer);timer=null}}
launch.addEventListener('click',()=>toggle(!panel.classList.contains('open')));$('tcai-close').addEventListener('click',()=>toggle(false));$('tcai-form').addEventListener('submit',e=>{e.preventDefault();sendText(input.value)});document.querySelectorAll('#tcai-choices [data-q]').forEach(b=>b.addEventListener('click',()=>sendText(b.dataset.q)));
})();
</script>
