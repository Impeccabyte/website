/**
 * @file
 * Starts the drawings when they come into view and rests them when they leave.
 *
 * Motion only runs inside [data-live]. Nothing is marked live when the visitor
 * asks for reduced motion, so the page stays still and complete.
 */
((Drupal, once) => {
  const STEPS = [0, 0.01, 0.02, 0.04, 0.07, 0.1, 0.15, 0.2, 0.3];
  const entered = (x) =>
    x.isIntersecting && x.intersectionRect.height >= x.boundingClientRect.height * 0.19;

  /** The visible box that stands for a moving part, such as its drawing. */
  const spot = (target, home) => {
    let svg = target;
    while (svg.ownerSVGElement) svg = svg.ownerSVGElement;
    if (svg !== target) return svg;
    // The street strolls inside a section that clips it, so it stands for itself.
    if (target.matches('.street')) return target;
    if (target.matches('.sun')) {
      const street = target.parentElement.querySelector('svg.street');
      if (street) return street;
    }
    const r = target.getBoundingClientRect();
    for (let p = target.parentElement; p && p !== home; p = p.parentElement) {
      if (getComputedStyle(p).overflow === 'visible') continue;
      const q = p.getBoundingClientRect();
      const w = Math.min(r.right, q.right) - Math.max(r.left, q.left);
      const h = Math.min(r.bottom, q.bottom) - Math.max(r.top, q.top);
      if (w <= 0 || h <= 0 || w * h < r.width * r.height * 0.5) return p;
    }
    return target;
  };

  class Motion {
    constructor(home) {
      this.home = home;
      this.met = new WeakSet();
      this.inView = new Set();
      this.loops = new Set();
      this.held = new Map();
      this.eye = new IntersectionObserver((list) => list.forEach((x) => this.see(x)), {
        threshold: 0.25,
      });
      this.gate = new IntersectionObserver((list) => list.forEach((x) => this.pass(x)), {
        threshold: STEPS,
      });
      home.setAttribute('data-live', '');
      home.querySelectorAll('[data-in]').forEach((e) => this.eye.observe(e));
      this.hold();
      // A click or a choice can start new motion.
      home.addEventListener('click', () => this.soon());
      home.addEventListener('input', () => this.soon());
    }

    see(x) {
      if (!x.isIntersecting) return;
      x.target.setAttribute('data-seen', '');
      this.eye.unobserve(x.target);
      this.hold();
    }

    pass(x) {
      const e = x.target;
      if (entered(x)) {
        this.inView.add(e);
        e.removeAttribute('data-hold');
        (this.held.get(e) || []).forEach((o) => {
          o.animation.currentTime = Math.min(o.wait, performance.now() - o.at);
          o.animation.play();
        });
        this.held.delete(e);
      } else if (!x.isIntersecting) {
        this.inView.delete(e);
        if (this.loops.has(e)) e.setAttribute('data-hold', '');
      }
    }

    soon() {
      requestAnimationFrame(() => this.hold());
    }

    hold() {
      this.home.getAnimations({ subtree: true }).forEach((animation) => {
        const target = animation.effect && animation.effect.target;
        if (!target || this.met.has(animation)) return;
        this.met.add(animation);
        const e = spot(target, this.home);
        const time = animation.effect.getTiming();
        if (time.iterations === Infinity) {
          this.loops.add(e);
          if (!this.inView.has(e)) e.setAttribute('data-hold', '');
        } else if (!this.inView.has(e)) {
          animation.pause();
          animation.currentTime = 0;
          this.held.set(e, [
            ...(this.held.get(e) || []),
            { animation, wait: time.delay || 0, at: performance.now() },
          ]);
        }
        this.gate.observe(e);
      });
    }
  }

  Drupal.impeccabyte = Drupal.impeccabyte || {};
  Drupal.impeccabyte.calm = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

  /** Runs a function once an element is on screen. */
  Drupal.impeccabyte.whenSeen = (element, run) => {
    const eye = new IntersectionObserver(
      (list) => {
        if (!list.some(entered)) return;
        eye.disconnect();
        run();
      },
      { threshold: STEPS },
    );
    eye.observe(element);
  };

  /** Marks one of a set as chosen. */
  Drupal.impeccabyte.choose = (list, chosen, name = 'data-on') =>
    list.forEach((e, i) => e.setAttribute(name, String(i === chosen)));

  Drupal.behaviors.impeccabyteMotion = {
    attach(context) {
      once('motion', 'main.home', context).forEach((home) => {
        if (!Drupal.impeccabyte.calm()) new Motion(home);
        const pauses = [...home.querySelectorAll('[data-pause]')];
        pauses.forEach((pause) =>
          pause.addEventListener('click', () => {
            const still = home.classList.toggle('still');
            pauses.forEach((button) => {
              button.textContent = still ? Drupal.t('Play motion') : Drupal.t('Pause motion');
            });
            home.dispatchEvent(new CustomEvent('impeccabyte:still', { detail: still }));
          }),
        );
      });
    },
  };
})(Drupal, once);
