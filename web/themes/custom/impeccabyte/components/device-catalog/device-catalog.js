/**
 * @file
 * Filters the devices by type and brand.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteCatalog = {
    attach(context) {
      once('device-catalog', '.s-device-catalog', context).forEach((section) => {
        const shelf = [...section.querySelectorAll('.sh button')];
        const devices = [...section.querySelectorAll('article')];
        const brand = section.querySelector('#device-brand');
        const count = section.querySelector('[role=status]');
        const empty = section.querySelector('.s-device-catalog__empty');
        let type = '';

        const show = () => {
          let shown = 0;
          devices.forEach((device) => {
            const match =
              (!type || device.dataset.type === type) &&
              (!brand.value || device.dataset.brand === brand.value);
            device.hidden = !match;
            shown += match ? 1 : 0;
          });
          shelf.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.type === type)));
          count.textContent =
            shown === 1 ? count.dataset.one : count.dataset.many.replace('[count]', shown);
          empty.hidden = shown > 0;
        };
        const pick = (next) => {
          type = next;
          show();
        };
        shelf.forEach((b) => b.addEventListener('click', () => pick(b.dataset.type)));
        section.querySelectorAll('.ns button').forEach((b) =>
          b.addEventListener('click', () => {
            brand.value = '';
            pick(b.dataset.type);
            section.querySelector('.bar').scrollIntoView({
              behavior: Drupal.impeccabyte.calm() ? 'auto' : 'smooth',
              block: 'start',
            });
          }),
        );
        brand.addEventListener('change', show);
        empty.querySelector('button').addEventListener('click', () => {
          brand.value = '';
          pick('');
        });
      });
    },
  };
})(Drupal, once);
