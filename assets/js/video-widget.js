/* Shopeyai Video Widget frontend: lazy facade + slider. */
(function () {
  'use strict';
  function play(button) {
    var type = button.getAttribute('data-type');
    var embed = button.getAttribute('data-embed');
    if (!embed) return;
    var frame = document.createElement('div');
    frame.className = 'esm-video-widget__frame';
    if (type === 'file') {
      var video = document.createElement('video');
      video.src = embed;
      video.controls = true;
      video.autoplay = true;
      video.playsInline = true;
      frame.appendChild(video);
    } else {
      var iframe = document.createElement('iframe');
      iframe.src = embed + (embed.indexOf('?') === -1 ? '?' : '&') + 'autoplay=1';
      iframe.title = button.getAttribute('aria-label') || 'Video';
      iframe.allow = 'accelerometer; autoplay; encrypted-media; picture-in-picture';
      iframe.allowFullscreen = true;
      frame.appendChild(iframe);
    }
    button.replaceWith(frame);
  }
  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-esm-video-play]');
    if (button) play(button);
  });

  document.querySelectorAll('[data-esm-video-widget][data-layout="slider"]').forEach(function (root) {
    var track = root.querySelector('.esm-video-widget__track');
    var cards = Array.prototype.slice.call(root.querySelectorAll('.esm-video-widget__card'));
    var dotsWrap = root.querySelector('[data-esm-video-dots]');
    if (!track || cards.length < 2) return;
    var index = 0, timer = null;
    function perView() {
      if (window.innerWidth <= 600) return 1;
      if (window.innerWidth <= 900) return Math.min(2, cards.length);
      return root.classList.contains('esm-video-widget--cols-1') ? 1 : root.classList.contains('esm-video-widget--cols-2') ? 2 : 3;
    }
    function maxIndex() { return Math.max(0, cards.length - perView()); }
    function go(next) {
      index = next > maxIndex() ? 0 : next < 0 ? maxIndex() : next;
      var card = cards[0];
      var step = card.getBoundingClientRect().width + 20;
      track.style.transform = 'translateX(' + (-index * step) + 'px)';
      if (dotsWrap) Array.prototype.forEach.call(dotsWrap.children, function (dot, i) {
        dot.classList.toggle('is-active', i === index);
      });
    }
    if (dotsWrap) {
      for (var i = 0; i <= maxIndex(); i++) {
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.setAttribute('aria-label', 'Go to video ' + (i + 1));
        (function (n) { dot.addEventListener('click', function () { go(n); restart(); }); })(i);
        dotsWrap.appendChild(dot);
      }
    }
    var prev = root.querySelector('[data-esm-video-prev]');
    var nextBtn = root.querySelector('[data-esm-video-next]');
    if (prev) prev.addEventListener('click', function () { go(index - 1); restart(); });
    if (nextBtn) nextBtn.addEventListener('click', function () { go(index + 1); restart(); });
    function restart() {
      if (timer) clearInterval(timer);
      if (root.getAttribute('data-autoplay') === '1' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        timer = setInterval(function () { go(index + 1); }, 5000);
      }
    }
    root.addEventListener('mouseenter', function () { if (timer) clearInterval(timer); });
    root.addEventListener('mouseleave', restart);
    root.addEventListener('focusin', function () { if (timer) clearInterval(timer); });
    root.addEventListener('focusout', restart);
    window.addEventListener('resize', function () { go(index); });
    go(0); restart();
  });
})();
