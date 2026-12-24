/* Djakarta Parfum — interaksi front-end (menu, pencarian, drawer filter, keranjang AJAX, favorit, toast). */
(function(){
  'use strict';
  var $=function(s,c){return (c||document).querySelector(s)},$$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};
  var body=document.body,BASE=body.dataset.base||'',CSRF=body.dataset.csrf||'';
  window.DP={toast:toast,post:post,money:money,base:BASE,csrf:CSRF};
  function toast(msg,err){var t=$('#dpToast');if(!t)return;t.textContent=msg;t.className='dp-toast show'+(err?' err':'');clearTimeout(t._h);t._h=setTimeout(function(){t.className='dp-toast'},3200)}
  function money(n){return 'Rp '+Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g,'.')}
  function post(url,data){var fd=new FormData();for(var k in data){if(data[k]!==undefined&&data[k]!==null)fd.append(k,data[k])}
    return fetch(BASE+url,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-CSRF-Token':CSRF}}).then(function(r){return r.json()})}
  // Menu mobile
  var nav=$('#dpNav'),burger=$('#dpBurger'),scrim=$('#dpScrim');
  function navSet(o){if(!nav)return;nav.classList.toggle('open',o);scrim.classList.toggle('open',o);burger&&burger.setAttribute('aria-expanded',o)}
  burger&&burger.addEventListener('click',function(){navSet(!nav.classList.contains('open'))});
  scrim&&scrim.addEventListener('click',function(){navSet(false);fclose()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'){navSet(false);fclose();$('#dpSearch')&&$('#dpSearch').classList.remove('open')}});
  $$('.dp-dd>button').forEach(function(b){b.addEventListener('click',function(){var d=b.parentNode;d.classList.toggle('open');b.setAttribute('aria-expanded',d.classList.contains('open'))})});
  // Pencarian
  var sb=$('#dpSearchBtn'),sp=$('#dpSearch');
  sb&&sb.addEventListener('click',function(){sp.classList.toggle('open');sb.setAttribute('aria-expanded',sp.classList.contains('open'));if(sp.classList.contains('open'))$('#dpQ').focus()});
  // Drawer filter katalog
  var fp=$('#dpFilters');
  function fclose(){if(fp){fp.classList.remove('open');scrim&&scrim.classList.remove('open')}}
  $$('[data-open-filter]').forEach(function(b){b.addEventListener('click',function(){fp.classList.add('open');scrim.classList.add('open')})});
  $$('[data-close-filter]').forEach(function(b){b.addEventListener('click',fclose)});
  // Tab
  $$('.dp-tabs').forEach(function(tabs){$$('button',tabs).forEach(function(b){b.addEventListener('click',function(){
    $$('button',tabs).forEach(function(x){x.classList.remove('on')});b.classList.add('on');
    $$('[data-pane]').forEach(function(p){p.hidden=p.dataset.pane!==b.dataset.tab})})})});
  // Favorit
  document.addEventListener('click',function(e){var b=e.target.closest('[data-fav]');if(!b)return;e.preventDefault();
    if(body.dataset.login!=='1'){location.href=BASE+'user/loginUser.php?redirect='+encodeURIComponent(location.pathname.split('/').pop()+location.search);return}
    post('favorit_action.php',{action:'toggle',product_id:b.dataset.fav,csrf:CSRF}).then(function(r){if(r&&r.ok!==false){b.classList.toggle('on',!!r.fav);toast(r.fav?'Ditambahkan ke favorit':'Dihapus dari favorit')}else toast((r&&r.message)||'Gagal',1)}).catch(function(){toast('Gagal menyimpan favorit',1)})});
  // Kuantitas
  document.addEventListener('click',function(e){var b=e.target.closest('[data-qty]');if(!b)return;var i=$('input',b.parentNode),max=parseInt(i.max||'99',10),v=parseInt(i.value||'1',10)+parseInt(b.dataset.qty,10);
    i.value=Math.max(parseInt(i.min||'1',10),Math.min(max||99,v));i.dispatchEvent(new Event('change',{bubbles:true}))});
  // Hero slider
  $$('.dp-slider').forEach(function(sl){var slides=$$('.dp-slide',sl),dots=$$('.dp-dots button',sl),i=0,t;
    function go(n){i=(n+slides.length)%slides.length;slides.forEach(function(s,k){s.classList.toggle('on',k===i)});dots.forEach(function(d,k){d.classList.toggle('on',k===i)})}
    dots.forEach(function(d,k){d.addEventListener('click',function(){go(k);reset()})});
    function reset(){clearTimeout(t);if(slides.length>1&&!window.matchMedia('(prefers-reduced-motion: reduce)').matches)t=setTimeout(function(){go(i+1);reset()},6000)}
    go(0);reset()});
  // Halaman detail: varian dinamis (harga & stok dari data server)
  var pv=$('#dpVariantData');
  if(pv){var V=JSON.parse(pv.textContent),sel={},form=$('#dpBuy'),priceEl=$('#dpPrice'),stockEl=$('#dpStock'),skuEl=$('#dpSku'),sumEl=$('#dpSummary'),vid=$('#dpVid'),btns=$$('[data-buy]'),qtyI=$('#dpQtyInput');
    var fields=$$('[data-vgroup]').map(function(g){return g.dataset.vgroup});
    function pick(){var m=V.variants.filter(function(v){return fields.every(function(f){return String(v[f]==null?'':v[f])===String(sel[f]==null?'':sel[f])})});return m[0]||null}
    function avail(f,val){var t=Object.assign({},sel);t[f]=val;return V.variants.some(function(v){return fields.every(function(x){return t[x]==null||String(v[x])===String(t[x])})})}
    function refresh(){
      fields.forEach(function(f){$$('[data-vgroup="'+f+'"] input').forEach(function(i){var ok=avail(f,i.value);i.nextElementSibling.classList.toggle('na',!ok);})});
      var v=pick(),need=fields.some(function(f){return sel[f]==null});
      if(!v){priceEl.textContent=V.rangeText;stockEl.textContent=need?'Pilih varian untuk melihat harga & stok.':'Kombinasi ini tidak tersedia.';stockEl.className='dp-stock';vid.value='';skuEl&&(skuEl.textContent='');sumEl&&(sumEl.textContent='');btns.forEach(function(b){b.disabled=true});return}
      priceEl.innerHTML=(v.old?'<s style="font-size:1rem;color:#6F665A;font-weight:400">'+money(v.old)+'</s> ':'')+money(v.price);
      vid.value=v.id;skuEl&&(skuEl.textContent='SKU: '+v.sku);
      var s=v.units;stockEl.textContent=s>0?'Stok tersedia: '+s+(v.unit==='ml'?' pcs siap racik':' pcs'):'Stok habis';stockEl.className='dp-stock '+(s>0?'ok':'no');
      sumEl&&(sumEl.textContent='Pilihan Anda: '+v.label+' · Subtotal '+money(v.price*(parseInt(qtyI.value||'1',10)||1)));
      if(qtyI){qtyI.max=Math.max(1,s)}
      btns.forEach(function(b){b.disabled=s<=0})}
    if(qtyI)qtyI.addEventListener('change',function(){refresh()});
    $$('[data-vgroup] input').forEach(function(i){i.addEventListener('change',function(){sel[i.closest('[data-vgroup]').dataset.vgroup]=i.value;refresh()})});
    $$('[data-vgroup][data-fixed]').forEach(function(g){sel[g.dataset.vgroup]=g.dataset.fixed});
    // Pilih otomatis bila hanya ada satu varian aktif
    if(V.variants.length===1){var only=V.variants[0];fields.forEach(function(f){sel[f]=only[f];var i=$('[data-vgroup="'+f+'"] input[value="'+only[f]+'"]');if(i)i.checked=true})}
    refresh();
    btns.forEach(function(b){b.addEventListener('click',function(){
      var v=pick();if(V.variants.length&&!v){if(window.DP.openPicker){window.DP.openPicker({productId:V.id,preselect:sel,qty:parseInt(qtyI.value||'1',10)||1,opener:b})}else toast('Pilih seluruh varian yang diperlukan terlebih dahulu.',1);return}
      var qty=parseInt(qtyI.value||'1',10)||1,opt={};
      if(b.dataset.buy==='now'){location.href=BASE+'checkout.php?beli='+V.id+(v?'&varian='+v.id:'')+'&qty='+qty;return}
      b.classList.add('loading');
      var d={action:'add',product_id:V.id,qty:qty,variant_id:v?v.id:''};
      $$('[data-opt]').forEach(function(s){if(s.value)d['opt['+s.dataset.opt+']']=s.value});
      post('cart_action.php',d).then(function(r){b.classList.remove('loading');if(r.ok){toast('Ditambahkan ke keranjang');var c=$('#dpCartCount');if(c){c.hidden=false;c.textContent=r.count}}else toast(r.message||'Gagal menambah ke keranjang',1)}).catch(function(){b.classList.remove('loading');toast('Koneksi bermasalah, coba lagi.',1)})})});
    // Galeri
    $$('.dp-thumbs button').forEach(function(t){t.addEventListener('click',function(){$$('.dp-thumbs button').forEach(function(x){x.classList.remove('on')});t.classList.add('on');var m=$('#dpMainImg');m.src=t.dataset.src;m.alt=t.dataset.alt||''})});
  }
})();
