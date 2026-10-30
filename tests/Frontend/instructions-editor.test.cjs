const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const {normalize,read,render}=require('../../public/js/instructions-editor.js');
const source=fs.readFileSync(path.join(__dirname,'../../public/js/instructions-editor.js'),'utf8');
class Node {
    constructor(tagName=null,text=null){this.nodeType=text===null?1:3;this.tagName=tagName;this.nodeValue=text;this.childNodes=[];this.style={};this.dataset={};this.attributes={};this.listeners={};this.hidden=false;this.disabled=false;}
    appendChild(child){this.childNodes.push(child);child.parentNode=this;return child;}
    replaceChildren(...nodes){this.childNodes=[];nodes.forEach(node=>node.tagName==='#FRAGMENT'?node.childNodes.forEach(child=>this.appendChild(child)):this.appendChild(node));}
    addEventListener(name,fn){(this.listeners[name]??=[]).push(fn);}
    dispatch(name,event={}){(this.listeners[name]??=[]).forEach(fn=>fn(event));}
    setAttribute(name,value){this.attributes[name]=String(value);}
    getAttribute(name){return this.attributes[name]??null;}
    focus(){this.focused=true;}
    contains(node){return node===this||this.childNodes.some(child=>child.contains(node));}
    querySelector(selector){return this.selectors?.[selector]??null;}
    querySelectorAll(selector){return this.collections?.[selector]??[];}
    set innerHTML(value){throw new Error('HTML rendering is forbidden');}
}
const text=value=>new Node(null,value);
const element=(name,...children)=>{const node=new Node(name);children.forEach(child=>node.appendChild(child));return node;};
const documentFactory=()=>({createTextNode:text,createElement:name=>element(name.toUpperCase()),createDocumentFragment:()=>element('#FRAGMENT')});
const plain=node=>read(node).map(segment=>segment.text).join('');

