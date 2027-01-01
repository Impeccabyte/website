/**
 * @file
 * Shows what is due in the chosen month.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteYear = {
    attach(context) {
      once('year-hero', '.s-year-hero', context).forEach((section) => {
        const months = [...section.querySelectorAll('.mo')];
        const page = section.querySelector('.page1');
        months.forEach((month, n) =>
          month.addEventListener('click', () => {
            Drupal.impeccabyte.choose(months, n, 'aria-pressed');
            page.querySelectorAll('[data-slot]').forEach((slot) => {
              slot.textContent = month.dataset[slot.dataset.slot];
            });
            page.classList.toggle('tear0');
            page.classList.toggle('tear1');
          }),
        );
      });
    },
  };
})(Drupal, once);
