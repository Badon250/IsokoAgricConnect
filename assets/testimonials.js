document.addEventListener('DOMContentLoaded',async()=>{
 let items=[];try{const r=await fetch('api/index.php?action=public_testimonials');const d=await r.json();items=d.testimonials||[];}catch(e){}
 document.querySelectorAll('[data-testimonials]').forEach(root=>{const track=root.querySelector('.testimonial-track'),empty=root.querySelector('.testimonial-empty');if(!items.length){if(empty)empty.hidden=false;return;}if(empty)empty.hidden=true;
 const card=item=>{const el=document.createElement('article');el.className='testimonial-card';const q=document.createElement('p');q.className='testimonial-quote';q.textContent=item.quote;const p=document.createElement('div');p.className='testimonial-person';if(item.photo){const img=document.createElement('img');img.src=item.photo;img.alt=item.name;img.style.cssText='width:44px;height:44px;border-radius:50%;object-fit:cover;margin-bottom:8px';p.append(img);}const n=document.createElement('strong');n.textContent=item.name;const r=document.createElement('span');r.textContent=item.role||'IsokoAgriconnect community';p.append(n,r);el.append(q,p);return el;};
 items.forEach(x=>track.append(card(x)));if(items.length>1){items.forEach(x=>track.append(card(x)));track.classList.add('is-moving');}
 });
});
