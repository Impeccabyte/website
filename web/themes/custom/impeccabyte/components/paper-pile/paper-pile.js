/**
 * @file
 * Tidies the pile of papers, or makes a mess again.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabytePile = {
    attach(context) {
      once('pile', '.s-paper-pile', context).forEach((section) => {
        const pile = section.querySelector('.pile');
        const heading = section.querySelector('h2');
        const button = section.querySelector('button');
        const swap = (e) => {
          const next = e.dataset.done;
          e.dataset.done = e.textContent.trim();
          e.textContent = next;
        };
        button.addEventListener('click', () => {
          pile.classList.toggle('mess');
          pile.classList.toggle('tidy');
          swap(heading);
          swap(button);
        });
      });
    },
  };
})(Drupal, once);
