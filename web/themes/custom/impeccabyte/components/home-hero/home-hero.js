/**
 * @file
 * The first section of the home page: two choices, a state and a street.
 */
((Drupal, once) => {
  const SHOPS = ['b-bakery', 'b-barber', 'b-trailer', 'b-garage', 'b-florist'];

  Drupal.behaviors.impeccabyteHomeHero = {
    attach(context) {
      once('home-hero', '.s-home-hero', context).forEach((section) => {
        const choices = [...section.querySelectorAll('[data-choice]')];
        const panels = [...section.querySelectorAll('[data-panel]')];
        const copy = [...section.querySelectorAll('[data-copy]')];
        const state = section.querySelector('#home-state');
        const button = section.querySelector('.s-home-hero__link');
        const text = section.querySelector('.s-home-hero__text');
        let chosen = 0;

        const show = () => {
          Drupal.impeccabyte.choose(choices, chosen, 'aria-pressed');
          panels.forEach((panel, i) => panel.toggleAttribute('hidden', i !== chosen));
          section.classList.toggle('day', chosen === 1);
          if (button) button.textContent = copy[chosen].dataset.button;
          text.textContent = copy[chosen].content.textContent.replace('[state]', state.value);
        };
        choices.forEach((choice, i) =>
          choice.addEventListener('click', () => {
            chosen = i;
            show();
          }),
        );
        state.addEventListener('change', show);
        show();

        const home = section.closest('.home');
        const pauses = [...home.querySelectorAll('[data-pause]')];
        pauses.forEach((pause) =>
          pause.addEventListener('click', () => {
            const still = home.classList.toggle('still');
            pauses.forEach((button) => {
              button.textContent = still ? Drupal.t('Play motion') : Drupal.t('Pause motion');
            });
          }),
        );

        const trades = document.querySelector('.s-trades');
        SHOPS.forEach((name, n) => {
          const shop = section.querySelector(`.${name}`);
          if (!shop || !trades) return;
          const visit = () => {
            trades.dispatchEvent(new CustomEvent('impeccabyte:trade', { detail: n }));
            const calm = home.classList.contains('still') || Drupal.impeccabyte.calm();
            trades.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'center' });
            const target = trades.querySelectorAll('.trade > button')[n];
            if (target) target.focus({ preventScroll: true });
          };
          shop.addEventListener('click', visit);
          shop.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            visit();
          });
        });
      });
    },
  };
})(Drupal, once);
