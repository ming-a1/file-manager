    function fmPost(fields){
        var f=document.createElement('form');
        f.method='POST'; f.action=location.pathname;
        for(var k in fields){ if(!fields.hasOwnProperty(k))continue;
            var i=document.createElement('input'); i.type='hidden'; i.name=k; i.value=fields[k]; f.appendChild(i);}
        document.body.appendChild(f); f.submit();
    }
    function fmFetchAssets(){
        fmDialog({
            title:'渲染资源本地化',
            html:'将下载 highlight.js 与 CodeMirror（约 17 个文件）到服务器 <b>assets/</b> 目录，<br>之后查看/编辑页改用本地资源，不再依赖任何 CDN。<span class="mut" style="font-size:12px;display:block;margin-top:6px">需要服务器允许外网请求；过程约 10~60 秒，可重复点击续传。</span>',
            okText:'开始下载',
            onOk:function(){ fmPost({action:'fetchassets',csrf:FM_CSRF}); }
        });
    }
    function fmLogout(){
        fmDialog({
            title:'退出登录',
            message:'确定要退出当前登录状态吗？',
            okText:'退出', danger:true,
            onOk:function(){ fmPost({action:'logout',csrf:FM_CSRF}); }
        });
    }
    /* ---- 自定义对话框（替代 confirm/prompt/alert） ---- */
    var fmDlgOk=null;
    function fmDialog(opts){
        var m=document.getElementById('fm-dialog');
        document.getElementById('fm-dlg-title').textContent=opts.title||'提示';
        var msg=document.getElementById('fm-dlg-msg');
        if(opts.html)msg.innerHTML=opts.html; else msg.textContent=opts.message||'';
        var err=document.getElementById('fm-dlg-err'); err.style.display='none'; err.textContent='';
        var inp=document.getElementById('fm-dlg-input');
        if(opts.input){
            inp.style.display='block'; inp.value=opts.input.value||'';
            inp.placeholder=opts.input.placeholder||'';
            inp.type=opts.input.type||'text';
            inp.onkeydown=function(e){ if(e.key==='Enter'){e.preventDefault();fmDlgConfirm();} };
        }else{ inp.style.display='none'; inp.value=''; inp.type='text'; }
        var ok=document.getElementById('fm-dlg-ok');
        ok.textContent=opts.okText||'确定';
        ok.className='btn '+(opts.danger?'danger-solid':'primary');
        var cancel=document.getElementById('fm-dlg-cancel');
        cancel.textContent=opts.cancelText||'取消';
        cancel.style.display=opts.hideCancel?'none':'';
        cancel.onclick=function(){ fmDlgClose(); if(opts.onCancel)opts.onCancel(); };
        fmDlgOk=function(){
            var v=opts.input?inp.value:null;
            var r=opts.onOk?opts.onOk(v):null;
            if(r===false)return;   // onOk 返回 false 时保持弹窗打开（用于显示错误）
            fmDlgClose();
        };
        m.classList.add('show');
        if(opts.input)setTimeout(function(){inp.focus();inp.select();},60);
    }
    function fmDlgErr(m){
        var e=document.getElementById('fm-dlg-err');
        e.textContent=m; e.style.display='block';
    }
    function fmDlgConfirm(){ if(fmDlgOk)fmDlgOk(); }
    function fmDlgClose(){ var m=document.getElementById('fm-dialog'); if(m)m.classList.remove('show'); fmDlgOk=null; }
    /* ---- 目标目录选择（目录树）通用对话框；返回 false 表示无目录数据，调用方自行回退 ---- */
    function fmDirPickDialog(opt){
        var dirs=(typeof FM_ENC_DIRS!=='undefined'&&FM_ENC_DIRS)?FM_ENC_DIRS:null;
        if(!dirs)return false;
        fmTreeSel=opt.dir||'';
        var body=fmTreeHTML(fmTreeBuild(dirs),1);
        fmDialog({
            title:opt.title,
            html:opt.prompt
               + '<div class="fm-tree" id="fm-tree">'
               +   '<div class="fm-tree-row" style="padding-left:0"><span class="fm-tree-tw"></span><span class="fm-tree-name" data-path="">🏠 根目录</span></div>'
               +   (body||'<div class="fm-tree-empty">（暂无子目录）</div>')
               + '</div>'
               + '<div class="mut" style="font-size:12px;margin-top:6px">已选择：<b id="fm-tree-sel-label"></b></div>',
            okText:opt.okText,
            onOk:function(){ return opt.onOk(fmTreeSel===null?(opt.dir||''):fmTreeSel); }
        });
        fmTreeBind(opt.dir||'');
        return true;
    }
    function fmMove(dir,path,name){
        if(!fmDirPickDialog({
            title:'移动 ' + name,
            prompt:'将 <b>'+escHtml(name)+'</b> 移动到（点击目录名选择）：',
            dir:dir, okText:'移动',
            onOk:function(v){
                if(v===dir){ fmDlgErr('目标文件夹与当前位置相同'); return false; }
                fmPost({action:'move',csrf:FM_CSRF,dir:dir,path:path,target:v});
            }
        })){
            fmDialog({   /* 兜底：无目录数据时用输入框 */
                title:'移动 ' + name,
                html:'将 <b>'+escHtml(name)+'</b> 移动到：<span class="mut" style="font-size:12px;display:block;margin-top:4px">填目标文件夹路径（相对于根目录），留空表示移到根目录</span>',
                input:{value:dir, placeholder:'例如：docs/images'},
                okText:'移动',
                onOk:function(v){
                    v=v.replace(/^\s+|\s+$/g,'').replace(/\\/g,'/');
                    if(v==='./')v='';
                    if(v===dir){fmDlgErr('目标文件夹与当前位置相同');return false;}
                    fmPost({action:'move',csrf:FM_CSRF,dir:dir,path:path,target:v});
                }
            });
        }
    }
    /* ---- 拖拽移动（仅桌面鼠标；移动端只用点击） ---- */
    var fmDragData=null;
    function fmDragStart(e){
        var b=e.currentTarget;
        fmDragData={path:b.getAttribute('data-path')||'',name:b.getAttribute('data-name')||''};
        if(e.dataTransfer){
            e.dataTransfer.effectAllowed='move';
            try{e.dataTransfer.setData('text/plain',fmDragData.name);}catch(x){}
        }
        document.body.classList.add('fm-dragging');
    }
    function fmDragEnd(){
        fmDragData=null;
        document.body.classList.remove('fm-dragging');
        var t=document.querySelectorAll('.drag-over');
        for(var i=0;i<t.length;i++)t[i].classList.remove('drag-over');
    }
    function fmDoMove(path,to){
        fmPost({action:'move',csrf:FM_CSRF,dir:FM_DIR,path:path,target:to});
    }
    function fmNewFile(dir){
        fmDialog({
            title:'新建文件',
            message:'请输入新文件名（可带扩展名，如 notes.md）：',
            input:{placeholder:'例如：index.php'},
            okText:'创建',
            onOk:function(v){
                v=v.replace(/^\s+|\s+$/g,'');
                if(v===''){fmDlgErr('文件名不能为空');return false;}
                fmPost({action:'newfile',csrf:FM_CSRF,dir:dir,name:v});
            }
        });
    }
    /* ---- 目标目录树（供复制选择文件夹） ---- */
    var fmTreeSel=null;
    function fmTreeBuild(paths){
        var root={children:{}};
        for(var i=0;i<paths.length;i++){
            var parts=String(paths[i]).split('/'),node=root,acc='';
            for(var j=0;j<parts.length;j++){
                var seg=parts[j]; if(!seg)continue;
                acc=acc?acc+'/'+seg:seg;
                if(!node.children[seg])node.children[seg]={children:{},path:acc,name:seg};
                node=node.children[seg];
            }
        }
        return root;
    }
    function fmTreeHTML(node,depth){
        var keys=Object.keys(node.children).sort(),h='';
        for(var i=0;i<keys.length;i++){
            var c=node.children[keys[i]],has=Object.keys(c.children).length>0;
            h+='<div class="fm-tree-row" style="padding-left:'+(depth*14)+'px">'
             + (has?'<span class="fm-tree-tw">▸</span>':'<span class="fm-tree-tw"></span>')
             + '<span class="fm-tree-name" data-path="'+escHtml(c.path)+'">📁 '+escHtml(c.name)+'</span></div>'
             + (has?'<div class="fm-tree-ch" style="display:none">'+fmTreeHTML(c,depth+1)+'</div>':'');
        }
        return h;
    }
    function fmTreePick(path){
        fmTreeSel=path||'';
        var box=document.getElementById('fm-tree'); if(!box)return;
        var all=box.querySelectorAll('.fm-tree-name');
        for(var i=0;i<all.length;i++)all[i].classList.toggle('sel', all[i].getAttribute('data-path')===fmTreeSel);
        var lb=document.getElementById('fm-tree-sel-label'); if(lb)lb.textContent=(fmTreeSel===''?'根目录':fmTreeSel);
    }
    function fmTreeReveal(path){
        var box=document.getElementById('fm-tree'); if(!box)return;
        if(!path){ fmTreePick(''); return; }
        var ns=box.querySelectorAll('.fm-tree-name'),el=null;
        for(var i=0;i<ns.length;i++){ if(ns[i].getAttribute('data-path')===path){el=ns[i];break;} }
        if(!el){ fmTreePick(path); return; }   /* 不在树中（超出扫描深度）：仍回显已选 */
        var node=el.parentNode;
        while(node&&node!==box){
            if(node.classList&&node.classList.contains('fm-tree-ch'))node.style.display='';
            node=node.parentNode;
        }
        var chs=box.querySelectorAll('.fm-tree-ch');
        for(var j=0;j<chs.length;j++){
            var prev=chs[j].previousElementSibling,tw=prev?prev.querySelector('.fm-tree-tw'):null;
            if(tw&&tw.textContent)tw.textContent=(chs[j].style.display==='none')?'▸':'▾';
        }
        fmTreePick(path);
    }
    function fmTreeBind(cur){
        var box=document.getElementById('fm-tree'); if(!box)return;
        box.addEventListener('click',function(e){
            var row=e.target.closest?e.target.closest('.fm-tree-row'):null;
            if(!row)return;
            var tw=e.target.closest?e.target.closest('.fm-tree-tw'):null;
            if(tw&&tw.textContent){   /* 展开 / 收起 */
                tw.textContent=(tw.textContent==='▸')?'▾':'▸';
                var ch=row.nextElementSibling;
                if(ch&&ch.classList&&ch.classList.contains('fm-tree-ch'))ch.style.display=(ch.style.display==='none')?'':'none';
                return;
            }
            var nm=row.querySelector('.fm-tree-name');
            if(nm)fmTreePick(nm.getAttribute('data-path')||'');
        });
        fmTreeReveal(cur);
    }
    function fmCopy(dir,path,name){
        var dirs=(typeof FM_ENC_DIRS!=='undefined'&&FM_ENC_DIRS)?FM_ENC_DIRS:null;
        if(!dirs){   /* 无目录数据时回退到输入框（兼容旧行为） */
            fmDialog({
                title:'复制 ' + name,
                html:'将 <b>'+escHtml(name)+'</b> 复制到：<span class="mut" style="font-size:12px;display:block;margin-top:4px">填目标文件夹路径（相对于根目录），留空表示复制到根目录</span>',
                input:{value:dir, placeholder:'例如：docs/images'},
                okText:'复制',
                onOk:function(v){
                    v=v.replace(/^\s+|\s+$/g,'').replace(/\\/g,'/');
                    if(v==='/')v='';
                    fmPost({action:'copy',csrf:FM_CSRF,dir:dir,path:path,target:v});
                }
            });
            return;
        }
        fmDirPickDialog({
            title:'复制 ' + name,
            prompt:'将 <b>'+escHtml(name)+'</b> 复制到（点击目录名选择）：',
            dir:dir, okText:'复制',
            onOk:function(v){ fmPost({action:'copy',csrf:FM_CSRF,dir:dir,path:path,target:v}); }
        });
    }
    function fmExtract(dir,path,name){
        var probe=function(v){
            /* 探测压缩包是否加密；弹窗保持打开直到有结果 */
            var fd=new FormData();
            fd.append('action','extractcheck'); fd.append('csrf',FM_CSRF); fd.append('path',path);
            var xhr=new XMLHttpRequest();
            xhr.open('POST',location.pathname);
            xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
            xhr.onload=function(){
                var r=null; try{r=JSON.parse(xhr.responseText);}catch(e){}
                if(!r||!r.ok){ fmDlgErr((r&&r.msg)?r.msg:'无法读取压缩包'); return; }   /* 弹窗未关，错误可见 */
                fmDlgClose();
                var go=function(pw){ fmPost({action:'extract',csrf:FM_CSRF,dir:dir,path:path,target:v,password:pw||''}); };
                if(r.encrypted){
                    setTimeout(function(){
                        fmDialog({
                            title:'压缩包已加密',
                            message:'该压缩包已加密，请输入密码：',
                            input:{placeholder:'压缩密码'},
                            okText:'解压',
                            onOk:function(pw){
                                if(pw===''){fmDlgErr('请输入密码');return false;}
                                go(pw);
                            }
                        });
                    },0);
                } else go('');
            };
            xhr.onerror=function(){ fmDlgErr('网络错误'); };
            xhr.send(fd);
        };
        if(!fmDirPickDialog({
            title:'解压 ' + name,
            prompt:'解压 <b>'+escHtml(name)+'</b> 到（点击目录名选择；同名文件将被覆盖）：',
            dir:dir, okText:'下一步',
            onOk:function(v){ probe(v); return false; }   /* 保持弹窗，等探测结果 */
        })){
            fmDialog({   /* 兜底：无目录数据时用输入框 */
                title:'解压 ' + name,
                html:'解压 <b>'+escHtml(name)+'</b> 到：<span class="mut" style="font-size:12px;display:block;margin-top:4px">目标文件夹（相对于根目录），留空表示当前目录；同名文件将被覆盖</span>',
                input:{value:dir, placeholder:'例如：extracted'},
                okText:'下一步',
                onOk:function(v){
                    v=v.replace(/^\s+|\s+$/g,'').replace(/\\/g,'/');
                    if(v==='./')v='';
                    probe(v); return false;
                }
            });
        }
    }
    function fmBatchSel(){
        var out=[];
        var cks=document.querySelectorAll('input.fm-ck:checked');
        for(var i=0;i<cks.length;i++)out.push(cks[i].getAttribute('data-path'));
        return out;
    }
    function fmBatchSync(){
        var n=fmBatchSel().length;
        var bar=document.getElementById('fm-batchbar'),cnt=document.getElementById('fm-batchcount');
        if(bar){bar.style.display=n?'flex':'none';}
        if(cnt)cnt.textContent=n;
    }
    function fmSelAll(master){
        var cks=document.querySelectorAll('input.fm-ck');
        for(var i=0;i<cks.length;i++)cks[i].checked=master.checked;
        fmBatchSync();
    }
    function fmBatchClear(){
        var cks=document.querySelectorAll('input.fm-ck');
        for(var i=0;i<cks.length;i++)cks[i].checked=false;
        var sa=document.getElementById('fm-selall'); if(sa)sa.checked=false;
        fmBatchSync();
    }
    function fmBatchDelete(){
        var p=fmBatchSel(); if(!p.length)return;
        fmDialog({
            title:'批量删除确认',
            html:'确定删除选中的 <b>'+p.length+'</b> 项吗？<br><span class="mut">删除后会先移入回收站，可在「设置 → 回收站」中恢复。</span>',
            okText:'移入回收站', danger:true,
            onOk:function(){
                var f=document.createElement('form');
                f.method='POST'; f.action=location.pathname;
                var add=function(k,v){var i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.appendChild(i);};
                add('action','batchdelete'); add('csrf',FM_CSRF); add('dir',FM_DIR);
                for(var i=0;i<p.length;i++)add('paths[]',p[i]);
                document.body.appendChild(f); f.submit();
            }
        });
    }
    function fmBatchMove(){
        var p=fmBatchSel(); if(!p.length)return;
        var go=function(v){
            var f=document.createElement('form');
            f.method='POST'; f.action=location.pathname;
            var add=function(k,val){var i=document.createElement('input');i.type='hidden';i.name=k;i.value=val;f.appendChild(i);};
            add('action','batchmove'); add('csrf',FM_CSRF); add('dir',FM_DIR); add('target',v);
            for(var i=0;i<p.length;i++)add('paths[]',p[i]);
            document.body.appendChild(f); f.submit();
        };
        if(!fmDirPickDialog({
            title:'批量移动',
            prompt:'将选中的 <b>'+p.length+'</b> 项移动到（点击目录名选择；目标同名项将跳过）：',
            dir:'', okText:'移动',
            onOk:function(v){ go(v); }
        })){
            fmDialog({   /* 兜底：无目录数据时用输入框 */
                title:'批量移动',
                html:'将选中的 <b>'+p.length+'</b> 项移动到：<span class="mut" style="font-size:12px;display:block;margin-top:4px">目标文件夹（相对于根目录），留空表示根目录；目标同名项将跳过</span>',
                input:{value:'', placeholder:'例如：archive/2026'},
                okText:'移动',
                onOk:function(v){
                    v=v.replace(/^\s+|\s+$/g,'').replace(/\\/g,'/'); if(v==='./')v='';
                    go(v);
                }
            });
        }
    }
    function fmBatchCopy(){
        var p=fmBatchSel(); if(!p.length)return;
        var go=function(v){
            var f=document.createElement('form');
            f.method='POST'; f.action=location.pathname;
            var add=function(k,val){var i=document.createElement('input');i.type='hidden';i.name=k;i.value=val;f.appendChild(i);};
            add('action','batchcopy'); add('csrf',FM_CSRF); add('dir',FM_DIR); add('target',v);
            for(var i=0;i<p.length;i++)add('paths[]',p[i]);
            document.body.appendChild(f); f.submit();
        };
        if(!fmDirPickDialog({
            title:'批量复制',
            prompt:'将选中的 <b>'+p.length+'</b> 项复制到（点击目录名选择；同名自动重命名）：',
            dir:'', okText:'复制',
            onOk:function(v){ go(v); }
        })){
            fmDialog({
                title:'批量复制',
                html:'将选中的 <b>'+p.length+'</b> 项复制到：<span class="mut" style="font-size:12px;display:block;margin-top:4px">目标文件夹（相对于根目录），留空表示根目录；同名自动重命名</span>',
                input:{value:'', placeholder:'例如：backup/2026'},
                okText:'复制',
                onOk:function(v){
                    v=v.replace(/^\s+|\s+$/g,'').replace(/\\/g,'/'); if(v==='./')v='';
                    go(v);
                }
            });
        }
    }
    function fmBatchShare(){
        var p=fmBatchSel(); if(!p.length)return;
        var items=[];
        for(var i=0;i<p.length;i++)items.push({path:p[i],name:p[i].split('/').pop()});
        fmShareOpenBatch(items);
    }
    function fmBatchZip(){
        var p=fmBatchSel(); if(!p.length)return;
        var f=document.createElement('form');
        f.method='POST'; f.action=location.pathname;
        var add=function(k,v){var i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.appendChild(i);};
        add('action','zipdl'); add('csrf',FM_CSRF); add('dir',FM_DIR);
        for(var i=0;i<p.length;i++)add('paths[]',p[i]);
        document.body.appendChild(f); f.submit();
    }
    function fmBatchCompress(){
        var p=fmBatchSel(); if(!p.length)return;
        fmDialog({
            title:'压缩为 ZIP',
            html:'将选中的 <b>'+p.length+'</b> 项压缩为：<span class="mut" style="font-size:12px;display:block;margin-top:4px">保存在当前目录，同名自动加后缀</span>',
            input:{value:'archive-'+new Date().toISOString().slice(0,10)+'.zip', placeholder:'archive.zip'},
            okText:'下一步',
            onOk:function(v){
                v=v.replace(/^\s+|\s+$/g,''); if(v===''){fmDlgErr('名称不能为空');return false;}
                setTimeout(function(){
                    fmDialog({
                        title:'是否加密码',
                        html:'是否为压缩包 <b>'+escHtml(v)+'</b> 添加密码？<span class="mut" style="font-size:12px;display:block;margin-top:4px">AES-256 加密；解压时需输入密码。</span>',
                        okText:'加密码',
                        cancelText:'不加密',
                        onOk:function(){
                            setTimeout(function(){
                                fmDialog({
                                    title:'设置压缩密码',
                                    message:'请输入压缩包密码：',
                                    input:{placeholder:'压缩密码'},
                                    okText:'确认压缩',
                                    onOk:function(pw){
                                        if(pw===''){fmDlgErr('密码不能为空');return false;}
                                        fmDoCompress(p,v,pw);
                                    }
                                });
                            },0);
                        },
                        onCancel:function(){ fmDoCompress(p,v,''); }
                    });
                },0);
            }
        });
    }
    function fmDoCompress(paths,zipname,password){
        var f=document.createElement('form');
        f.method='POST'; f.action=location.pathname;
        var add=function(k,val){var i=document.createElement('input');i.type='hidden';i.name=k;i.value=val;f.appendChild(i);};
        add('action','compress'); add('csrf',FM_CSRF); add('dir',FM_DIR); add('zipname',zipname); add('password',password);
        for(var i=0;i<paths.length;i++)add('paths[]',paths[i]);
        document.body.appendChild(f); f.submit();
    }
    /* ---- 空闲自动登出倒计时（FM_IDLE_LEFT 由顶栏脚本设置，≤0 表示未启用） ---- */
    function fmIdleTick(){
        if(typeof FM_IDLE_LEFT!=='number'||FM_IDLE_LEFT<=0)return;
        FM_IDLE_LEFT--;
        var b=document.getElementById('fm-idle-badge');
        if(FM_IDLE_LEFT<=0){window.removeEventListener('click',fmIdleReset);window.removeEventListener('keydown',fmIdleReset);window.location.href=location.pathname;return;}
        if(b){
            if(FM_IDLE_LEFT<300){
                var mm=Math.floor(FM_IDLE_LEFT/60),ss=FM_IDLE_LEFT%60;
                b.style.display=''; b.textContent='⏱ '+mm+':'+(ss<10?'0':'')+ss+' 后自动登出';
            }else{
                b.style.display='none';   /* 重置后远离超时：由 tick 统一收起，避免与 fmIdleReset 打架闪烁 */
            }
        }
        setTimeout(fmIdleTick,1000);
    }
    function fmIdleReset(){
        if(typeof FM_IDLE_LEFT!=='number')return;
        FM_IDLE_LEFT=FM_IDLE_TIMEOUT;   /* 只重置数值；徽章显隐由 fmIdleTick 每秒统一决定 */
    }
    /* ---- 主题切换：皮肤（极简/卡片/几何）+ 日/夜模式 ---- */
    var FM_SKINS={default:'默认',minimal:'极简',geometric:'几何'};
    var FM_SKIN_BG={default:'#f4f6fa',minimal:'#ffffff',geometric:'#f3efe6'};
    function fmSyncThemeMeta(){
        var dark=document.documentElement.getAttribute('data-theme')==='dark';
        var s=document.documentElement.getAttribute('data-skin');
        if(!FM_SKINS[s])s='default';
        var m=document.querySelector('meta[name=theme-color]');
        if(m)m.content=(dark?'#0d1017':(FM_SKIN_BG[s]||'#f4f6fa'));
    }
    function fmSkinApply(s){
        if(!FM_SKINS[s])s='default';
        document.documentElement.setAttribute('data-skin',s);
        var lb=document.getElementById('fm-skin-label');
        if(lb)lb.textContent=FM_SKINS[s];
        var cur=document.getElementById('fm-skin-cur');
        if(cur)cur.textContent=FM_SKINS[s];
        var opts=document.querySelectorAll('[data-skin-opt]');
        for(var i=0;i<opts.length;i++){
            if(opts[i].getAttribute('data-skin-opt')===s)opts[i].classList.add('active');
            else opts[i].classList.remove('active');
        }
        fmSyncThemeMeta();
    }
    function fmSetSkin(s){
        if(!FM_SKINS[s])return;
        try{localStorage.setItem('fm_skin',s);}catch(e){}
        fmSkinApply(s);
        if(typeof fmCloseDD==='function')fmCloseDD();
    }
    function fmThemeApply(t){
        if(t==='dark')document.documentElement.setAttribute('data-theme','dark');
        else document.documentElement.removeAttribute('data-theme');
        var bi=document.getElementById('fm-theme-item');
        if(bi)bi.textContent=(t==='dark'?'日间模式':'夜间模式');
        var bb=document.getElementById('fm-theme-btn');
        if(bb)bb.textContent=(t==='dark'?'☀️':'🌙');
        fmSyncThemeMeta();
    }
    function fmThemeToggle(){
        var t=document.documentElement.getAttribute('data-theme')==='dark'?'light':'dark';
        try{localStorage.setItem('fm_theme',t);}catch(e){}
        fmThemeApply(t);
    }
    var fmMoreBtn=null;
    function fmMore(e,dir,path,name,isDir,canEdit,isZip,isHtml,authed){
        e.stopPropagation();
        var m=document.getElementById('fm-more-menu');
        /* 再次点击同一行按钮 = 收起；点其他行按钮 = 直接切换到新菜单 */
        if(m.style.display==='block' && fmMoreBtn===e.currentTarget){ fmCloseMore(); return; }
        fmMoreBtn=e.currentTarget;
        var show=function(id,on){document.getElementById(id).style.display=on?'':'none';};
        document.getElementById('m-view').href='?view='+encodeURIComponent(path);
        document.getElementById('m-edit').href='?edit='+encodeURIComponent(path);
        document.getElementById('m-dl').href='?dl='+encodeURIComponent(path);
        document.getElementById('m-rename').onclick=function(){fmCloseMore();fmRename(dir,path,name);};
        document.getElementById('m-copy').onclick=function(){fmCloseMore();fmCopy(dir,path,name);};
        document.getElementById('m-extract').onclick=function(){fmCloseMore();fmExtract(dir,path,name);};
        document.getElementById('m-share').onclick=function(){fmCloseMore();fmShareOpen(path,name,isDir);};
        document.getElementById('m-props').onclick=function(){fmCloseMore();fmPropsOpen(path,name,isDir);};
        document.getElementById('m-del').onclick=function(){fmCloseMore();fmDelete(dir,path,name,isDir);};
        show('m-view',!isDir);
        show('m-edit',canEdit&&authed);
        show('m-dl',!isDir);
        show('m-extract',isZip);
        show('m-rename',authed);
        show('m-copy',authed);
        show('m-share',authed);
        show('m-props',authed);
        show('m-del',authed);
        var r=e.currentTarget.getBoundingClientRect();
        m.style.display='block';
        m.style.top=(r.bottom+6)+'px';
        m.style.right='auto';
        m.style.left=Math.max(8,Math.min(r.left,window.innerWidth-100))+'px';
    }
    function fmCloseMore(){
        var m=document.getElementById('fm-more-menu');
        if(m)m.style.display='none';
        fmMoreBtn=null;
    }
    function fmDelete(dir,path,name,isDir){
        fmDialog({
            title:'移入回收站',
            html:'确定删除 <b>'+escHtml(name)+'</b> '+(isDir?'<b style="color:var(--warn)">文件夹</b>（将连同内部全部内容一起移入回收站）':'<b style="color:var(--text)">文件</b>')+'吗？<br><span class="mut">删除后会先移入回收站，可在「设置 → 回收站」中恢复。</span>',
            okText:'移入回收站', danger:true,
            onOk:function(){ fmPost({action:'delete',csrf:FM_CSRF,dir:dir,path:path}); }
        });
    }
    function fmRename(dir,path,name){
        fmDialog({
            title:'重命名',
            html:'重命名 <b>'+escHtml(name)+'</b>：',
            input:{value:name},
            okText:'重命名',
            onOk:function(v){
                v=v.replace(/^\s+|\s+$/g,'');
                if(v===''){fmDlgErr('名称不能为空');return false;}
                if(v===name){fmDlgErr('名称未修改');return false;}
                fmPost({action:'rename',csrf:FM_CSRF,dir:dir,path:path,newname:v});
            }
        });
    }
    /* ---- 列表内 Markdown 预览：表格下方单例容器，一次只展开一个（新开替换旧开） ---- */
    var fmMdPath=null;
    function fmMdClearBtns(){
        var b=document.querySelectorAll('.md-toggle.md-on');
        for(var i=0;i<b.length;i++)b[i].classList.remove('md-on');
    }
    function fmMdMarkBtn(path){
        fmMdClearBtns();
        var b=document.querySelectorAll('.md-toggle');
        for(var i=0;i<b.length;i++){
            if(b[i].getAttribute('data-path')===path){b[i].classList.add('md-on');break;}
        }
    }
    function fmMdToggle(path){
        var view=document.getElementById('fm-md-view');
        if(!view)return;
        if(fmMdPath===path){fmMdClose();return;}   /* 再点同一个 = 收起 */
        fmMdPath=path;
        fmMdMarkBtn(path);
        view.innerHTML='<div class="panel md-inline"><div class="md-head"><span>📖 '+escHtml(path.split('/').pop())+'<span class="mut" style="font-weight:400;font-size:12px;margin-left:8px">'+escHtml(path)+'</span></span><button class="btn sm" type="button" onclick="fmMdClose()">收起</button></div><div class="md-body">加载中…</div></div>';
        var body=view.querySelector('.md-body');
        var xhr=new XMLHttpRequest();
        xhr.open('GET','?md='+encodeURIComponent(path));
        xhr.onload=function(){ body.innerHTML=(xhr.status===200)?xhr.responseText:'<div class="empty">渲染失败（'+xhr.status+'）</div>'; };
        xhr.onerror=function(){ body.innerHTML='<div class="empty">网络错误</div>'; };
        xhr.send();
    }
    function fmMdClose(){
        fmMdPath=null;
        fmMdClearBtns();
        var view=document.getElementById('fm-md-view');
        if(view)view.innerHTML='';
    }
    function fmEncDel(path){
        fmDialog({
            title:'解除文件夹加密',
            html:'解除 <b>'+escHtml(path)+'</b> 的加密：<span class="mut" style="font-size:12px;display:block;margin-top:4px">需验证管理员当前密码。</span>',
            input:{placeholder:'管理员当前密码',type:'password'},
            okText:'解除加密', danger:true,
            onOk:function(v){
                if(v===''){fmDlgErr('请输入当前密码');return false;}
                fmPost({action:'changeenc',csrf:FM_CSRF,op:'del',encpath:path,curpass:v});
            }
        });
    }
    function fmMkdir(dir){
        fmDialog({
            title:'新建文件夹',
            message:'请输入新文件夹名称：',
            input:{placeholder:'文件夹名称'},
            okText:'创建',
            onOk:function(v){
                v=v.replace(/^\s+|\s+$/g,'');
                if(v===''){fmDlgErr('名称不能为空');return false;}
                fmPost({action:'mkdir',csrf:FM_CSRF,dir:dir,name:v});
            }
        });
    }
    function fmtSize(b){
        if(b<1024)return b+' B';
        var u=['KB','MB','GB','TB'],i=-1;
        do{b/=1024;i++;}while(b>=1024&&i<u.length-1);
        return Math.round(b*10)/10+' '+u[i];
    }
    function escHtml(s){
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    /* ---- 顶栏下拉菜单 ---- */
    function fmToggleDD(e){
        e.stopPropagation();
        var menu=e.currentTarget.parentNode.querySelector('.dd-menu');
        var wasOpen=menu.classList.contains('show');
        fmCloseDD();
        if(!wasOpen)menu.classList.add('show');
    }
    function fmCloseDD(){
        var ms=document.querySelectorAll('.dd-menu.show');
        for(var i=0;i<ms.length;i++)ms[i].classList.remove('show');
        var subs=document.querySelectorAll('.dd-sub.open');
        for(var j=0;j<subs.length;j++)subs[j].classList.remove('open');
        var btns=document.querySelectorAll('.dd-sub-btn[aria-expanded="true"]');
        for(var k=0;k<btns.length;k++)btns[k].setAttribute('aria-expanded','false');
    }
    /* ---- 二级菜单（主题） ---- */
    function fmToggleSub(e){
        e.stopPropagation();
        var wrap=e.currentTarget.parentNode;
        var menu=wrap.querySelector('.dd-submenu');
        var isOpen=menu.classList.contains('show');
        var hoverMode=window.matchMedia&&window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        if(hoverMode&&isOpen)return;   /* 桌面端悬停已展开时，点击不收起 */
        var ms=document.querySelectorAll('.dd-submenu.show');
        for(var i=0;i<ms.length;i++)ms[i].classList.remove('show');
        var os=document.querySelectorAll('.dd-sub.open');
        for(var j=0;j<os.length;j++)os[j].classList.remove('open');
        var ab=document.querySelectorAll('.dd-sub-btn[aria-expanded="true"]');
        for(var k=0;k<ab.length;k++)ab[k].setAttribute('aria-expanded','false');
        if(!isOpen){
            menu.classList.add('show');
            wrap.classList.add('open');
            e.currentTarget.setAttribute('aria-expanded','true');
        }
    }
    /* ---- 上传弹窗 ---- */
    function fmOpenUpload(){
        var m=document.getElementById('fm-modal'); if(!m)return;
        m.classList.add('show'); fmUpReset();
    }
    function fmCloseUpload(){
        var m=document.getElementById('fm-modal'); if(m)m.classList.remove('show');
    }
    /* ---- 设置弹窗：每个设置项独立弹窗 ---- */
    function fmOpenSet(key){
        var m=document.getElementById('fm-set-'+key); if(!m)return;
        fmCloseSet();
        m.classList.add('show');
        var f=m.querySelector('input:not([type=hidden]):not([style*="display:none"])');
        if(f)setTimeout(function(){f.focus();},50);
    }
    function fmCloseSet(){
        var ms=document.querySelectorAll('.modal-mask[id^="fm-set-"]');
        for(var i=0;i<ms.length;i++)ms[i].classList.remove('show');
    }
    function fmUpReset(){
        fmUpFiles=[];
        var inp=document.getElementById('fm-file-input'); if(inp)inp.value='';
        document.getElementById('fm-filelist').innerHTML='';
        document.getElementById('fm-upinfo').textContent='';
        document.getElementById('fm-progress-wrap').style.display='none';
        document.getElementById('fm-progress-bar').style.width='0';
        var u=document.getElementById('fm-upmsg'); u.className='upmsg'; u.textContent='';
        document.getElementById('fm-upbtn').disabled=false;
        var pb=document.getElementById('fm-up-pause'); if(pb){pb.style.display='none'; pb.textContent='暂停';}
        if(fmUpState){ fmUpState.cancelled=true; if(fmUpState.timer)clearInterval(fmUpState.timer); if(fmUpState.xhr){try{fmUpState.xhr.abort();}catch(e){}} fmUpState=null; }
    }
    var fmUpFiles=[];   /* 累积选择：{f:File对象, path:相对路径（文件夹上传含目录结构）} */
    function fmUpAddFiles(fileList,relMode){
        for(var i=0;i<fileList.length;i++){
            var f=fileList[i];
            fmUpPush(f, relMode?(f.webkitRelativePath||f.name):f.name);
        }
        fmUpRenderFiles();
    }
    function fmUpAddPaths(arr){
        for(var i=0;i<arr.length;i++)fmUpPush(arr[i].file,arr[i].path);
        fmUpRenderFiles();
    }
    function fmUpPush(f,path){
        for(var j=0;j<fmUpFiles.length;j++){
            if(fmUpFiles[j].path===path&&fmUpFiles[j].f.size===f.size&&fmUpFiles[j].f.lastModified===f.lastModified)return;
        }
        fmUpFiles.push({f:f,path:path});
    }
    function fmUpRemove(i){ fmUpFiles.splice(i,1); fmUpRenderFiles(); }
    /* ---- 拖拽文件夹：递归遍历目录树收集全部文件（含相对路径） ---- */
    function fmReadDir(reader,cb){
        var all=[];
        (function next(){
            reader.readEntries(function(res){
                if(!res.length){cb(all);return;}
                all=all.concat(res); next();
            },function(){cb(all);});
        })();
    }
    function fmWalkEntry(entry,base,out,done){
        if(entry.isFile){
            entry.file(function(f){
                out.push({file:f,path:(base?base+'/':'')+f.name});
                done();
            },function(){done();});
        }else if(entry.isDirectory){
            var sub=(base?base+'/':'')+entry.name;
            fmReadDir(entry.createReader(),function(list){
                if(!list.length){done();return;}
                var pend=list.length;
                list.forEach(function(en){ fmWalkEntry(en,sub,out,function(){ if(--pend===0)done(); }); });
            });
        }else done();
    }
    function fmAddDrop(dt){
        var out=[],hasEntry=false;
        if(dt.items&&dt.items.length){
            var entries=[];
            /* 必须在事件回调内同步取 entry（事件结束后 DataTransferItemList 会失效） */
            for(var i=0;i<dt.items.length;i++){
                if(dt.items[i].kind!=='file')continue;
                var en=dt.items[i].webkitGetAsEntry?dt.items[i].webkitGetAsEntry():null;
                if(en){hasEntry=true;entries.push(en);}
            }
            if(hasEntry){
                var pend=entries.length;
                entries.forEach(function(en){
                    fmWalkEntry(en,'',out,function(){ if(--pend===0){ if(out.length)fmUpAddPaths(out); } });
                });
                return;
            }
        }
        if(dt.files&&dt.files.length)fmUpAddFiles(dt.files,false);
    }
    function fmUpRenderFiles(){
        var list=document.getElementById('fm-filelist');
        var n=fmUpFiles.length,tot=0,html='';
        for(var i=0;i<n;i++){
            var u=fmUpFiles[i],f=u.f;
            tot+=f.size;
            var dot=u.path.lastIndexOf('.');
            var ext=(dot>-1&&dot<u.path.length-1)?u.path.slice(dot+1):'';
            var type=ext?ext.toUpperCase():(f.type||'未知');
            html+='<div class="fileitem" data-name="'+escHtml(u.path)+'"><span class="fname" title="'+escHtml(u.path)+'">'+escHtml(u.path)+'</span>'
                 +'<span class="fmeta">大小：'+fmtSize(f.size)+'，类型：'+escHtml(type)+'</span>'
                 +'<button type="button" class="fitem-x" title="移除" onclick="fmUpRemove('+i+')">×</button></div>';
        }
        list.innerHTML=n?('<div class="filehead">已选择 '+n+' 个文件，共 '+fmtSize(tot)+'</div>'+html):'';
        /* 选好文件后即显示进度条（0%），上传时填充 */
        document.getElementById('fm-progress-wrap').style.display=n?'block':'none';
        document.getElementById('fm-progress-bar').style.width='0';
        if(n)fmCheckConflicts();
    }
    /* ---- 同名冲突检测与选择 ---- */
    function fmCheckConflicts(){
        if(!fmUpFiles.length)return;
        var names=[];
        for(var i=0;i<fmUpFiles.length;i++)names.push(fmUpFiles[i].path);
        var fd=new FormData();
        fd.append('action','checkname'); fd.append('csrf',FM_CSRF); fd.append('dir',FM_DIR);
        fd.append('names',JSON.stringify(names));
        var xhr=new XMLHttpRequest();
        xhr.open('POST',location.pathname);
        xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
        xhr.onload=function(){
            var r=null; try{r=JSON.parse(xhr.responseText);}catch(e){}
            if(r&&r.ok&&r.exists&&r.exists.length)fmMarkConflicts(r.exists);
        };
        xhr.send(fd);
    }
    function fmMarkConflicts(exists){
        var map={};
        for(var i=0;i<exists.length;i++)map[exists[i]]=1;
        var items=document.querySelectorAll('#fm-filelist .fileitem');
        for(var i=0;i<items.length;i++){
            var name=items[i].getAttribute('data-name');
            if(!map[name])continue;
            items[i].classList.add('conflict');
            var copt=document.createElement('div');
            copt.className='conflict-opts';
            var badge=document.createElement('span');
            badge.className='cbadge'; badge.textContent='⚠ 同名';
            var sel=document.createElement('select');
            sel.className='conflict-sel';
            sel.setAttribute('data-name',name);
            sel.innerHTML='<option value="rename">重命名上传</option><option value="overwrite">覆盖上传</option>';
            copt.appendChild(badge);
            copt.appendChild(sel);
            items[i].appendChild(copt);
            fmSegEnhance(sel);
        }
    }
    function fmUpRandId(){
        var a=new Uint8Array(16);
        if(window.crypto&&window.crypto.getRandomValues){window.crypto.getRandomValues(a);}
        else{for(var i=0;i<16;i++)a[i]=Math.floor(Math.random()*256);}
        var s='';
        for(var j=0;j<16;j++){var h=a[j].toString(16);s+=(h.length<2?'0':'')+h;}
        return s;
    }
    function fmUpChunkSize(size){
        if(size<=1024*1024)return 64*1024;
        if(size<=8*1024*1024)return 256*1024;
        return 2*1024*1024;
    }
    function fmUpFmtSpeed(b){
        if(!isFinite(b)||b<=0)return '0 B/s';
        if(b<1024)return Math.max(1,Math.round(b))+' B/s';
        if(b<1024*1024)return (b/1024).toFixed(1)+' KB/s';
        if(b<1024*1024*1024)return (b/1024/1024).toFixed(2)+' MB/s';
        return (b/1024/1024/1024).toFixed(2)+' GB/s';
    }
    function fmUpFmtEta(s){
        if(!isFinite(s)||s<=0)return '--';
        if(s<60)return Math.round(s)+'秒';
        if(s<3600)return Math.floor(s/60)+'分'+Math.round(s%60)+'秒';
        if(s<86400)return Math.floor(s/3600)+'小时'+Math.floor((s%3600)/60)+'分';
        return '>24小时';
    }
    var fmUpState=null;
    function fmUpPause(){
        var st=fmUpState; if(!st||st.done||st.cancelled)return;
        var pb=document.getElementById('fm-up-pause');
        if(!st.paused){
            st.paused=true; st.speed=0; st.lastT=0; st.lastB=0;
            if(pb)pb.textContent='继续';
            if(st.xhr){try{st.xhr.abort();}catch(e){}}
        }else{
            st.paused=false; st.speed=0; st.lastT=0; st.lastB=0;
            if(pb)pb.textContent='暂停';
            var ws=st.waiters||[]; st.waiters=[];
            for(var i=0;i<ws.length;i++){try{ws[i]();}catch(e){}}
        }
    }
    function fmUpMarkDone(item){
        var els=document.querySelectorAll('#fm-filelist .fileitem');
        for(var i=0;i<els.length;i++){
            if(els[i].getAttribute('data-name')===item.path){els[i].classList.add('done');}
        }
    }
    function fmDoUpload(){
        if(!fmUpFiles.length){fmDialog({title:'提示',message:'请先选择文件',hideCancel:true});return;}
        if(fmUpState&&!fmUpState.done&&!fmUpState.cancelled)return;
        /* 读取每个冲突文件的用户选择：覆盖 / 重命名 */
        var sels=document.getElementById('fm-filelist').querySelectorAll('select.conflict-sel');
        var modeMap={};
        for(var s=0;s<sels.length;s++)modeMap[sels[s].getAttribute('data-name')]=sels[s].value;
        var bar=document.getElementById('fm-progress-bar');
        var info=document.getElementById('fm-upinfo');
        var msgEl=document.getElementById('fm-upmsg');
        var btn=document.getElementById('fm-upbtn');
        var pbtn=document.getElementById('fm-up-pause');
        document.getElementById('fm-progress-wrap').style.display='block';
        msgEl.className='upmsg'; msgEl.textContent=''; btn.disabled=true; if(pbtn)pbtn.style.display='';
        var totalBytes=0;
        for(var i=0;i<fmUpFiles.length;i++)totalBytes+=fmUpFiles[i].f.size;
        var st=fmUpState={paused:false,cancelled:false,done:false,xhr:null,timer:null,waiters:[],doneBytes:0,curLoaded:0,speed:0,lastT:0,lastB:0,pos:0,start:Date.now()};
        function setInfo(){
            var curBytes=Math.min(totalBytes, st.doneBytes + (st.curLoaded||0));
            var p=totalBytes>0?Math.floor(curBytes/totalBytes*100):0;
            if(p>99&&!st.done)p=99;
            bar.style.width=p+'%';
            if(st.done)return;
            var now=Date.now();
            if(!st.paused){
                if(!st.lastT){st.lastT=now;st.lastB=curBytes;}
                var dt=(now-st.lastT)/1000;
                if(dt>=0.45){
                    var inst=(curBytes-st.lastB)/dt;
                    if(inst<0)inst=0;
                    st.speed=st.speed?(st.speed*0.55+inst*0.45):inst;
                    st.lastT=now; st.lastB=curBytes;
                }
            }
            var txt=(st.paused?'已暂停 ':'上传中 ')+p+'%';
            if(!st.paused&&st.speed>0)txt+=' · '+fmUpFmtSpeed(st.speed);
            if(!st.paused&&st.speed>0&&curBytes<totalBytes){
                var eta=Math.ceil((totalBytes-curBytes)/st.speed);
                if(eta>0)txt+=' · 剩余 '+fmUpFmtEta(eta);
            }
            txt+=' · 文件 '+(st.pos+1)+'/'+fmUpFiles.length;
            info.textContent=txt;
        }
        st.timer=setInterval(setInfo,500);
        function cleanup(){
            if(st.timer){clearInterval(st.timer);st.timer=null;}
            if(pbtn){pbtn.style.display='none';pbtn.textContent='暂停';}
            st.xhr=null; btn.disabled=false;
        }
        function waitResume(){
            return new Promise(function(res){ if(!st.paused)res(); else st.waiters.push(res); });
        }
        function fail(msg){
            st.done=true; cleanup(); info.textContent='';
            msgEl.className='upmsg show err'; msgEl.textContent=msg||'网络错误，上传中断';
        }
        function sendChunk(item,idx,total,chunkSize,overwrite,attempt){
            return new Promise(function(resolve,reject){
                if(st.cancelled){reject(new Error('已取消'));return;}
                if(st.paused){waitResume().then(function(){sendChunk(item,idx,total,chunkSize,overwrite,attempt).then(resolve,reject);});return;}
                var f=item.f;
                st.curLoaded=0;
                var start=idx*chunkSize, end=Math.min(f.size,start+chunkSize);
                var fd=new FormData();
                fd.append('action','uploadchunk'); fd.append('csrf',FM_CSRF); fd.append('dir',FM_DIR);
                fd.append('upload_id',item.uid); fd.append('path',item.path);
                fd.append('index',idx); fd.append('total',total);
                fd.append('overwrite',overwrite?'1':'0');
                fd.append('chunk',f.slice(start,end),'chunk');
                var xhr=new XMLHttpRequest();
                st.xhr=xhr;
                xhr.open('POST',location.pathname);
                xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
                xhr.timeout=60000;
                xhr.upload.onprogress=function(e){
                    if(e.lengthComputable&&!st.paused){
                        st.curLoaded=Math.min(e.loaded,end-start);
                        setInfo();
                    }
                };
                var retry=function(){
                    if(st.cancelled){reject(new Error('已取消'));return;}
                    if(st.paused){waitResume().then(function(){sendChunk(item,idx,total,chunkSize,overwrite,attempt).then(resolve,reject);});return;}
                    if(attempt<4){setTimeout(function(){sendChunk(item,idx,total,chunkSize,overwrite,attempt+1).then(resolve,reject);},500*(attempt+1));}
                    else reject(new Error('网络错误，上传中断'));
                };
                xhr.onload=function(){
                    st.xhr=null;
                    var r=null; try{r=JSON.parse(xhr.responseText);}catch(e){}
                    if(r&&r.ok)resolve(r);
                    else if(r&&r.msg)reject(new Error(r.msg));
                    else reject(new Error('上传失败（HTTP '+xhr.status+'）'));
                };
                xhr.onerror=function(){st.curLoaded=0;retry();};
                xhr.ontimeout=function(){st.curLoaded=0;retry();};
                xhr.onabort=function(){
                    st.xhr=null; st.curLoaded=0;
                    if(st.paused)reject({paused:true});
                    else if(st.cancelled)reject(new Error('已取消'));
                    else retry();
                };
                xhr.send(fd);
            });
        }
        function uploadFile(pos){
            st.pos=pos;
            if(pos>=fmUpFiles.length){
                st.doneBytes=totalBytes; st.done=true;
                bar.style.width='100%'; cleanup();
                msgEl.className='upmsg show ok';
                msgEl.textContent='上传完成：成功 '+fmUpFiles.length+' 个';
                setTimeout(function(){location.reload();},800);
                return;
            }
            if(st.cancelled)return;
            if(st.paused){waitResume().then(function(){uploadFile(pos);});return;}
            var item=fmUpFiles[pos];
            var size=item.f.size;
            var chunkSize=fmUpChunkSize(size);
            var total=Math.max(1,Math.ceil(size/chunkSize));
            item.uid=fmUpRandId();
            var overwrite=(modeMap[item.path]==='overwrite');
            (function next(idx){
                if(st.cancelled)return;
                if(idx>=total){fmUpMarkDone(item);uploadFile(pos+1);return;}
                sendChunk(item,idx,total,chunkSize,overwrite,0).then(function(){
                    st.curLoaded=0;
                    st.doneBytes+=Math.min(chunkSize,size-idx*chunkSize);
                    setInfo();
                    next(idx+1);
                }).catch(function(err){
                    if(err&&err.paused){waitResume().then(function(){next(idx);});return;}
                    fail(err&&err.message?err.message:'上传失败');
                });
            })(0);
        }
        uploadFile(0);
    }
    window.addEventListener('DOMContentLoaded',function(){
        /* 设置二级菜单：桌面端悬停展开（主题 / 系统设置 / 文件与分享 / 日志与状态） */
        var subEls=document.querySelectorAll('.dropdown .dd-sub');
        if(window.matchMedia&&window.matchMedia('(hover: hover) and (pointer: fine)').matches){
            for(var si=0;si<subEls.length;si++){
                (function(sub){
                    var subHideTimer=null;
                    sub.addEventListener('mouseenter',function(){
                        if(subHideTimer){clearTimeout(subHideTimer);subHideTimer=null;}
                        for(var j=0;j<subEls.length;j++){
                            if(subEls[j]===sub)continue;
                            var om=subEls[j].querySelector('.dd-submenu'),ob=subEls[j].querySelector('.dd-sub-btn');
                            if(om)om.classList.remove('show');
                            subEls[j].classList.remove('open');
                            if(ob)ob.setAttribute('aria-expanded','false');
                        }
                        var m=sub.querySelector('.dd-submenu'),b=sub.querySelector('.dd-sub-btn');
                        if(!m)return;
                        m.classList.add('show');
                        sub.classList.add('open');
                        if(b)b.setAttribute('aria-expanded','true');
                    });
                    sub.addEventListener('mouseleave',function(){
                        if(subHideTimer)clearTimeout(subHideTimer);
                        subHideTimer=setTimeout(function(){
                            var m=sub.querySelector('.dd-submenu'),b=sub.querySelector('.dd-sub-btn');
                            if(m)m.classList.remove('show');
                            sub.classList.remove('open');
                            if(b)b.setAttribute('aria-expanded','false');
                            subHideTimer=null;
                        },180);
                    });
                })(subEls[si]);
            }
        }
        /* 上传弹窗事件绑定 */
        var inp=document.getElementById('fm-file-input');
        var drop=document.getElementById('fm-drop');
        if(inp&&drop){
            drop.addEventListener('click',function(){inp.click();});
            inp.addEventListener('change',function(){ fmUpAddFiles(this.files,false); this.value=''; });
            var din=document.getElementById('fm-dir-input');
            if(din)din.addEventListener('change',function(){ fmUpAddFiles(this.files,true); this.value=''; });
            ['dragover','dragenter'].forEach(function(ev){
                drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.add('drag');});
            });
            ['dragleave','drop'].forEach(function(ev){
                drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.remove('drag');});
            });
            drop.addEventListener('drop',function(e){
                if(e.dataTransfer)fmAddDrop(e.dataTransfer);
            });
        }
        document.addEventListener('keydown',function(e){
            if(e.key==='Escape'){
                fmCloseUpload(); fmCloseSet(); fmDlgClose(); fmCloseDD(); fmCloseMore();
                if(typeof fmShareClose==='function')fmShareClose();
                if(typeof fmPropsClose==='function')fmPropsClose();
                if(typeof fmCtxClose==='function')fmCtxClose();
            }
            fmIdleReset();
        });
        document.addEventListener('click',function(e){
            if(!e.target.closest('.dropdown'))fmCloseDD();
            if(!e.target.closest('#fm-more-menu'))fmCloseMore();
            fmIdleReset();
        });
        window.addEventListener('scroll',function(){fmCloseMore();},{passive:true});
        /* 批量选择初始化 */
        var allCk=document.getElementById('fm-selall');
        if(allCk)allCk.checked=false;
        fmBatchSync();
        /* 默认直接展示当前目录的 README.md */
        try{if(typeof FM_MD_INIT!=='undefined'&&FM_MD_INIT)fmMdToggle(FM_MD_INIT);}catch(e){}
        /* 空闲倒计时启动（仅登录状态且剩余时间有效时） */
        if(FM_IDLE_LEFT>0)fmIdleTick();
        /* 主题与皮肤初始状态 */
        fmSkinApply(document.documentElement.getAttribute('data-skin')||'default');
        fmThemeApply(document.documentElement.getAttribute('data-theme')||'light');
        /* 拖拽移动绑定（桌面鼠标） */
        if(window.matchMedia&&window.matchMedia('(pointer: fine)').matches){
            var mv=document.querySelectorAll('.btn-move');
            for(var k=0;k<mv.length;k++){
                mv[k].draggable=true;
                mv[k].addEventListener('dragstart',fmDragStart);
                mv[k].addEventListener('dragend',fmDragEnd);
            }
            var dz=document.querySelectorAll('.fm-dropdir');
            for(var m=0;m<dz.length;m++){
                (function(el){
                    el.addEventListener('dragover',function(e){
                        if(!fmDragData)return;
                        e.preventDefault();
                        e.dataTransfer.dropEffect='move';
                        el.classList.add('drag-over');
                    });
                    el.addEventListener('dragleave',function(){el.classList.remove('drag-over');});
                    el.addEventListener('drop',function(e){
                        e.preventDefault();
                        el.classList.remove('drag-over');
                        if(!fmDragData)return;
                        var to=el.getAttribute('data-dir')||'';
                        var p=fmDragData.path;
                        fmDragData=null;
                        document.body.classList.remove('fm-dragging');
                        if((to||'')===(FM_DIR||''))return;   /* 拖回当前目录，忽略 */
                        fmDoMove(p,to);
                    });
                })(dz[m]);
            }
        }
        /* 悬浮提示自动消失 */
        var t=document.getElementById('fm-toast');
        if(t){
            var ms=t.classList.contains('err')?4500:2800;
            setTimeout(function(){
                t.style.transition='opacity .3s,transform .3s';
                t.style.opacity='0'; t.style.transform='translate(-50%,-10px)';
                setTimeout(function(){ if(t.parentNode)t.parentNode.removeChild(t); },320);
            },ms);
        }
    });