test('existing text round trips exactly with whitespace, emoji, literal markup and punctuation',()=>{
    const original='  Prioridad 😀\n\nUsa *literal* y <strong>texto</strong>.\n ';const node=element('DIV');
    render(node,normalize(null,original),documentFactory());
    assert.equal(plain(node),original);assert.equal(node.childNodes.length,4);assert.ok(node.childNodes.every(child=>child.tagName==='DIV'));assert.equal(node.childNodes[2].childNodes[0].nodeType,3);
});
test('saved mixed styles restore through text nodes and retain exact text',()=>{
    const original='Primero responder.\nDespués preguntar.';const segments=[{text:'Primero',bold:true,italic:false},{text:' responder.\n',bold:false,italic:false},{text:'Después',bold:true,italic:true},{text:' preguntar.',bold:false,italic:true}];
    const node=element('DIV');render(node,normalize(segments,original),documentFactory());
    assert.deepEqual(read(node),segments);assert.equal(node.childNodes[0].childNodes[0].tagName,'STRONG');assert.equal(node.childNodes[1].childNodes[0].childNodes[0].tagName,'EM');
});
test('invalid or mismatched saved styles cannot replace current instructions',()=>{
    const original='Contenido actual';
    for(const value of [[{text:'Otro',bold:true,italic:false}],{text:original},[{text:original,bold:'false',italic:false}],Array.from({length:1001},()=>({text:'',bold:false,italic:false}))])assert.deepEqual(normalize(value,original),[{text:original,bold:false,italic:false}]);
});
test('native paragraphs retain empty lines and shift-enter line breaks',()=>{
    assert.equal(plain(element('DIV',element('DIV',text('Uno')),element('DIV',element('BR')),element('DIV',text('Tres')))),'Uno\n\nTres');
    assert.equal(plain(element('DIV',text('Uno'),element('BR'),element('BR'))),'Uno\n');
    assert.equal(plain(element('DIV',element('BR'))),'');
});
test('format removal overrides inherited emphasis and excludes executable nodes',()=>{
    const normal=element('SPAN',text('normal'));normal.style={fontWeight:'normal',fontStyle:'normal'};
    assert.deepEqual(read(element('DIV',element('STRONG',element('EM',text('fuerte'),normal)),element('SCRIPT',text('unsafe')))),[{text:'fuerte',bold:true,italic:true},{text:'normal',bold:false,italic:false}]);
});
function fixture(initial='Texto inicial'){
    const editor=element('DIV');const field=element('DIV');const form=element('FORM');const sourceField=element('TEXTAREA');sourceField.value=initial;
    const format=element('INPUT');format.value='[]';format.disabled=true;
    const shell=element('DIV');shell.hidden=true;const counter=element('SMALL');
    const buttons=['bold','italic','insertUnorderedList','removeFormat'].map(command=>{const button=element('BUTTON');button.dataset.instructionsCommand=command;return button;});
    field.selectors={'textarea[name="instructions"]':sourceField,'[data-instructions-format]':format,'[data-instructions-editor]':shell,'[data-instructions-content]':editor,'[data-instructions-count]':counter};field.collections={'[data-instructions-command]':buttons};field.closest=()=>form;
    const calls=[];let range=null;
    const selection={rangeCount:0,anchorNode:null,focusNode:null,isCollapsed:false,getRangeAt:()=>range,removeAllRanges(){},addRange(next){range=next;}};
    const commandStates={};
    const document={...documentFactory(),querySelectorAll:selector=>selector==='[data-instructions-field]'?[field]:[],addEventListener(){},getElementById(){return null;},queryCommandState:command=>commandStates[command]||false,execCommand:(command,unused,value)=>{calls.push({command,value});if(command==='insertText')editor.appendChild(text(value));else commandStates[command]=!commandStates[command];},createRange:()=>({selectNodeContents(){},collapse(){}})};
    vm.runInNewContext(source,{document,window:{getSelection:()=>selection}});
    return {editor,form,sourceField,format,shell,counter,buttons,calls,get currentRange(){return range;},resetSelectionOnFocus(){editor.focus=()=>{range={startContainer:editor,endContainer:editor,cloneRange(){return this;}};selection.anchorNode=editor;selection.focusNode=editor;editor.dispatch('focus');};},select(){selection.rangeCount=1;selection.anchorNode=editor.childNodes[0];selection.focusNode=editor.childNodes[0];range={startContainer:editor.childNodes[0],endContainer:editor.childNodes[0],cloneRange(){return this;}};editor.dispatch('mouseup');}};
}
test('typing and form submission synchronize plain text plus safe formatting without any request',()=>{
    const page=fixture();page.editor.replaceChildren(element('STRONG',text('Importante')),text('\nSiguiente'));
    page.editor.dispatch('input');page.form.dispatch('submit',{preventDefault(){throw new Error('Unexpected validation failure');}});
    assert.equal(page.sourceField.value,'Importante\nSiguiente');assert.equal(page.format.disabled,false);assert.equal(page.sourceField.hidden,true);assert.equal(page.shell.hidden,false);
    assert.deepEqual(JSON.parse(page.format.value),[{text:'Importante',bold:true,italic:false},{text:'\nSiguiente',bold:false,italic:false}]);assert.equal(page.calls.length,0);
});
test('toolbar preserves selection and keyboard applies only the intended command',()=>{
    const page=fixture();page.select();let prevented=0;
    page.buttons[0].dispatch('mousedown',{preventDefault(){prevented++;}});page.buttons[0].dispatch('click');
    page.editor.dispatch('keydown',{ctrlKey:true,key:'i',preventDefault(){prevented++;}});
    assert.deepEqual(page.calls.map(call=>call.command),['bold','italic']);assert.equal(prevented,2);assert.equal(page.sourceField.value,'Texto inicial');
});
test('paste inserts only text, never HTML, and busy state blocks formatting',()=>{
    const page=fixture('');let prevented=false;
    page.editor.dispatch('paste',{preventDefault(){prevented=true;},clipboardData:{getData(type){assert.equal(type,'text/plain');return '<img src=x onerror=alert(1)>\r\nTexto';}}});
    assert.equal(prevented,true);assert.equal(page.calls[0].command,'insertText');assert.equal(page.calls[0].value,'<img src=x onerror=alert(1)>\nTexto');
    page.form.setAttribute('aria-busy','true');page.buttons[0].dispatch('click');assert.equal(page.calls.length,1);
});
test('oversize instructions keep edits and prevent submission while Unicode counts as characters',()=>{
    const page=fixture('😀'.repeat(4000));assert.equal(page.counter.textContent,'4000 / 4000');
    page.editor.appendChild(text('x'));let prevented=false,stopped=false;
    page.form.dispatch('submit',{preventDefault(){prevented=true;},stopImmediatePropagation(){stopped=true;}});
    assert.equal(prevented,true);assert.equal(stopped,true);assert.equal(page.sourceField.value,'😀'.repeat(4000)+'x');assert.equal(page.editor.getAttribute('aria-invalid'),'true');
});


