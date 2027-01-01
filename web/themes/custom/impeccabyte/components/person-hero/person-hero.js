/**
 * @file
 * Shows the device for the chosen place.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabytePerson = {
    attach(context) {
      once('person-hero', '.s-person-hero', context).forEach((section) => {
        const buttons = [...section.querySelectorAll('.pick button')];
        const places = [...section.querySelectorAll('.pl')];
        buttons.forEach((button, n) =>
          button.addEventListener('click', () => {
            Drupal.impeccabyte.choose(buttons, n, 'aria-pressed');
            Drupal.impeccabyte.choose(places, n);
            section.querySelector('[data-slot=device]').textContent = button.dataset.device;
            section.querySelector('[data-slot=text]').textContent = button.dataset.text;
          }),
        );
      });
    },
  };
})(Drupal, once);
