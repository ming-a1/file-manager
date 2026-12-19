function openHelp(){document.getElementById('help-modal').classList.add('show');}
function closeHelp(){document.getElementById('help-modal').classList.remove('show');}
document.addEventListener('keydown',function(e){if(e.key==='Escape')closeHelp();});
function togglePw(){
    var el=document.getElementById('pw'),b=el.parentNode.querySelector('.pw-toggle');
    if(el.type==='password'){el.type='text';b.textContent='隐藏';}else{el.type='password';b.textContent='显示';}
}
function genPass(){
    var len=16;
    var sets=['ABCDEFGHJKLMNPQRSTUVWXYZ','abcdefghijkmnpqrstuvwxyz','23456789','!@#$%^&*-_+=?'];
    var all=sets.join('');
    var buf=new Uint32Array(len*2);
    (window.crypto||window.msCrypto).getRandomValues(buf);
    var pw='';
    for(var i=0;i<sets.length;i++)pw+=sets[i][buf[i]%sets[i].length];
    for(var i=sets.length;i<len;i++)pw+=all[buf[i]%all.length];
    pw=pw.split('');
    for(var i=pw.length-1;i>0;i--){var j=buf[i]%(i+1);var t=pw[i];pw[i]=pw[j];pw[j]=t;}
    document.getElementById('pw').value=pw.join('');
    document.getElementById('pw').type='text';
    document.querySelector('.pw-toggle').textContent='隐藏';
}
function copyValue(id,btn){
    var el=document.getElementById(id);
    var text=el.value;
    var done=function(){ var t=btn.textContent; btn.textContent='已复制 ✓'; setTimeout(function(){btn.textContent='复制';},1500); };
    if(navigator.clipboard&&navigator.clipboard.writeText){
        navigator.clipboard.writeText(text).then(done,function(){fallback();});
    }else{fallback();}
    function fallback(){
        el.removeAttribute('readonly'); el.select(); el.setSelectionRange(0,999999);
        try{document.execCommand('copy');done();}catch(e){}
        el.setAttribute('readonly','readonly');
    }
}
