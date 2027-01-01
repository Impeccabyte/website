/**
 * @file
 * Turns on the settings that go with the chosen way to get paid.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteSettings = {
    attach(context) {
      once('settings-picker', '.s-settings-picker', context).forEach((section) => {
        const buttons = [...section.querySelectorAll('.kd button')];
        const settings = [...section.querySelectorAll('.pan li')];
        const count = section.querySelector('[role=status]');
        buttons.forEach((button, n) =>
          button.addEventListener('click', () => {
            const on = JSON.parse(button.dataset.on);
            Drupal.impeccabyte.choose(buttons, n, 'aria-pressed');
            settings.forEach((setting) => {
              const active = on.includes(setting.dataset.name);
              setting.setAttribute('data-on', String(active));
              setting.querySelector('[data-word]').textContent = active
                ? Drupal.t('On')
                : Drupal.t('Off');
            });
            const total = settings.filter((s) => s.dataset.on === 'true').length;
            count.textContent = count.dataset.many.replace('[count]', total);
          }),
        );
      });
    },
  };
})(Drupal, once);
