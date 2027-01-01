(function(){
  const endpoint='api/index.php';
  let visitor=localStorage.getItem('iac_visitor_key');
  if(!visitor){visitor=([1e7]+-1e3+-4e3+-8e3+-1e11).replace(/[018]/g,c=>(c^crypto.getRandomValues(new Uint8Array(1))[0]&15>>c/4).toString(16));localStorage.setItem('iac_visitor_key',visitor);}
  const device=/Mobi|Android/i.test(navigator.userAgent)?'mobile':(/Tablet|iPad/i.test(navigator.userAgent)?'tablet':'desktop');
  function send(payload){const data=JSON.stringify({...payload,visitor_key:visitor,path:location.pathname,title:document.title,referrer:document.referrer,device});if(navigator.sendBeacon){navigator.sendBeacon(endpoint+'?action=track',new Blob([data],{type:'application/json'}));}else fetch(endpoint+'?action=track',{method:'POST',headers:{'Content-Type':'application/json'},body:data,keepalive:true}).catch(()=>{});}
  send({});
  fetch(endpoint+'?action=settings_public').then(r=>r.json()).then(d=>{if(d.ga4_measurement_id){const id=d.ga4_measurement_id;const s=document.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(id);document.head.appendChild(s);window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}window.gtag=gtag;gtag('js',new Date());gtag('config',id);}}).catch(()=>{});
})();
