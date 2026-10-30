(() => {
    const composer=document.querySelector('[data-conversation-composer]');
    const settings=document.querySelector('[data-agent-settings-form]');
    const feedback=document.getElementById('conversation-feedback');
    const replaceDialog=document.getElementById('conversation-replace-draft');
    const modeDialog=document.getElementById('conversation-mode-dialog');
    const modeForm=document.querySelector('[data-conversation-mode-form]');
    let modeButtons=[...document.querySelectorAll('[data-conversation-mode]')];
    const boundModeButtons=new WeakSet();
    const modeLabels={automatic:'Automático',supervised:'Supervisado',off:'IA desactivada'};
    const attentionDescriptions={
        per_conversation:'Conserva el modo elegido en cada conversación.',
        automatic:'La IA responderá sola a los mensajes nuevos de las conversaciones de esta campaña.',
        supervised:'Las respuestas de IA se revisan y envían por una persona en las conversaciones de esta campaña.',
        off:'Desactiva las respuestas de IA en las conversaciones de esta campaña. Puedes responder manualmente.'
    };
    const attentionSelect=settings?.querySelector('[name="attention_mode"]');
    function describeAttentionMode(){
        const help=settings?.querySelector('[data-attention-mode-help]');
        if(help)help.textContent=attentionDescriptions[attentionSelect?.value]||attentionDescriptions.per_conversation;
    }
    attentionSelect?.addEventListener('change',describeAttentionMode);
    describeAttentionMode();
    let modeOpener=null;
    if(!feedback)return;
    const body=composer?.elements.namedItem('body');
    const draftId=composer?.elements.namedItem('draft_id');
    const requestId=composer?.elements.namedItem('request_id');
    const questionId=composer?.elements.namedItem('question_id');
    const questions=window.FarmasomaQuestions;
    const attachmentPreview=composer?.querySelector('[data-attachment-preview]');
    let selectedAttachment=null,attachmentDraftId='';
    let working=false;
    const storageKey=composer?`farmasoma:reply-requests:${composer.dataset.userId}:${composer.dataset.conversationId}`:null;
    const reservations=Object.create(null);
    let storageReady=true;
    if(storageKey){
        try{
            const saved=JSON.parse(sessionStorage.getItem(storageKey)||'{}');
            if(saved&&typeof saved==='object'&&!Array.isArray(saved)){
                Object.entries(saved).forEach(([hash,record])=>{
                    if(/^[a-f0-9]{64}$/.test(hash)&&record&&/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i.test(record.id)&&/^[0-9]*$/.test(String(record.draftId??''))){
                        reservations[hash]={id:record.id,draftId:String(record.draftId??'')};
                        if(Number.isSafeInteger(record.attachmentId)&&record.attachmentId>0&&/^[a-f0-9]{64}$/.test(record.textHash||''))Object.assign(reservations[hash],{attachmentId:record.attachmentId,textHash:record.textHash});
                    }
                });
            }
        }catch{storageReady=false;}
        const settled=new Set([...document.querySelectorAll('[data-own-send-request]')]
            .filter(message=>['sent','delivered','read','failed'].includes(message.dataset.ownSendStatus))
            .map(message=>message.dataset.ownSendRequest));
        let changed=false;
        Object.entries(reservations).forEach(([hash,record])=>{if(settled.has(record.id)){delete reservations[hash];changed=true;}});
        if(changed)persistReservations();
    }
    function persistReservations(){
        if(!storageKey)return;
        try{
            if(Object.keys(reservations).length)sessionStorage.setItem(storageKey,JSON.stringify(reservations));
            else sessionStorage.removeItem(storageKey);
            storageReady=true;
        }catch{storageReady=false;}
    }
    async function bodyHash(text){
        try{
            const digest=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(text));
            return [...new Uint8Array(digest)].map(value=>value.toString(16).padStart(2,'0')).join('');
        }catch{throw new Error('No se pudo preparar una referencia segura para este envío. Tu texto sigue aquí.');}
    }

    function notice(title,message,focusAfter=null){
        feedback.querySelector('#conversation-feedback-title').textContent=title;
        feedback.querySelector('#conversation-feedback-body').textContent=message;
        if(!feedback.open)feedback.showModal();
        if(focusAfter)feedback.addEventListener('close',()=>focusAfter.focus(),{once:true});
    }
    function startWork(form,button,label){
        if(working||settings?.getAttribute('aria-busy')==='true')return null;
        working=true;
        if(document.dispatchEvent)document.dispatchEvent(new Event('farmasoma:conversation-mutating'));
        form.setAttribute('aria-busy','true');
        const controls=[...document.querySelectorAll('[data-conversation-composer] button,[data-agent-settings-form] button,[data-agent-settings-form] input,[data-agent-settings-form] textarea,[data-agent-settings-form] select,#conversation-agent-settings [data-dialog-close],[data-dialog-open="conversation-agent-settings"],[data-conversation-mode],#conversation-mode-dialog button,#conversation-mode-dialog input')];
        const states=controls.map(control=>[control,control.disabled]);
        controls.forEach(control=>{control.disabled=true;});
        const editors=[...(settings?.querySelectorAll('[data-instructions-content]')??[])].map(editor=>[editor,editor.getAttribute('contenteditable'),editor.getAttribute('aria-disabled')]);
        editors.forEach(([editor])=>{editor.setAttribute('contenteditable','false');editor.setAttribute('aria-disabled','true');});
        const readOnly=body?.readOnly;
        if(body)body.readOnly=true;
        const original=button?.textContent;
        if(button&&label)button.textContent=label;
        return ()=>{
            working=false;
            form.removeAttribute('aria-busy');
            states.forEach(([control,disabled])=>{control.disabled=disabled;});
            editors.forEach(([editor,editable,disabled])=>{editor.setAttribute('contenteditable',editable??'true');if(disabled===null)editor.removeAttribute('aria-disabled');else editor.setAttribute('aria-disabled',disabled);});
            if(body)body.readOnly=readOnly;
            if(button&&label)button.textContent=original;
        };
    }
    function failureMessage(response,result){
        if(response.status===401||response.status===419)return 'Tu sesión expiró. Inicia sesión nuevamente antes de continuar. Tu texto sigue aquí.';
        if(response.status===403)return 'Tu cuenta no tiene permiso para realizar esta acción.';
        const errors=result?.errors?Object.values(result.errors).flat().filter(value=>typeof value==='string'):[];
        if(errors.length)return [...new Set(errors)].join('\n');
        return typeof result?.message==='string'?result.message:'No se pudo confirmar la operación. Actualiza la conversación para revisar su estado.';
    }
    async function request(url,data){
        let response;
        try{
            response=await fetch(url,{method:'POST',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin',body:data});
        }catch{
            const error=new Error('Se perdió la conexión. Tus datos siguen aquí. No se pudo confirmar la operación.');
            error.status=0;
            throw error;
        }
        const result=await response.json().catch(()=>null);
        if(!response.ok||!result){
            const error=new Error(failureMessage(response,result));
            error.status=response.ok?0:response.status;
            error.result=result;
            throw error;
        }
        return result;
    }
    function newRequestId(){
        if(crypto.randomUUID)return crypto.randomUUID();
        const bytes=crypto.getRandomValues(new Uint8Array(16));
        bytes[6]=(bytes[6]&15)|64;bytes[8]=(bytes[8]&63)|128;
        const hex=[...bytes].map(value=>value.toString(16).padStart(2,'0')).join('');
        return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
    }
    function updateCount(){
        const count=composer?.querySelector('[data-reply-count]');
        if(count)count.textContent=`${[...body.value].length} / ${body.maxLength>0?body.maxLength:4096}`;
    }
    function attachmentPayload(value){
        if(value===null||value===undefined)return null;
        if(!Number.isSafeInteger(value.resource_id)||value.resource_id<1||typeof value.name!=='string'||!value.name.trim()||typeof value.original_name!=='string'||!value.original_name.trim()||!['application/pdf','image/jpeg','image/png'].includes(value.mime_type)||!Number.isSafeInteger(value.size)||value.size<1||value.size>(value.mime_type==='application/pdf'?10:5)*1048576)throw Error('El archivo de la sugerencia no está disponible. Pide una nueva sugerencia.');
        return {resource_id:value.resource_id,name:value.name,original_name:value.original_name,mime_type:value.mime_type,size:value.size};
    }
    function setAttachment(value,draft=''){
        selectedAttachment=value;attachmentDraftId=value?String(draft):'';
        if(attachmentPreview){
            attachmentPreview.hidden=!value;
            if(value){attachmentPreview.querySelector('[data-attachment-name]').textContent=value.name;attachmentPreview.querySelector('[data-attachment-details]').textContent=`${value.original_name} · ${Math.ceil(value.size/1024).toLocaleString('es-MX')} KB`;attachmentPreview.querySelector('[data-attachment-help]').textContent='Este archivo se enviará junto con el texto al aprobar la respuesta.';}
        }
        if(body)body.maxLength=value||questionId?.value?1024:4096;
        updateCount();
    }
    body?.addEventListener('input',()=>{if(selectedAttachment&&questionId?.value)setAttachment(null);updateCount();});
    composer?.querySelector('[data-remove-attachment]')?.addEventListener('click',()=>{
        if(working)return;setAttachment(null);draftId.value='';requestId.value='';composer.querySelector('[data-agent-draft-label]').hidden=true;body.focus();
    });

    settings?.addEventListener('submit',async event=>{
        event.preventDefault();
        if(working)return;
        try{questions?.validateSettings();}catch(error){notice('Revisa las preguntas',error.message);return;}
        const data=new FormData(settings);
        const done=startWork(settings,settings.querySelector('button[type="submit"]'),'Guardando…');
        if(!done)return;
        let result=null;let error=null;
        try{result=await request(settings.action,data);}catch(caught){error=caught;}finally{done();}
        if(error){notice('No se pudo guardar el agente',error.message);return;}
        const enabled=typeof result.enabled==='boolean'?result.enabled:data.getAll('enabled').includes('1');
        const attentionMode=Object.hasOwn(attentionDescriptions,result.attention_mode)?result.attention_mode:(data.get('attention_mode')||'per_conversation');
        if(composer&&composer.dataset.campaignId===settings.dataset.campaignId)composer.dataset.agentEnabled=enabled?'1':'0';
        const affected=modeButtons.filter(button=>button.dataset.campaignId===settings.dataset.campaignId);
        affected.forEach(button=>{
            button.dataset.attentionMode=attentionMode;
            const state=result.conversation_modes?.[button.dataset.conversationId];
            if(state&&Object.hasOwn(modeLabels,state.mode))applyMode(button.dataset.conversationId,state.mode);
            else applyMode(button.dataset.conversationId,enabled?(button.dataset.agentSavedMode||'off'):'off',!enabled);
        });
        if(composer&&composer.dataset.campaignId===settings.dataset.campaignId&&Array.isArray(result.questions))questions?.updateChoices(result.questions);
        if(attentionSelect)attentionSelect.value=attentionMode;
        describeAttentionMode();
        settings.closest('dialog').close();
    },true);

    async function suggest(confirmed=false){
        if(!composer||working)return;
        if(composer.dataset.agentMode&&composer.dataset.agentMode!=='supervised'){notice('Modo de IA','Selecciona Supervisado para pedir una sugerencia que puedas revisar antes de enviarla.',body);return;}
        if(composer.dataset.agentReady!=='1'&&composer.dataset.resourceChoiceReady!=='1'){notice('Pendiente de conexión','Falta configurar la clave de OpenAI para generar sugerencias. Puedes seguir escribiendo respuestas manuales.',body);return;}
        if(composer.dataset.agentEnabled!=='1'){notice('Agente deshabilitado','Habilita las sugerencias en Configurar agente para esta campaña.',body);return;}
        if(composer.dataset.agentPaused==='1'){notice('Sugerencias pausadas','Reanuda las sugerencias de esta conversación para solicitar una respuesta.',body);return;}
        if(body.value.trim()&&!confirmed){replaceDialog.showModal();return;}
        const data=new FormData();
        data.set('_token',composer.elements.namedItem('_token').value);
        const done=startWork(composer,composer.querySelector('[data-suggest-reply]'),'Preparando…');
        if(!done)return;
        let result=null;let error=null;
        try{
            result=await request(composer.dataset.draftUrl,data);
            result.attachment=attachmentPayload(result.attachment);
            if(typeof result.body!=='string'||!result.body.trim()||[...result.body].length>(result.attachment?1024:4096)||!result.draft_id||(result.attachment&&result.interactive))throw new Error('La sugerencia no se pudo preparar. Tu respuesta anterior se conserva.');
        }catch(caught){error=caught;}finally{done();}
        if(error){notice('No se pudo generar la sugerencia',error.message,body);return;}
        try{questions?.applyInteractive(result.interactive??null,result.body);}catch(error){notice('No se pudo preparar la sugerencia',error.message,body);return;}
        body.value=result.body;
        draftId.value=String(result.draft_id);
        requestId.value='';setAttachment(result.attachment,String(result.draft_id));
        composer.querySelector('[data-agent-draft-label]').hidden=false;
        updateCount();body.focus();
    }
    composer?.querySelector('[data-suggest-reply]')?.addEventListener('click',()=>suggest());
    replaceDialog?.querySelector('[data-confirm-replace]')?.addEventListener('click',()=>{replaceDialog.close();suggest(true);});

    function applyMode(conversationId,mode,remember=true){
        if(!Object.hasOwn(modeLabels,mode))return;
        modeButtons.filter(button=>button.dataset.conversationId===String(conversationId)).forEach(button=>{
            button.dataset.agentMode=mode;
            if(remember)button.dataset.agentSavedMode=mode;
            const label=button.querySelector('[data-mode-label]');
            if(label)label.textContent=modeLabels[mode];
            button.querySelectorAll('[data-mode-icon]').forEach(icon=>{icon.hidden=icon.dataset.modeIcon!==mode;});
            button.setAttribute('aria-label',`Modo de IA de ${button.dataset.contactName}: ${modeLabels[mode]}`);
            button.setAttribute('title',`${modeLabels[mode]} · Cambiar modo de IA`);
        });
        if(composer?.dataset.conversationId===String(conversationId)){
            composer.dataset.agentMode=mode;
            composer.dataset.agentPaused=mode==='off'?'1':'0';
            const suggestButton=composer.querySelector('[data-suggest-reply]');
            if(suggestButton)suggestButton.hidden=mode!=='supervised';
            const takeButton=composer.querySelector('[data-agent-action="take"]');
            if(takeButton){
                const assigned=composer.dataset.assignedToCurrentUser==='1';
                const pending=Boolean(composer.dataset.handoffRequestId);
                takeButton.disabled=assigned&&mode==='off'&&!pending;
                takeButton.textContent=pending?'Tomar conversación':(assigned?(mode==='off'?'Asignada a mí':'Atender manualmente'):'Tomar conversación');
            }
        }
    }
    function bindModeButtons(){
        modeButtons.forEach(button=>{
        if(boundModeButtons.has(button))return;
        boundModeButtons.add(button);
        button.addEventListener('click',()=>{
        if(working||button.disabled||!modeDialog||!modeForm)return;
        if(button.dataset.attentionMode&&button.dataset.attentionMode!=='per_conversation'){
            notice('Modo definido para la campaña','Para cambiar el modo individual, abre su campaña y elige Por conversación en Configurar agente.',button);
            return;
        }
        modeOpener=button;
        modeForm.action=button.dataset.agentUrl;
        modeForm.dataset.conversationId=button.dataset.conversationId;
        modeDialog.querySelector('#conversation-mode-contact').textContent=button.dataset.contactName;
        modeForm.querySelectorAll('input[name="mode"]').forEach(option=>{option.checked=option.value===button.dataset.agentMode;});
        modeDialog.showModal();
        });
        });
    }
    bindModeButtons();
    document.addEventListener?.('farmasoma:conversations-refreshed',event=>{
        modeButtons=[...document.querySelectorAll('[data-conversation-mode]')];
        bindModeButtons();
        const state=event.detail?.composerState;
        if(composer&&state?.conversationId===composer.dataset.conversationId){
            ['agentReady','resourceChoiceReady','replyReady','agentEnabled','assignedToCurrentUser','handoffRequestId'].forEach(key=>{
                if(typeof state[key]==='string')composer.dataset[key]=state[key];
            });
            if(typeof state.questions==='string')questions?.refreshChoices(state.questions);
            applyMode(composer.dataset.conversationId,state.agentMode);
            const button=composer.querySelector('[data-conversation-mode]');
            if(button&&event.detail.modeState){
                ['attentionMode','agentSavedMode'].forEach(key=>{
                    if(typeof event.detail.modeState[key]==='string')button.dataset[key]=event.detail.modeState[key];
                });
            }
        }
    });
    modeDialog?.addEventListener('close',()=>modeOpener?.focus());
    modeForm?.addEventListener('submit',async event=>{
        event.preventDefault();
        if(working)return;
        const data=new FormData(modeForm);
        const selectedMode=data.get('mode');
        if(!Object.hasOwn(modeLabels,selectedMode))return;
        data.set('_method','PATCH');
        const done=startWork(modeForm,modeForm.querySelector('button[type="submit"]'),'Guardando…');
        if(!done)return;
        let result=null;let error=null;
        try{
            result=await request(modeForm.action,data);
            if(!Object.hasOwn(modeLabels,result.mode))throw new Error('No se pudo confirmar el modo. Actualiza la conversación para revisar su estado.');
        }catch(caught){error=caught;}finally{done();}
        if(error){notice('No se pudo cambiar el modo de IA',error.message);return;}
        applyMode(modeForm.dataset.conversationId,result.mode);
        modeDialog.close();
    },true);

    composer?.querySelectorAll('[data-agent-action]').forEach(button=>button.addEventListener('click',async()=>{
        if(working)return;
        const action=button.dataset.agentAction;
        const data=new FormData();
        data.set('_token',composer.elements.namedItem('_token').value);
        data.set('_method','PATCH');data.set('action',action);
        const done=startWork(composer,button,'Actualizando…');
        if(!done)return;
        let result=null;let error=null;
        try{result=await request(composer.dataset.agentUrl,data);}catch(caught){error=caught;}finally{done();}
        if(error){notice('No se pudo actualizar la conversación',error.message);return;}
        const mode=result.mode||(action==='resume'?'supervised':'off');
        if(action==='take'){
            composer.dataset.assignedToCurrentUser='1';
            composer.dataset.handoffRequestId='';
            document.dispatchEvent(new CustomEvent('farmasoma:human-handoff-taken',{detail:{conversationId:composer.dataset.conversationId}}));
        }
        applyMode(composer.dataset.conversationId,mode);
        const pauseButton=composer.querySelector('[data-agent-action="pause"],[data-agent-action="resume"]');
        if(pauseButton){
            const paused=mode==='off';
            pauseButton.dataset.agentAction=paused?'resume':'pause';
            pauseButton.setAttribute('aria-pressed',String(paused));
            pauseButton.textContent=paused?'Reanudar sugerencias':'Pausar sugerencias';
        }
        if(action==='take'){
            const advisor=document.querySelector('[data-conversation-advisor]');
            if(advisor)advisor.textContent=composer.dataset.currentUser;
        }
    }));

    composer?.addEventListener('submit',async event=>{
        event.preventDefault();
        if(working)return;
        const text=body.value.trim();
        if(!text){notice('Escribe una respuesta','Agrega el texto que quieres enviar por WhatsApp.',body);return;}
        if(selectedAttachment&&(!draftId.value||draftId.value!==attachmentDraftId||questionId?.value)){notice('Revisa el archivo','Pide una nueva sugerencia para volver a enviar este archivo, o quítalo si quieres enviar solamente el texto.',body);return;}
        const textLimit=selectedAttachment?1024:4096;
        if([...text].length>textLimit){notice('Respuesta demasiado larga',`La respuesta ${selectedAttachment?'con archivo ':''}admite hasta ${textLimit} caracteres.`,body);return;}
        try{questions?.validateSelection();}catch(error){notice('Revisa las opciones',error.message,body);return;}
        if(composer.dataset.replyReady!=='1'){notice('WhatsApp pendiente de conexión','La conexión para enviar respuestas aún no está disponible. Tu texto sigue aquí.',body);return;}
        const done=startWork(composer,composer.querySelector('button[type="submit"]'),'Enviando…');
        if(!done)return;
        let hash=null;let result=null;let error=null;
        try{
            const textHash=await bodyHash(text);
            if(!selectedAttachment&&!questionId?.value&&Object.values(reservations).some(record=>record.attachmentId&&record.textHash===textHash))throw Error('Hay un envío con archivo pendiente de confirmar para este texto. Actualiza la conversación y revisa su estado antes de preparar otro envío.');
            hash=selectedAttachment?await bodyHash(JSON.stringify({body:text,attachment:selectedAttachment.resource_id,draft:attachmentDraftId})):(questionId?.value?await bodyHash(JSON.stringify({body:text,question:questions?.selectedPayload()??{question_id:questionId.value}})):textHash);
            // Persist only an opaque reference and text digest, never the message or credentials.
            const reservation=reservations[hash]??{id:newRequestId(),draftId:draftId.value};
            if(selectedAttachment)Object.assign(reservation,{attachmentId:selectedAttachment.resource_id,textHash});
            reservations[hash]=reservation;
            persistReservations();
            requestId.value=reservation.id;
            const data=new FormData(composer);
            data.set('body',text);data.set('request_id',reservation.id);data.set('draft_id',reservation.draftId);
            result=await request(composer.action,data);
        }catch(caught){error=caught;}finally{done();}
        if(error){
            const failed=error.result?.delivery_status==='failed';
            if(failed){
                if(hash){delete reservations[hash];persistReservations();}
                requestId.value='';draftId.value='';composer.querySelector('[data-agent-draft-label]').hidden=true;
                if(selectedAttachment&&attachmentPreview)attachmentPreview.querySelector('[data-attachment-help]').textContent='El envío falló. Pide una nueva sugerencia antes de volver a enviar este archivo.';
            }
            const warning=!storageReady&&hash&&!failed?' Mantén esta página abierta mientras el envío siga sin confirmar; este navegador no pudo conservar su referencia para una recarga.':'';
            notice('No se pudo confirmar el envío',error.message+warning,body);return;
        }
        if(['sent','delivered','read','failed'].includes(result.delivery_status)){
            delete reservations[hash];persistReservations();
        }else if(!storageReady){
            notice('Envío pendiente de confirmar','Mantén esta página abierta mientras el envío siga en proceso. Este navegador no pudo conservar su referencia para una recarga.',body);return;
        }
        window.location.reload();
    },true);
})();
