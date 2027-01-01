/**
 * @file
 * Shows the setup for the chosen industry.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteIndustries = {
    attach(context) {
      once('industry-picker', '.s-industry-picker', context).forEach((section) => {
        const buttons = [...section.querySelectorAll('.chp button')];
        const scenes = [...section.querySelectorAll('.sc')];
        const slot = (name) => section.querySelector(`[data-slot=${name}]`);
        let painted = buttons[0].dataset.bg.split(' ').filter(Boolean);

        const pick = (n, speak) => {
          const { setup, tip, bg } = buttons[n].dataset;
          const label = buttons[n].textContent.trim();
          Drupal.impeccabyte.choose(buttons, n, 'aria-pressed');
          if (scenes.length) Drupal.impeccabyte.choose(scenes, n % scenes.length);
          section.classList.remove(...painted);
          painted = bg.split(' ').filter(Boolean);
          section.classList.add(...painted);
          slot('label').textContent = label;
          slot('setup').textContent = setup;
          slot('tip').textContent = tip;
          if (speak) slot('said').textContent = `${label}. ${setup}. ${tip}`;
        };
        buttons.forEach((button, n) => button.addEventListener('click', () => pick(n, true)));

        // Links such as /payments/industries#retail open that industry.
        const follow = () => {
          const n = buttons.findIndex((b) => b.id && b.id === location.hash.slice(1));
          if (n >= 0) pick(n, false);
        };
        window.addEventListener('hashchange', follow);
        follow();
      });
    },
  };
})(Drupal, once);
