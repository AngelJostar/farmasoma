const test=require('node:test');
const assert=require('node:assert/strict');
const {formatBytes,validateFile,validateSending,sameOriginUrl}=require('../../public/js/conversation-resources.js');
test('upload preflight permits supported documents and empty browser MIME only within size limit',()=>{
    for(const [name,type] of [['Flyer.PDF','application/pdf'],['Flyer.jpg','image/jpeg'],['Flyer.jpeg','image/jpeg'],['Flyer.png','image/png'],['Flyer.pdf','']])assert.doesNotThrow(()=>validateFile({name,type,size:10*1024*1024},10240));
});
test('upload preflight rejects executable extensions, mismatched type, empty and oversized files',()=>{
    for(const file of [{name:'flyer.pdf.exe',type:'application/pdf',size:100},{name:'flyer.pdf',type:'text/html',size:100},{name:'flyer.svg',type:'image/svg+xml',size:100},{name:'flyer.pdf',type:'application/pdf',size:0},{name:'flyer.pdf',type:'application/pdf',size:10*1024*1024+1}])assert.throws(()=>validateFile(file,10240));
    assert.throws(()=>validateFile(null,10240),/Selecciona/);
});
test('resource requests and download URLs cannot point to another origin or executable scheme',()=>{
    assert.equal(sameOriginUrl('/marketing/campaigns/1/resources','http://127.0.0.1:8001'),'http://127.0.0.1:8001/marketing/campaigns/1/resources');
    for(const value of ['https://outside.test/file','//outside.test/file','javascript:alert(1)','data:text/html,hello','http://127.0.0.1:8002/file'])assert.throws(()=>sameOriginUrl(value,'http://127.0.0.1:8001'));
});
test('resource size labels distinguish small files from quota totals',()=>{
    assert.equal(formatBytes(0),'0 B');assert.equal(formatBytes(1024),'1 KB');assert.equal(formatBytes(10485760),'10 MB');assert.equal(formatBytes(104857600),'100 MB');
});
test('AI sending requires an explicit condition and applies WhatsApp limits independently of storage',()=>{
    const image={mime_type:'image/jpeg',size:5*1048576};
    assert.doesNotThrow(()=>validateSending(image,true,'Cuando pida el flyer.'));
    assert.doesNotThrow(()=>validateSending({type:'application/pdf',size:10*1048576},true,'Cuando lo solicite.'));
    assert.doesNotThrow(()=>validateSending({name:'flyer.PNG',type:'',size:1048576},true,'Cuando lo solicite.'));
    assert.throws(()=>validateSending(image,true,'  '),/Describe/);
    assert.throws(()=>validateSending(image,true,'x'.repeat(1001)),/1000/);
    assert.throws(()=>validateSending({...image,size:image.size+1},true,'Cuando pida el flyer.'),/5 MB/);
    assert.doesNotThrow(()=>validateSending({...image,size:10*1048576},false,''));
});
