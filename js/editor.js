function fmLoadCSS(href,ok){var l=document.createElement('link');l.rel='stylesheet';l.href=href;document.head.appendChild(l);if(ok)ok();}
function fmLoadJS(src,ok){var s=document.createElement('script');s.src=src;s.onload=function(){ok(true);};s.onerror=function(){ok(false);};document.head.appendChild(s);}
var CM_MODES=['xml','javascript','css','htmlmixed','clike','php','markdown','yaml','shell','python','ruby','go'];
function fmLoadCM(i){
    if(i>=CM_BASES.length){var ta=document.getElementById('fm-editor'); if(ta)ta.style.display=''; return;}
    var b=CM_BASES[i];
    fmLoadCSS(b+'/codemirror.min.css');
    fmLoadJS(b+'/codemirror.min.js',function(ok){
        if(!ok){fmLoadCM(i+1);return;}
        var pend=CM_MODES.length;
        CM_MODES.forEach(function(mo){ fmLoadJS(b+'/mode/'+mo+'/'+mo+'.min.js',function(){ if(--pend===0)fmInitCM(); }); });
    });
}
var FM_CM_DONE=false;
window.FM_CM=null;
function fmInitCM(){
    if(FM_CM_DONE)return;
    if(typeof CodeMirror==='undefined')return;
    var ta=document.getElementById('fm-editor');
    if(!ta)return;
    try{
        var cm=CodeMirror.fromTextArea(ta,{
            mode:(typeof FM_CM_MODE!=='undefined'?FM_CM_MODE:'text/plain'), lineNumbers:true, indentUnit:4, tabSize:4,
            lineWrapping:false, matchBrackets:true, autofocus:false
        });
        cm.setSize('100%','62vh');
        var frm=cm.getTextArea().form;
        if(frm)frm.addEventListener('submit',function(){ cm.save(); });
        window.FM_CM=cm;
        FM_CM_DONE=true;
    }catch(e){}
}
/* ---- 编辑器查找 / 替换 / 快捷键 ---- */
function fmEdArea(){return document.getElementById('fm-editor');}
function fmEdGet(){var cm=window.FM_CM; if(cm)return cm.getValue(); var ta=fmEdArea(); return ta?ta.value:'';}
function fmEdSet(v){var cm=window.FM_CM; if(cm){cm.setValue(v);return;} var ta=fmEdArea(); if(ta)ta.value=v;}
function fmEdMsg(t){var el=document.getElementById('fm-ed-msg'); if(el)el.textContent=t||'';}
function fmEdCase(){var c=document.getElementById('fm-find-case'); return !!(c&&c.checked);}
function fmEdFind(dir){
    var q=document.getElementById('fm-find').value;
    if(!q){fmEdMsg('请输入要查找的内容');return false;}
    var v=fmEdGet(), ci=!fmEdCase();
    var hay=ci?v.toLowerCase():v, needle=ci?q.toLowerCase():q;
    var cm=window.FM_CM, ta=fmEdArea();
    var start=0;
    if(cm){ var c=cm.getCursor('to'); start=cm.indexFromPos(c); }
    else if(ta){ start=ta.selectionEnd||0; }
    var idx;
    if(dir<0){ var before=hay.lastIndexOf(needle,Math.max(0,start-q.length-1)); idx=before>=0?before:hay.lastIndexOf(needle); }
    else { idx=hay.indexOf(needle,start); if(idx<0)idx=hay.indexOf(needle,0); }
    if(idx<0){fmEdMsg('未找到');return false;}
    if(cm){ var a=cm.posFromIndex(idx), b=cm.posFromIndex(idx+needle.length); cm.setSelection(a,b); cm.focus(); }
    else if(ta){ ta.focus(); ta.setSelectionRange(idx,idx+needle.length); }
    fmEdMsg('');
    return true;
}
function fmEdReplace(){
    var q=document.getElementById('fm-find').value, r=document.getElementById('fm-replace').value;
    if(!q){fmEdMsg('请输入要查找的内容');return;}
    var v=fmEdGet(), ci=!fmEdCase();
    var cm=window.FM_CM, ta=fmEdArea();
    var a=0,b=0,sel='';
    if(cm){ a=cm.indexFromPos(cm.getCursor('from')); b=cm.indexFromPos(cm.getCursor('to')); sel=cm.getSelection(); }
    else if(ta){ a=ta.selectionStart||0; b=ta.selectionEnd||0; sel=v.slice(a,b); }
    var eq=ci?sel.toLowerCase()===q.toLowerCase():sel===q;
    if(!eq){
        if(!fmEdFind(1))return;
        if(cm){ a=cm.indexFromPos(cm.getCursor('from')); b=cm.indexFromPos(cm.getCursor('to')); }
        else if(ta){ a=ta.selectionStart||0; b=ta.selectionEnd||0; }
    }
    v=v.slice(0,a)+r+v.slice(b);
    if(cm){ cm.replaceRange(r,cm.posFromIndex(a),cm.posFromIndex(b)); cm.setCursor(cm.posFromIndex(a+r.length)); cm.focus(); }
    else if(ta){ ta.value=v; ta.focus(); ta.setSelectionRange(a+r.length,a+r.length); }
    fmEdMsg('已替换');
}
function fmEdReplaceAll(){
    var q=document.getElementById('fm-find').value, r=document.getElementById('fm-replace').value;
    if(!q){fmEdMsg('请输入要查找的内容');return;}
    var v=fmEdGet(), ci=!fmEdCase();
    var re, n=0;
    if(ci){
        var esc=q.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
        re=new RegExp(esc,'gi');
        var m=v.match(re); n=m?m.length:0;
        if(!n){fmEdMsg('未找到');return;}
        v=v.replace(re,function(){return r;});
    }else{
        var parts=v.split(q); n=parts.length-1;
        if(!n){fmEdMsg('未找到');return;}
        v=parts.join(r);
    }
    fmEdSet(v);
    fmEdMsg('已替换 '+n+' 处');
}
(function(){
    function onReady(){
        var ta=fmEdArea(); if(!ta)return;
        var initial=fmEdGet(), allowUnload=false;
        var form=document.getElementById('fm-edit-form');
        function saveNow(){
            var cm=window.FM_CM;
            if(cm)cm.save();
            if(form){allowUnload=true;form.submit();}
        }
        if(form)form.addEventListener('submit',function(){allowUnload=true;});
        document.addEventListener('keydown',function(e){
            if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();saveNow();return;}
            if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='f'){
                var fi=document.getElementById('fm-find'); if(fi){e.preventDefault();fi.focus();fi.select();}
                return;
            }
            if(e.key==='F3'){var fi2=document.getElementById('fm-find'); if(fi2){e.preventDefault();fmEdFind(e.shiftKey?-1:1);}}
        });
        window.addEventListener('beforeunload',function(e){
            if(allowUnload)return;
            if(fmEdGet()!==initial){e.preventDefault();e.returnValue='';return '';}
        });
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',onReady);
    else onReady();
})();
if(typeof CM_BASES!=='undefined')fmLoadCM(0);
window.addEventListener('DOMContentLoaded',function(){ if(typeof fmInitCM==='function') fmInitCM(); });