(function(){
    var FM_ENC_DIRS=window.FM_ENC_DIRS||[];
    var inp=document.getElementById('pp-encpath'),btn=document.getElementById('fm-enc-toggle'),menu=document.getElementById('fm-enc-menu'),list=document.getElementById('fm-enc-list');
    if(!inp||!btn||!menu||!list)return;
    function eH(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
    function render(){
        var q=inp.value.replace(/^\s+|\s+$/g,'').toLowerCase(),html='',n=0;
        for(var i=0;i<FM_ENC_DIRS.length;i++){
            var d=FM_ENC_DIRS[i];
            if(q&&d.toLowerCase().indexOf(q)<0)continue;
            if(++n>100){html+='<div class="enc-pick-empty">共 '+FM_ENC_DIRS.length+' 项，请输入关键字筛选</div>';break;}
            var segs=d.split('/'),name=segs[segs.length-1],dir=segs.slice(0,-1).join('/');
            html+='<button type="button" class="enc-pick-item" data-path="'+eH(d)+'" title="'+eH(d)+'"><span>📁</span><span><span class="ep-name">'+eH(name)+'</span>'+(dir?'<span class="ep-dir"> · '+eH(dir)+'</span>':'')+'</span></button>';
        }
        if(!html)html='<div class="enc-pick-empty">无匹配文件夹</div>';
        list.innerHTML=html;
    }
    function open(){render();menu.classList.add('show');}
    function close(){menu.classList.remove('show');}
    btn.addEventListener('click',function(e){e.stopPropagation();menu.classList.contains('show')?close():open();});
    inp.addEventListener('input',function(){if(!menu.classList.contains('show'))open();else render();});
    inp.addEventListener('click',function(e){e.stopPropagation();});
    menu.addEventListener('click',function(e){
        e.stopPropagation();
        var b=e.target.closest?e.target.closest('.enc-pick-item'):null;
        if(!b)return;
        inp.value=b.getAttribute('data-path');
        close();
    });
    document.addEventListener('click',close);
    document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});
})();

