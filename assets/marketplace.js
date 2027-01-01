document.addEventListener('DOMContentLoaded', async () => {
 const list=document.getElementById('product-list');
 const params=new URLSearchParams(location.search);
 let products=[];
 try{const r=await fetch('api/index.php?action=public_products');if(!r.ok)throw 0;const d=await r.json();products=d.products||[];}
 catch(e){}
 if(list){
  const slug=list.dataset.category;const rows=products.filter(p=>p.category===slug);const count=document.getElementById('listing-count');if(count)count.textContent=`${rows.length} ${rows.length===1?'product':'products'}`;
  if(!rows.length){document.getElementById('empty-state')?.classList.remove('d-none');}
  rows.forEach(p=>{const col=document.createElement('div');col.className='col-md-6 col-lg-4';const card=document.createElement('article');card.className='catalogue-card';const img=document.createElement('img');img.src=p.image||'assets/isoko-icon.jpg';img.alt=p.name||p.title;img.loading='lazy';const body=document.createElement('div');body.className='catalogue-card-body';const h=document.createElement('h3');h.textContent=p.name||p.title;const desc=document.createElement('p');desc.textContent=p.description||'';const a=document.createElement('a');a.className='btn-main';a.textContent='Make an enquiry →';a.href=`product-enquiry.html?product_id=${encodeURIComponent(p.id)}&category=${encodeURIComponent(slug)}`;body.append(h,desc,a);card.append(img,body);col.append(card);list.append(col);});
 }
 const content=document.getElementById('product-enquiry-content');
 if(content){
  let product=products.find(p=>String(p.id)===String(params.get('product_id')));
  if(!product){document.getElementById('product-loading')?.classList.add('d-none');document.getElementById('product-not-found')?.classList.remove('d-none');return;}
  const categoryNames={'agricultural-produce':'Agricultural Produce','seeds-seedlings':'Seeds & Seedlings','fertilizers-crop-inputs':'Fertilizers & Crop Inputs','farming-tools-equipment':'Farming Tools & Equipment'};
  document.getElementById('enquiry-product-image').src=product.image||'assets/isoko-icon.jpg';document.getElementById('enquiry-product-name').textContent=product.name||product.title;document.getElementById('enquiry-product-description').textContent=product.description||'';document.getElementById('enquiry-category').textContent=categoryNames[product.category]||product.category;document.getElementById('enquiry-product-id').value=product.id;document.getElementById('enquiry-product-hidden').value=product.name||product.title;document.getElementById('enquiry-category-hidden').value=product.category;document.getElementById('product-loading')?.classList.add('d-none');content.classList.remove('d-none');
 }
});
