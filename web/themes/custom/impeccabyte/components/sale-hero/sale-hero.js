/**
 * @file
 * Plays the sale again.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteSale = {
    attach(context) {
      once('sale-hero', '.s-sale-hero', context).forEach((section) => {
        const drawings = [...section.querySelectorAll('.sale')];
        const status = section.querySelector('[role=status]');
        let timer;
        // Rests the drawing in its finished state once it has played.
        const park = () => {
          clearTimeout(timer);
          timer = setTimeout(() => drawings.forEach((e) => e.setAttribute('data-off', '')), 4400);
        };
        section.querySelector('.again').addEventListener('click', () => {
          drawings.forEach((e) => {
            e.setAttribute('data-off', '');
            e.getBoundingClientRect();
            e.removeAttribute('data-off');
          });
          park();
          status.textContent = '';
          setTimeout(() => {
            status.textContent = status.dataset.playing;
          }, 100);
        });
        const shown = drawings.find((e) => e.getClientRects().length);
        if (shown) Drupal.impeccabyte.whenSeen(shown, park);
      });
    },
  };
})(Drupal, once);
