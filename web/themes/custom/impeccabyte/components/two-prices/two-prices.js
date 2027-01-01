/**
 * @file
 * Turns the price tag over.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteTwoPrices = {
    attach(context) {
      once('two-prices', '.s-two-prices', context).forEach((section) => {
        const buttons = [...section.querySelectorAll('.sw button')];
        const faces = [...section.querySelectorAll('.tf')];
        buttons.forEach((button, n) =>
          button.addEventListener('click', () => {
            Drupal.impeccabyte.choose(buttons, n, 'aria-pressed');
            section.querySelector('.tin').setAttribute('data-side', button.dataset.side);
            faces.forEach((face, i) => face.setAttribute('aria-hidden', String(i !== n)));
          }),
        );
      });
    },
  };
})(Drupal, once);
