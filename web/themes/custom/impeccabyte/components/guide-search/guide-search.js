/**
 * @file
 * Opens the filters on a phone.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteGuideSearch = {
    attach(context) {
      once('guide-filters', '.s-guide-search__toggle', context).forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => {
          button.setAttribute('aria-expanded', String(button.getAttribute('aria-expanded') !== 'true'));
        });
      });
    },
  };
})(Drupal, once);
