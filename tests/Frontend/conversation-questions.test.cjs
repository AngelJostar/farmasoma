const test=require('node:test');
const assert=require('node:assert/strict');
const {validate,payload,samePayload,length,setAction,eligibleResources}=require('../../public/js/conversation-questions.js');
const question=()=>({id:'interest',name:'Confirmar interés',body:'¿Continuamos?',enabled:true,trigger:'ai',condition:'Cuando el cliente dude.',buttons:[{id:'yes',title:'Sí, sigo buscando',action:'continue'},{id:'no',title:'Ya no busco',action:'stop'}]});
test('accepts manual, first-message and conditional questions with valid actions',()=>{for(const trigger of ['manual','first_message','ai'])assert.equal(validate([{...question(),trigger}]).length,1);assert.equal(validate([{...question(),buttons:[{id:'advisor',title:'Hablar con asesor',action:'handoff'}]}]).length,1);});
test('requires a condition for AI selection but permits manual questions without one',()=>{assert.throws(()=>validate([{...question(),condition:''}]),/cuándo/);assert.doesNotThrow(()=>validate([{...question(),trigger:'manual',condition:''}]));});
test('rejects duplicate button labels, more than three and excessive title lengths',()=>{assert.throws(()=>validate([{...question(),buttons:[{id:'a',title:'Sí',action:'continue'},{id:'b',title:' sí ',action:'stop'}]}]),/distintos/);assert.throws(()=>validate([{...question(),buttons:Array.from({length:4},(_,i)=>({id:String(i),title:String(i),action:'continue'}))}]),/entre 1 y 3/);assert.throws(()=>validate([{...question(),buttons:[{id:'a',title:'123456789012345678901',action:'continue'}]}]),/20 caracteres/);});
test('counts Unicode characters and retains approved button actions in payload',()=>{const q=question();q.buttons=[{id:'yes',title:'👍'.repeat(20),action:'continue'}];assert.equal(length(q.buttons[0].title),20);assert.doesNotThrow(()=>validate([q]));assert.deepEqual(payload(q),{question_id:q.id,body:q.body,buttons:q.buttons});});
test('payload changes when button semantics or question identity change',()=>{const original=payload(question());assert.ok(samePayload(original,payload(question())));assert.equal(samePayload(original,{...original,question_id:'other'}),false);assert.equal(samePayload(original,{...original,buttons:[{id:'yes',title:'Sí',action:'handoff'}]}),false);});
const resource=(changes={})=>({id:7,campaign_id:3,name:'Flyer',original_name:'flyer.pdf',enabled:true,auto_send:true,send_condition:'Cuando pidan el flyer.',archived:false,whatsapp_problem:null,...changes});
const resourceQuestion=()=>({...question(),buttons:[{id:'flyer',title:'Sí, quiero el flyer',action:'send_resource',resource_id:7,caption:'Aquí tienes el flyer.'}]});
test('resource action requires a positive integer ID and nonempty caption within WhatsApp limit',()=>{
    assert.doesNotThrow(()=>validate([resourceQuestion()],[resource()]));
    for(const resource_id of [null,'7',0,-1,1.5]){const q=resourceQuestion();q.buttons[0].resource_id=resource_id;assert.throws(()=>validate([q]),/selecciona el archivo/);}
    for(const caption of ['', ' ', null, 'a'.repeat(1025)]){const q=resourceQuestion();q.buttons[0].caption=caption;assert.throws(()=>validate([q]),/acompañamiento/);}
    const q=resourceQuestion();q.buttons[0].caption='😀'.repeat(1024);assert.doesNotThrow(()=>validate([q]));
});
test('resource choices exclude another campaign, archives and every unapproved or unavailable file',()=>{
    const invalid=[{campaign_id:4},{enabled:false},{auto_send:false},{send_condition:' '},{archived:true},{whatsapp_problem:'Archivo ausente.'},{can_send:false},{id:'7'}].map(change=>resource(change));
    assert.deepEqual(eligibleResources([resource(),...invalid],3),[resource()]);
    assert.throws(()=>validate([resourceQuestion()],[]),/ya no está disponible/);
});
test('changing away from sending a file removes its configuration and choosing it never assigns a file',()=>{
    const option={id:'yes',title:'Sí',action:'continue'};setAction(option,'send_resource');assert.equal(option.resource_id,null);assert.equal(option.caption,'Te comparto el archivo con más información.');
    option.resource_id=7;option.caption='Texto específico';setAction(option,'send_resource');assert.equal(option.resource_id,7);assert.equal(option.caption,'Texto específico');
    setAction(option,'handoff');assert.deepEqual(option,{id:'yes',title:'Sí',action:'handoff'});
});
test('composer payload preserves file semantics for idempotency but strips private or unrelated fields',()=>{
    const q=resourceQuestion();q.buttons[0].checksum='private';q.buttons[0].path='/private/file';
    const original=payload(q);assert.deepEqual(original.buttons[0],{id:'flyer',title:'Sí, quiero el flyer',action:'send_resource',resource_id:7,caption:'Aquí tienes el flyer.'});
    q.buttons[0].caption='Otro texto';assert.equal(samePayload(original,payload(q)),false);q.buttons[0].caption=original.buttons[0].caption;q.buttons[0].resource_id=8;assert.equal(samePayload(original,payload(q)),false);
    q.buttons[0].action='continue';assert.deepEqual(payload(q).buttons[0],{id:'flyer',title:'Sí, quiero el flyer',action:'continue'});
});