/* ============================================================
 *  分享弹窗
 * ========================================================== */
var fmShareTargets=[];
function fmShareOpen(path,name,isDir){
    fmShareTargets=[{path:path,name:name}];
    var tgt=document.getElementById('fm-share-target');
    if(tgt)tgt.textContent=(isDir?'文件夹：':'文件：')+name+'（'+path+'）';
    fmShareOpenCommon();
}
function fmShareOpenBatch(items){
    fmShareTargets=items||[];
    var tgt=document.getElementById('fm-share-target');
    if(tgt)tgt.textContent='已选择 '+fmShareTargets.length+' 项，将分别创建分享链接：'+(fmShareTargets.slice(0,3).map(function(x){return x.name;}).join('、'))+(fmShareTargets.length>3?' 等':'');
    fmShareOpenCommon();
}
function fmShareOpenCommon(){
    var ex=document.getElementById('fm-share-expire'); if(ex){ex.value='0'; if(ex._fmSegSync)ex._fmSegSync();}
    var cu=document.getElementById('fm-share-custom'); if(cu)cu.classList.remove('show');
    var uh=document.getElementById('fm-share-unit-hint'); if(uh)uh.style.display='none';
    var sn=document.getElementById('fm-share-num'); if(sn)sn.value='30';
    var su=document.getElementById('fm-share-unit'); if(su){su.value='60'; if(su._fmSegSync)su._fmSegSync();}
    var ps=document.getElementById('fm-share-pass'); if(ps)ps.value='';
    var md=document.getElementById('fm-share-maxdl'); if(md)md.value='0';
    var nt=document.getElementById('fm-share-note'); if(nt)nt.value='';
    var res=document.getElementById('fm-share-result'); if(res)res.style.display='none';
    var url=document.getElementById('fm-share-url'); if(url)url.value='';
    var urls=document.getElementById('fm-share-urls'); if(urls)urls.value='';
    var sr=document.getElementById('fm-share-single-row'); if(sr)sr.style.display='';
    var mr=document.getElementById('fm-share-multi-row'); if(mr)mr.style.display='none';
    var msg=document.getElementById('fm-share-msg'); if(msg){msg.className='upmsg';msg.textContent='';}
    var btn=document.getElementById('fm-share-btn'); if(btn)btn.disabled=false;
    var m=document.getElementById('fm-share-modal'); if(m)m.classList.add('show');
}
function fmShareClose(){ var m=document.getElementById('fm-share-modal'); if(m)m.classList.remove('show'); }
function fmShareCreate(){
    if(!fmShareTargets.length)return;
    var pass=document.getElementById('fm-share-pass').value||'';
    var msg=document.getElementById('fm-share-msg');
    if(pass&&pass.length<4){msg.className='upmsg show err';msg.textContent='访问密码至少 4 位';return;}
    var exVal=document.getElementById('fm-share-expire').value;
    var expire=0;
    if(exVal==='custom'){
        var num=parseInt(document.getElementById('fm-share-num').value,10);
        var unit=parseInt(document.getElementById('fm-share-unit').value,10);
        if(!(num>=1)||!isFinite(num)){msg.className='upmsg show err';msg.textContent='请输入大于等于 1 的有效期数值';return;}
        expire=num*unit;
        if(expire<60){msg.className='upmsg show err';msg.textContent='有效期最短为 1 分钟';return;}
        if(expire>315360000){msg.className='upmsg show err';msg.textContent='有效期不能超过 10 年';return;}
    }else{
        expire=parseInt(exVal,10)||0;
    }
    var maxdl=parseInt(document.getElementById('fm-share-maxdl').value,10)||0;
    if(maxdl<0||!isFinite(maxdl))maxdl=0;
    var note=document.getElementById('fm-share-note').value||'';
    var btn=document.getElementById('fm-share-btn'); btn.disabled=true;
    function createOne(item){
        return new Promise(function(resolve,reject){
            var fd=new FormData();
            fd.append('action','sharecreate'); fd.append('csrf',FM_CSRF); fd.append('path',item.path);
            fd.append('expire',expire); fd.append('pass',pass); fd.append('note',note); fd.append('max_downloads',maxdl);
            var xhr=new XMLHttpRequest();
            xhr.open('POST',location.pathname);
            xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
            xhr.onload=function(){
                var r=null; try{r=JSON.parse(xhr.responseText);}catch(e){}
                if(r&&r.ok)resolve(r.url);
                else reject(new Error((r&&r.msg)?r.msg:'创建失败（HTTP '+xhr.status+'）'));
            };
            xhr.onerror=function(){reject(new Error('网络错误'));};
            xhr.send(fd);
        });
    }
    var urls=[], idx=0;
    function next(){
        if(idx>=fmShareTargets.length){
            btn.disabled=false;
            var single=urls.length===1;
            document.getElementById('fm-share-result').style.display='block';
            document.getElementById('fm-share-single-row').style.display=single?'flex':'none';
            document.getElementById('fm-share-multi-row').style.display=single?'none':'block';
            document.getElementById('fm-share-result-label').textContent=single?'分享链接':'分享链接（共 '+urls.length+' 条）';
            if(single)document.getElementById('fm-share-url').value=urls[0];
            else{
                var lines=[];
                for(var i=0;i<fmShareTargets.length;i++)lines.push(fmShareTargets[i].name+': '+urls[i]);
                document.getElementById('fm-share-urls').value=lines.join('\n');
            }
            msg.className='upmsg show ok'; msg.textContent='已创建 '+urls.length+' 个分享链接';
            return;
        }
        var item=fmShareTargets[idx];
        createOne(item).then(function(u){urls.push(u);idx++;next();}).catch(function(err){
            btn.disabled=false; msg.className='upmsg show err'; msg.textContent='第 '+(idx+1)+' 项失败：'+(err&&err.message?err.message:'创建失败');
        });
    }
    next();
}
function fmCopyText(src,btn){
    var text=typeof src==='string'?src:(src&&src.value!==undefined?src.value:src.textContent);
    var done=function(){if(btn){var t=btn.textContent;btn.textContent='已复制 ✓';setTimeout(function(){btn.textContent=t;},1500);}};
    function fallback(){
        var ta=document.createElement('textarea');
        ta.value=String(text); ta.style.position='fixed'; ta.style.left='-9999px';
        document.body.appendChild(ta); ta.select();
        try{document.execCommand('copy');done();}catch(e){}
        document.body.removeChild(ta);
    }
    if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(String(text)).then(done,fallback);}
    else fallback();
}

