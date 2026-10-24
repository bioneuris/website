/* EarthPlatter page animations, built on Motion (assets/vendor/motion.js, global `Motion`).
 *
 * Hooks in the HTML:
 *   data-reveal            this element fades up when it scrolls into view
 *   data-reveal-children   each child fades up when it scrolls into view
 * Elements that come into view together are staggered.
 *
 * Page scripts can also call (always defined once this file has run):
 *   window.bnMotion.enter(elements)   play the fade-up now, e.g. after a filter change
 *   window.bnMotion.pop(element)      quick fade + drop-in for dropdowns and messages
 *
 * Safe by default: with prefers-reduced-motion, or if Motion fails to load, nothing is
 * hidden or animated. Content already on screen when the page loads is never hidden,
 * so nothing blinks on load.
 */
(function () {
  'use strict';
  var noop = function () {};
  window.bnMotion = { enter: noop, pop: noop };

  var M = window.Motion;
  if (!M || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  var animate = M.animate, inView = M.inView, stagger = M.stagger;
  var EASE = [0.22, 1, 0.36, 1];   // quick start, soft landing
  var waiting = new Set();         // hidden elements still waiting to scroll into view

  // Tidy up inline styles once an animation ends.
  function release(els, props) {
    els.forEach(function (el) {
      props.forEach(function (p) { el.style.removeProperty(p); });
    });
  }

  // The rise uses the CSS `translate` property, not `transform`, so it never fights the
  // stylesheet's hover lifts (.card:hover, .step:hover use transform).
  function enter(list) {
    var els = Array.prototype.slice.call(list || []);
    els.forEach(function (el) { waiting.delete(el); });
    if (!els.length) return;
    animate(els,
      { opacity: [0, 1], translate: ['0px 28px', '0px 0px'] },
      { duration: 0.6, ease: EASE, delay: stagger(0.07) }
    ).then(function () { release(els, ['opacity', 'translate']); });
  }

  function pop(el) {
    if (!el) return;
    animate(el,
      { opacity: [0, 1], transform: ['translateY(-6px) scale(0.98)', 'translateY(0px) scale(1)'] },
      { duration: 0.22, ease: EASE }
    ).then(function () { release([el], ['opacity', 'transform']); });
  }

  // Elements that cross into view in the same frame are animated as one staggered group.
  var batch = [], scheduled = false;
  function queue(el) {
    if (!waiting.has(el)) return;   // already played, e.g. by enter() after a filter change
    batch.push(el);
    if (scheduled) return;
    scheduled = true;
    requestAnimationFrame(function () {
      scheduled = false;
      enter(batch.splice(0));
    });
  }

  function watch(el) {
    if (el.getBoundingClientRect().top < window.innerHeight) return;   // visible at load: leave it
    el.style.opacity = '0';
    waiting.add(el);
    inView(el, function () { queue(el); }, { amount: 0.15 });           // fires once
  }

  document.querySelectorAll('[data-reveal]').forEach(watch);
  document.querySelectorAll('[data-reveal-children]').forEach(function (parent) {
    Array.prototype.forEach.call(parent.children, watch);
  });

  window.bnMotion = { enter: enter, pop: pop };
})();
