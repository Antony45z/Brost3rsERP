(function(){
  'use strict';
  var page=document.querySelector('.home-body'),nav=document.querySelector('.home-nav');
  if(!page||!nav)return;
  var reduced=window.matchMedia('(prefers-reduced-motion: reduce)'),frame=0,offset=124;
  var links=Array.from(nav.querySelectorAll('nav a[href^="#"]'));
  var sections=links.map(function(link){return document.getElementById(link.hash.slice(1));}).filter(Boolean);
  function measure(){
    var height=Math.ceil(nav.getBoundingClientRect().height);
    offset=height+20;
    page.style.setProperty('--home-nav-height',height+'px');
    page.style.setProperty('--home-anchor-offset',offset+'px');
  }
  function position(){
    frame=0;nav.classList.toggle('is-scrolled',window.scrollY>20);
    var current=null;
    sections.forEach(function(section){if(section.getBoundingClientRect().top<=offset+60)current=section.id;});
    links.forEach(function(link){if(link.hash==='#'+current)link.setAttribute('aria-current','location');else link.removeAttribute('aria-current');});
  }
  document.addEventListener('click',function(event){
    if(event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
    var link=event.target.closest('.home-body a[href^="#"]');
    if(!link||link.classList.contains('ui-skip')||link.hasAttribute('download')||link.target)return;
    var target=document.getElementById(link.hash.slice(1));if(!target)return;
    event.preventDefault();measure();
    if(location.hash!==link.hash){try{history.pushState(null,'',link.hash);}catch(ignore){}}
    target.setAttribute('tabindex','-1');target.focus({preventScroll:true});
    target.scrollIntoView({behavior:reduced.matches?'auto':'smooth',block:'start'});
  });
  window.addEventListener('scroll',function(){if(!frame)frame=requestAnimationFrame(position);},{passive:true});
  window.addEventListener('resize',function(){measure();position();});
  measure();position();
  // The controls stay in place while the slides rotate.
  var carousel=page.querySelector('.home-showcase');
  if(carousel){
    var slides=Array.from(carousel.querySelectorAll('[data-slide]')),index=0;
    var dots=Array.from(carousel.querySelectorAll('[data-slide-to]'));
    var timer=0,autoplay=null;
    var play=carousel.querySelector('[data-slide-play]'),track=carousel.querySelector('.home-slides');
    var pauseIcon=play.querySelector('.ui-icon-pause'),playIcon=play.querySelector('.ui-icon-play');
    function schedule(){
      clearTimeout(timer);
      var paused=autoplay===null?reduced.matches:!autoplay;
      var running=!paused&&!document.hidden;
      track.setAttribute('aria-live',running?'off':'polite');
      pauseIcon.hidden=paused;
      playIcon.hidden=!paused;
      play.setAttribute('aria-label',paused?'Activar avance automático':'Pausar avance automático');
      if(running)timer=setTimeout(function(){showSlide(index+1);},6000);
    }
    function showSlide(next){
      index=(next+slides.length)%slides.length;
      slides.forEach(function(slide,i){slide.inert=i!==index;});
      dots.forEach(function(dot,i){dot.setAttribute('aria-pressed',String(i===index));});
      carousel.querySelector('.home-slideCount').textContent=String(index+1).padStart(2,'0')+' / '+String(slides.length).padStart(2,'0');
      schedule();
    }
    // Inactive slides still size the grid, so rotating never moves content below it.
    slides.forEach(function(slide,i){
      slide.inert=i!==index;
      slide.hidden=false;
    });
    carousel.querySelector('.home-carouselControls').hidden=false;
    play.addEventListener('click',function(){
      autoplay=autoplay===null?reduced.matches:!autoplay;
      schedule();
    });
    document.addEventListener('visibilitychange',schedule);
    reduced.addEventListener('change',function(){
      if(reduced.matches&&autoplay)autoplay=null;
      schedule();
    });
    carousel.querySelector('[data-slide-prev]').addEventListener('click',function(){showSlide(index-1);});
    carousel.querySelector('[data-slide-next]').addEventListener('click',function(){showSlide(index+1);});
    dots.forEach(function(dot){dot.addEventListener('click',function(){showSlide(Number(dot.dataset.slideTo));});});
    carousel.querySelector('.home-carouselControls').addEventListener('keydown',function(event){
      if(event.key==='ArrowRight'||event.key==='ArrowLeft'){event.preventDefault();showSlide(index+(event.key==='ArrowRight'?1:-1));}
    });
    schedule();
  }
})();