const fs=require('node:fs');const vm=require('node:vm');const path=require('node:path');const {webcrypto}=require('node:crypto');
const source=fs.readFileSync(path.join(__dirname,'../../public/js/conversation-questions.js'),'utf8');
class Element{
    constructor(tag='DIV'){Object.assign(this,{tagName:tag,childNodes:[],dataset:{},attributes:{},listeners:{},textContent:'',value:'',disabled:false,hidden:false,required:false});}
    append(...children){this.childNodes.push(...children);}
    replaceChildren(...children){this.childNodes=[...children];}
    setAttribute(key,value){this.attributes[key]=String(value);}
    addEventListener(type,fn){(this.listeners[type]??=[]).push(fn);}
    async dispatch(type){for(const fn of this.listeners[type]??[])await fn({preventDefault(){},stopPropagation(){}});}
    querySelector(selector){return this.selectors?.[selector]??null;}
    focus(){}
}
function nodes(root){return [root,...root.childNodes.flatMap(nodes)];}
function fixture(initial=resourceQuestion()){
    const editor=new Element();editor.dataset={campaignId:'3',resourceIndexUrl:'/marketing/campaigns/3/resources'};
    const value=new Element('INPUT');value.value=JSON.stringify([initial]);const list=new Element();const examples=new Element();examples.textContent='[]';const catalog=new Element();catalog.textContent=JSON.stringify([resource()]);
    editor.selectors={'[data-questions-value]':value,'[data-question-edit-list]':list,'[data-questions-empty]':new Element(),'[data-new-question]':new Element('BUTTON'),'[data-add-question-examples]':new Element('BUTTON'),'[data-question-examples]':examples,'[data-question-resources]':catalog};
    const listeners={};const window={location:{origin:'http://127.0.0.1:8001'}};
    const document={querySelector:selector=>selector==='[data-questions-editor]'?editor:null,getElementById(){return null;},createElement:tag=>new Element(tag.toUpperCase()),createTextNode:text=>Object.assign(new Element('#TEXT'),{textContent:text}),addEventListener(type,fn){(listeners[type]??=[]).push(fn);}};
    vm.runInNewContext(source,{document,window,crypto:webcrypto,URL,AbortController,setTimeout,clearTimeout,Event,fetch:async()=>({ok:true,status:200,json:async()=>({resources:[resource({name:'Flyer actualizado'})]})})});
    return {editor,list,value,api:window.FarmasomaQuestions,update(campaignId,resources){for(const fn of listeners['farmasoma:resources-updated']??[])fn({detail:{campaignId,resources}});},find(predicate){return nodes(list).find(predicate);}};
}
test('live resource catalog refresh preserves question edits and caption while refusing another campaign',async()=>{
    const page=fixture();const file=page.find(node=>node.dataset.questionResource==='flyer');const caption=page.find(node=>node.dataset.resourceCaption==='flyer');
    caption.value='Mi texto aún sin guardar';await caption.dispatch('input');const pending=page.value.value;
    page.update(4,[resource({id:9,campaign_id:4})]);assert.equal(file.childNodes.length,2);assert.equal(file.value,'7');assert.equal(page.value.value,pending);
    page.update(3,[]);assert.equal(file.value,'7');assert.match(file.childNodes[1].textContent,/no disponible/);assert.equal(caption.value,'Mi texto aún sin guardar');assert.equal(page.value.value,pending);assert.throws(()=>page.api.validateSettings(),/no está disponible/);
    page.update(3,[resource()]);assert.doesNotThrow(()=>page.api.validateSettings());assert.equal(caption.value,'Mi texto aún sin guardar');
});
test('file-specific fields appear on action change and clear from saved question when action changes back',async()=>{
    const page=fixture(question());const action=page.find(node=>node.tagName==='SELECT'&&node.childNodes.some(option=>option.value==='send_resource'));const file=page.find(node=>node.dataset.questionResource==='yes');const caption=page.find(node=>node.dataset.resourceCaption==='yes');
    assert.equal(file.disabled,true);action.value='send_resource';await action.dispatch('change');assert.equal(file.disabled,false);assert.equal(caption.value,'Te comparto el archivo con más información.');assert.equal(file.value,'');
    file.value='7';await file.dispatch('change');assert.equal(JSON.parse(page.value.value)[0].buttons[0].resource_id,7);assert.doesNotThrow(()=>page.api.validateSettings());
    action.value='continue';await action.dispatch('change');assert.equal(file.disabled,true);assert.equal(caption.disabled,true);assert.equal(Object.hasOwn(JSON.parse(page.value.value)[0].buttons[0],'resource_id'),false);assert.equal(Object.hasOwn(JSON.parse(page.value.value)[0].buttons[0],'caption'),false);
});
test('manual catalog refresh keeps the chosen file and unsaved question configuration',async()=>{
    const page=fixture();const caption=page.find(node=>node.dataset.resourceCaption==='flyer');caption.value='Texto pendiente';await caption.dispatch('input');const pending=page.value.value;
    await page.find(node=>node.tagName==='BUTTON'&&node.textContent==='Actualizar archivos').dispatch('click');
    const file=page.find(node=>node.dataset.questionResource==='flyer');assert.equal(file.value,'7');assert.match(file.childNodes[1].textContent,/Flyer actualizado/);assert.equal(caption.value,'Texto pendiente');assert.equal(page.value.value,pending);
});
