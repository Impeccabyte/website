/**
 * @file
 * Plugs in the chosen kind of tool.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteConnect = {
    attach(context) {
      once('connect-hero', '.s-connect-hero', context).forEach((section) => {
        const buttons = [...section.querySelectorAll('.bt button')];
        const boards = [...section.querySelectorAll('.cw > svg')].map((svg) => [
          ...svg.querySelectorAll('.cb'),
        ]);
        const badge = section.querySelector('.bg');
        const slot = (name) => section.querySelector(`[data-slot=${name}]`);
        buttons.forEach((button, n) =>
          button.addEventListener('click', () => {
            const { status, text, ok } = button.dataset;
            const heading = button.textContent.trim();
            Drupal.impeccabyte.choose(buttons, n, 'aria-pressed');
            boards.forEach((cables) => Drupal.impeccabyte.choose(cables, n));
            badge.setAttribute('data-ok', ok);
            slot('status').textContent = status;
            slot('heading').textContent = heading;
            slot('text').textContent = text;
            slot('said').textContent = `${heading}: ${status}. ${text}`;
          }),
        );
      });
    },
  };
})(Drupal, once);
