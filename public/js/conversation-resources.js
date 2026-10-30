(() => {
    const allowedTypes={pdf:'application/pdf',jpg:'image/jpeg',jpeg:'image/jpeg',png:'image/png'};
    function formatBytes(bytes){const amount=Math.max(0,Number(bytes)||0);if(amount<1024)return `${amount} B`;if(amount<1048576)return `${(amount/1024).toLocaleString('es-MX',{maximumFractionDigits:1})} KB`;return `${(amount/1048576).toLocaleString('es-MX',{maximumFractionDigits:1})} MB`;}
    function validateFile(file,maxKb){
        if(!file)throw Error('Selecciona el archivo que quieres guardar.');
        const extension=String(file.name||'').split('.').pop().toLowerCase();
        if(!Object.hasOwn(allowedTypes,extension)||(file.type&&file.type!==allowedTypes[extension]))throw Error('Selecciona un archivo PDF, JPG o PNG.');
        if(!Number.isFinite(file.size)||file.size<=0)throw Error('El archivo está vacío. Selecciona otro archivo.');
        if(file.size>maxKb*1024)throw Error(`El archivo supera el límite de ${formatBytes(maxKb*1024)}.`);
        return file;
    }
    function parseArray(value){try{const result=JSON.parse(value||'[]');return Array.isArray(result)?result:[];}catch{return [];}}
    function validateSending(resource,autoSend,condition){
        if(!autoSend)return;
        if(!String(condition||'').trim())throw Error('Describe cuándo debe enviar este archivo la IA.');
        if([...String(condition)].length>1000)throw Error('La condición de envío admite hasta 1000 caracteres.');
        const mime=resource?.mime_type||resource?.type||allowedTypes[String(resource?.name||'').split('.').pop().toLowerCase()];
        const limit=mime==='application/pdf'?10*1048576:5*1048576;
        if(!['application/pdf','image/jpeg','image/png'].includes(mime)||!(resource?.size>0)||resource.size>limit)throw Error('Para enviarlo por WhatsApp, elige una imagen de hasta 5 MB o un PDF de hasta 10 MB. Puedes guardar este archivo sin permitir su envío.');
    }
    function sameOriginUrl(value,origin){const url=new URL(value,origin);if(url.origin!==new URL(origin).origin||!/^https?:$/.test(url.protocol))throw Error('La dirección del recurso no es válida.');return url.href;}
    if(typeof module==='object'&&module.exports){module.exports={formatBytes,validateFile,validateSending,parseArray,sameOriginUrl};return;}
    const section=document.querySelector('[data-agent-resources]');
    if(!section)return;
    const settings=document.querySelector('[data-agent-settings-form]');
    const editor=document.getElementById('conversation-resource-editor');
    const form=editor?.querySelector('[data-resource-form]');
    const archiveDialog=document.getElementById('conversation-resource-archive');
    const archiveForm=archiveDialog?.querySelector('[data-resource-archive-form]');
    const feedback=document.getElementById('conversation-resource-feedback');
    if(!editor||!form||!archiveDialog||!archiveForm||!feedback)return;
    const file=form.elements.namedItem('file');
    const name=form.elements.namedItem('name');
    const description=form.elements.namedItem('description');
    const enabled=form.elements.namedItem('enabled');
    const autoSend=form.elements.namedItem('auto_send');
    const sendCondition=form.elements.namedItem('send_condition');
    const uploadButton=section.querySelector('[data-resource-upload]');
    const refreshButton=section.querySelector('[data-resource-refresh]');
    const csrf=form.elements.namedItem('_token').value;
    const limits=Object.assign({max_file_kb:10240,max_files:20,max_total_kb:102400},JSON.parse(section.dataset.limits||'{}'));
    let resources=parseArray(section.querySelector('[data-resource-records]')?.textContent);
    let busy=false,editing=null,archiving=null,opener=null,uploadRequestId=crypto.randomUUID();
    const safeUrl=value=>sameOriginUrl(value,location.origin);
    function el(tag,attributes={},text){const node=document.createElement(tag);Object.entries(attributes).forEach(([key,value])=>{if(key==='class')node.className=value;else if(key==='dataset')Object.assign(node.dataset,value);else if(key in node)node[key]=value;else node.setAttribute(key,value);});if(text!==undefined)node.textContent=text;return node;}
    function button(text,callback,className='btn'){const node=el('button',{type:'button',class:className},text);node.addEventListener('click',callback);return node;}
    function blocked(){return busy||settings?.getAttribute('aria-busy')==='true';}
    function announce(text){section.querySelector('[data-resource-announcement]').textContent=text;}
    function notice(message){feedback.querySelector('#resource-feedback-message').textContent=message;if(!feedback.open)feedback.showModal();}
    function lock(formElement,submit,label){
        if(blocked())return null;
        busy=true;
        document.dispatchEvent(new Event('farmasoma:conversation-mutating'));
        const forms=[...new Set([settings,formElement].filter(Boolean))];
        const attributes=forms.map(item=>[item,item.getAttribute('aria-busy')]);
        forms.forEach(item=>item.setAttribute('aria-busy','true'));
        const controls=[...document.querySelectorAll('[data-agent-settings-form] button,[data-agent-settings-form] input,[data-agent-settings-form] textarea,[data-agent-settings-form] select,#conversation-agent-settings [data-dialog-close],#conversation-resource-editor button,#conversation-resource-editor input,#conversation-resource-editor textarea,#conversation-resource-archive button')];
        const states=controls.map(control=>[control,control.disabled]);controls.forEach(control=>control.disabled=true);
        const richEditors=[...(settings?.querySelectorAll('[data-instructions-content]')||[])].map(item=>[item,item.getAttribute('contenteditable')]);richEditors.forEach(([item])=>item.setAttribute('contenteditable','false'));
        const original=submit?.textContent;if(submit&&label)submit.textContent=label;
        return ()=>{busy=false;attributes.forEach(([item,value])=>{if(value===null)item.removeAttribute('aria-busy');else item.setAttribute('aria-busy',value);});states.forEach(([item,disabled])=>item.disabled=disabled);richEditors.forEach(([item,value])=>item.setAttribute('contenteditable',value??'true'));if(submit&&label)submit.textContent=original;render();};
    }
    settings?.addEventListener('submit',event=>{if(busy){event.preventDefault();event.stopImmediatePropagation();}},{capture:true});
    function responseError(response,result){
        if(response.status===401||response.status===419)return 'Tu sesión expiró. Inicia sesión nuevamente antes de guardar el recurso.';
        if(response.status===403)return 'Tu cuenta no tiene permiso para administrar estos recursos.';
        if(response.status===413)return `El archivo supera el tamaño que acepta el servidor. El límite de esta biblioteca es ${formatBytes(limits.max_file_kb*1024)}.`;
        const messages=result?.errors?Object.values(result.errors).flat().filter(value=>typeof value==='string'):[];
        return messages.length?[...new Set(messages)].join('\n'):result?.message||'No se pudo completar la operación del recurso.';
    }
    async function request(url,data=null){
        const controller=new AbortController();const timeout=setTimeout(()=>controller.abort(),data?60000:15000);
        try{
            let response;try{response=await fetch(safeUrl(url),{method:data?'POST':'GET',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin',cache:'no-store',body:data,signal:controller.signal});}catch{const error=Error('Se perdió la conexión. No se pudo confirmar si el recurso se guardó.');error.uncertain=Boolean(data);throw error;}
            const result=await response.json().catch(()=>null);
            if(!response.ok||response.redirected||!Array.isArray(result?.resources)){const error=Error(responseError(response,result));error.uncertain=Boolean(data)&&(response.status>=500||response.status===408||response.ok);throw error;}
            if(result.limits)Object.assign(limits,result.limits);
            resources=result.resources;render();document.dispatchEvent(new CustomEvent('farmasoma:resources-updated',{detail:{campaignId:settings?.dataset.campaignId,resources}}));return result;
        }finally{clearTimeout(timeout);}
    }
    async function mutate(url,data,formElement,submit,label,after){
        const done=lock(formElement,submit,label);if(!done)return;
        let error=null,result=null;
        try{result=await request(url,data);}catch(caught){error=caught;if(error.uncertain){try{await request(section.dataset.indexUrl);error.message+=' La lista se actualizó; revisa si el archivo ya aparece antes de volver a subirlo.';}catch{error.message+=' Usa Actualizar lista para comprobar el resultado antes de volver a intentarlo.';}}}finally{done();}
        if(error){notice(error.message);return;}
        announce(result.message||'Recurso guardado.');after?.();
    }
    function mutationData(method){const data=new FormData();data.set('_token',csrf);if(method)data.set('_method',method);return data;}
    function focusResource(id,action='edit'){section.querySelector(`[data-resource-id="${Number(id)}"][data-resource-action="${action}"]`)?.focus();}
    function resourceButton(resource,label,action,callback,className='btn'){const node=button(label,callback,className);node.dataset.resourceId=String(resource.id);node.dataset.resourceAction=action;return node;}
    function render(){
        const list=section.querySelector('[data-resource-list]'),archivedList=section.querySelector('[data-resource-archived-list]');list.replaceChildren();archivedList.replaceChildren();
        const active=resources.filter(resource=>!resource.archived),archived=resources.filter(resource=>resource.archived);
        section.querySelector('[data-resource-empty]').hidden=active.length>0;
        section.querySelector('[data-resource-archived]').hidden=archived.length===0;
        section.querySelector('[data-resource-archived-count]').textContent=`(${archived.length})`;
        const total=resources.reduce((sum,resource)=>sum+(Number(resource.size)||0),0);
        section.querySelector('[data-resource-limits]').textContent=`PDF, JPG o PNG · Hasta ${formatBytes(limits.max_file_kb*1024)} por archivo · ${active.length}/${limits.max_files} archivos · ${formatBytes(total)} de ${formatBytes(limits.max_total_kb*1024)}`;
        editor.querySelector('[data-resource-file-help]').textContent=`PDF, JPG o PNG. Máximo ${formatBytes(limits.max_file_kb*1024)} por archivo.`;
        uploadButton.disabled=busy||active.length>=limits.max_files||total>=limits.max_total_kb*1024;
        uploadButton.title=active.length>=limits.max_files?'Archiva un recurso para agregar otro.':total>=limits.max_total_kb*1024?'La biblioteca alcanzó su límite de almacenamiento.':'';
        resources.forEach(resource=>{
            const card=el('article',{class:'m-resource-card'}),kind=el('span',{class:'m-resource-kind','aria-hidden':'true'},resource.mime_type==='application/pdf'?'PDF':'IMG');
            const copy=el('div'),head=el('div',{class:'m-resource-card-head'}),titles=el('div');
            titles.append(el('h4',{},resource.name),el('div',{class:'m-resource-file-meta'},`${resource.original_name} · ${formatBytes(resource.size)}`));head.append(titles);
            if(!resource.archived){const toggle=resourceButton(resource,resource.enabled?'Activo':'Inactivo','toggle',()=>{if(blocked())return;const data=mutationData('PATCH');data.set('enabled',resource.enabled?'0':'1');mutate(resource.update_url,data,settings,toggle,'Guardando…',()=>focusResource(resource.id,'toggle'));},'btn m-resource-enabled');toggle.setAttribute('aria-pressed',String(Boolean(resource.enabled)));toggle.setAttribute('aria-label',`Activar recurso: ${resource.name}`);toggle.title=resource.enabled?'Desactivar recurso':'Activar recurso';toggle.disabled=busy;head.append(toggle);}
            copy.append(head);if(resource.description)copy.append(el('p',{},resource.description));
            if(!resource.archived){const available=resource.enabled&&resource.auto_send&&!resource.whatsapp_problem;copy.append(el('span',{class:`m-resource-send-state${available?' is-available':''}`},available?'Disponible para envío':'Solo almacenado'));if(resource.auto_send&&resource.send_condition)copy.append(el('p',{class:'m-resource-condition'},`Cuándo enviarlo: ${resource.send_condition}`));}
            const actions=el('div',{class:'m-resource-actions'});
            if(resource.archived){const restore=resourceButton(resource,'Restaurar','restore',()=>{if(blocked())return;mutate(resource.restore_url,mutationData('PATCH'),settings,restore,'Restaurando…',()=>focusResource(resource.id));});restore.disabled=busy;actions.append(restore);}
            else{
                const download=el('a',{class:'btn',href:safeUrl(resource.download_url)},'Descargar');download.setAttribute('aria-label',`Descargar ${resource.name}`);
                const edit=resourceButton(resource,'Editar','edit',()=>openEditor(resource,edit));edit.disabled=busy;
                const archive=resourceButton(resource,'Archivar','archive',()=>{if(blocked())return;archiving=resource;opener=archive;archiveDialog.querySelector('[data-resource-archive-name]').textContent=resource.name;archiveDialog.showModal();},'btn m-resource-archive-button');archive.disabled=busy;actions.append(download,edit,archive);
            }
            copy.append(actions);card.append(kind,copy);(resource.archived?archivedList:list).append(card);
        });
    }
    function openEditor(resource,source){
        if(blocked())return;editing=resource;opener=source;form.reset();uploadRequestId=crypto.randomUUID();
        file.required=!resource;file.disabled=Boolean(resource);editor.querySelector('[data-resource-file-field]').hidden=Boolean(resource);
        name.value=resource?.name||'';description.value=resource?.description||'';enabled.checked=resource?Boolean(resource.enabled):true;autoSend.checked=Boolean(resource?.auto_send);sendCondition.value=resource?.send_condition||'';describeSending();
        editor.querySelector('#resource-editor-title').textContent=resource?'Editar recurso':'Subir recurso';
        form.querySelector('[data-resource-save]').textContent=resource?'Guardar recurso':'Subir archivo';
        editor.showModal();(resource?name:file).focus();
    }
    function describeSending(){editor.querySelector('[data-resource-send-field]').hidden=!autoSend.checked;sendCondition.required=autoSend.checked;}
    autoSend.addEventListener('change',describeSending);
    file.addEventListener('change',()=>{uploadRequestId=crypto.randomUUID();if(file.files[0]&&!name.value.trim())name.value=[...file.files[0].name.replace(/\.[^.]+$/,'')].slice(0,100).join('');});
    form.addEventListener('input',()=>{uploadRequestId=crypto.randomUUID();});
    uploadButton.addEventListener('click',()=>openEditor(null,uploadButton));
    form.addEventListener('submit',event=>{
        event.preventDefault();if(blocked())return;if(!form.reportValidity())return;
        try{if(!editing)validateFile(file.files[0],limits.max_file_kb);validateSending(editing||file.files[0],autoSend.checked,sendCondition.value);}catch(error){notice(error.message);return;}
        const data=new FormData(form);data.set('enabled',enabled.checked?'1':'0');data.set('auto_send',autoSend.checked?'1':'0');data.set('send_condition',sendCondition.value.trim());data.set('name',name.value.trim());data.set('description',description.value.trim());
        if(editing){data.set('_method','PATCH');data.delete('file');}else data.set('request_id',uploadRequestId);
        mutate(editing?editing.update_url:section.dataset.storeUrl,data,form,form.querySelector('[data-resource-save]'),editing?'Guardando…':'Subiendo…',()=>{editor.close();form.reset();});
    },{capture:true});
    archiveForm.addEventListener('submit',event=>{event.preventDefault();if(blocked()||!archiving)return;mutate(archiving.delete_url,mutationData('DELETE'),archiveForm,archiveForm.querySelector('[type="submit"]'),'Archivando…',()=>{archiveDialog.close();uploadButton.focus();});},{capture:true});
    refreshButton.addEventListener('click',async()=>{const done=lock(settings,refreshButton,'Actualizando…');if(!done)return;let error=null;try{await request(section.dataset.indexUrl);}catch(caught){error=caught;}finally{done();}if(error)notice(error.message);else{announce('Lista de recursos actualizada.');refreshButton.focus();}});
    [editor,archiveDialog].forEach(dialog=>dialog.addEventListener('close',()=>{if(opener?.isConnected)opener.focus();else uploadButton.focus();}));
    render();
})();