test('keyboard toolbar focus cannot replace the selection to format',()=>{
    const page=fixture();page.select();const original=page.currentRange;
    page.resetSelectionOnFocus();page.buttons[0].dispatch('click');
    assert.equal(page.currentRange,original);assert.equal(page.calls[0].command,'bold');
});
test('native bullets serialize as readable markers with styled content and separate surrounding paragraphs',()=>{
    const node=element('DIV',element('DIV',text('Antes')),element('UL',element('LI',element('STRONG',text('Uno'))),element('LI',element('EM',text('Dos')))),element('DIV',text('Después')));
    assert.equal(plain(node),'Antes\n• Uno\n• Dos\nDespués');
    assert.ok(read(node).some(segment=>segment.text==='Uno'&&segment.bold));assert.ok(read(node).some(segment=>segment.text==='Dos'&&segment.italic));
    const repeated=element('DIV',element('UL',element('LI',text('• Uno'))));assert.equal(plain(repeated),'• Uno');
});
test('plain multiline instructions render as separate native paragraphs for list conversion and Enter',()=>{
    const page=fixture('Uno\nDos\n\nTres\n');assert.equal(page.editor.childNodes.length,5);assert.ok(page.editor.childNodes.every(child=>child.tagName==='DIV'));
    assert.equal(plain(page.editor),'Uno\nDos\n\nTres\n');assert.equal(page.sourceField.value,'Uno\nDos\n\nTres\n');
});
test('bullet text reconstructs real list items and round trips blank lines, empty items and literal markup',()=>{
    for(const original of ['• Uno\n• Dos','Antes\n\n• Uno\n• Dos\n\nDespués\n','\n• \n• <b>literal</b>\n','• Uno\n\n• Dos','Línea\n• Uno\nÚltima']){
        const node=element('DIV');render(node,normalize(null,original),documentFactory());
        assert.equal(plain(node),original);assert.ok(node.childNodes.some(child=>child.tagName==='UL'));
        const again=element('DIV');render(again,read(node),documentFactory());assert.equal(plain(again),original);
    }
});
test('reload preserves bold and italic inside bullets even when marker spans differently styled segments',()=>{
    const segments=[{text:'•',bold:false,italic:false},{text:' ',bold:true,italic:false},{text:'Uno',bold:true,italic:true},{text:'\n• Dos\n\nFinal',bold:false,italic:false}];
    const node=element('DIV');render(node,segments,documentFactory());assert.equal(plain(node),'• Uno\n• Dos\n\nFinal');
    const first=node.childNodes[0].childNodes[0];assert.equal(first.tagName,'LI');assert.equal(first.childNodes[0].tagName,'STRONG');assert.equal(first.childNodes[0].childNodes[0].tagName,'EM');
    assert.ok(read(node).some(segment=>segment.text==='Uno'&&segment.bold&&segment.italic));
});
test('bullet toolbar toggles the native command, reports state and preserves keyboard selection',()=>{
    const page=fixture();page.select();const original=page.currentRange;page.resetSelectionOnFocus();
    page.buttons[2].dispatch('click');assert.equal(page.currentRange,original);assert.equal(page.buttons[2].getAttribute('aria-pressed'),'true');
    page.buttons[2].dispatch('click');assert.equal(page.buttons[2].getAttribute('aria-pressed'),'false');assert.deepEqual(page.calls.map(call=>call.command),['insertUnorderedList','insertUnorderedList']);
    page.form.setAttribute('aria-busy','true');page.buttons[2].dispatch('click');assert.equal(page.calls.length,2);
});
test('removing native list markup removes markers while retaining text and limits count bullets',()=>{
    const page=fixture('');page.editor.replaceChildren(element('UL',element('LI',text('Uno')),element('LI',text('Dos'))));page.editor.dispatch('input');assert.equal(page.sourceField.value,'• Uno\n• Dos');
    page.editor.replaceChildren(element('DIV',text('Uno')),element('DIV',text('Dos')));page.editor.dispatch('input');assert.equal(page.sourceField.value,'Uno\nDos');
    page.editor.replaceChildren(element('UL',element('LI',text('x'.repeat(3999)))));page.editor.dispatch('input');assert.equal(page.counter.textContent,'4001 / 4000');
    let stopped=false;page.form.dispatch('submit',{preventDefault(){},stopImmediatePropagation(){stopped=true;}});assert.equal(stopped,true);
});