/* ============================================================
 *  右键菜单 + 快捷键
 * ========================================================== */
var fmCtxEl=null, fmActiveRow=null;
function fmCtxClose(){ if(fmCtxEl&&fmCtxEl.parentNode){fmCtxEl.parentNode.removeChild(fmCtxEl);} fmCtxEl=null; }
function fmCtxOpen(x,y,items){
    fmCtxClose();
    var m=document.createElement('div');
    m.className='dd-menu show fm-ctx-menu';
    for(var i=0;i<items.length;i++){
        var it=items[i];
        if(it==='-'){var sep=document.createElement('div');sep.className='dd-sep';m.appendChild(sep);continue;}
        var b=document.createElement('button');
        b.type='button'; b.className='dd-item'+(it.danger?' fm-ctx-danger':'');
        b.textContent=it.label;
        if(it.shortcut){var sp=document.createElement('span');sp.className='fm-ctx-key';sp.textContent=it.shortcut;b.appendChild(sp);}
        (function(fn){b.onclick=function(e){e.stopPropagation();fmCtxClose();if(fn)fn();};})(it.fn);
        m.appendChild(b);
    }
    document.body.appendChild(m);
    var w=m.offsetWidth||150, h=m.offsetHeight||0;
    var left=Math.min(x,window.innerWidth-w-8);
    var top=Math.min(y,window.innerHeight-h-8);
    m.style.position='fixed'; m.style.left=Math.max(8,left)+'px'; m.style.top=Math.max(8,top)+'px';
    m.style.right='auto'; m.style.zIndex='90';
    fmCtxEl=m;
}
function fmSetActiveRow(tr){
    var old=document.querySelectorAll('#fm-filetable tr.row-active');
    for(var i=0;i<old.length;i++)old[i].classList.remove('row-active');
    if(tr){tr.classList.add('row-active');}
    fmActiveRow=tr||null;
}
function fmRowInfo(tr){
    return {
        dir:tr.getAttribute('data-curdir')||'',
        rel:tr.getAttribute('data-rel')||'',
        name:tr.getAttribute('data-name')||'',
        isDir:tr.getAttribute('data-isdir')==='1',
        canEdit:tr.getAttribute('data-canedit')==='1',
        isZip:tr.getAttribute('data-iszip')==='1'
    };
}
function fmActiveRowDelete(){ if(!fmActiveRow)return; var x=fmRowInfo(fmActiveRow); fmDelete(x.dir,x.rel,x.name,x.isDir); }
function fmActiveRowRename(){ if(!fmActiveRow)return; var x=fmRowInfo(fmActiveRow); fmRename(x.dir,x.rel,x.name); }

