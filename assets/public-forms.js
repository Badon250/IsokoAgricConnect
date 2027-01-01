document.addEventListener('DOMContentLoaded',()=>{
 document.querySelectorAll('form.isoko-enquiry').forEach(form=>{
  form.addEventListener('submit',async e=>{
   e.preventDefault();if(!form.reportValidity())return;
   const values=Object.fromEntries(new FormData(form).entries());
   const productForm=form.dataset.kind==='Individual product enquiry';
   const payload={kind:productForm?'product_enquiry':'message',...values};
   const result=form.querySelector('.form-result'),button=form.querySelector('[type=submit],button:not([type])');if(button)button.disabled=true;result.textContent='Sending…';
   try{
    const response=await fetch('api/index.php?action=submit',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
    const data=await response.json();if(!response.ok||!data.ok)throw new Error(data.error||'Submission failed');
    result.textContent=productForm?`Thank you. Your enquiry was received. Reference: ${data.reference}`:'Thank you. Your message has been received.';
    form.reset();
   }catch(err){result.textContent=err.message;}finally{if(button)button.disabled=false;}
  });
 });
});
