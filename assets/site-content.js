(function(){
  const API='api/index.php?action=public_content';
  function apply(rows){
    rows.forEach(item=>{
      const key=[item.page_key,item.section_key,item.field_key].join('.');
      document.querySelectorAll('[data-cms-key="'+CSS.escape(key)+'"]').forEach(el=>{
        if(item.field_type==='image' && el.tagName==='IMG'){el.src=item.field_value||el.src;}
        else if(item.field_value!==null){el.textContent=item.field_value;}
      });
    });
  }
  fetch(API,{credentials:'same-origin'}).then(r=>r.ok?r.json():null).then(d=>{if(d&&d.ok)apply(d.content||[]);}).catch(()=>{});
})();