document.addEventListener('DOMContentLoaded',function(){
    if(typeof FM_AUTHED==='undefined')return;
    var oldKey=fmCtxClose; /* keep reference */
    document.addEventListener('click',function(e){
        if(fmCtxEl&&!(e.target.closest&&e.target.closest('.fm-ctx-menu')))fmCtxClose();
    });
    window.addEventListener('blur',fmCtxClose);
    window.addEventListener('resize',fmCtxClose);

    var rows=document.querySelectorAll('#fm-filetable tbody tr[data-rel]');
    for(var i=0;i<rows.length;i++){
        (function(tr){
            tr.addEventListener('click',function(e){
                if(e.target.closest&&e.target.closest('a,button,input,select,label,form'))return;
                fmSetActiveRow(tr);
            });
            tr.addEventListener('contextmenu',function(e){
                e.preventDefault();
                fmSetActiveRow(tr);
                var x=fmRowInfo(tr);
                var items=[];
                if(x.isDir){
                    items.push({label:'打开',fn:function(){location.href='?dir='+encodeURIComponent(x.rel);}});
                }else{
                    items.push({label:'查看',fn:function(){location.href='?view='+encodeURIComponent(x.rel);}});
                    if(x.canEdit&&FM_AUTHED)items.push({label:'编辑',fn:function(){location.href='?edit='+encodeURIComponent(x.rel);}});
                    items.push({label:'下载',fn:function(){location.href='?dl='+encodeURIComponent(x.rel);}});
                }
                if(FM_AUTHED){
                    items.push('-');
                    items.push({label:'重命名',shortcut:'F2',fn:function(){fmRename(x.dir,x.rel,x.name);}});
                    items.push({label:'复制',fn:function(){fmCopy(x.dir,x.rel,x.name);}});
                    items.push({label:'移动',fn:function(){fmMove(x.dir,x.rel,x.name);}});
                    if(x.isZip)items.push({label:'解压',fn:function(){fmExtract(x.dir,x.rel,x.name);}});
                    items.push({label:'分享',fn:function(){fmShareOpen(x.rel,x.name,x.isDir);}});
                    items.push({label:'属性',shortcut:'Alt+Enter',fn:function(){fmPropsOpen(x.rel,x.name,x.isDir);}});
                    items.push('-');
                    items.push({label:'删除',shortcut:'Delete',danger:true,fn:function(){fmDelete(x.dir,x.rel,x.name,x.isDir);}});
                }
                fmCtxOpen(e.clientX,e.clientY,items);
            });
        })(rows[i]);
    }
    /* 空白区域右键 */
    var table=document.getElementById('fm-filetable');
    if(table){
        table.addEventListener('contextmenu',function(e){
            if(e.target.closest&&e.target.closest('tr[data-rel]'))return;
            e.preventDefault();
            var items=[];
            if(FM_AUTHED){
                items.push({label:'上传文件',shortcut:'Ctrl+U',fn:function(){fmOpenUpload();}});
                items.push({label:'新建文件夹',fn:function(){fmMkdir(FM_DIR);}});
                items.push({label:'新建文件',fn:function(){fmNewFile(FM_DIR);}});
                items.push('-');
            }
            items.push({label:'刷新',fn:function(){location.reload();}});
            fmCtxOpen(e.clientX,e.clientY,items);
        });
    }
    document.addEventListener('keydown',function(e){
        var tg=(e.target&&e.target.tagName||'').toLowerCase();
        if(tg==='input'||tg==='textarea'||tg==='select'||(e.target&&e.target.isContentEditable))return;
        if(document.querySelector('.modal-mask.show'))return;
        if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='u'&&FM_AUTHED){
            e.preventDefault(); fmOpenUpload(); return;
        }
        if(!FM_AUTHED)return;
        if(e.key==='Delete'){
            var cks=document.querySelectorAll('.fm-ck:checked');
            if(cks.length){e.preventDefault();fmBatchDelete();return;}
            if(fmActiveRow){e.preventDefault();fmActiveRowDelete();}
        }else if(e.key==='F2'&&fmActiveRow){
            e.preventDefault(); fmActiveRowRename();
        }else if(e.altKey&&e.key==='Enter'&&fmActiveRow){
            e.preventDefault(); var x=fmRowInfo(fmActiveRow); fmPropsOpen(x.rel,x.name,x.isDir);
        }else if(e.key==='Enter'&&fmActiveRow&&!e.ctrlKey&&!e.metaKey&&!e.altKey){
            var a=fmActiveRow.querySelector('a.fm-file');
            if(a){e.preventDefault();location.href=a.href;}
        }
    });
});


