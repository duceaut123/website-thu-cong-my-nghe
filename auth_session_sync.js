/* Đồng bộ trạng thái đăng nhập giữa các tab dùng chung PHP Session. */
(()=>{'use strict';
  const expected=String(window.TC_INITIAL_ACCOUNT_UID || '');
  let pending=false, refreshing=false;
  async function verify(){
    if(pending||refreshing||document.visibilityState==='hidden')return;
    pending=true;
    try{
      const res=await fetch('api.php?action=me',{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}});
      if(!res.ok)return;
      const data=await res.json();
      const actual=String(data?.user?.uid || '');
      if(actual!==expected){refreshing=true;window.location.reload();}
    }catch(_){/* Mất mạng không được xem là đổi tài khoản. */}
    finally{pending=false;}
  }
  window.addEventListener('focus',verify);
  document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')verify();});
  window.addEventListener('pageshow',verify);
  setInterval(verify,12000);
})();
