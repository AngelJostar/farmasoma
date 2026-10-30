const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../../public/js/conversation-handoff.js'),'utf8');
class Element{
    constructor(properties={}){Object.assign(this,{listeners:{},dataset:{},hidden:false,disabled:false,open:false,isConnected:true,attributes:{},value:'',shown:0},properties);}
    addEventListener(type,fn){(this.listeners[type]??=[]).push(fn);}
    click(){for(const fn of this.listeners.click??[])fn();}
    showModal(){this.open=true;this.shown++;}
    close(){this.open=false;for(const fn of this.listeners.close??[])fn();}
    focus(){this.focused=true;}
    setAttribute(name,value){this.attributes[name]=value;}
    remove(){this.isConnected=false;}
    querySelector(selector){return this.selectors?.[selector]??null;}
    querySelectorAll(selector){return this.collections?.[selector]??[];}
}
function fixture({draft='',blocked=false,hidden=false,storage=new Map(),userId='7',requests=['14'],selected='3'}={}){
    const buttons=[];
    const make=(id,conversation='3')=>new Element({dataset:{handoffRequestId:id,conversationId:conversation,contactName:'<Contacto>',conversationUrl:`/marketing/conversations?conversation=${conversation}`}});
    requests.forEach(id=>buttons.push(make(id)));
    const root=new Element({dataset:{userId,selectedConversation:selected}});root.querySelectorAll=()=>buttons.filter(button=>button.isConnected);
    const contact=new Element(),take=new Element(),open=new Element(),close=new Element(),reply=new Element({value:draft}),control=new Element();
    const composer=new Element({dataset:{conversationId:selected}});composer.selectors={'[name="body"]':reply,'[data-agent-action="take"]':control};
    const dialog=new Element();dialog.selectors={'[data-handoff-take]':take,'[data-handoff-open]':open,'#conversation-handoff-contact':contact};dialog.collections={'[data-handoff-close]':[close]};
    const listeners={};const state={blocked,hidden,focusedInput:false,selection:'',takeCalls:0};control.addEventListener('click',()=>state.takeCalls++);
    const document={get hidden(){return state.hidden;},get activeElement(){return {matches:()=>state.focusedInput};},querySelector(selector){if(selector==='dialog[open], [aria-busy="true"]')return dialog.open||state.blocked?{}:null;return {'[data-conversation-live]':root,'#conversation-handoff-dialog':dialog,'[data-conversation-composer]':composer}[selector]??null;},addEventListener(type,fn){(listeners[type]??=[]).push(fn);}};
    vm.runInNewContext(source,{document,window:{getSelection:()=>({toString:()=>state.selection})},sessionStorage:{getItem:key=>storage.get(key),setItem:(key,value)=>storage.set(key,value)}});
    return {buttons,root,composer,dialog,contact,take,open,close,reply,control,state,storage,refresh(){for(const fn of listeners['farmasoma:conversations-refreshed']??[])fn();},add(id,conversation='3'){const button=make(id,conversation);buttons.push(button);return button;},taken(id='3'){for(const fn of listeners['farmasoma:human-handoff-taken']??[])fn({detail:{conversationId:id}});}};
}
test('request shows one closeable popup per user and request, never assigns or sends by opening',()=>{
    const storage=new Map();const p=fixture({storage});
    assert.equal(p.dialog.open,true);assert.equal(p.contact.textContent,'<Contacto>');assert.equal(p.state.takeCalls,0);
    p.close.click();p.refresh();assert.equal(p.dialog.shown,1);assert.equal(p.buttons[0].focused,true);
    const reload=fixture({storage});assert.equal(reload.dialog.open,false);
    const otherUser=fixture({storage,userId:'8'});assert.equal(otherUser.dialog.open,true);
    assert.ok([...storage.values()].every(value=>value==='1'));
});
test('unsent drafts postpone popup and survive polling; explicit icon still opens it',()=>{
    const p=fixture({draft:'Respuesta sin guardar'});assert.equal(p.dialog.open,false);
    p.refresh();assert.equal(p.dialog.open,false);assert.equal(p.reply.value,'Respuesta sin guardar');
    p.buttons[0].click();assert.equal(p.dialog.open,true);assert.equal(p.reply.value,'Respuesta sin guardar');
});
test('modal, busy state, hidden page, editing focus and text selection defer automatic popup',()=>{
    const p=fixture({blocked:true});assert.equal(p.dialog.open,false);p.state.blocked=false;
    p.state.hidden=true;p.refresh();assert.equal(p.dialog.open,false);p.state.hidden=false;
    p.state.focusedInput=true;p.refresh();assert.equal(p.dialog.open,false);p.state.focusedInput=false;
    p.state.selection='Leyendo';p.refresh();assert.equal(p.dialog.open,false);p.state.selection='';
    p.refresh();assert.equal(p.dialog.open,true);
});
test('new requests discovered by polling bind once and show once',()=>{
    const p=fixture({requests:[]});assert.equal(p.dialog.open,false);
    const next=p.add('21');p.refresh();assert.equal(p.dialog.shown,1);p.close.click();
    p.refresh();assert.equal(p.dialog.shown,1);assert.equal(next.listeners.click.length,1);
    next.click();assert.equal(p.dialog.shown,2);
});
test('selected request offers existing takeover and other contact opens its own conversation',()=>{
    const p=fixture();assert.equal(p.take.hidden,false);assert.equal(p.open.hidden,true);p.take.click();
    assert.equal(p.dialog.open,false);assert.equal(p.state.takeCalls,1);
    const other=fixture({requests:[]});other.add('22','9');other.refresh();
    assert.equal(other.take.hidden,true);assert.equal(other.open.hidden,false);assert.equal(other.open.attributes.href,'/marketing/conversations?conversation=9');
});
test('successful takeover removes pending indicators only for that conversation',()=>{
    const p=fixture();const other=p.add('22','9');p.taken();
    assert.equal(p.buttons[0].isConnected,false);assert.equal(other.isConnected,true);assert.equal(p.dialog.open,false);
});