/* ============================================================
 *  属性弹窗
 * ========================================================== */
var fmPropsPath='', fmPropsIsDir=false;
function fmPropsClose(){ var m=document.getElementById('fm-props-modal'); if(m)m.classList.remove('show'); }
function fmPropsRow(table,label,valueHtml){
    var tr=document.createElement('tr');
    var td1=document.createElement('td'); td1.textContent=label;
    var td2=document.createElement('td'); td2.innerHTML=valueHtml;
    tr.appendChild(td1); tr.appendChild(td2); table.appendChild(tr);
}
function fmPropsOpen(path,name,isDir){
    fmPropsPath=path; fmPropsIsDir=!!isDir;
    var modal=document.getElementById('fm-props-modal'); if(!modal)return;
    document.getElementById('fm-props-icon').textContent=isDir?'📁':'📄';
    document.getElementById('fm-props-name').textContent=name||path;
    document.getElementById('fm-props-sub').textContent=path;
    var table=document.getElementById('fm-props-table');
    table.innerHTML='<tr><td colspan="2" class="mut" style="text-align:center;padding:20px">正在读取属性…</td></tr>';
    modal.classList.add('show');
    var fd=new FormData(); fd.append('action','fileinfo'); fd.append('csrf',FM_CSRF); fd.append('path',path);
    var xhr=new XMLHttpRequest(); xhr.open('POST',location.pathname); xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
    xhr.onload=function(){
        var r=null; try{r=JSON.parse(xhr.responseText);}catch(e){}
        if(!r||!r.ok){ table.innerHTML='<tr><td colspan="2" style="color:var(--err);text-align:center;padding:20px">'+escHtml((r&&r.msg)?r.msg:'读取失败')+'</td></tr>'; return; }
        var d=r.info; table.innerHTML='';
        document.getElementById('fm-props-icon').textContent=d.is_dir?'📁':'📄';
        document.getElementById('fm-props-name').textContent=d.name;
        document.getElementById('fm-props-sub').textContent=d.type+(d.ext?'（.'+d.ext+'）':'');
        fmPropsRow(table,'类型',escHtml(d.type+(d.ext?'（.'+d.ext+'）':'')));
        fmPropsRow(table,'位置','/'+(d.abs||'').replace(/^\//,''));
        fmPropsRow(table,'所在目录',escHtml(d.dir===''?'根目录':'/'+d.dir));
        if(d.is_dir){
            fmPropsRow(table,'大小',escHtml(fmtSize(d.size))+'（'+d.files+' 个文件，'+d.dirs+' 个文件夹，共 '+d.items+' 项）');
        }else{
            fmPropsRow(table,'大小',escHtml(fmtSize(d.size))+'（'+Number(d.size).toLocaleString()+' 字节）');
        }
        if(d.image_w&&d.image_h)fmPropsRow(table,'尺寸',d.image_w+' × '+d.image_h+' 像素');
        fmPropsRow(table,'MIME 类型',escHtml(d.mime||'—'));
        fmPropsRow(table,'修改时间',escHtml(d.mtime));
        fmPropsRow(table,'访问时间',escHtml(d.atime));
        fmPropsRow(table,'创建时间',escHtml(d.ctime));
        fmPropsRow(table,'权限',escHtml(d.mode+'（'+d.rwx+'）'));
        fmPropsRow(table,'所有者',escHtml(d.owner)+'（uid '+d.uid+'）');
        fmPropsRow(table,'用户组',escHtml(d.group)+'（gid '+d.gid+'）');
        fmPropsRow(table,'可读 / 可写',(d.readable?'可读':'不可读')+' / '+(d.writable?'可写':'不可写'));
        if(d.is_link)fmPropsRow(table,'符号链接',escHtml('是 → '+(d.link_target||'未知')));
        if(!d.is_dir&&!d.is_link){
            var tr=document.createElement('tr');
            var a=document.createElement('td'); a.textContent='SHA-256';
            var b=document.createElement('td');
            var val=document.createElement('span'); val.id='fm-props-hash-val'; val.className='mut'; val.style.fontFamily='var(--mono)'; val.style.fontSize='11.5px'; val.style.wordBreak='break-all'; val.textContent='未计算';
            var btn=document.createElement('button'); btn.type='button'; btn.className='btn sm'; btn.style.marginLeft='6px'; btn.textContent='计算'; btn.onclick=function(){fmPropsHash(btn);};
            b.appendChild(val); b.appendChild(btn);
            tr.appendChild(a); tr.appendChild(b); table.appendChild(tr);
        }
    };
    xhr.onerror=function(){ table.innerHTML='<tr><td colspan="2" style="color:var(--err);text-align:center;padding:20px">网络错误</td></tr>'; };
    xhr.send(fd);
}
function fmPropsHash(btn){
    if(!fmPropsPath)return;
    var val=document.getElementById('fm-props-hash-val');
    if(val)val.textContent='计算中…';
    if(btn)btn.disabled=true;
    var fd=new FormData(); fd.append('action','filehash'); fd.append('csrf',FM_CSRF); fd.append('path',fmPropsPath);
    var xhr=new XMLHttpRequest(); xhr.open('POST',location.pathname); xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
    xhr.onload=function(){
        if(btn)btn.disabled=false;
        var r=null; try{r=JSON.parse(xhr.responseText);}catch(e){}
        if(val)val.textContent=(r&&r.ok)?r.hash:((r&&r.msg)?r.msg:'计算失败');
    };
    xhr.onerror=function(){if(btn)btn.disabled=false;if(val)val.textContent='网络错误';};
    xhr.send(fd);
}

function fmShareExpireChange(){
    var sel=document.getElementById('fm-share-expire');
    var show=sel&&sel.value==='custom';
    var cu=document.getElementById('fm-share-custom'); if(cu)cu.classList.toggle('show',show);
    var uh=document.getElementById('fm-share-unit-hint'); if(uh)uh.style.display=show?'block':'none';
}

/* 通用：按钮点击后用自定义弹窗确认再提交表单，替代原生 confirm */
function fmConfirmForm(form,title,html,okText,danger){
    fmDialog({
        title:title,
        html:html,
        okText:okText||'确定',
        danger:!!danger,
        onOk:function(){ if(form)setTimeout(function(){form.submit();},0); }
    });
}

/* ============================================================
 *  图片查看控制 / Markdown 目录 / TOTP 弹窗自动打开
 * ========================================================== */
var fmImgState={scale:1,rot:0};
function fmImgApply(){
    var img=document.getElementById('fm-view-img'); if(!img)return;
    img.style.transform='scale('+fmImgState.scale+') rotate('+fmImgState.rot+'deg)';
    img.style.transformOrigin='center center';
    var lb=document.getElementById('fm-img-zoom-label');
    if(lb)lb.textContent=Math.round(fmImgState.scale*100)+'% · '+fmImgState.rot+'°';
}
function fmImgZoom(d){
    fmImgState.scale=Math.max(0.2,Math.min(5,Math.round((fmImgState.scale+d)*10)/10));
    fmImgApply();
}
function fmImgRotate(d){ fmImgState.rot=(fmImgState.rot+d)%360; fmImgApply(); }
function fmImgReset(){ fmImgState={scale:1,rot:0}; fmImgApply(); }
document.addEventListener('DOMContentLoaded',function(){
    if(document.getElementById('fm-view-img'))fmImgApply();
    var md=document.querySelector('.md-body');
    if(md){
        var hs=md.querySelectorAll('h1,h2,h3,h4');
        if(hs.length>=2){
            var nav=document.createElement('div');
            nav.className='panel md-toc';
            var title=document.createElement('div'); title.className='md-toc-title'; title.textContent='目录'; nav.appendChild(title);
            var ul=document.createElement('ul');
            for(var i=0;i<hs.length;i++){
                var h=hs[i], id='md-h-'+(i+1); h.id=id;
                var li=document.createElement('li'); li.className='md-toc-l'+(h.tagName.toLowerCase());
                var a=document.createElement('a'); a.href='#'+id; a.textContent=h.textContent||'';
                li.appendChild(a); ul.appendChild(li);
            }
            nav.appendChild(ul);
            md.parentNode.insertBefore(nav,md);
        }
    }
    if(typeof FM_AUTHED!=='undefined' && location.search.indexOf('totp_setup=1')>=0){
        setTimeout(function(){ if(typeof fmOpenSet==='function')fmOpenSet('totp'); },50);
    }
});

/* ============================================================
 *  两步验证信任倒计时
 * ========================================================== */
function fmTrustFmt(sec){
    sec=Math.max(0,Math.floor(sec));
    var d=Math.floor(sec/86400), h=Math.floor((sec%86400)/3600), m=Math.floor((sec%3600)/60), s=sec%60;
    function p(n){ return (n<10?'0':'')+n; }
    var t=p(h)+':'+p(m)+':'+p(s);
    return d>0 ? d+' 天 '+t : t;
}
function fmTrustUnitPick(btn){
    var wrap=btn&&btn.parentNode; if(!wrap)return;
    var btns=wrap.querySelectorAll('.fm-seg-btn');
    for(var i=0;i<btns.length;i++){
        var on=btns[i]===btn;
        btns[i].classList.toggle('active',on);
        btns[i].setAttribute('aria-pressed',on?'true':'false');
    }
    var inp=wrap.querySelector('input[type=hidden]');
    if(inp)inp.value=btn.getAttribute('data-val')||'d';
}
/* 操作日志：点击“筛选”展开/收起筛选条件 */
function fmLogFilterToggle(){
    var f=document.getElementById('fm-log-filter-form'); if(!f)return;
    var btn=document.getElementById('fm-log-filter-toggle');
    var open=f.style.display==='none';
    f.style.display=open?'flex':'none';
    if(btn)btn.setAttribute('aria-expanded',open?'true':'false');
    if(open){
        var inp=f.querySelector('input[type=text]');
        if(inp)setTimeout(function(){inp.focus();},30);
    }
}
/* 自定义日期选择器：把原生 input[type=date] 增强为统一的日期按钮与日历弹层 */
var fmDateActive=null, fmDatePopEl=null, fmDateView=null;
function fmDatePad(n){ return (n<10?'0':'')+n; }
function fmDateStr(d){ return d.getFullYear()+'-'+fmDatePad(d.getMonth()+1)+'-'+fmDatePad(d.getDate()); }
function fmDateParse(v){
    var m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(v||'');
    if(!m)return null;
    var y=+m[1],mo=+m[2],da=+m[3];
    var d=new Date(y,mo-1,da);
    if(d.getFullYear()!==y||d.getMonth()!==mo-1||d.getDate()!==da)return null;
    return d;
}
function fmDateSync(inp){
    if(!inp||!inp._fmDateBtn)return;
    var b=inp._fmDateBtn, val=inp.value||'';
    var span=b.querySelector('.fm-date-val');
    if(span)span.textContent=val||'选择日期';
    b.classList.toggle('empty',!val);
}
function fmDateClose(){
    if(fmDatePopEl)fmDatePopEl.classList.remove('show');
    if(fmDateActive&&fmDateActive._fmDateBtn)fmDateActive._fmDateBtn.classList.remove('open');
    fmDateActive=null;
}
function fmDateRender(){
    if(!fmDatePopEl||!fmDateView)return;
    var y=fmDateView.y, m=fmDateView.m;
    var sel=fmDateActive?fmDateParse(fmDateActive.value):null;
    var today=new Date(); var todayStr=fmDateStr(today);
    var first=new Date(y,m,1).getDay();
    var days=new Date(y,m+1,0).getDate();
    var html='<div class="fm-date-head"><span class="fm-date-title">'+y+'年'+(m+1)+'月</span>'
      +'<span class="fm-date-nav"><button type="button" data-nav="-1" title="上个月">‹</button><button type="button" data-nav="1" title="下个月">›</button></span></div>'
      +'<div class="fm-date-grid">';
    var wd=['日','一','二','三','四','五','六'];
    for(var w=0;w<7;w++)html+='<div class="fm-date-wd">'+wd[w]+'</div>';
    for(var b=0;b<first;b++)html+='<div class="fm-date-blank"></div>';
    for(var d=1;d<=days;d++){
        var ds=y+'-'+fmDatePad(m+1)+'-'+fmDatePad(d);
        var cls='fm-date-day';
        if(ds===todayStr)cls+=' today';
        if(sel&&ds===fmDateStr(sel))cls+=' sel';
        html+='<button type="button" class="'+cls+'" data-date="'+ds+'">'+d+'</button>';
    }
    html+='</div><div class="fm-date-foot"><button type="button" data-today="1">今天</button><button type="button" data-clear="1" class="mut">清除日期</button></div>';
    fmDatePopEl.innerHTML=html;
}
function fmDatePosition(btn){
    if(!fmDatePopEl||!btn)return;
    var r=btn.getBoundingClientRect();
    var pw=fmDatePopEl.offsetWidth, ph=fmDatePopEl.offsetHeight;
    var left=Math.min(Math.max(8,r.left),Math.max(8,window.innerWidth-pw-8));
    var top=r.bottom+6;
    if(top+ph>window.innerHeight-8)top=Math.max(8,r.top-ph-6);
    fmDatePopEl.style.left=left+'px';
    fmDatePopEl.style.top=top+'px';
}
function fmDateEnsurePop(){
    if(fmDatePopEl)return fmDatePopEl;
    fmDatePopEl=document.createElement('div');
    fmDatePopEl.className='fm-date-pop';
    fmDatePopEl.setAttribute('role','dialog');
    fmDatePopEl.setAttribute('aria-label','选择日期');
    document.body.appendChild(fmDatePopEl);
    fmDatePopEl.addEventListener('click',function(e){
        var t=e.target;
        var nav=t.closest?t.closest('[data-nav]'):null;
        if(nav&&fmDateView){
            fmDateView.m+=parseInt(nav.getAttribute('data-nav'),10);
            if(fmDateView.m<0){fmDateView.m=11;fmDateView.y--;}
            if(fmDateView.m>11){fmDateView.m=0;fmDateView.y++;}
            fmDateRender();
            if(fmDateActive)fmDatePosition(fmDateActive._fmDateBtn);
            return;
        }
        var day=t.closest?t.closest('.fm-date-day'):null;
        if(day&&fmDateActive){
            fmDateActive.value=day.getAttribute('data-date');
            fmDateSync(fmDateActive);
            fmDateActive.dispatchEvent(new Event('change',{bubbles:true}));
            fmDateClose();
            return;
        }
        if(t.closest&&t.closest('[data-today]')&&fmDateActive){
            fmDateActive.value=fmDateStr(new Date());
            fmDateSync(fmDateActive);
            fmDateActive.dispatchEvent(new Event('change',{bubbles:true}));
            fmDateClose();
            return;
        }
        if(t.closest&&t.closest('[data-clear]')&&fmDateActive){
            fmDateActive.value='';
            fmDateSync(fmDateActive);
            fmDateActive.dispatchEvent(new Event('change',{bubbles:true}));
            fmDateClose();
        }
    });
    return fmDatePopEl;
}
function fmDateOpen(inp){
    var btn=inp._fmDateBtn; if(!btn)return;
    if(fmDateActive===inp){ fmDateClose(); return; }
    fmDateClose();
    fmDateActive=inp;
    fmDateEnsurePop();
    var sel=fmDateParse(inp.value);
    var base=sel||new Date();
    fmDateView={y:base.getFullYear(),m:base.getMonth()};
    fmDateRender();
    fmDatePopEl.classList.add('show');
    btn.classList.add('open');
    fmDatePosition(btn);
}
function fmDateEnhance(inp){
    if(!inp||inp.getAttribute('data-fm-date')==='1')return;
    inp.setAttribute('data-fm-date','1');
    inp.classList.add('fm-native-date');
    inp.setAttribute('tabindex','-1');
    inp.setAttribute('aria-hidden','true');
    var wrap=document.createElement('div');
    wrap.className='fm-date-wrap';
    var btn=document.createElement('button');
    btn.type='button';
    btn.className='fm-date-btn';
    btn.setAttribute('aria-haspopup','dialog');
    btn.innerHTML='<span class="fm-date-val"></span><span class="fm-date-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"></rect><path d="M8 2v4M16 2v4M3 10h18"></path></svg></span>';
    if(inp.parentNode){
        inp.parentNode.insertBefore(wrap,inp);
        wrap.appendChild(inp);
        wrap.appendChild(btn);
    }
    inp._fmDateBtn=btn;
    btn.addEventListener('click',function(e){ e.stopPropagation(); fmDateOpen(inp); });
    inp.addEventListener('change',function(){ fmDateSync(inp); });
    fmDateSync(inp);
}
document.addEventListener('click',function(e){
    if(!fmDateActive)return;
    if(fmDatePopEl&&fmDatePopEl.contains(e.target))return;
    if(fmDateActive._fmDateBtn&&fmDateActive._fmDateBtn.contains(e.target))return;
    fmDateClose();
});
document.addEventListener('keydown',function(e){ if(e.key==='Escape'&&fmDateActive)fmDateClose(); });
window.addEventListener('scroll',function(){ if(fmDateActive)fmDateClose(); },true);
window.addEventListener('resize',function(){ if(fmDateActive)fmDateClose(); });
/* 把原生 select 增强为分段按钮（保留隐藏 select 以兼容表单提交与既有逻辑） */
function fmSegEnhance(sel){
    if(!sel||!sel.options||sel.getAttribute('data-fm-seg')==='1')return;
    sel.setAttribute('data-fm-seg','1');
    var wrap=document.createElement('div');
    wrap.className='fm-seg'+(sel.getAttribute('data-seg-block')==='1'?' fm-seg-block':'');
    if(sel.id)wrap.id=sel.id+'-seg';
    wrap.setAttribute('role','group');
    var label=sel.getAttribute('aria-label')||sel.getAttribute('data-label')||'';
    if(label)wrap.setAttribute('aria-label',label);
    function sync(){
        var btns=wrap.querySelectorAll('.fm-seg-btn');
        for(var i=0;i<btns.length;i++){
            var on=btns[i].getAttribute('data-val')===sel.value;
            btns[i].classList.toggle('active',on);
            btns[i].setAttribute('aria-pressed',on?'true':'false');
        }
    }
    for(var i=0;i<sel.options.length;i++){
        (function(o){
            var b=document.createElement('button');
            b.type='button';
            b.className='fm-seg-btn';
            b.setAttribute('data-val',o.value);
            b.textContent=o.textContent;
            b.addEventListener('click',function(){
                var changed=sel.value!==o.value;
                sel.value=o.value;
                sync();
                if(changed)sel.dispatchEvent(new Event('change',{bubbles:true}));
            });
            wrap.appendChild(b);
        })(sel.options[i]);
    }
    sel._fmSegSync=sync;
    sel.addEventListener('change',sync);
    sel.classList.add('fm-native-sel');
    sel.setAttribute('tabindex','-1');
    sel.setAttribute('aria-hidden','true');
    if(sel.parentNode)sel.parentNode.insertBefore(wrap,sel.nextSibling);
    sync();
}
(function(){
    function init(){
        var sels=document.querySelectorAll('select');
        for(var i=0;i<sels.length;i++)fmSegEnhance(sels[i]);
        var dates=document.querySelectorAll('input[type=date]');
        for(var j=0;j<dates.length;j++)fmDateEnhance(dates[j]);
        var el=document.getElementById('fm-totp-trust-status');
        if(!el)return;
        var left=parseInt(el.getAttribute('data-remain')||'0',10)||0;
        if(left<=0)return;
        var out=document.getElementById('fm-totp-trust-left');
        if(out)out.textContent=fmTrustFmt(left);
        var timer=setInterval(function(){
            left--;
            if(left<=0){
                clearInterval(timer);
                el.innerHTML='<span class="mut">信任已过期（下次登录需重新验证）</span>';
                return;
            }
            if(out)out.textContent=fmTrustFmt(left);
        },1000);
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);
    else init();
})();
