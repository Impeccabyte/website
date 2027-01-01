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
        new IntersectionObserver(([x]) => {
          const still = cup.closest('.still');
          if (x.isIntersecting && !still) play.goToAndPlay(0, true);
          else play.pause();
        }).observe(cup);
      });
    },
  };
})(Drupal, once);
