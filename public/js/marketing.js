(() => {
    const shell=document.querySelector('#app-shell');
    const menu=document.querySelector('#mobile-menu-toggle');
    const backdrop=document.querySelector('#sidebar-backdrop');
    const toggle=open=>{ shell.classList.toggle('mobile-open',open); menu.setAttribute('aria-expanded',String(open)); backdrop.hidden=!open; };
    menu?.addEventListener('click',()=>toggle(!shell.classList.contains('mobile-open')));
    backdrop?.addEventListener('click',()=>toggle(false));
    document.addEventListener('keydown',event=>{if(event.key==='Escape')toggle(false);});
    document.querySelectorAll('[data-dialog-open]').forEach(button=>button.addEventListener('click',event=>{
        if(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
        const dialog=document.getElementById(button.dataset.dialogOpen);
        if(dialog){event.preventDefault();dialog.showModal();}
    }));
    document.querySelectorAll('dialog').forEach(dialog=>{
        dialog.querySelectorAll('[data-dialog-close]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
        dialog.addEventListener('click',event=>{const r=dialog.getBoundingClientRect();if(!dialog.querySelector('form[aria-busy="true"]')&&event.target===dialog&&(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom))dialog.close();});
        dialog.addEventListener('cancel',event=>{if(dialog.querySelector('form[aria-busy="true"]'))event.preventDefault();});
    });
    document.querySelector('dialog[data-dialog-auto-open]')?.showModal();
    const channel=new URLSearchParams(location.search).get('channel');
    if(channel==='whatsapp')document.getElementById('channel-whatsapp')?.showModal();
    document.querySelector('[data-channel-search]')?.addEventListener('input',event=>{
        const normalize=value=>value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('es');
        const query=normalize(event.target.value);let count=0;
        document.querySelectorAll('[data-channel-name]').forEach(card=>{card.hidden=!normalize(card.dataset.channelName).includes(query);if(!card.hidden)count++;});
        document.querySelector('[data-channel-empty]').hidden=count>0;
    });
    document.querySelectorAll('[data-scroll]').forEach(button=>button.addEventListener('click',()=>document.querySelector('.marketing-company-carousel-track')?.scrollBy({left:Number(button.dataset.scroll)*300,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'})));
    document.querySelectorAll('[data-company-favorites-toggle]').forEach(button=>{
        button.addEventListener('click',()=>{
            const onlyFavorites=button.getAttribute('aria-pressed')!=='true';
            const carousel=button.closest('.marketing-company-carousel-track');
            if(!carousel)return;
            button.setAttribute('aria-pressed',String(onlyFavorites));
            let visible=0;
            carousel.querySelectorAll('[data-company-favorite-card]').forEach(card=>{
                card.hidden=onlyFavorites&&card.dataset.isFavorite!=='1';
                if(!card.hidden)visible++;
            });
            const empty=carousel.querySelector('[data-company-favorites-empty]');
            if(empty)empty.hidden=!onlyFavorites||visible>0;
        });
    });
    const company=document.querySelector('[data-company-select]');
    const campaign=document.querySelector('[data-dependent-campaign]');
    const sync=()=>{if(!company||!campaign)return;[...campaign.options].forEach(option=>{option.hidden=Boolean(option.value&&option.dataset.company!==company.value);option.disabled=option.hidden;});if(campaign.selectedOptions[0]?.disabled)campaign.value='';};
    company?.addEventListener('change',sync);sync();
    document.querySelectorAll('[data-copy]').forEach(button=>button.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(button.dataset.copy);button.textContent='Copiado';}catch{button.textContent='Selecciona y copia la URL';}}));
    const normalizeWebsite=input=>{
        const value=input.value.trim();
        input.value=value&&!/^[a-z][a-z\d+.-]*:/i.test(value)?'https://'+value.replace(/^\/\//,''):value;
    };
    document.querySelectorAll('[data-company-website]').forEach(input=>input.addEventListener('blur',()=>normalizeWebsite(input)));
    document.querySelectorAll('[data-create-form]').forEach(form=>{
        const record=form.dataset.createForm==='campaign'?{label:'la campaña',plural:'campañas registradas'}:{label:'la empresa',plural:'empresas registradas'};
        form.addEventListener('submit',async event=>{
            event.preventDefault();
            if(form.getAttribute('aria-busy')==='true')return;
            const dialog=form.closest('dialog');
            const summary=form.querySelector('[data-create-errors]');
            const submit=form.querySelector('button[type="submit"]');
            const originalLabel=submit.textContent;
            summary.hidden=true;
            form.querySelectorAll('[data-server-error]').forEach(error=>error.remove());
            form.querySelectorAll('[aria-invalid]').forEach(input=>{input.removeAttribute('aria-invalid');input.removeAttribute('aria-describedby');});
            form.querySelectorAll('[data-company-website]').forEach(normalizeWebsite);
            const data=new FormData(form);
            form.setAttribute('aria-busy','true');
            dialog.querySelectorAll('button').forEach(button=>{button.disabled=true;});
            submit.textContent='Guardando…';
            try{
                const response=await fetch(form.action,{
                    method:'POST',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:data,credentials:'same-origin'
                });
                const result=await response.json().catch(()=>null);
                if(response.ok&&result?.redirect){window.location.assign(result.redirect);return;}
                if(response.status===422&&result?.errors){
                    summary.textContent=`Revisa los campos señalados para guardar ${record.label}.`;
                    let firstInvalid=null;
                    const fieldErrors=new Map();
                    Object.entries(result.errors).forEach(([name,messages])=>{
                        const field=name.split('.')[0];
                        fieldErrors.set(field,[...(fieldErrors.get(field)||[]),...messages]);
                    });
                    fieldErrors.forEach((messages,name)=>{
                        const input=[...form.elements].find(element=>element.name===name&&element.type!=='hidden');
                        if(!input){summary.textContent+=' '+messages.join(' ');return;}
                        const error=document.createElement('small');
                        error.className='field-error';error.dataset.serverError='';error.id=input.id+'-error';
                        error.textContent=[...new Set(messages)].join(' ');
                        input.closest('.m-field')?.append(error);
                        input.setAttribute('aria-invalid','true');input.setAttribute('aria-describedby',error.id);
                        firstInvalid??=input;
                    });
                    summary.hidden=false;
                    (firstInvalid||summary).focus();
                }else{
                    summary.textContent=response.status===419||response.status===401?'Tu sesión expiró. Inicia sesión nuevamente antes de guardar.':response.status===403?`Tu cuenta no tiene permiso para guardar ${record.label}.`:`No se pudo confirmar el guardado. Revisa las ${record.plural} antes de volver a intentarlo.`;
                    summary.hidden=false;summary.focus();
                }
            }catch{
                summary.textContent=`Se perdió la conexión. Tus datos siguen aquí. Revisa las ${record.plural} antes de volver a intentar guardar.`;
                summary.hidden=false;summary.focus();
            }finally{
                form.removeAttribute('aria-busy');
                dialog.querySelectorAll('button').forEach(button=>{button.disabled=false;});
                submit.textContent=originalLabel;
            }
        });
    });
    document.querySelectorAll('form').forEach(form=>form.addEventListener('submit',event=>{if(event.defaultPrevented)return;form.querySelectorAll('button[type=submit]').forEach(button=>{button.disabled=true;});}));
})();
