/* Eastern Integrated — utilitas interaksi bersama (toast, dialog, count-up, skeleton, guard klik ganda, validasi) */
const UI=(()=>{
const RM=matchMedia('(prefers-reduced-motion: reduce)').matches;
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let inflight=0,pending=[];
const free=b=>{delete b.dataset.busy;b.classList.remove('is-loading')};
// Guard: satu klik per proses. Tombol .btn menampilkan spinner sampai permintaan API selesai.
document.addEventListener('click',e=>{const b=e.target.closest&&e.target.closest('button.btn'); if(!b) return;
  if(b.dataset.busy){e.stopImmediatePropagation();e.preventDefault();return}
  b.dataset.busy='1'; b.classList.add('is-loading'); setTimeout(()=>{ if(!inflight) free(b); else pending.push(b); },350); },true);
const start=()=>{inflight++}, end=()=>{inflight=Math.max(0,inflight-1); if(!inflight) pending.splice(0).forEach(free)};
// Toast
function toast(msg,type){ let c=document.querySelector('.ui-toasts'); if(!c){c=document.createElement('div');c.className='ui-toasts';c.setAttribute('role','status');c.setAttribute('aria-live','polite');document.body.appendChild(c)}
  const bad=type==='error'||(!type&&/gagal|wajib|salah|error|berakhir|sudah ada|harus|tidak bisa|tidak valid|tidak berwenang|tidak ditemukan|terlalu/i.test(msg));
  const t=document.createElement('div'); t.className='ui-toast '+(bad?'bad':'ok'); t.innerHTML=`<span>${bad?'!':'✓'}</span><div>${esc(msg)}</div>`; c.appendChild(t); setTimeout(()=>{t.classList.add('out');setTimeout(()=>t.remove(),260)},3200); }
// Dialog konfirmasi dan isian (pengganti confirm/prompt bawaan browser)
function dialog(o){ return new Promise(res=>{ const ov=document.createElement('div'); ov.className='ui-ov'; ov.style.cssText='position:fixed;inset:0;z-index:70;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(15,23,42,.55)';
  ov.innerHTML=`<div role="dialog" aria-modal="true" style="background:#fff;border-radius:18px;max-width:380px;width:100%;padding:20px;box-shadow:0 20px 50px rgba(0,0,0,.25)"><div style="font:800 17px 'Plus Jakarta Sans',sans-serif;margin-bottom:6px">${esc(o.title)}</div><div style="font-size:14px;color:#475569;margin-bottom:12px">${esc(o.msg)}</div>${o.input?`<input class="inp" style="width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:10px 12px;font-size:14px;margin-bottom:12px" placeholder="${esc(o.ph||'')}">`:''}<div style="display:flex;gap:8px;justify-content:flex-end"><button type="button" data-x="0" class="chip" style="padding:9px 16px">Batal</button><button type="button" data-x="1" class="btn" style="padding:9px 16px;background:${o.danger?'#E63946':'#0D7377'}">${esc(o.ok||'Ya, lanjutkan')}</button></div></div>`;
  document.body.appendChild(ov); const inp=ov.querySelector('input'), ok=ov.querySelector('[data-x="1"]');
  const done=v=>{document.removeEventListener('keydown',kd,true);ov.remove();res(v)};
  const kd=e=>{ if(e.key==='Escape'){e.preventDefault();done(o.input?null:false)} else if(e.key==='Enter'&&inp&&document.activeElement===inp){e.preventDefault();done(inp.value)} };
  document.addEventListener('keydown',kd,true);
  ov.addEventListener('click',e=>{ if(e.target===ov) done(o.input?null:false); const x=e.target.closest('[data-x]'); if(x) done(x.dataset.x==='1'?(o.input?inp.value:true):(o.input?null:false)); });
  setTimeout(()=>(inp||ok).focus(),30); }); }
const danger=m=>/hapus|cabut|vakum|tolak/i.test(m);
const confirm_=(m,o={})=>dialog({title:o.title||'Konfirmasi',msg:m,danger:o.danger??danger(m),ok:o.ok});
const prompt_=(m,o={})=>dialog({title:o.title||'Isi keterangan',msg:m,input:1,ph:o.ph||'Ketik di sini',danger:o.danger??danger(m),ok:o.ok||'Simpan'});
// Angka count-up
function countUp(n,from,to){ if(RM||from===to){n.textContent=to;return} const t0=performance.now(); (function f(t){const p=Math.min(1,(t-t0)/650),e=1-Math.pow(1-p,3);n.textContent=Math.round(from+(to-from)*e);if(p<1)requestAnimationFrame(f)})(t0); }
function countText(el,to,prefix=''){ const from=el.__v||0; el.__v=to; const fmt=v=>prefix+Math.round(v).toLocaleString('id-ID'); if(RM||from===to){el.textContent=fmt(to);return} const t0=performance.now(); (function f(t){const p=Math.min(1,(t-t0)/700),e=1-Math.pow(1-p,3);el.textContent=fmt(from+(to-from)*e);if(p<1)requestAnimationFrame(f)})(t0); }
// Render hemat: lewati bila HTML sama, animasi masuk hanya pada render pertama, count-up untuk [data-count]
function watch(ids){ const d=Object.getOwnPropertyDescriptor(Element.prototype,'innerHTML');
  ids.forEach(raw=>{ const quiet=raw[0]==='!', el=document.getElementById(quiet?raw.slice(1):raw); if(!el||el.__w) return; el.__w=1;
    Object.defineProperty(el,'innerHTML',{configurable:true,get(){return d.get.call(this)},set(v){ if(this.__h===v) return; const first=this.__h===undefined||this.__skel; this.__skel=false; this.__h=v; d.set.call(this,v);
      if(first&&!quiet&&!RM){this.classList.add('stagger');setTimeout(()=>this.classList.remove('stagger'),900)}
      const ns=[...this.querySelectorAll('[data-count]')]; ns.forEach((n,i)=>{const to=+n.dataset.count,from=first?0:(this.__c&&this.__c[i]!==undefined?this.__c[i]:to);countUp(n,from,to)}); this.__c=ns.map(n=>+n.dataset.count); }}); }); }
function skel(id,n,h){ const el=document.getElementById(id); if(!el) return; el.innerHTML=Array(n).fill(`<div class="skel" style="height:${h}px"></div>`).join(''); el.__skel=true; }
const empty=(t,d)=>`<div class="empty"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 13l3-8h12l3 8v6a1 1 0 01-1 1H4a1 1 0 01-1-1z"/><path d="M3 13h5l1 3h6l1-3h5"/></svg><b>${esc(t)}</b>${esc(d||'')}</div>`;
function check(){ if(RM) return; const o=document.createElement('div'); o.className='ui-check'; o.innerHTML='<div><svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>'; document.body.appendChild(o); setTimeout(()=>o.remove(),1300); }
function collapse(){ const a=document.querySelector('aside'); a.classList.toggle('collapsed'); localStorage.setItem('ui_col',a.classList.contains('collapsed')?'1':''); }
document.addEventListener('DOMContentLoaded',()=>{ if(localStorage.getItem('ui_col')){const a=document.querySelector('aside'); if(a) a.classList.add('collapsed');} });
// Validasi real-time (atribut data-v="required,phone,email,pin,pinreq,match")
const R={required:v=>v.trim()?'':'Wajib diisi.',phone:v=>/^0\d{8,14}$/.test(v.replace(/\D/g,''))?'':'Nomor HP tidak valid. Contoh: 0812xxxxxxxx (9 sampai 15 digit).',email:v=>/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)?'':'Alamat email tidak valid. Contoh: nama@gmail.com.',pin:v=>(!v||/^\d{4,6}$/.test(v))?'':'PIN harus 4 sampai 6 angka.',pinreq:v=>/^\d{4,6}$/.test(v)?'':'PIN wajib diisi, 4 sampai 6 angka.',match:(v,el)=>v===document.getElementById(el.dataset.match).value?'':'PIN dan ulangi PIN harus sama.'};
function val(el){ const rules=(el.dataset.v||'').split(',').filter(Boolean); let m=''; if(el.value||rules.includes('required')||rules.includes('pinreq')) for(const r of rules){ if(R[r]&&(m=R[r](el.value,el))) break; }
  const host=el.closest('.pw')||el; if(!el.__m){ el.__m=document.createElement('div'); el.__m.className='vmsg'; host.insertAdjacentElement('afterend',el.__m); }
  el.__m.textContent=m; el.__m.hidden=!m; el.classList.toggle('is-invalid',!!m); el.classList.toggle('is-valid',!m&&!!el.value); }
document.addEventListener('input',e=>{ const t=e.target; if(t.dataset&&t.dataset.v){val(t); document.querySelectorAll('[data-match="'+t.id+'"]').forEach(x=>x.value&&val(x));} });
document.addEventListener('focusout',e=>{ const t=e.target; if(t.dataset&&t.dataset.v) val(t); });
// Keyboard: role=button aktif dengan Enter/Spasi; Esc menutup modal
document.addEventListener('keydown',e=>{ const t=e.target;
  if((e.key==='Enter'||e.key===' ')&&t.getAttribute&&t.getAttribute('role')==='button'){e.preventDefault();t.click()}
  if(e.key==='Escape'&&!document.querySelector('.ui-ov')){ const am=document.getElementById('amodal'), cm=document.getElementById('modal');
    if(am&&!am.classList.contains('hidden')&&window.tutupA) tutupA(); else if(cm&&!cm.classList.contains('hidden')&&window.closeM) closeM(); } });
return {toast,confirm:confirm_,prompt:prompt_,countUp,countText,watch,skel,empty,check,collapse,start,end,nativeAlert:null};
})();
