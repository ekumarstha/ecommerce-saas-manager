/* Shopeyai Testimonial Widget frontend: slider arrows/dots/autoplay. */
(function () {
  'use strict';
  document.querySelectorAll('[data-esm-testimonial-widget][data-layout="slider"]').forEach(function (root) {
    var track = root.querySelector('.esm-testimonial-widget__track');
    var cards = Array.prototype.slice.call(root.querySelectorAll('.esm-testimonial-widget__card'));
    var dotsWrap = root.querySelector('[data-esm-testimonial-dots]');
    if (!track || cards.length < 2) return;
    var index = 0, timer = null;
    function perView() {
      if (window.innerWidth <= 600) return 1;
      if (window.innerWidth <= 900) return Math.min(2, cards.length);
      return root.classList.contains('esm-testimonial-widget--cols-1') ? 1 : root.classList.contains('esm-testimonial-widget--cols-2') ? 2 : 3;
    }
    function maxIndex() { return Math.max(0, cards.length - perView()); }
    function go(next) {
      index = next > maxIndex() ? 0 : next < 0 ? maxIndex() : next;
      var card = cards[0];
      var step = card.getBoundingClientRect().width + 22;
      track.style.transform = 'translateX(' + (-index * step) + 'px)';
      if (dotsWrap) Array.prototype.forEach.call(dotsWrap.children, function (dot, i) {
        dot.classList.toggle('is-active', i === index);
      });
    }
    if (dotsWrap) {
      for (var i = 0; i <= maxIndex(); i++) {
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.setAttribute('aria-label', 'Go to testimonial ' + (i + 1));
        (function (n) { dot.addEventListener('click', function () { go(n); restart(); }); })(i);
        dotsWrap.appendChild(dot);
      }
    }
    var prev = root.querySelector('[data-esm-testimonial-prev]');
    var nextBtn = root.querySelector('[data-esm-testimonial-next]');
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
