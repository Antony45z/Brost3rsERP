(function () {
  'use strict';
  var sidebar=document.getElementById('sbSidebar'),overlay=document.getElementById('sbOverlay');
  var menuBtn=document.getElementById('sbMenuBtn'),closeBtn=document.getElementById('sbCloseBtn');
  if(!sidebar||!menuBtn)return;
  function main(){return document.querySelector('.lay-main');}
  function openMobile(){
    if(window.innerWidth>1024)return;
    menuBtn.setAttribute('aria-expanded','true');menuBtn.inert=true;sidebar.inert=false;sidebar.classList.add('sb-open');
    overlay.hidden=false;document.body.classList.add('sb-locked');
    if(main())main().inert=true;
    requestAnimationFrame(function(){if(sidebar.classList.contains('sb-open'))closeBtn.focus();});
  }
  function closeMobile(restore){
    menuBtn.setAttribute('aria-expanded','false');menuBtn.inert=false;sidebar.inert=window.innerWidth<=1024;sidebar.classList.remove('sb-open');
    overlay.hidden=true;document.body.classList.remove('sb-locked');
    if(main())main().inert=false;
    if(restore===true)menuBtn.focus();
  }
  menuBtn.setAttribute('aria-expanded','false');menuBtn.setAttribute('aria-controls','sbSidebar');
  document.querySelectorAll('.sb-active').forEach(function(link){link.setAttribute('aria-current','page');});
  document.addEventListener('keydown',function(e){
    if(!sidebar.classList.contains('sb-open'))return;
    if(e.key==='Escape'){e.preventDefault();closeMobile(true);return;}
    if(e.key==='Tab'){
      var items=Array.from(sidebar.querySelectorAll('a[href],button:not(:disabled)')).filter(function(x){return x.getClientRects().length>0;});
      var first=items[0],last=items[items.length-1];
      if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}
      else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}
    }
  });
  sidebar.inert=window.innerWidth<=1024;
  window.addEventListener('resize',function(){if(window.innerWidth>1024)closeMobile();else sidebar.inert=!sidebar.classList.contains('sb-open');});
  document.querySelectorAll('[data-account-photo]').forEach(function(img){img.addEventListener('error',function(){img.hidden=true;});if(img.complete&&!img.naturalWidth)img.hidden=true;});
  menuBtn.addEventListener('click',openMobile);closeBtn.addEventListener('click',function(){closeMobile(true);});
  overlay.addEventListener('click',function(){closeMobile(true);});
  sidebar.querySelectorAll('a').forEach(function(link){link.addEventListener('click',function(){closeMobile();});});
  sidebar.querySelectorAll('.sb-sectionHeader').forEach(function(btn){
    btn.addEventListener('click',function(){
      var items=document.getElementById(btn.getAttribute('aria-controls')),expanded=btn.getAttribute('aria-expanded')!=='true';
      if(!items)return;
      items.hidden=!expanded;btn.setAttribute('aria-expanded',String(expanded));
      var chevron=btn.querySelector('.sb-chevron');if(chevron)chevron.classList.toggle('sb-collapsed',!expanded);
    });
  });
})();
