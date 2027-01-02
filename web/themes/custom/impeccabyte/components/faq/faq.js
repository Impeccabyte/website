/**
 * @file
 * Plays the coffee cup under the questions while it is on screen.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteCoffee = {
    attach(context) {
      once('coffee', '.s-faq .cup', context).forEach((cup) => {
        if (Drupal.impeccabyte.calm() || !window.lottie) return;
        const play = window.lottie.loadAnimation({
          container: cup.querySelector('div'),
          renderer: 'svg',
          loop: cup.hasAttribute('data-loop'),
          autoplay: false,
          path: cup.dataset.src,
        });
        play.addEventListener('DOMLoaded', () => cup.setAttribute('data-on', ''));
        const home = cup.closest('.home');
        let seen = false;
        const pour = () => {
          if (seen && !cup.closest('.still')) play.play();
          else play.pause();
        };
        new IntersectionObserver(([x]) => {
          seen = x.isIntersecting;
          if (seen && !play.loop) play.goToAndStop(0, true);
          pour();
        }).observe(cup);
        if (home) home.addEventListener('impeccabyte:still', pour);
      });
    },
  };
})(Drupal, once);
