(() => {
    const blocks=new Set(['DIV','P','UL','OL','LI','H1','H2','H3','H4','H5','H6','BLOCKQUOTE','PRE']);
    const excluded=new Set(['SCRIPT','STYLE','IFRAME','OBJECT','NOSCRIPT','TEMPLATE']);
    function append(segments,text,bold=false,italic=false){
        if(!text)return;
        const last=segments[segments.length-1];
        if(last&&last.bold===bold&&last.italic===italic)last.text+=text;
        else segments.push({text,bold,italic});
    }
    function normalize(value,text){
        if(!Array.isArray(value)||value.length>1000)return text?[{text,bold:false,italic:false}]:[];
        const segments=[];
        for(const segment of value){
            if(!segment||typeof segment.text!=='string'||typeof segment.bold!=='boolean'||typeof segment.italic!=='boolean')return text?[{text,bold:false,italic:false}]:[];
            append(segments,segment.text,segment.bold,segment.italic);
        }
        return segments.map(segment=>segment.text).join('')===text?segments:(text?[{text,bold:false,italic:false}]:[]);
    }
    function read(root){
        function visit(node,bold=false,italic=false){
            if(node.nodeType===3)return node.nodeValue?[{text:node.nodeValue,bold,italic}]:[];
            if(node.nodeType!==1||excluded.has(node.tagName))return [];
            bold=bold||node.tagName==='B'||node.tagName==='STRONG'||/^(bold|[6-9]00)$/.test(node.style?.fontWeight||'');
            italic=italic||node.tagName==='I'||node.tagName==='EM'||node.style?.fontStyle==='italic';
            if(/^(normal|[1-5]00)$/.test(node.style?.fontWeight||''))bold=false;
            if(node.style?.fontStyle==='normal')italic=false;
            if(node.tagName==='BR')return [{text:'\n',bold,italic}];
            const content=children(node,bold,italic);
            if(node.tagName==='LI'&&!content.map(segment=>segment.text).join('').startsWith('• '))return [{text:'• ',bold:false,italic:false},...content];
            return content;
        }
        function children(parent,bold=false,italic=false){
            const segments=[];
            const nodes=[...parent.childNodes].filter(node=>node.nodeType===3?Boolean(node.nodeValue):node.nodeType===1&&!excluded.has(node.tagName));
            let previousEmpty=false;
            nodes.forEach((node,index)=>{
                const previous=nodes[index-1];
                if(index&&(blocks.has(node.tagName)||blocks.has(previous?.tagName))&&(!segments[segments.length-1]?.text.endsWith('\n')||previousEmpty))append(segments,'\n',bold,italic);
                // Browsers use a final BR as the caret placeholder for an empty final line.
                if(node.tagName==='BR'&&index===nodes.length-1&&(parent===root||blocks.has(parent.tagName)))return;
                const content=visit(node,bold,italic);previousEmpty=!content.some(segment=>segment.text);
                content.forEach(segment=>append(segments,segment.text,segment.bold,segment.italic));
            });
            return segments;
        }
        return children(root);
    }
    function render(root,segments,document){
        const fragment=document.createDocumentFragment();
        function inline(parent,parts){parts.forEach(segment=>{
            let node=document.createTextNode(segment.text);
            if(segment.italic){const em=document.createElement('em');em.appendChild(node);node=em;}
            if(segment.bold){const strong=document.createElement('strong');strong.appendChild(node);node=strong;}
            parent.appendChild(node);
        });}
        const raw=segments.map(segment=>segment.text).join('');
        if(!raw.includes('\n')&&!raw.startsWith('• '))inline(fragment,segments);
        else{
            const lines=[[]];
            segments.forEach(segment=>segment.text.split('\n').forEach((part,index)=>{if(index)lines.push([]);append(lines[lines.length-1],part,segment.bold,segment.italic);}));
            let list=null;
            lines.forEach(parts=>{
                const bullet=parts.map(segment=>segment.text).join('').startsWith('• ');
                let container;
                if(bullet){
                    if(!list){list=document.createElement('ul');fragment.appendChild(list);}
                    container=document.createElement('li');list.appendChild(container);
                    let prefix=2;parts=parts.map(segment=>{const removed=Math.min(prefix,segment.text.length);prefix-=removed;return {...segment,text:segment.text.slice(removed)};}).filter(segment=>segment.text);
                }else{list=null;container=document.createElement('div');fragment.appendChild(container);}
                if(parts.length)inline(container,parts);else container.appendChild(document.createElement('br'));
            });
        }
        root.replaceChildren(fragment);
    }
    if(typeof module==='object'&&module.exports)module.exports={normalize,read,render};
    if(typeof document==='undefined')return;
    document.querySelectorAll('[data-instructions-field]').forEach(field=>{
        const form=field.closest('form');
        const source=field.querySelector('textarea[name="instructions"]');
        const format=field.querySelector('[data-instructions-format]');
        const shell=field.querySelector('[data-instructions-editor]');
        const editor=field.querySelector('[data-instructions-content]');
        const counter=field.querySelector('[data-instructions-count]');
        if(!form||!source||!format||!shell||!editor||!document.execCommand)return;
        const buttons=[...field.querySelectorAll('[data-instructions-command]')];
        let savedRange=null;
        let initial=[];
        try{initial=JSON.parse(format.value);}catch{/* Plain text is the compatible fallback. */}
        render(editor,normalize(initial,source.value),document);
        source.hidden=true;format.disabled=false;shell.hidden=false;
        field.querySelector('label')?.addEventListener('click',()=>editor.focus());
        function locked(){return form.getAttribute('aria-busy')==='true'||editor.getAttribute('contenteditable')==='false';}
        function selectionInside(){
            const selection=window.getSelection();
            return selection?.rangeCount&&editor.contains(selection.anchorNode)&&editor.contains(selection.focusNode)?selection:null;
        }
        function rememberSelection(){
            const selection=selectionInside();
            if(selection)savedRange=selection.getRangeAt(0).cloneRange();
            buttons.forEach(button=>{
                const command=button.dataset.instructionsCommand;
                if(command!=='removeFormat')button.setAttribute('aria-pressed',String(Boolean(selection&&document.queryCommandState?.(command))));
            });
        }
        function sync(){
            const segments=read(editor);
            const text=segments.map(segment=>segment.text).join('');
            source.value=text;format.value=JSON.stringify(segments);
            const count=Array.from(text).length;
            counter.textContent=`${count} / 4000`;
            const valid=count<=4000&&segments.length<=1000;
            editor.setAttribute('aria-invalid',String(!valid));
            return valid;
        }
        function restoreSelection(){
            // Focusing from a keyboard-accessed toolbar can change the browser selection.
            const previousRange=savedRange?.cloneRange();
            editor.focus();
            const selection=window.getSelection();
            if(previousRange&&editor.contains(previousRange.startContainer)&&editor.contains(previousRange.endContainer)){
                selection.removeAllRanges();selection.addRange(previousRange);
            }else{
                const range=document.createRange();range.selectNodeContents(editor);range.collapse(false);
                selection.removeAllRanges();selection.addRange(range);
            }
        }
        function command(name){
            if(locked())return;
            restoreSelection();
            if(name==='removeFormat'&&window.getSelection()?.isCollapsed){
                ['bold','italic'].forEach(style=>{if(document.queryCommandState(style))document.execCommand(style,false,null);});
            }else document.execCommand(name,false,null);
            sync();rememberSelection();
        }
        function insertText(text){
            if(locked())return;
            restoreSelection();
            document.execCommand('insertText',false,text.replace(/\r\n?/g,'\n'));
            sync();rememberSelection();
        }
        editor.addEventListener('input',()=>{sync();rememberSelection();});
        editor.addEventListener('keyup',rememberSelection);
        editor.addEventListener('mouseup',rememberSelection);
        editor.addEventListener('focus',rememberSelection);
        document.addEventListener('selectionchange',rememberSelection);
        editor.addEventListener('keydown',event=>{
            if((event.ctrlKey||event.metaKey)&&!event.altKey&&['b','i'].includes(event.key.toLowerCase())){
                event.preventDefault();command(event.key.toLowerCase()==='b'?'bold':'italic');
            }
        });
        editor.addEventListener('paste',event=>{
            event.preventDefault();rememberSelection();insertText(event.clipboardData?.getData('text/plain')||'');
        });
        editor.addEventListener('drop',event=>{
            event.preventDefault();rememberSelection();insertText(event.dataTransfer?.getData('text/plain')||'');
        });
        buttons.forEach(button=>{
            button.addEventListener('mousedown',event=>{event.preventDefault();rememberSelection();});
            button.addEventListener('click',()=>command(button.dataset.instructionsCommand));
        });
        // Registered before conversation-agent.js constructs FormData for its AJAX request.
        form.addEventListener('submit',event=>{
            if(sync())return;
            event.preventDefault();event.stopImmediatePropagation();
            const feedback=document.getElementById('conversation-feedback');
            if(feedback){
                feedback.querySelector('#conversation-feedback-title').textContent='Revisa las instrucciones';
                feedback.querySelector('#conversation-feedback-body').textContent=Array.from(source.value).length>4000?'Las instrucciones admiten hasta 4000 caracteres. Reduce el texto para guardar.':'Hay demasiados cambios de formato. Simplifica el formato de las instrucciones para guardar.';
                if(!feedback.open)feedback.showModal();
                feedback.addEventListener('close',()=>editor.focus(),{once:true});
            }else editor.focus();
        },true);
        form.addEventListener('formdata',event=>{sync();event.formData.set('instructions',source.value);event.formData.set('instructions_format',format.value);});
        sync();
    });
})();
