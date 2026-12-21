/* Thong bao noi bo: thay alert mac dinh cua trinh duyet (khong hien localhost). */
(function () {
  const style = document.createElement('style');
  style.textContent = `
    #site-toast-container{position:fixed;top:24px;right:24px;z-index:999999;display:flex;flex-direction:column;gap:10px;pointer-events:none}
    .site-toast{min-width:260px;max-width:min(420px,calc(100vw - 40px));padding:14px 18px;border-radius:12px;background:#fff;color:#292524;box-shadow:0 8px 30px rgba(0,0,0,.16);border:1px solid #eee7df;font:500 14px/1.5 Arial,sans-serif;display:flex;align-items:flex-start;gap:10px;animation:siteToastIn .22s ease-out;pointer-events:auto}
    .site-toast::before{content:'•';font-size:22px;line-height:18px;color:#a66b3f}
    @keyframes siteToastIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
    @media(max-width:600px){#site-toast-container{top:12px;right:12px;left:12px}.site-toast{min-width:0;max-width:none}}
  `;
  document.head.appendChild(style);

  window.showSiteToast = function (message, duration = 3200) {
    let container = document.getElementById('site-toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'site-toast-container';
      document.body.appendChild(container);
    }
    const toast = document.createElement('div');
    toast.className = 'site-toast';
    toast.setAttribute('role', 'status');
    toast.textContent = String(message ?? '');
    container.appendChild(toast);
    window.setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(-6px)';
      window.setTimeout(() => toast.remove(), 220);
    }, duration);
  };

  window.alert = function (message) {
    window.showSiteToast(message);
  };
})();
