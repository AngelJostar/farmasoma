(() => {
    const length=value=>[...String(value??'')].length;
    const clone=value=>JSON.parse(JSON.stringify(value));
    const actions={continue:'Continuar con IA',handoff:'Canalizar a un asesor',stop:'Desactivar IA',send_resource:'Enviar archivo'};
    const defaultCaption='Te comparto el archivo con más información.';
    const triggers={manual:'Solo envío manual',first_message:'Primer mensaje del cliente',ai:'Cuando lo indique la IA'};
    function parse(value){try{const result=JSON.parse(value||'[]');return Array.isArray(result)?result:[];}catch{return [];}}
    function buttonPayload(button){const result={id:button.id,title:button.title,action:button.action};if(button.action==='send_resource')Object.assign(result,{resource_id:button.resource_id,caption:button.caption});return result;}
    function payload(question){return {question_id:question.id,body:question.body,buttons:question.buttons.map(buttonPayload)};}
    function setAction(option,action){option.action=action;if(action==='send_resource'){if(!Number.isSafeInteger(option.resource_id)||option.resource_id<1)option.resource_id=null;if(typeof option.caption!=='string')option.caption=defaultCaption;}else{delete option.resource_id;delete option.caption;}return option;}
    function eligibleResources(resources,campaignId){return resources.filter(resource=>Number.isSafeInteger(resource.id)&&resource.id>0&&!resource.archived&&resource.enabled===true&&resource.auto_send===true&&typeof resource.send_condition==='string'&&resource.send_condition.trim()&&(!resource.campaign_id||String(resource.campaign_id)===String(campaignId))&&(Object.hasOwn(resource,'can_send')?resource.can_send===true:resource.whatsapp_problem===null));}
    function validate(questions,resources=null){
        if(questions.length>10)throw Error('Puedes guardar hasta 10 preguntas por campaña.');
        const ids=new Set();
        questions.forEach((question,index)=>{
            const prefix=`Pregunta ${index+1}: `;
            if(!question.id||ids.has(question.id))throw Error(prefix+'el identificador debe ser único.');
            ids.add(question.id);
            if(!question.name.trim()||length(question.name)>100)throw Error(prefix+'escribe un nombre de hasta 100 caracteres.');
            if(!question.body.trim()||length(question.body)>1024)throw Error(prefix+'escribe un texto de hasta 1024 caracteres.');
            if(!Object.hasOwn(triggers,question.trigger))throw Error(prefix+'elige cuándo enviarla.');
            if(question.trigger==='ai'&&!question.condition.trim())throw Error(prefix+'describe cuándo la IA debe usarla.');
            if(length(question.condition)>1000)throw Error(prefix+'la condición admite hasta 1000 caracteres.');
            if(!Array.isArray(question.buttons)||question.buttons.length<1||question.buttons.length>3)throw Error(prefix+'agrega entre 1 y 3 botones.');
            const titles=new Set(),buttonIds=new Set();
            question.buttons.forEach(button=>{
                const title=button.title.trim().toLocaleLowerCase('es');
                if(!title||length(button.title)>20)throw Error(prefix+'cada botón necesita un texto de hasta 20 caracteres.');
                if(titles.has(title)||buttonIds.has(button.id))throw Error(prefix+'los botones deben ser distintos.');
                if(!Object.hasOwn(actions,button.action))throw Error(prefix+'elige una acción para cada botón.');
                if(button.action==='send_resource'){
                    if(!Number.isSafeInteger(button.resource_id)||button.resource_id<1)throw Error(prefix+'selecciona el archivo que enviará el botón.');
                    if(typeof button.caption!=='string'||!button.caption.trim()||length(button.caption)>1024)throw Error(prefix+'escribe un texto de acompañamiento de hasta 1024 caracteres.');
                    if(resources&&!resources.some(resource=>resource.id===button.resource_id))throw Error(prefix+'el archivo del botón ya no está disponible para envío. Revisa Recursos de la IA o selecciona otro archivo.');
                }
                titles.add(title);buttonIds.add(button.id);
            });
        });
        return questions;
    }
    function samePayload(first,second){return JSON.stringify(first)===JSON.stringify(second);}
    if(typeof module==='object'&&module.exports){module.exports={validate,payload,parse,samePayload,length,setAction,eligibleResources};return;}
    const editor=document.querySelector('[data-questions-editor]');
    const composer=document.querySelector('[data-conversation-composer]');
    const body=composer?.elements.namedItem('body');
    const questionId=composer?.elements.namedItem('question_id');
    const draftId=composer?.elements.namedItem('draft_id');
    const requestId=composer?.elements.namedItem('request_id');
    const preview=composer?.querySelector('[data-question-preview]');
    const chooser=document.getElementById('conversation-options');
    let choices=parse(composer?.dataset.questions);
    let selected=null;
    const value=editor?.querySelector('[data-questions-value]');
    let questions=parse(value?.value);
    let resources=parse(editor?.querySelector('[data-question-resources]')?.textContent);
    let refreshingResources=false;
    const resourceFields=new Set();
    const unique=prefix=>`${prefix}_${crypto.randomUUID().replaceAll('-','').slice(0,20)}`;
    function el(tag,attributes={},text){const node=document.createElement(tag);Object.entries(attributes).forEach(([key,val])=>{if(key==='class')node.className=val;else if(key==='dataset')Object.assign(node.dataset,val);else if(key in node)node[key]=val;else node.setAttribute(key,val);});if(text!==undefined)node.textContent=text;return node;}
    function button(label,handler,className='btn'){const node=el('button',{type:'button',class:className},label);node.addEventListener('click',handler);return node;}
    function sync(){if(value)value.value=JSON.stringify(questions);}
    function control(label,key,item,{type='text',max,options,full=false,parseValue=value=>value}={}){
        const wrapper=el('div',{class:`m-field${full?' full':''}`});
        const id=unique('question_field');
        const input=el(options?'select':type==='textarea'?'textarea':'input',{id,class:type==='textarea'?'input m-textarea':'input'});
        if(options)Object.entries(options).forEach(([value,label])=>input.append(el('option',{value},label)));
        if(type!=='textarea'&&!options)input.type=type;
        input.value=item[key]??'';
        if(max)input.maxLength=max;
        input.addEventListener('input',()=>{item[key]=parseValue(input.value);sync();});
        input.addEventListener('change',()=>{item[key]=parseValue(input.value);sync();});
        wrapper.append(el('label',{htmlFor:id},label),input);return {wrapper,input};
    }
    function renderEditor(openId=null){
        if(!editor)return;
        resourceFields.clear();
        const list=editor.querySelector('[data-question-edit-list]');list.replaceChildren();
        editor.querySelector('[data-questions-empty]').hidden=questions.length>0;
        editor.querySelector('[data-new-question]').disabled=questions.length>=10;
        questions.forEach((question,index)=>{
            const card=el('details',{class:'m-question-editor',open:question.id===openId});
            const summary=el('summary');const heading=el('strong',{},question.name||`Pregunta ${index+1}`);const status=el('span',{class:'muted small'});
            const summaryText=el('span',{class:'m-question-summary-text'});summaryText.append(heading,status);
            const toggle=button('',event=>{event.preventDefault();event.stopPropagation();question.enabled=!question.enabled;updateEnabled();sync();},'btn m-question-enabled');
            summary.append(summaryText,toggle);card.append(summary);
            const fields=el('div',{class:'m-question-editor-body'});
            const top=el('div',{class:'m-question-editor-actions'});
            const enabled=el('input',{type:'checkbox',checked:question.enabled});
            function updateEnabled(){
                enabled.checked=question.enabled;
                toggle.textContent=question.enabled?'Activo':'Inactivo';
                toggle.dataset.enabled=String(question.enabled);
                toggle.setAttribute('aria-pressed',String(question.enabled));
                toggle.setAttribute('aria-label',`Activar pregunta: ${question.name||`Pregunta ${index+1}`}`);
                toggle.title=question.enabled?'Desactivar pregunta':'Activar pregunta';
                status.textContent=triggers[question.trigger]||'Configurar';
            }
            enabled.addEventListener('change',()=>{question.enabled=enabled.checked;updateEnabled();sync();});updateEnabled();
            const check=el('label',{class:'m-check'});check.append(enabled,document.createTextNode('Habilitada'));
            top.append(check,button('Eliminar pregunta',()=>{questions.splice(index,1);sync();renderEditor();}));fields.append(top);
            const grid=el('div',{class:'m-form-grid'});
            const name=control('Nombre para identificarla','name',question,{max:100});name.input.addEventListener('input',()=>{heading.textContent=question.name||`Pregunta ${index+1}`;updateEnabled();});
            const when=control('Cuándo usarla','trigger',question,{options:triggers});
            const text=control('Pregunta que verá el cliente (máx. 1024)','body',question,{type:'textarea',max:1024,full:true});
            const condition=control('Condición para el agente','condition',question,{type:'textarea',max:1000,full:true});condition.input.placeholder='Ej.: Después de explicar el servicio, cuando el cliente quiera saber cómo registrarse.';
            condition.wrapper.append(el('small',{class:'muted'},'Describe el momento. También puedes mencionar el nombre de esta pregunta en las instrucciones del agente.'));
            const whenHelp=el('p',{class:'muted small full'});
            function updateWhen(){condition.wrapper.hidden=question.trigger!=='ai';whenHelp.textContent=question.trigger==='first_message'?'Se utiliza ante el primer mensaje recibido en la conversación.':question.trigger==='manual'?'Estará disponible en Agregar opciones; la IA no la elegirá por sí sola.':'La IA evalúa esta condición al recibir un mensaje y puede seleccionar esta pregunta.';updateEnabled();}
            when.input.addEventListener('change',updateWhen);updateWhen();
            grid.append(name.wrapper,when.wrapper,whenHelp,text.wrapper,condition.wrapper);fields.append(grid);
            const buttons=el('div',{class:'m-question-button-fields'});buttons.append(el('p',{class:'small'},'Botones de selección · máximo 3'));
            question.buttons.forEach((option,optionIndex)=>{
                const row=el('div',{class:'m-question-button-row'});
                const title=control(`Botón ${optionIndex+1} (máx. 20)`,'title',option,{max:20});
                const action=control('Al seleccionarlo','action',option,{options:actions});
                const remove=button('×',()=>{question.buttons.splice(optionIndex,1);sync();renderEditor(question.id);});remove.setAttribute('aria-label',`Eliminar botón ${optionIndex+1}`);remove.disabled=question.buttons.length===1;
                const resourceFieldsContainer=el('div',{class:'m-question-resource-fields'});
                const resource=control('Archivo que se enviará','resource_id',option,{options:{'':'Selecciona un archivo'},full:true,parseValue:value=>value?Number(value):null});
                resource.input.dataset.questionResource=option.id;
                const resourceHelp=el('small',{class:'muted'});
                const refresh=button('Actualizar archivos',()=>refreshResources(refresh));
                const resourceTools=el('div',{class:'m-question-resource-tools'});resourceTools.append(resourceHelp,refresh);resource.wrapper.append(resourceTools);
                const caption=control('Texto de acompañamiento (máx. 1024)','caption',option,{type:'textarea',max:1024,full:true});caption.input.dataset.resourceCaption=option.id;
                resourceFieldsContainer.append(resource.wrapper,caption.wrapper);
                function updateResources(){
                    const available=eligibleResources(resources,editor.dataset.campaignId);
                    resource.input.replaceChildren(el('option',{value:''},'Selecciona un archivo'));
                    if(option.resource_id&&!available.some(item=>item.id===option.resource_id))resource.input.append(el('option',{value:String(option.resource_id),disabled:true},'Archivo no disponible · elige otro'));
                    available.forEach(item=>resource.input.append(el('option',{value:String(item.id)},`${item.name} (${item.original_name})`)));
                    resource.input.value=option.resource_id?String(option.resource_id):'';
                    resourceHelp.textContent=available.length?'Archivos activos de esta campaña con envío por IA permitido.':'No hay archivos disponibles. Sube uno en Recursos de la IA y permite que la IA lo envíe.';
                }
                function updateAction(){resourceFieldsContainer.hidden=option.action!=='send_resource';resource.input.required=option.action==='send_resource';caption.input.required=option.action==='send_resource';resource.input.disabled=option.action!=='send_resource';caption.input.disabled=option.action!=='send_resource';caption.input.value=option.caption??'';updateResources();}
                action.input.addEventListener('change',()=>{setAction(option,action.input.value);updateAction();sync();});
                resourceFields.add(updateResources);updateAction();
                row.append(title.wrapper,action.wrapper,remove,resourceFieldsContainer);buttons.append(row);
            });
            const add=button('Agregar botón',()=>{question.buttons.push({id:unique('opcion'),title:'',action:'continue'});sync();renderEditor(question.id);});add.disabled=question.buttons.length>=3;buttons.append(add);fields.append(buttons);card.append(fields);list.append(card);
        });
    }
    editor?.querySelector('[data-new-question]')?.addEventListener('click',()=>{if(questions.length>=10)return;const question={id:unique('pregunta'),name:'',body:'',enabled:true,trigger:'ai',condition:'',buttons:[{id:unique('opcion'),title:'',action:'continue'}]};questions.push(question);sync();renderEditor(question.id);});
    editor?.querySelector('[data-add-question-examples]')?.addEventListener('click',()=>{const examples=parse(editor.querySelector('[data-question-examples]').textContent);const additions=examples.filter(example=>!questions.some(question=>question.id===example.id)).slice(0,10-questions.length);questions.push(...clone(additions));sync();renderEditor(additions[0]?.id);});
    renderEditor();
    function updateResourceCatalog(next){resources=next;resourceFields.forEach(refresh=>refresh());}
    document.addEventListener('farmasoma:resources-updated',event=>{if(editor&&String(event.detail?.campaignId)===String(editor.dataset.campaignId)&&Array.isArray(event.detail?.resources))updateResourceCatalog(event.detail.resources);});
    async function refreshResources(button){
        if(!editor||refreshingResources)return;
        const controller=new AbortController();const timeout=setTimeout(()=>controller.abort(),15000);refreshingResources=true;const disabled=button.disabled;button.disabled=true;
        try{
            const url=new URL(editor.dataset.resourceIndexUrl,window.location.origin);if(url.origin!==window.location.origin)throw Error('No se pudo consultar la biblioteca de esta campaña.');
            const response=await fetch(url.href,{headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin',cache:'no-store',signal:controller.signal});const result=await response.json().catch(()=>null);
            if(!response.ok||response.redirected||!Array.isArray(result?.resources))throw Error(response.status===401||response.status===419?'Tu sesión expiró. Inicia sesión para actualizar los archivos.':'No se pudo actualizar la lista de archivos. Tus preguntas siguen aquí.');
            updateResourceCatalog(result.resources);
        }catch(error){const feedback=document.getElementById('conversation-feedback');if(feedback){feedback.querySelector('#conversation-feedback-title').textContent='No se pudieron actualizar los archivos';feedback.querySelector('#conversation-feedback-body').textContent=error.name==='AbortError'?'La consulta tardó demasiado. Intenta actualizar los archivos nuevamente.':error.message;if(!feedback.open)feedback.showModal();feedback.addEventListener('close',()=>button.focus(),{once:true});}}
        finally{clearTimeout(timeout);refreshingResources=false;button.disabled=disabled;}
    }
    function resetDraft(){if(draftId)draftId.value='';if(requestId)requestId.value='';const label=composer?.querySelector('[data-agent-draft-label]');if(label)label.hidden=true;}
    function renderPreview(){
        if(!preview)return;
        preview.hidden=!selected;
        const buttons=preview.querySelector('[data-question-preview-buttons]');buttons.replaceChildren();
        selected?.buttons.forEach(option=>buttons.append(el('span',{class:'m-question-option'},option.title)));
    }
    function applyInteractive(interactive,text){
        if(!composer)return;
        if(interactive){
            const candidate={id:interactive.question_id,name:'Pregunta',enabled:true,trigger:'manual',condition:'',body:interactive.body,buttons:interactive.buttons};
            validate([candidate]);
            if(interactive.body!==text)throw Error('El texto no coincide con las opciones. Solicita una nueva sugerencia.');
            selected=payload(candidate);questionId.value=selected.question_id;body.value=text;body.readOnly=true;body.maxLength=1024;
        }else{selected=null;questionId.value='';body.readOnly=false;body.maxLength=4096;}
        renderPreview();
    }
    function choose(question){resetDraft();applyInteractive(payload(question),question.body);body.dispatchEvent(new Event('input',{bubbles:true}));chooser.close();body.focus();}
    function renderChoices(){
        if(!chooser)return;
        const list=chooser.querySelector('[data-question-choices]');list.replaceChildren();
        const active=choices.filter(question=>question.enabled);
        chooser.querySelector('[data-question-choices-empty]').hidden=active.length>0;
        active.forEach(question=>{
            const card=el('article',{class:'m-question-choice'});card.append(el('h3',{},question.name),el('p',{class:'m-prewrap'},question.body));
            const options=el('div',{class:'m-question-buttons'});question.buttons.forEach(option=>options.append(el('span',{class:'m-question-option'},option.title)));card.append(options,button('Usar esta pregunta',()=>choose(question)));list.append(card);
        });
    }
    composer?.querySelector('[data-add-options]')?.addEventListener('click',()=>{renderChoices();chooser?.showModal();});
    composer?.querySelector('[data-remove-options]')?.addEventListener('click',()=>{resetDraft();applyInteractive(null);body.dispatchEvent(new Event('input',{bubbles:true}));body.focus();});
    chooser?.addEventListener('close',()=>composer.querySelector('[data-add-options]')?.focus());
    function updateChoices(value){choices=clone(value);if(composer)composer.dataset.questions=JSON.stringify(choices);}
    window.FarmasomaQuestions={
        validateSettings(){sync();validate(questions,eligibleResources(resources,editor?.dataset.campaignId));},
        applyInteractive,
        selectedPayload(){return selected?clone(selected):null;},
        validateSelection(){
            if(!questionId?.value)return;
            const current=choices.find(question=>question.enabled&&question.id===questionId.value);
            if(!selected||body.value.trim()!==selected.body||!current||!samePayload(payload(current),selected))throw Error('La pregunta guardada cambió o ya no está disponible. Vuelve a seleccionarla en Agregar opciones o quita las opciones para enviar texto libre.');
        },
        updateChoices,
        refreshChoices(json){updateChoices(parse(json));}
    };
})();
