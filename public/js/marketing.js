(() => {
    const shell=document.querySelector('#app-shell');
    const menu=document.querySelector('#mobile-menu-toggle');
    const backdrop=document.querySelector('#sidebar-backdrop');
    const toggle=open=>{ shell.classList.toggle('mobile-open',open); menu.setAttribute('aria-expanded',String(open)); backdrop.hidden=!open; };
    menu?.addEventListener('click',()=>toggle(!shell.classList.contains('mobile-open')));
    backdrop?.addEventListener('click',()=>toggle(false));
    document.addEventListener('keydown',event=>{if(event.key==='Escape')toggle(false);});
    document.querySelectorAll('[data-dialog-open]').forEach(button=>button.addEventListener('click',()=>document.getElementById(button.dataset.dialogOpen)?.showModal()));
    document.querySelectorAll('dialog').forEach(dialog=>{
        dialog.querySelectorAll('[data-dialog-close]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
        dialog.addEventListener('click',event=>{const r=dialog.getBoundingClientRect();if(event.target===dialog&&(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom))dialog.close();});
    });
    const channel=new URLSearchParams(location.search).get('channel');
    if(channel==='whatsapp')document.getElementById('channel-whatsapp')?.showModal();
    document.querySelector('[data-channel-search]')?.addEventListener('input',event=>{
        const normalize=value=>value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('es');
        const query=normalize(event.target.value);let count=0;
        document.querySelectorAll('[data-channel-name]').forEach(card=>{card.hidden=!normalize(card.dataset.channelName).includes(query);if(!card.hidden)count++;});
        document.querySelector('[data-channel-empty]').hidden=count>0;
    });
    document.querySelectorAll('[data-scroll]').forEach(button=>button.addEventListener('click',()=>document.querySelector('.marketing-company-carousel-track')?.scrollBy({left:Number(button.dataset.scroll)*300,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'})));
    const company=document.querySelector('[data-company-select]');
    const campaign=document.querySelector('[data-dependent-campaign]');
    const sync=()=>{if(!company||!campaign)return;[...campaign.options].forEach(option=>{option.hidden=Boolean(option.value&&option.dataset.company!==company.value);option.disabled=option.hidden;});if(campaign.selectedOptions[0]?.disabled)campaign.value='';};
    company?.addEventListener('change',sync);sync();
    document.querySelectorAll('[data-copy]').forEach(button=>button.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(button.dataset.copy);button.textContent='Copiado';}catch{button.textContent='Selecciona y copia la URL';}}));
    document.querySelectorAll('form').forEach(form=>form.addEventListener('submit',()=>{form.querySelectorAll('button[type=submit]').forEach(button=>{button.disabled=true;});}));
})();
